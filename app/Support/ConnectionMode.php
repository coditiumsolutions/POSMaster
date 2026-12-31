<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

class ConnectionMode
{
    public const ONLINE = 'online';
    public const OFFLINE = 'offline';

    private const STORAGE_RELATIVE = 'app/db_mode.json';

    /**
     * @return array{
     *   mode:string,
     *   last_pull_at:?string,
     *   last_push_at:?string,
     *   local_ready:bool,
     *   sync_busy:?string
     * }
     */
    public static function state(): array
    {
        $defaults = [
            'mode' => self::ONLINE,
            'last_pull_at' => null,
            'last_push_at' => null,
            'local_ready' => false,
            'sync_busy' => null,
        ];

        $path = self::path();
        if (!File::exists($path)) {
            return $defaults;
        }

        try {
            $raw = (string) File::get($path);
            if (str_starts_with($raw, "\xEF\xBB\xBF")) {
                $raw = substr($raw, 3);
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }

            $mode = strtolower(trim((string) ($decoded['mode'] ?? self::ONLINE)));
            if (!in_array($mode, [self::ONLINE, self::OFFLINE], true)) {
                $mode = self::ONLINE;
            }

            return [
                'mode' => $mode,
                'last_pull_at' => self::nullableString($decoded['last_pull_at'] ?? null),
                'last_push_at' => self::nullableString($decoded['last_push_at'] ?? null),
                'local_ready' => (bool) ($decoded['local_ready'] ?? false),
                'sync_busy' => self::nullableString($decoded['sync_busy'] ?? null),
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    public static function mode(): string
    {
        return self::state()['mode'];
    }

    public static function isOffline(): bool
    {
        return self::mode() === self::OFFLINE;
    }

    public static function isOnline(): bool
    {
        return self::mode() === self::ONLINE;
    }

    public static function isLocalReady(): bool
    {
        return (bool) self::state()['local_ready'];
    }

    /**
     * True when the exception looks like internet / remote MySQL is down
     * (not a normal SQL validation error).
     */
    public static function isConnectivityFailure(\Throwable $e): bool
    {
        $haystack = strtolower($e->getMessage() . ' ' . ($e->getPrevious()?->getMessage() ?? ''));
        $needles = [
            'connection refused',
            'connection timed out',
            'timed out',
            'sqlstate[hy000] [2002]',
            'sqlstate[hy000] [2006]',
            'sqlstate[hy000] [2013]',
            'mysql server has gone away',
            'lost connection',
            'no connection could be made',
            'getaddrinfo failed',
            'name or service not known',
            'temporary failure in name resolution',
            'network is unreachable',
            'could not find driver',
            'server has gone away',
            'unable to connect',
            'failed to connect',
        ];

        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return $e instanceof \PDOException
            && in_array((string) $e->getCode(), ['2002', '2006', '2013', 'HY000'], true);
    }

    /**
     * Switch to Offline using the local Pull copy.
     * Returns true when local MySQL answers; false when no usable offline DB.
     */
    public static function tryGoOffline(): bool
    {
        try {
            self::applyLocalConnections();
            \Illuminate\Support\Facades\DB::connection('system')->select('SELECT 1 AS ok');
            self::setMode(self::OFFLINE);
            if (!self::isLocalReady()) {
                self::markLocalReady();
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Local offline DB exists and looks usable (users table present).
     */
    public static function localCopyUsable(): bool
    {
        if (self::isLocalReady()) {
            try {
                self::applyLocalConnections();
                \Illuminate\Support\Facades\DB::connection('system')->select('SELECT 1 AS ok');

                return true;
            } catch (\Throwable $e) {
                // Fall through to direct PDO probe.
            }
        }

        try {
            $local = self::localCredentials();
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $local['host'],
                $local['port'],
                $local['database']
            );
            $pdo = new \PDO($dsn, $local['username'], $local['password'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 2,
            ]);
            $hasUsers = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = " . $pdo->quote($local['database']) . "
                   AND table_name = 'users'"
            )->fetchColumn();

            return $hasUsers > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function syncBusy(): ?string
    {
        return self::state()['sync_busy'];
    }

    public static function setMode(string $mode): void
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, [self::ONLINE, self::OFFLINE], true)) {
            throw new \InvalidArgumentException('Mode must be online or offline.');
        }

        $state = self::state();
        $state['mode'] = $mode;
        self::write($state);
    }

    public static function markLocalReady(?string $pulledAt = null): void
    {
        $state = self::state();
        $state['local_ready'] = true;
        $state['last_pull_at'] = $pulledAt ?: now()->toDateTimeString();
        self::write($state);
    }

    public static function markPushed(?string $pushedAt = null): void
    {
        $state = self::state();
        $state['last_push_at'] = $pushedAt ?: now()->toDateTimeString();
        self::write($state);
    }

    public static function setSyncBusy(?string $operation): void
    {
        $state = self::state();
        $state['sync_busy'] = $operation !== null && $operation !== '' ? $operation : null;
        self::write($state);
    }

    /**
     * Local / offline MySQL credentials from env.
     *
     * @return array{host:string,port:string,database:string,username:string,password:string}
     */
    public static function localCredentials(): array
    {
        return [
            'host' => trim((string) env('LOCAL_DB_HOST', '127.0.0.1')) ?: '127.0.0.1',
            'port' => trim((string) env('LOCAL_DB_PORT', '3306')) ?: '3306',
            'database' => trim((string) env('LOCAL_DB_DATABASE', 'posmaster_local')) ?: 'posmaster_local',
            'username' => trim((string) env('LOCAL_DB_USERNAME', 'root')) ?: 'root',
            'password' => (string) env('LOCAL_DB_PASSWORD', ''),
        ];
    }

    /**
     * True when LOCAL_DB still looks like unused XAMPP defaults (will fail on Hostinger).
     */
    public static function localLooksLikeXamppDefaults(): bool
    {
        $local = self::localCredentials();

        return strcasecmp($local['username'], 'root') === 0
            && $local['password'] === ''
            && in_array(strtolower($local['database']), ['posmaster_local', 'pos_php', ''], true);
    }

    /**
     * Online / Hostinger credentials from env (immutable catalog source).
     *
     * @return array{host:string,port:string,database:string,username:string,password:string}
     */
    public static function onlineCredentials(): array
    {
        return [
            'host' => trim((string) env('DB_HOST', '127.0.0.1')) ?: '127.0.0.1',
            'port' => trim((string) env('DB_PORT', '3306')) ?: '3306',
            'database' => trim((string) env('DB_DATABASE', '')) ?: '',
            'username' => trim((string) env('DB_USERNAME', '')) ?: '',
            'password' => (string) env('DB_PASSWORD', ''),
        ];
    }

    /**
     * Point system + mysql connections at local credentials.
     */
    public static function applyLocalConnections(): void
    {
        $local = self::localCredentials();
        foreach (['system', 'mysql', 'local'] as $name) {
            config([
                "database.connections.{$name}.host" => $local['host'],
                "database.connections.{$name}.port" => $local['port'],
                "database.connections.{$name}.database" => $local['database'],
                "database.connections.{$name}.username" => $local['username'],
                "database.connections.{$name}.password" => $local['password'],
                "database.connections.{$name}.options" => [
                    \PDO::ATTR_TIMEOUT => 3,
                ],
            ]);
        }

        config(['database.default' => 'mysql']);

        try {
            \Illuminate\Support\Facades\DB::purge('system');
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::purge('local');
        } catch (\Throwable $e) {
            // Connections may not be established yet.
        }
    }

    /**
     * Restore system + mysql to online env credentials (before ActiveDatabase profile apply).
     */
    public static function applyOnlineBaseConnections(): void
    {
        $online = self::onlineCredentials();
        foreach (['system', 'mysql'] as $name) {
            config([
                "database.connections.{$name}.host" => $online['host'],
                "database.connections.{$name}.port" => $online['port'],
                "database.connections.{$name}.database" => $online['database'],
                "database.connections.{$name}.username" => $online['username'],
                "database.connections.{$name}.password" => $online['password'],
            ]);
        }

        $local = self::localCredentials();
        config([
            'database.connections.local.host' => $local['host'],
            'database.connections.local.port' => $local['port'],
            'database.connections.local.database' => $local['database'],
            'database.connections.local.username' => $local['username'],
            'database.connections.local.password' => $local['password'],
        ]);

        config(['database.default' => 'mysql']);

        try {
            \Illuminate\Support\Facades\DB::purge('system');
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::purge('local');
        } catch (\Throwable $e) {
        }
    }

    public static function summary(): array
    {
        $state = self::state();
        $creds = $state['mode'] === self::OFFLINE
            ? self::localCredentials()
            : self::onlineCredentials();

        return [
            'mode' => $state['mode'],
            'local_ready' => $state['local_ready'],
            'last_pull_at' => $state['last_pull_at'],
            'last_push_at' => $state['last_push_at'],
            'sync_busy' => $state['sync_busy'],
            'host' => $creds['host'],
            'database' => $creds['database'],
            'port' => $creds['port'],
        ];
    }

    private static function path(): string
    {
        return storage_path(self::STORAGE_RELATIVE);
    }

    /**
     * @param  array{
     *   mode:string,
     *   last_pull_at:?string,
     *   last_push_at:?string,
     *   local_ready:bool,
     *   sync_busy:?string
     * }  $state
     */
    private static function write(array $state): void
    {
        $path = self::path();
        $dir = dirname($path);
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        File::put($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
