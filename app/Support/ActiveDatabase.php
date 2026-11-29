<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ActiveDatabase
{
    public const SYSTEM_CONNECTION = 'system';
    public const APP_CONNECTION = 'mysql';

    /**
     * Apply the active configuration profile's DB credentials to the default
     * mysql connection used by all Eloquent/DB/report queries.
     *
     * Profile metadata is always read from the immutable "system" connection
     * (env/.env credentials), so switching tenants cannot break config lookup.
     */
    public static function applyFromActiveProfile(): bool
    {
        $profile = self::activeProfileConnection();
        if ($profile === null) {
            return false;
        }

        return self::apply($profile);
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

        config([
            'database.connections.' . self::APP_CONNECTION . '.host' => $targetHost,
            'database.connections.' . self::APP_CONNECTION . '.port' => $targetPort,
            'database.connections.' . self::APP_CONNECTION . '.database' => $targetDatabase,
            'database.connections.' . self::APP_CONNECTION . '.username' => $targetUsername,
            'database.connections.' . self::APP_CONNECTION . '.password' => $targetPassword,
            'database.default' => self::APP_CONNECTION,
        ]);

        DB::purge(self::APP_CONNECTION);
        DB::reconnect(self::APP_CONNECTION);

        return true;
    }

    /**
     * @return array{db_host:?string,db_port:?string,db_database:?string,db_username:?string,db_password:?string}|null
     */
    public static function activeProfileConnection(): ?array
    {
        try {
            if (!self::systemConnectionReady()) {
                return null;
            }

            $row = DB::connection(self::SYSTEM_CONNECTION)
                ->table('configuration_profiles')
                ->where('is_active', true)
                ->orderBy('uid')
                ->first([
                    'db_host',
                    'db_port',
                    'db_database',
                    'db_username',
                    'db_password',
                ]);

            if (!$row) {
                return null;
            }

            return [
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

    public static function runtimeSummary(): array
    {
        $conn = config('database.connections.' . self::APP_CONNECTION, []);

        return [
            'host' => (string) Arr::get($conn, 'host', ''),
            'port' => (string) Arr::get($conn, 'port', ''),
            'database' => (string) Arr::get($conn, 'database', ''),
            'username' => (string) Arr::get($conn, 'username', ''),
        ];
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
