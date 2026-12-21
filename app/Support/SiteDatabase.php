<?php

namespace App\Support;

class SiteDatabase
{
    public static function baseDomain(): string
    {
        return strtolower(trim((string) config('new_setup.base_domain', 'coditium.com'))) ?: 'coditium.com';
    }

    public static function accountPrefix(): string
    {
        $configured = trim((string) config('new_setup.hostinger.username', ''));
        if ($configured !== '') {
            return $configured;
        }

        $user = trim((string) (ConnectionMode::onlineCredentials()['username'] ?? ''));
        if (preg_match('/^(u\d+)_/i', $user, $m)) {
            return $m[1];
        }

        $db = trim((string) (ConnectionMode::onlineCredentials()['database'] ?? ''));
        if (preg_match('/^(u\d+)_/i', $db, $m)) {
            return $m[1];
        }

        return 'u627902364';
    }

    public static function currentHost(): string
    {
        try {
            $host = strtolower(trim((string) request()->getHost()));
            if ($host !== '') {
                return $host;
            }
        } catch (\Throwable $e) {
        }

        $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);

        return strtolower(trim((string) $appHost));
    }

    public static function subdomainFromHost(?string $host = null): ?string
    {
        $host = strtolower(trim((string) ($host ?? self::currentHost())));
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return null;
        }

        $base = self::baseDomain();
        $suffix = '.' . $base;
        if (!str_ends_with($host, $suffix)) {
            return null;
        }

        $sub = substr($host, 0, -strlen($suffix));
        if ($sub === '' || str_contains($sub, '.') || $sub === 'www') {
            return null;
        }

        return self::slug($sub);
    }

    public static function slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '', $value) ?? '';

        return $value;
    }

    public static function siteKeyFromDatabase(?string $database): ?string
    {
        $database = strtolower(trim((string) $database));
        if ($database === '') {
            return null;
        }

        $database = preg_replace('/^u\d+_/', '', $database) ?? $database;
        $database = preg_replace('/^pos_/', '', $database) ?? $database;
        $key = self::slug($database);

        return $key !== '' ? $key : null;
    }

    /**
     * Site key this request must stay bound to.
     * Live subdomain wins; local PC falls back to the .env database name.
     */
    public static function currentSiteKey(): ?string
    {
        $fromHost = self::subdomainFromHost();
        if ($fromHost) {
            return $fromHost;
        }

        return self::siteKeyFromDatabase(ConnectionMode::onlineCredentials()['database'] ?? '');
    }

    public static function expectedDatabase(?string $siteKey = null): ?string
    {
        $siteKey = self::slug((string) ($siteKey ?? self::currentSiteKey() ?? ''));
        if ($siteKey === '') {
            return null;
        }

        return self::accountPrefix() . '_' . $siteKey;
    }

    public static function databaseMatchesSite(?string $database, ?string $siteKey = null): bool
    {
        $siteKey = self::slug((string) ($siteKey ?? self::currentSiteKey() ?? ''));
        $dbKey = self::siteKeyFromDatabase($database);
        if ($siteKey === '' || $dbKey === null) {
            return false;
        }

        return $dbKey === $siteKey;
    }

    public static function allowsDatabase(?string $database): bool
    {
        $siteKey = self::currentSiteKey();
        if ($siteKey === null || $siteKey === '') {
            return true;
        }

        return self::databaseMatchesSite($database, $siteKey);
    }

    /**
     * @return array{
     *   host:string,
     *   site_key:?string,
     *   expected_database:?string,
     *   env_database:string,
     *   runtime_database:string,
     *   profile_database:?string,
     *   matched:bool,
     *   live_subdomain:bool
     * }
     */
    public static function bindingSummary(?string $profileDatabase = null): array
    {
        $host = self::currentHost();
        $siteKey = self::currentSiteKey();
        $expected = self::expectedDatabase($siteKey);
        $envDb = (string) (ConnectionMode::onlineCredentials()['database'] ?? '');
        $runtimeDb = (string) config('database.connections.mysql.database', $envDb);
        $profileDatabase = $profileDatabase !== null ? trim($profileDatabase) : null;

        $matched = $siteKey !== null
            && self::databaseMatchesSite($envDb, $siteKey)
            && ($profileDatabase === null || $profileDatabase === '' || self::databaseMatchesSite($profileDatabase, $siteKey));

        return [
            'host' => $host,
            'site_key' => $siteKey,
            'expected_database' => $expected,
            'env_database' => $envDb,
            'runtime_database' => $runtimeDb,
            'profile_database' => $profileDatabase,
            'matched' => $matched,
            'live_subdomain' => self::subdomainFromHost($host) !== null,
        ];
    }
}
