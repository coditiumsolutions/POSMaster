<?php

namespace App\Services;

use App\Support\ConnectionMode;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

class ProjectBackupService
{
    public function defaultDestination(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return 'D:\\Backups';
        }

        return storage_path('app/project-backups');
    }

    public function canWriteToComputerFolder(): bool
    {
        return PHP_OS_FAMILY === 'Windows' && function_exists('proc_open');
    }

    public function hostedPullAvailable(): bool
    {
        if (!$this->canWriteToComputerFolder()) {
            return false;
        }

        try {
            return $this->ssh()->configured() && !$this->ssh()->isLocalMode();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param  list<array{subdomain:string,domain:string,url:string}>  $childProjects
     * @return list<array{key:string,label:string,kind:string}>
     */
    public function sources(array $childProjects): array
    {
        $sources = [[
            'key' => 'local',
            'label' => 'This running project — files on this computer and the database it is connected to',
            'kind' => 'local',
        ]];

        if (!$this->hostedPullAvailable()) {
            return $sources;
        }

        $baseDomain = strtolower((string) config('new_setup.base_domain', 'coditium.com'));
        $master = 'posmaster.' . $baseDomain;
        $sources[] = [
            'key' => 'hosted:' . $master,
            'label' => $master . ' — live hosted files, images, and database',
            'kind' => 'hosted',
        ];

        foreach ($childProjects as $project) {
            $domain = strtolower(trim((string) ($project['domain'] ?? '')));
            if ($domain === '' || $domain === $master) {
                continue;
            }
            $sources[] = [
                'key' => 'hosted:' . $domain,
                'label' => $domain . ' — hosted files, images, and database',
                'kind' => 'hosted',
            ];
        }

        return $sources;
    }

    /**
     * @return array<string, mixed>
     */
    public function backup(string $sourceKey, string $destinationFolder): array
    {
        @set_time_limit(0);

        $destinationFolder = $this->normalizeDestination($destinationFolder);
        $stamp = date('Ymd-His');

        if ($sourceKey === 'local') {
            return $this->backupLocalProject($destinationFolder, $stamp);
        }

        if (str_starts_with($sourceKey, 'hosted:')) {
            $domain = strtolower(substr($sourceKey, 7));
            return $this->backupHostedProject($domain, $destinationFolder, $stamp);
        }

        throw new RuntimeException('Choose a project to back up.');
    }

    public function downloadableBackupPath(string $backupId): string
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $backupId)) {
            throw new RuntimeException('Invalid backup.');
        }

        $zip = storage_path('app/project-backups/' . $backupId . '.zip');
        if (!is_file($zip)) {
            throw new RuntimeException('That backup download is no longer available.');
        }

        return $zip;
    }

    /**
     * @return array<string, mixed>
     */
    private function backupLocalProject(string $destinationFolder, string $stamp): array
    {
        $site = $this->localSiteName();
        $backupDir = $this->makeBackupDirectory($destinationFolder, $site, $stamp);
        $filesDir = $backupDir . DIRECTORY_SEPARATOR . 'files';
        $this->ensureDirectory($filesDir);

        $copied = $this->copyProjectTree(base_path(), $filesDir);
        $this->ensureRuntimeDirectories($filesDir);
        $db = $this->activeDatabaseConfig();
        $sqlPath = $backupDir . DIRECTORY_SEPARATOR . 'database.sql';
        $this->dumpDatabase($db, $sqlPath);

        $images = $this->countImages($filesDir);
        $info = [
            'site' => $site,
            'source' => 'running-project',
            'created' => $stamp,
            'database' => (string) ($db['database'] ?? ''),
            'files_copied' => $copied,
            'image_files' => $images,
            'folder' => $backupDir,
        ];
        $this->writeNotes($backupDir, $info);

        $zipPath = $backupDir . DIRECTORY_SEPARATOR . $site . '-backup.zip';
        $this->zipDirectory($backupDir, $zipPath, [$site . '-backup.zip']);

        return $info + [
            'sql_bytes' => filesize($sqlPath) ?: 0,
            'zip' => $zipPath,
            'download_id' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function backupHostedProject(string $domain, string $destinationFolder, string $stamp): array
    {
        if (!$this->hostedPullAvailable()) {
            throw new RuntimeException(
                'Hosted project backup must be run from the local POSMaster on this computer, where SSH can copy the live files into a local folder.'
            );
        }

        if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain)) {
            throw new RuntimeException('That hosted project name is not valid.');
        }

        $allowed = $this->allowedHostedDomains();
        if (!in_array($domain, $allowed, true)) {
            throw new RuntimeException('That hosted project is not available to back up.');
        }

        $ssh = $this->ssh();
        $username = (string) config('new_setup.hostinger.username', '');
        $domainRoot = '/home/' . $username . '/domains/' . $domain;
        if (!$ssh->directoryExists($domainRoot) || !$ssh->fileExists($domainRoot . '/artisan')) {
            throw new RuntimeException('Hosted project folder was not found: ' . $domain);
        }

        $backupDir = $this->makeBackupDirectory($destinationFolder, $domain, $stamp);
        $remoteTmp = '/tmp/pos-backup-' . preg_replace('/[^a-z0-9]/', '', $domain) . '-' . $stamp;
        $remoteScript = $remoteTmp . '.sh';

        $ssh->uploadString($remoteScript, $this->hostedBackupScript($domainRoot, $remoteTmp));

        try {
            $remoteOut = $ssh->run('bash ' . escapeshellarg($remoteScript), 600);
            $ssh->downloadFile($remoteTmp . '/files.tar.gz', $backupDir . DIRECTORY_SEPARATOR . 'files.tar.gz', 600);
            $ssh->downloadFile($remoteTmp . '/database.sql', $backupDir . DIRECTORY_SEPARATOR . 'database.sql', 300);
        } finally {
            try {
                $ssh->run('rm -rf ' . escapeshellarg($remoteTmp) . ' ' . escapeshellarg($remoteScript), 60);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $sqlPath = $backupDir . DIRECTORY_SEPARATOR . 'database.sql';
        $this->assertSqlDump($sqlPath);

        $filesDir = $backupDir . DIRECTORY_SEPARATOR . 'files';
        $this->ensureDirectory($filesDir);
        $this->extractTarGz($backupDir . DIRECTORY_SEPARATOR . 'files.tar.gz', $filesDir);

        if (!is_file($filesDir . DIRECTORY_SEPARATOR . 'artisan')) {
            throw new RuntimeException('Hosted files were downloaded, but the extracted project is incomplete.');
        }
        $this->ensureRuntimeDirectories($filesDir);

        $database = $this->databaseNameFromEnvFile($filesDir . DIRECTORY_SEPARATOR . '.env')
            ?: $this->databaseNameFromRemoteOutput($remoteOut ?? '');

        $images = $this->countImages($filesDir);
        $info = [
            'site' => $domain,
            'source' => 'hosted-project',
            'created' => $stamp,
            'database' => $database,
            'files_copied' => $this->countFiles($filesDir),
            'image_files' => $images,
            'folder' => $backupDir,
        ];
        $this->writeNotes($backupDir, $info);

        $zipPath = $backupDir . DIRECTORY_SEPARATOR . $domain . '-backup.zip';
        $this->zipDirectory($backupDir, $zipPath, [$domain . '-backup.zip']);

        return $info + [
            'sql_bytes' => filesize($sqlPath) ?: 0,
            'zip' => $zipPath,
            'download_id' => null,
        ];
    }

    /**
     * Fallback used when this page is opened on the hosted server and cannot write to the PC.
     *
     * @return array<string, mixed>
     */
    public function backupForDownload(): array
    {
        @set_time_limit(0);

        $stamp = date('Ymd-His');
        $site = $this->localSiteName();
        $work = storage_path('app/project-backups/' . $site . '-' . $stamp);
        $this->ensureDirectory($work);
        $filesDir = $work . DIRECTORY_SEPARATOR . 'files';
        $this->ensureDirectory($filesDir);

        $copied = $this->copyProjectTree(base_path(), $filesDir);
        $this->ensureRuntimeDirectories($filesDir);
        $db = $this->activeDatabaseConfig();
        $sqlPath = $work . DIRECTORY_SEPARATOR . 'database.sql';
        $this->dumpDatabase($db, $sqlPath);

        $info = [
            'site' => $site,
            'source' => 'hosted-download',
            'created' => $stamp,
            'database' => (string) ($db['database'] ?? ''),
            'files_copied' => $copied,
            'image_files' => $this->countImages($filesDir),
            'folder' => $work,
        ];
        $this->writeNotes($work, $info);

        $backupId = $site . '-' . $stamp;
        $zipPath = storage_path('app/project-backups/' . $backupId . '.zip');
        $this->zipDirectory($work, $zipPath, []);

        return $info + [
            'sql_bytes' => filesize($sqlPath) ?: 0,
            'zip' => $zipPath,
            'download_id' => $backupId,
        ];
    }

    private function normalizeDestination(string $destinationFolder): string
    {
        $destinationFolder = trim($destinationFolder);
        if ($destinationFolder === '') {
            $destinationFolder = $this->defaultDestination();
        }

        if (!$this->canWriteToComputerFolder()) {
            throw new RuntimeException(
                'This hosted page cannot write to a folder on your computer. Open http://127.0.0.1:8000/setup and take the backup from there, or use Prepare download.'
            );
        }

        if (!preg_match('/^[A-Za-z]:[\\\\\\/]/', $destinationFolder) && !str_starts_with($destinationFolder, '\\\\')) {
            throw new RuntimeException('Enter a full local folder path, for example D:\\Backups.');
        }

        $destinationFolder = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $destinationFolder);
        $destinationFolder = rtrim($destinationFolder, DIRECTORY_SEPARATOR);

        $projectRoot = realpath(base_path()) ?: base_path();
        $this->ensureDirectory($destinationFolder);
        $resolved = realpath($destinationFolder);
        if ($resolved === false) {
            throw new RuntimeException('Could not open the backup folder: ' . $destinationFolder);
        }

        $projectPrefix = strtolower(rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
        $resolvedPrefix = strtolower(rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
        if (str_starts_with($resolvedPrefix, $projectPrefix) || strtolower($resolved) === strtolower($projectRoot)) {
            throw new RuntimeException('Choose a folder outside the project, for example D:\\Backups.');
        }

        if (!is_writable($resolved)) {
            throw new RuntimeException('The backup folder is not writable: ' . $resolved);
        }

        return $resolved;
    }

    private function makeBackupDirectory(string $destinationFolder, string $site, string $stamp): string
    {
        $safeSite = preg_replace('/[^A-Za-z0-9._-]+/', '-', $site) ?: 'pos';
        $backupDir = $destinationFolder . DIRECTORY_SEPARATOR . $safeSite . '-' . $stamp;
        if (file_exists($backupDir)) {
            throw new RuntimeException('Backup folder already exists: ' . $backupDir);
        }
        $this->ensureDirectory($backupDir);

        return $backupDir;
    }

    private function copyProjectTree(string $source, string $destination): int
    {
        $source = rtrim($source, DIRECTORY_SEPARATOR);
        $copied = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $full = $item->getPathname();
            $relative = substr($full, strlen($source) + 1);
            if ($relative === false || $this->shouldSkipRelative($relative)) {
                continue;
            }

            $target = $destination . DIRECTORY_SEPARATOR . $relative;
            if ($item->isDir()) {
                $this->ensureDirectory($target);
                continue;
            }
            if (!$item->isFile()) {
                continue;
            }

            $this->ensureDirectory(dirname($target));
            if (!@copy($full, $target)) {
                throw new RuntimeException('Could not copy project file: ' . $relative);
            }
            $copied++;
        }

        return $copied;
    }

    private function shouldSkipRelative(string $relative): bool
    {
        $normalized = str_replace('\\', '/', $relative);
        $skipPrefixes = [
            '.git/',
            'node_modules/',
            'storage/logs/',
            'storage/framework/cache/',
            'storage/framework/sessions/',
            'storage/framework/views/',
            'storage/app/project-backups/',
        ];
        foreach ($skipPrefixes as $prefix) {
            if ($normalized === rtrim($prefix, '/') || str_starts_with($normalized, $prefix)) {
                return true;
            }
        }

        $base = basename($normalized);
        if (in_array($base, ['.git', 'node_modules'], true)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $db
     */
    private function dumpDatabase(array $db, string $sqlPath): void
    {
        if (($db['database'] ?? '') === '' || ($db['username'] ?? '') === '') {
            throw new RuntimeException('Database name or username is missing, so the backup cannot include the database.');
        }

        $dumped = $this->dumpWithMysqldump($db, $sqlPath);
        if (!$dumped) {
            $this->dumpWithPhp($db, $sqlPath);
        }

        $this->assertSqlDump($sqlPath);
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $db
     */
    private function dumpWithMysqldump(array $db, string $sqlPath): bool
    {
        if (!function_exists('proc_open') || !function_exists('exec')) {
            return false;
        }

        $binary = $this->mysqldumpBinary();
        if ($binary === null) {
            return false;
        }

        $cnf = tempnam(sys_get_temp_dir(), 'posbak');
        if ($cnf === false) {
            return false;
        }

        $cnfBody = "[client]\n"
            . 'host=' . $this->cnfValue($db['host']) . "\n"
            . 'port=' . $this->cnfValue($db['port']) . "\n"
            . 'user=' . $this->cnfValue($db['username']) . "\n"
            . 'password=' . $this->cnfValue($db['password']) . "\n";

        if (file_put_contents($cnf, $cnfBody) === false) {
            @unlink($cnf);
            return false;
        }

        try {
            $cmd = [
                $binary,
                '--defaults-file=' . $cnf,
                '--single-transaction',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                '--result-file=' . $sqlPath,
                $db['database'],
            ];
            $this->runLocalProcess($cmd, 300, 'mysqldump');
        } catch (\Throwable $e) {
            report($e);
            @unlink($sqlPath);
            return false;
        } finally {
            @unlink($cnf);
        }

        return is_file($sqlPath) && filesize($sqlPath) > 0;
    }

    /**
     * @param  array{host:string,port:string,database:string,username:string,password:string}  $db
     */
    private function dumpWithPhp(array $db, string $sqlPath): void
    {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);
        $pdo = new PDO($dsn, $db['username'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $handle = fopen($sqlPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Could not write the database backup file.');
        }

        try {
            fwrite($handle, "-- POS project backup\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
            $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $tableRow) {
                $table = (string) $tableRow[0];
                $type = strtoupper((string) ($tableRow[1] ?? 'BASE TABLE'));
                $quoted = '`' . str_replace('`', '``', $table) . '`';

                if ($type === 'VIEW') {
                    $create = $pdo->query('SHOW CREATE VIEW ' . $quoted)->fetch(PDO::FETCH_ASSOC);
                    $sql = (string) ($create['Create View'] ?? '');
                    fwrite($handle, 'DROP VIEW IF EXISTS ' . $quoted . ";\n" . $sql . ";\n\n");
                    continue;
                }

                $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_ASSOC);
                $sql = (string) ($create['Create Table'] ?? '');
                fwrite($handle, 'DROP TABLE IF EXISTS ' . $quoted . ";\n" . $sql . ";\n\n");

                $statement = $pdo->query('SELECT * FROM ' . $quoted);
                while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                    $columns = [];
                    $values = [];
                    foreach ($row as $column => $value) {
                        $columns[] = '`' . str_replace('`', '``', (string) $column) . '`';
                        $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
                    }
                    fwrite(
                        $handle,
                        'INSERT INTO ' . $quoted . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ");\n"
                    );
                }
                fwrite($handle, "\n");
            }
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($handle);
        }
    }

    private function assertSqlDump(string $sqlPath): void
    {
        if (!is_file($sqlPath) || filesize($sqlPath) < 50) {
            throw new RuntimeException('Database backup file was not created.');
        }

        $handle = fopen($sqlPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Database backup file could not be read.');
        }
        $found = false;
        try {
            while (($line = fgets($handle)) !== false) {
                if (str_contains($line, 'CREATE TABLE') || str_contains($line, 'CREATE VIEW')) {
                    $found = true;
                    break;
                }
            }
        } finally {
            fclose($handle);
        }
        if (!$found) {
            throw new RuntimeException('Database backup file does not look complete.');
        }
    }

    private function hostedBackupScript(string $domainRoot, string $remoteTmp): string
    {
        $root = escapeshellarg($domainRoot);
        $tmp = escapeshellarg($remoteTmp);

        return <<<BASH
#!/bin/bash
set -euo pipefail
DOMAIN_ROOT={$root}
TMP={$tmp}
rm -rf "\$TMP"
mkdir -p "\$TMP"
ENV_FILE="\$DOMAIN_ROOT/.env"
if [ ! -f "\$ENV_FILE" ]; then
  echo "Missing .env in \$DOMAIN_ROOT" >&2
  exit 1
fi
get_env() {
  local key="\$1"
  local line
  line=\$(grep -E "^\${key}=" "\$ENV_FILE" | tail -n 1 || true)
  line=\${line#*=}
  line=\${line%\$'\\r'}
  if [[ "\$line" == \\"*\\" ]]; then
    line=\${line:1:-1}
  elif [[ "\$line" == \\'*\\' ]]; then
    line=\${line:1:-1}
  fi
  printf '%s' "\$line"
}
DB_HOST=\$(get_env DB_HOST)
DB_PORT=\$(get_env DB_PORT)
DB_DATABASE=\$(get_env DB_DATABASE)
DB_USERNAME=\$(get_env DB_USERNAME)
DB_PASSWORD=\$(get_env DB_PASSWORD)
DB_HOST=\${DB_HOST:-localhost}
DB_PORT=\${DB_PORT:-3306}
if [ -z "\$DB_DATABASE" ] || [ -z "\$DB_USERNAME" ]; then
  echo "Database settings are missing in the hosted .env" >&2
  exit 1
fi
CNF="\$TMP/client.cnf"
umask 077
cnf_quote() {
  printf '"%s"' "\$(printf '%s' "\$1" | sed 's/\\\\/\\\\\\\\/g; s/"/\\\\"/g')"
}
{
  echo "[client]"
  echo "host=\$(cnf_quote "\$DB_HOST")"
  echo "port=\$(cnf_quote "\$DB_PORT")"
  echo "user=\$(cnf_quote "\$DB_USERNAME")"
  echo "password=\$(cnf_quote "\$DB_PASSWORD")"
} > "\$CNF"
MYSQLDUMP_BIN=\$(command -v mysqldump || true)
if [ -z "\$MYSQLDUMP_BIN" ]; then
  echo "mysqldump is not available on the host" >&2
  exit 1
fi
"\$MYSQLDUMP_BIN" --defaults-file="\$CNF" --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file="\$TMP/database.sql" "\$DB_DATABASE"
rm -f "\$CNF"
tar -C "\$DOMAIN_ROOT" -czf "\$TMP/files.tar.gz" \\
  --exclude='./.git' \\
  --exclude='./node_modules' \\
  --exclude='./storage/logs' \\
  --exclude='./storage/framework/cache' \\
  --exclude='./storage/framework/sessions' \\
  --exclude='./storage/framework/views' \\
  --exclude='./storage/app/project-backups' \\
  .
test -s "\$TMP/database.sql"
test -s "\$TMP/files.tar.gz"
echo "DB_DATABASE=\$DB_DATABASE"
echo "BACKUP_READY"
BASH;
    }

    private function extractTarGz(string $archive, string $destination): void
    {
        $this->ensureDirectory($destination);
        $tar = PHP_OS_FAMILY === 'Windows' ? 'C:\\Windows\\System32\\tar.exe' : 'tar';
        if (!is_file($tar) && PHP_OS_FAMILY === 'Windows') {
            $tar = 'tar';
        }

        $this->runLocalProcess([$tar, '-xzf', $archive, '-C', $destination], 300, 'tar');
    }

    /**
     * @param  list<string>  $excludeNames
     */
    private function zipDirectory(string $directory, string $zipPath, array $excludeNames): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive is required to finish the backup.');
        }

        if (is_file($zipPath)) {
            @unlink($zipPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the backup zip.');
        }

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $full = $item->getPathname();
            $relative = substr($full, strlen($directory) + 1);
            if ($relative === false) {
                continue;
            }
            $base = basename($relative);
            if (in_array($base, $excludeNames, true) || str_ends_with(strtolower($base), '-backup.zip')) {
                continue;
            }
            $zipName = str_replace('\\', '/', $relative);
            if ($item->isDir()) {
                $zip->addEmptyDir($zipName);
            } elseif ($item->isFile()) {
                $zip->addFile($full, $zipName);
            }
        }

        $zip->close();
        if (!is_file($zipPath)) {
            throw new RuntimeException('Backup zip was not created.');
        }
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function writeNotes(string $backupDir, array $info): void
    {
        $lines = [
            'site=' . ($info['site'] ?? ''),
            'source=' . ($info['source'] ?? ''),
            'created=' . ($info['created'] ?? ''),
            'database=' . ($info['database'] ?? ''),
            'files_copied=' . ($info['files_copied'] ?? 0),
            'image_files=' . ($info['image_files'] ?? 0),
            'contains=.env, application folders, public and public_html images, and database.sql',
            'warning=This backup includes .env and database passwords. Keep the folder private.',
        ];
        file_put_contents($backupDir . DIRECTORY_SEPARATOR . 'BACKUP-INFO.txt', implode(PHP_EOL, $lines) . PHP_EOL);

        $restore = <<<'TXT'
How to create a new local copy from this backup

1. Copy the "files" folder to a new project folder, for example D:\PHP\my-pos-copy.
2. In MySQL, create a new empty database for the copy. Do not import into a live shop database.
3. Import database.sql into that new database.
4. Open files\.env in the new folder and set:
   APP_URL to the local address you will open, for example http://127.0.0.1:8010
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE to the new local database name
   DB_USERNAME and DB_PASSWORD to the local MySQL login
5. From the new folder run: php artisan serve --host=127.0.0.1 --port=8010
6. Open that address and log in with a user from the backed-up database.

To install this shop on a PC with XAMPP, prefer Connection-Mode -> Download Offline Installer
while logged into the same online shop. After Install-Offline.bat, run Start-Offline.bat
and open the URL printed in that window. That URL is also saved in LOCAL-URL.txt.

The files folder already includes vendor, uploads, and images, so Composer is not required for a local copy.
Keep this backup private. It contains the site .env and database.
TXT;
        file_put_contents($backupDir . DIRECTORY_SEPARATOR . 'RESTORE.txt', $restore . PHP_EOL);
    }

    /**
     * @return array{host:string,port:string,database:string,username:string,password:string}
     */
    private function activeDatabaseConfig(): array
    {
        $connection = DB::connection();
        $config = $connection->getConfig();

        return [
            'host' => (string) ($config['host'] ?? '127.0.0.1'),
            'port' => (string) ($config['port'] ?? '3306'),
            'database' => (string) ($config['database'] ?? ''),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
        ];
    }

    private function localSiteName(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($host) && $host !== '' && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return strtolower($host);
        }

        $database = (string) (ConnectionMode::onlineCredentials()['database'] ?? '');
        if ($database !== '') {
            return preg_replace('/[^A-Za-z0-9._-]+/', '-', $database) ?: 'posmaster-local';
        }

        return 'posmaster-local';
    }

    /**
     * @return list<string>
     */
    private function allowedHostedDomains(): array
    {
        $baseDomain = strtolower((string) config('new_setup.base_domain', 'coditium.com'));
        $domains = ['posmaster.' . $baseDomain];

        try {
            $service = app(NewClientSetupService::class);
            foreach ($service->listRefreshableProjects() as $project) {
                $domain = strtolower(trim((string) ($project['domain'] ?? '')));
                if ($domain !== '') {
                    $domains[] = $domain;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return array_values(array_unique($domains));
    }

    private function ssh(): HostingerSshClient
    {
        $cfg = (array) config('new_setup.hostinger', []);
        $user = (string) ($cfg['username'] ?? $cfg['ssh_user'] ?? '');

        return new HostingerSshClient(
            (string) ($cfg['ssh_host'] ?? ''),
            (int) ($cfg['ssh_port'] ?? 65002),
            $user !== '' ? $user : (string) ($cfg['ssh_user'] ?? ''),
            (string) ($cfg['ssh_identity_file'] ?? ''),
            HostingerSshClient::detectLocalMode($user),
        );
    }

    private function mysqldumpBinary(): ?string
    {
        $candidates = [
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'mysqldump',
        ];
        foreach ($candidates as $candidate) {
            if ($candidate !== 'mysqldump' && is_file($candidate)) {
                return $candidate;
            }
        }

        if (!function_exists('exec')) {
            return null;
        }

        $which = PHP_OS_FAMILY === 'Windows' ? 'where mysqldump' : 'command -v mysqldump';
        $output = [];
        $code = 1;
        @exec($which, $output, $code);
        if ($code === 0 && !empty($output[0]) && (is_file($output[0]) || $output[0] === 'mysqldump')) {
            return trim($output[0]);
        }

        return is_file('C:\\xampp\\mysql\\bin\\mysqldump.exe') ? 'C:\\xampp\\mysql\\bin\\mysqldump.exe' : null;
    }

    private function countImages(string $filesDir): int
    {
        $count = 0;
        foreach (['public/uploads', 'public_html/uploads', 'storage/app', 'public/img', 'img'] as $relative) {
            $dir = $filesDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if (!$item->isFile()) {
                    continue;
                }
                $ext = strtolower($item->getExtension());
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function countFiles(string $directory): int
    {
        if (!is_dir($directory)) {
            return 0;
        }
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $count++;
            }
        }

        return $count;
    }

    private function databaseNameFromEnvFile(string $envPath): string
    {
        if (!is_file($envPath)) {
            return '';
        }
        foreach (file($envPath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if (str_starts_with($line, 'DB_DATABASE=')) {
                return trim(substr($line, strlen('DB_DATABASE=')), " \t\"'");
            }
        }

        return '';
    }

    private function databaseNameFromRemoteOutput(string $output): string
    {
        if (preg_match('/^DB_DATABASE=(.+)$/m', $output, $match)) {
            return trim($match[1]);
        }

        return '';
    }

    private function ensureRuntimeDirectories(string $filesDir): void
    {
        foreach ([
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ] as $relative) {
            $this->ensureDirectory($filesDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create folder: ' . $directory);
        }
    }

    private function cnfValue(string $value): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    /**
     * @param  list<string>  $cmd
     */
    private function runLocalProcess(array $cmd, int $timeoutSeconds, string $label): string
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException($label . ' cannot run because proc_open is disabled.');
        }

        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($cmd, $descriptor, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start ' . $label . '.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start = time();
        while (true) {
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if ((time() - $start) > $timeoutSeconds) {
                proc_terminate($process, 9);
                throw new RuntimeException($label . ' timed out.');
            }
            usleep(100000);
        }

        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            $detail = trim($stderr !== '' ? $stderr : $stdout);
            throw new RuntimeException($label . ' failed: ' . ($detail !== '' ? $detail : 'exit ' . $code));
        }

        return $stdout;
    }
}
