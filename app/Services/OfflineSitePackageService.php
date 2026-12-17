<?php

namespace App\Services;

use App\Support\ConnectionMode;
use App\Support\SystemSettings;
use RuntimeException;
use ZipArchive;

class OfflineSitePackageService
{
    /**
     * Build a small zip that binds the generic Offline installer to THIS online site.
     *
     * @return array{path:string,filename:string,site_key:string}
     */
    public function buildDownloadableZip(): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to download the offline site package.');
        }

        $site = $this->sitePayload();
        $siteKey = $site['site_key'];
        $tmpDir = storage_path('app/tmp');
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
            throw new RuntimeException('Could not create temp folder for offline package.');
        }

        $zipPath = $tmpDir . DIRECTORY_SEPARATOR . $siteKey . '-offline-site-' . date('YmdHis') . '.zip';
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create offline site zip.');
        }

        $zip->addFromString('site.json', json_encode($site, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('.env.offline', $this->buildEnvOfflineFile($site));
        $zip->addFromString('README-THIS-SITE.txt', $this->buildReadme($site));
        $zip->addFromString('COPY-INTO-OFFLINE-SETUP.txt', $this->buildCopyInstructions($site));
        $zip->close();

        return [
            'path' => $zipPath,
            'filename' => $siteKey . '-offline-site.zip',
            'site_key' => $siteKey,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function sitePayload(): array
    {
        $online = ConnectionMode::onlineCredentials();
        $appUrl = rtrim((string) config('app.url', ''), '/');
        $host = parse_url($appUrl, PHP_URL_HOST) ?: '';
        $siteKey = $this->siteKeyFromHost($host, (string) ($online['database'] ?? 'site'));

        // From a local PC, 127.0.0.1 is the server itself — use public Hostinger MySQL host.
        $dbHost = (string) ($online['host'] ?? '127.0.0.1');
        if (in_array(strtolower($dbHost), ['127.0.0.1', 'localhost', '::1'], true)) {
            $public = trim((string) env('NEW_SETUP_HOSTINGER_DB_HOST', env('DB_HOST_PUBLIC', 'srv547.hstgr.io')));
            if ($public !== '') {
                $dbHost = $public;
            }
        }

        $localDb = 'pos_' . preg_replace('/[^a-z0-9_]/', '', strtolower($siteKey));
        if ($localDb === 'pos_' || strlen($localDb) < 5) {
            $localDb = 'posmaster_local';
        }

        return [
            'site_key' => $siteKey,
            'site_name' => SystemSettings::topNavbarTitle() ?: $siteKey,
            'online_url' => $appUrl !== '' ? $appUrl : ('https://' . $host),
            'db_host' => $dbHost,
            'db_port' => (string) ($online['port'] ?? '3306'),
            'db_database' => (string) ($online['database'] ?? ''),
            'db_username' => (string) ($online['username'] ?? ''),
            'db_password' => (string) ($online['password'] ?? ''),
            'app_key' => (string) config('app.key', ''),
            'local_db_database' => $localDb,
            'created_at' => now()->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string,mixed>  $site
     */
    private function buildEnvOfflineFile(array $site): string
    {
        $lines = [
            '# Generated for offline install of: ' . ($site['site_key'] ?? 'site'),
            '# Online site: ' . ($site['online_url'] ?? ''),
            'APP_NAME="' . $this->envEscape((string) ($site['site_name'] ?? 'POS')) . '"',
            'APP_ENV=local',
            'APP_KEY=' . (string) ($site['app_key'] ?? ''),
            'APP_DEBUG=true',
            'APP_URL=http://127.0.0.1:8000',
            '',
            'DB_CONNECTION=mysql',
            'DB_HOST=' . $this->envEscape((string) ($site['db_host'] ?? '')),
            'DB_PORT=' . $this->envEscape((string) ($site['db_port'] ?? '3306')),
            'DB_DATABASE=' . $this->envEscape((string) ($site['db_database'] ?? '')),
            'DB_USERNAME=' . $this->envEscape((string) ($site['db_username'] ?? '')),
            'DB_PASSWORD=' . $this->envQuote((string) ($site['db_password'] ?? '')),
            '',
            'LOCAL_DB_HOST=127.0.0.1',
            'LOCAL_DB_PORT=3306',
            'LOCAL_DB_DATABASE=' . $this->envEscape((string) ($site['local_db_database'] ?? 'posmaster_local')),
            'LOCAL_DB_USERNAME=root',
            'LOCAL_DB_PASSWORD=',
            '',
            'CACHE_DRIVER=file',
            'SESSION_DRIVER=file',
            'QUEUE_CONNECTION=sync',
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param  array<string,mixed>  $site
     */
    private function buildReadme(array $site): string
    {
        $key = (string) ($site['site_key'] ?? 'site');
        $url = (string) ($site['online_url'] ?? '');
        $localDb = (string) ($site['local_db_database'] ?? 'posmaster_local');

        return <<<TXT
Offline site package for: {$key}
Online URL: {$url}

This zip binds the Offline installer to THIS shop only
(same online database as {$url}).

Steps on the client PC (XAMPP required):
1. Unzip POSMaster-Offline-Setup.zip (the full app package).
2. Unzip THIS file too.
3. Copy site.json and .env.offline into the POSMaster-Offline-Setup folder
   (same folder as Install-Offline.bat).
4. Run Install-Offline.bat
5. It installs to: %USERPROFILE%\\POSMaster-Offline-{$key}
6. Run Start-Offline.bat
7. Connection-Mode -> Pull from Online
8. Go Offline to work without internet

Local offline MySQL database name: {$localDb}
TXT;
    }

    /**
     * @param  array<string,mixed>  $site
     */
    private function buildCopyInstructions(array $site): string
    {
        $key = (string) ($site['site_key'] ?? 'site');

        return "Copy site.json and .env.offline into your POSMaster-Offline-Setup folder, then run Install-Offline.bat.\nSite key: {$key}\n";
    }

    private function siteKeyFromHost(string $host, string $fallbackDb): string
    {
        $host = strtolower(trim($host));
        if ($host !== '') {
            $first = explode('.', $host)[0] ?? '';
            $first = preg_replace('/[^a-z0-9]+/', '', $first) ?? '';
            if ($first !== '' && $first !== 'www') {
                return $first;
            }
        }

        $db = strtolower($fallbackDb);
        $db = preg_replace('/^u\d+_/', '', $db) ?? $db;
        $db = preg_replace('/[^a-z0-9]+/', '', $db) ?? 'site';

        return $db !== '' ? $db : 'site';
    }

    private function envEscape(string $value): string
    {
        if ($value === '' || !preg_match('/[\s#"\']/', $value)) {
            return $value;
        }

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private function envQuote(string $value): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }
}
