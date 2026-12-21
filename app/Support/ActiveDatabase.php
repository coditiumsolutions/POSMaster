<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ActiveDatabase
{
    public const SYSTEM_CONNECTION = 'system';
    public const APP_CONNECTION = 'mysql';

    private const PROFILE_CACHE_SECONDS = 120;

    /** @var array{uid:?int,profile_name:?string,db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null */
    private static ?array $currentProfile = null;

    private static bool $appliedThisRequest = false;

    /**
     * Apply the active configuration profile's DB credentials to the default
     * mysql connection used by all Eloquent/DB/report queries.
     *
     * Profile metadata is always read from the immutable "system" connection
     * (env/.env credentials), so switching tenants cannot break config lookup.
     * When ConnectionMode is offline, profile switching is skipped (local DB wins).
     */
    public static function applyFromActiveProfile(): bool
    {
        if (ConnectionMode::isOffline()) {
            ConnectionMode::applyLocalConnections();

            return true;
        }

        return self::applyFromProjectName(null);
    }

    /**
     * Apply a configuration profile by project/profile name.
     * Blank or unknown names fall back to the default active profile.
     */
    public static function applyFromProjectName(?string $projectName): bool
    {
        if (ConnectionMode::isOffline()) {
            ConnectionMode::applyLocalConnections();

            return true;
        }

        $projectName = trim((string) $projectName);
        $cacheKey = 'pos.active_db_profile.' . md5(mb_strtolower($projectName !== '' ? $projectName : '__default__'));

        $named = null;
        if ($projectName !== '') {
            $named = self::profileConnectionByName($projectName);
        }

        $fallback = self::activeProfileConnection();
        $profile = $named ?? $fallback;

        // Live shop sites stay on the database that matches the subdomain
        // (posmaster.coditium.com → u627902364_posmaster, chicken.coditium.com → u627902364_chicken).
        if ($profile !== null && !SiteDatabase::allowsDatabase($profile['db_database'] ?? null)) {
            $profile = null;
        }
        if ($profile === null && $fallback !== null && SiteDatabase::allowsDatabase($fallback['db_database'] ?? null)) {
            $profile = $fallback;
        }

        if ($profile === null) {
            return false;
        }

        // Prefer a cached resolved profile for this request/process burst.
        try {
            Cache::put($cacheKey, $profile, self::PROFILE_CACHE_SECONDS);
        } catch (\Throwable $e) {
            // Cache optional.
        }

        self::rememberCurrentProfile($profile);

        if (self::apply($profile)) {
            self::$appliedThisRequest = true;

            return true;
        }

        // Named project DB failed — keep profile metadata for settings, restore default DB.
        if ($named !== null && $fallback !== null && ($fallback['uid'] ?? null) !== ($named['uid'] ?? null)
            && SiteDatabase::allowsDatabase($fallback['db_database'] ?? null)
        ) {
            self::rememberCurrentProfile($fallback);
            $ok = self::apply($fallback);
            self::$appliedThisRequest = $ok;

            return $ok;
        }

        return false;
    }

    public static function clearProfileCache(): void
    {
        try {
            Cache::forget('pos.active_db_profile.' . md5('__default__'));

            if (self::systemConnectionReady()) {
                $names = DB::connection(self::SYSTEM_CONNECTION)
                    ->table('configuration_profiles')
                    ->pluck('profile_name');
                foreach ($names as $name) {
                    $name = trim((string) $name);
                    if ($name === '') {
                        continue;
                    }
                    Cache::forget('pos.active_db_profile.' . md5(mb_strtolower($name)));
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * @return array{uid:?int,profile_name:?string,db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null
     */
    public static function resolveProfile(?string $projectName): ?array
    {
        $projectName = trim((string) $projectName);
        if ($projectName !== '') {
            $named = self::profileConnectionByName($projectName);
            if ($named !== null) {
                return $named;
            }
        }

        return self::activeProfileConnection();
    }

    /**
     * @param  array{db_host?:mixed,db_port?:mixed,db_database?:mixed,db_username?:mixed,db_password?:mixed}  $profile
     */
    public static function apply(array $profile): bool
    {
        $targetHost = trim((string) ($profile['db_host'] ?? ''));
        $targetPort = trim((string) ($profile['db_port'] ?? '3306')) ?: '3306';
        $targetDatabase = trim((string) ($profile['db_database'] ?? ''));
        $targetUsername = trim((string) ($profile['db_username'] ?? ''));
        $targetPassword = (string) ($profile['db_password'] ?? '');

        if ($targetHost === '' || $targetDatabase === '' || $targetUsername === '') {
            return false;
        }

        $current = config('database.connections.' . self::APP_CONNECTION, []);
        $currentHost = trim((string) Arr::get($current, 'host', ''));
        $currentPort = (string) Arr::get($current, 'port', '3306');
        $currentDatabase = trim((string) Arr::get($current, 'database', ''));
        $currentUsername = trim((string) Arr::get($current, 'username', ''));
        $currentPassword = (string) Arr::get($current, 'password', '');

        if (
            $targetHost === $currentHost
            && $targetPort === $currentPort
            && $targetDatabase === $currentDatabase
            && $targetUsername === $currentUsername
            && $targetPassword === $currentPassword
        ) {
            return true;
        }

        // Fail fast on dead hosts — PDO connect can hang for ~60s on Windows otherwise.
        if (!self::hostReachable($targetHost, (int) $targetPort, 2.0)) {
            return false;
        }

        $previous = [
            'host' => $currentHost,
            'port' => $currentPort,
            'database' => $currentDatabase,
            'username' => $currentUsername,
            'password' => $currentPassword,
        ];

        config([
            'database.connections.' . self::APP_CONNECTION . '.host' => $targetHost,
            'database.connections.' . self::APP_CONNECTION . '.port' => $targetPort,
            'database.connections.' . self::APP_CONNECTION . '.database' => $targetDatabase,
            'database.connections.' . self::APP_CONNECTION . '.username' => $targetUsername,
            'database.connections.' . self::APP_CONNECTION . '.password' => $targetPassword,
            'database.connections.' . self::APP_CONNECTION . '.options' => [
                \PDO::ATTR_TIMEOUT => 3,
            ],
            'database.default' => self::APP_CONNECTION,
        ]);

        $previousSocketTimeout = ini_get('default_socket_timeout');
        @ini_set('default_socket_timeout', '3');

        try {
            DB::purge(self::APP_CONNECTION);
            DB::reconnect(self::APP_CONNECTION);
            DB::connection(self::APP_CONNECTION)->getPdo();
        } catch (\Throwable $e) {
            // Roll back to the previous connection if the project DB is unreachable.
            config([
                'database.connections.' . self::APP_CONNECTION . '.host' => $previous['host'],
                'database.connections.' . self::APP_CONNECTION . '.port' => $previous['port'],
                'database.connections.' . self::APP_CONNECTION . '.database' => $previous['database'],
                'database.connections.' . self::APP_CONNECTION . '.username' => $previous['username'],
                'database.connections.' . self::APP_CONNECTION . '.password' => $previous['password'],
            ]);
            DB::purge(self::APP_CONNECTION);

            return false;
        } finally {
            if ($previousSocketTimeout !== false && $previousSocketTimeout !== null) {
                @ini_set('default_socket_timeout', (string) $previousSocketTimeout);
            }
        }

        return true;
    }

    /**
     * @return array{uid:?int,profile_name:?string,db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null
     */
    public static function activeProfileConnection(): ?array
    {
        $cacheKey = 'pos.active_db_profile.' . md5('__default__');

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && !empty($cached['db_database'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
        }

        $profile = self::profileConnectionQuery(fn ($query) => $query->where('is_active', true)->orderBy('uid'));
        if ($profile !== null) {
            try {
                Cache::put($cacheKey, $profile, self::PROFILE_CACHE_SECONDS);
            } catch (\Throwable $e) {
            }
        }

        return $profile;
    }

    /**
     * @return array{uid:?int,profile_name:?string,db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null
     */
    public static function profileConnectionByName(string $projectName): ?array
    {
        $projectName = trim($projectName);
        if ($projectName === '') {
            return null;
        }

        $cacheKey = 'pos.active_db_profile.' . md5(mb_strtolower($projectName));
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && !empty($cached['db_database'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
        }

        $profile = self::profileConnectionQuery(function ($query) use ($projectName) {
            $query->whereRaw('LOWER(profile_name) = ?', [mb_strtolower($projectName)])
                ->orderByDesc('is_active')
                ->orderBy('uid');
        });

        if ($profile !== null) {
            try {
                Cache::put($cacheKey, $profile, self::PROFILE_CACHE_SECONDS);
            } catch (\Throwable $e) {
            }
        }

        return $profile;
    }

    public static function currentProfileUid(): ?int
    {
        $uid = self::$currentProfile['uid'] ?? config('pos.current_profile_uid');

        return $uid !== null && $uid !== '' ? (int) $uid : null;
    }

    public static function currentProfileName(): ?string
    {
        $name = self::$currentProfile['profile_name'] ?? config('pos.current_profile_name');
        $name = is_string($name) ? trim($name) : '';

        return $name !== '' ? $name : null;
    }

    public static function runtimeSummary(): array
    {
        $conn = config('database.connections.' . self::APP_CONNECTION, []);

        return [
            'host' => (string) Arr::get($conn, 'host', ''),
            'port' => (string) Arr::get($conn, 'port', ''),
            'database' => (string) Arr::get($conn, 'database', ''),
            'username' => (string) Arr::get($conn, 'username', ''),
            'profile_name' => self::currentProfileName(),
            'profile_uid' => self::currentProfileUid(),
        ];
    }

    /**
     * @param  callable(\Illuminate\Database\Query\Builder):void  $configure
     * @return array{uid:?int,profile_name:?string,db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null
     */
    private static function profileConnectionQuery(callable $configure): ?array
    {
        try {
            if (!self::systemConnectionReady()) {
                return null;
            }

            // Avoid hanging the whole app when Hostinger MySQL is slow/unreachable.
            $previousSocketTimeout = ini_get('default_socket_timeout');
            @ini_set('default_socket_timeout', '5');

            try {
                $query = DB::connection(self::SYSTEM_CONNECTION)
                    ->table('configuration_profiles');

                $configure($query);

                $row = $query->first([
                    'uid',
                    'profile_name',
                    'db_host',
                    'db_port',
                    'db_database',
                    'db_username',
                    'db_password',
                ]);
            } finally {
                if ($previousSocketTimeout !== false && $previousSocketTimeout !== null) {
                    @ini_set('default_socket_timeout', (string) $previousSocketTimeout);
                }
            }

            if (!$row) {
                return null;
            }

            return [
                'uid' => isset($row->uid) ? (int) $row->uid : null,
                'profile_name' => $row->profile_name ?? null,
                'db_host' => $row->db_host ?? null,
                'db_port' => $row->db_port ?? null,
                'db_database' => $row->db_database ?? null,
                'db_username' => $row->db_username ?? null,
                'db_password' => $row->db_password ?? null,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param  array{uid?:?int,profile_name?:?string,db_host?:?string,db_port?:?string,db_database?:?string,db_username?:?string,db_password?:?string}  $profile
     */
    private static function rememberCurrentProfile(array $profile): void
    {
        self::$currentProfile = [
            'uid' => isset($profile['uid']) ? (int) $profile['uid'] : null,
            'profile_name' => isset($profile['profile_name']) ? (string) $profile['profile_name'] : null,
            'db_host' => $profile['db_host'] ?? null,
            'db_port' => $profile['db_port'] ?? null,
            'db_database' => $profile['db_database'] ?? null,
            'db_username' => $profile['db_username'] ?? null,
            'db_password' => $profile['db_password'] ?? null,
        ];

        config([
            'pos.current_profile_uid' => self::$currentProfile['uid'],
            'pos.current_profile_name' => self::$currentProfile['profile_name'],
        ]);
    }

    private static function hostReachable(string $host, int $port, float $timeoutSeconds = 2.0): bool
    {
        if ($host === '' || $port <= 0) {
            return false;
        }

        // Local sockets / known-good localhost
        if (in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true)) {
            return true;
        }

        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($host, $port, $errno, $errstr, $timeoutSeconds);
        if (is_resource($fp)) {
            fclose($fp);

            return true;
        }

        return false;
    }

    private static function systemConnectionReady(): bool
    {
        $connection = config('database.connections.' . self::SYSTEM_CONNECTION);
        if (!is_array($connection) || (($connection['driver'] ?? null) !== 'mysql')) {
            return false;
        }

        $host = trim((string) Arr::get($connection, 'host', ''));
        $database = trim((string) Arr::get($connection, 'database', ''));
        $username = trim((string) Arr::get($connection, 'username', ''));

        return $host !== '' && $database !== '' && $username !== '';
    }
}
