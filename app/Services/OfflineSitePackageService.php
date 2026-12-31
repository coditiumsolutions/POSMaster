<?php

namespace App\Services;

use App\Support\ConnectionMode;
use App\Support\SystemSettings;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use FilesystemIterator;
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
     * Small helper zip: reliable extractor for the large offline installer.
     *
     * @return array{path:string,filename:string}
     */
    public function buildExtractHelperZip(): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to download the extract helper.');
        }

        $tmpDir = storage_path('app/tmp');
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
            throw new RuntimeException('Could not create temp folder for extract helper.');
        }

        $zipPath = $tmpDir . DIRECTORY_SEPARATOR . 'posmaster-offline-extract-' . date('YmdHis') . '.zip';
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create extract helper zip.');
        }

        $bat = base_path('Extract-Offline.bat');
        $ps1 = base_path('scripts/extract-offline.ps1');
        if (!is_file($bat) || !is_file($ps1)) {
            $zip->close();
            @unlink($zipPath);
            throw new RuntimeException('Extract helper files are missing from the project.');
        }

        $zip->addFile($bat, 'Extract-Offline/Extract-Offline.bat');
        $zip->addFile($ps1, 'Extract-Offline/scripts/extract-offline.ps1');
        $zip->addFromString('Extract-Offline/README.txt', "1. Copy the offline installer zip to this PC.\n2. Double-click Extract-Offline.bat\n3. Open the extracted folder and run Install-Offline.bat\nDo not use Windows Extract All for the large installer zip.\n");
        $zip->close();

        return [
            'path' => $zipPath,
            'filename' => 'posmaster-offline-extract.zip',
        ];
    }

    /**
     * Full installer zip: app files + this shop dump + site binding.
     * After unzip, Install-Offline.bat can run with no internet.
     *
     * @return array{path:string,filename:string,site_key:string,tables:int,rows:int}
     */
    public function buildStandaloneInstallerZip(): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to download the offline installer.');
        }

        @set_time_limit(600);
        @ini_set('memory_limit', '512M');

        $site = $this->sitePayload();
        $siteKey = $site['site_key'];
        $tmpDir = storage_path('app/tmp');
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
            throw new RuntimeException('Could not create temp folder for offline installer.');
        }

        $stamp = date('YmdHis');
        $dumpPath = $tmpDir . DIRECTORY_SEPARATOR . $siteKey . '-offline-data-' . $stamp . '.sql';
        $dump = app(DatabaseSyncService::class)->dumpCurrentDatabaseToFile($dumpPath);

        $zipPath = $tmpDir . DIRECTORY_SEPARATOR . $siteKey . '-offline-installer-' . $stamp . '.zip';
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($dumpPath);
            throw new RuntimeException('Could not create offline installer zip.');
        }

        $root = base_path();
        $prefix = $siteKey . '-Offline-Installer';
        $projectFiles = $this->addProjectToZip($zip, $root, $prefix);

        $zip->addFromString($prefix . '/site.json', json_encode($site, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->addFromString($prefix . '/.env.offline', $this->buildEnvOfflineFile($site));
        $zip->addFile($dumpPath, $prefix . '/offline-data.sql');
        $zip->addFromString($prefix . '/README-OFFLINE.txt', $this->buildStandaloneReadme($site));

        $manifest = [
            'site_key' => $siteKey,
            'created_at' => now()->toDateTimeString(),
            'file_count' => $projectFiles + 5,
            'required' => [
                'artisan',
                'Install-Offline.bat',
                'Extract-Offline.bat',
                'scripts/install-offline.ps1',
                'scripts/extract-offline.ps1',
                'vendor/autoload.php',
                'vendor/symfony/deprecation-contracts/function.php',
                'offline-data.sql',
                'site.json',
                '.env.offline',
            ],
        ];
        $zip->addFromString(
            $prefix . '/package-manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        $zip->close();
        @unlink($dumpPath);

        return [
            'path' => $zipPath,
            'filename' => $siteKey . '-offline-installer.zip',
            'site_key' => $siteKey,
            'tables' => (int) $dump['tables'],
            'rows' => (int) $dump['rows'],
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

This small zip only binds a shop to an existing Offline Setup folder.

Prefer Connection-Mode -> Download Offline Installer.
That zip already includes the app, this shop data, and the installer.

If you only have this small zip:
1. Unzip the full Offline Installer / Setup folder.
2. Copy site.json and .env.offline into that folder
   (same folder as Install-Offline.bat).
3. Run Install-Offline.bat
4. It installs to: %USERPROFILE%\\POSMaster-Offline-{$key}
5. Run Start-Offline.bat and open the URL printed in that window or in LOCAL-URL.txt

XAMPP must already be installed at C:\\xampp.
After install, the PC copy can run without internet.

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

    /**
     * @param  array<string,mixed>  $site
     */
    private function buildStandaloneReadme(array $site): string
    {
        $key = (string) ($site['site_key'] ?? 'site');
        $url = (string) ($site['online_url'] ?? '');
        $localDb = (string) ($site['local_db_database'] ?? 'posmaster_local');

        return <<<TXT
POSMaster Offline Installer for: {$key}
Online URL: {$url}

This zip is complete. After you download it, the PC does not need internet.

XAMPP must already be installed at C:\\xampp (copy it from USB if this PC is offline).

Install:
1. Copy this zip to the local PC (USB is fine).
2. Do not use Windows Extract All. It can skip files in this large package.
3. Double-click Extract-Offline.bat if you already have the helper,
   or unzip with the helper from Connection-Mode.
   If the zip is already extracted, open the folder and continue only
   when Install-Offline.bat, artisan, and vendor are all present.
4. Open the extracted folder: {$key}-Offline-Installer
5. Double-click Install-Offline.bat
6. It installs to: %USERPROFILE%\\POSMaster-Offline-{$key}
7. Double-click Start-Offline.bat in that installed folder
8. Open the address printed by Start-Offline.bat. It is also saved in LOCAL-URL.txt.
   The first free port is used. That is often http://127.0.0.1:8000, or 8001 if 8000 is already running another POS copy.
9. Login with the same username and password as the online site.

The installer restores this shop database into local MySQL:
{$localDb}

You do not need Pull from Online for the first install.
When internet returns, you can Push local sales, then Pull latest data.
TXT;
    }

    private function addProjectToZip(ZipArchive $zip, string $root, string $prefix): int
    {
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $added = 0;
        foreach ($iterator as $file) {
            $full = $file->getPathname();
            $rel = substr($full, strlen($root) + 1);
            $relUnix = str_replace('\\', '/', $rel);
            if ($this->shouldSkipPackagePath($relUnix)) {
                continue;
            }

            $zipPath = $prefix . '/' . $relUnix;
            if ($file->isDir()) {
                $zip->addEmptyDir($zipPath);
                continue;
            }

            if ($file->isFile() && is_readable($full)) {
                if (!$zip->addFile($full, $zipPath)) {
                    throw new RuntimeException('Could not add file to offline installer zip: ' . $relUnix);
                }
                $added++;
            }
        }

        foreach ([
            'storage/app',
            'storage/framework/cache',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ] as $dir) {
            $zip->addEmptyDir($prefix . '/' . $dir);
        }

        return $added;
    }

    private function shouldSkipPackagePath(string $relUnix): bool
    {
        $relUnix = ltrim($relUnix, '/');
        $first = strtolower(explode('/', $relUnix)[0] ?? '');
        if (in_array($first, ['.git', '.cursor', '.idea', '.vscode', 'node_modules', 'test', 'tests', '.secrets'], true)) {
            return true;
        }

        $lower = strtolower($relUnix);
        if ($lower === 'bootstrap/cache' || str_starts_with($lower, 'bootstrap/cache/')) {
            $keep = ['bootstrap/cache/.gitignore', 'bootstrap/cache/packages.php', 'bootstrap/cache/services.php'];
            return !in_array($lower, $keep, true);
        }

        $skipPrefixes = [
            'storage/framework/cache/',
            'storage/framework/sessions/',
            'storage/framework/views/',
            'storage/logs/',
            'storage/app/tmp/',
            'storage/app/project-backups/',
            'storage/app/hostinger_export/',
        ];
        foreach ($skipPrefixes as $prefix) {
            if (str_starts_with($lower, $prefix) || strcasecmp($relUnix, rtrim($prefix, '/')) === 0) {
                if (!str_ends_with($lower, '.gitignore') && !str_ends_with($lower, '.gitkeep')) {
                    return true;
                }
            }
        }

        $base = strtolower(basename($relUnix));
        if (in_array($base, ['.env', '.env.backup', '.env.production', 'site.json', '.env.offline', 'offline-data.sql', 'package-manifest.json'], true)) {
            return true;
        }
        if (str_ends_with($base, '.zip')) {
            return true;
        }

        return false;
    }

    private function siteKeyFromHost(string $host, string $fallbackDb): string
    {
        $host = strtolower(trim($host));
        if ($host !== '' && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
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
