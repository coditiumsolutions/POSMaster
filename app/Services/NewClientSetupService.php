<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

class NewClientSetupService
{
    protected PleskApiClient $plesk;

    protected ?string $refreshListWarning = null;

    protected ?bool $hostingerApiTokenAccepted = null;

    public function __construct(?PleskApiClient $plesk = null)
    {
        $this->plesk = $plesk ?: new PleskApiClient(
            (string) config('new_setup.plesk_url'),
            (string) config('new_setup.plesk_user'),
            (string) config('new_setup.plesk_password'),
        );
    }

    public function provider(): string
    {
        return strtolower((string) config('new_setup.provider', 'hostinger'));
    }

    public function isConfigured(): bool
    {
        if (!config('new_setup.enabled')) {
            return false;
        }

        if ($this->provider() === 'hostinger') {
            $api = $this->hostingerApi();
            $ssh = $this->hostingerSsh();

            // On Hostinger web PHP, API token is required (MCP bridge is local-only).
            if ($ssh->isLocalMode() && (string) config('new_setup.hostinger.api_token', '') === '') {
                return false;
            }

            return $api->configured() && $ssh->configured();
        }

        return $this->plesk->configured();
    }

    /**
     * Human-readable reason when New Setup is not ready (shown on the form).
     */
    public function configurationHint(): string
    {
        if ($this->provider() !== 'hostinger') {
            return 'Software must set NEW_SETUP_PLESK_USER and NEW_SETUP_PLESK_PASSWORD in .env.';
        }

        $ssh = $this->hostingerSsh();
        if ($ssh->isLocalMode()) {
            return 'Paste a Hostinger API token below (create one at https://hpanel.hostinger.com/api). '
                . 'SSH is not required on this server — provisioning uses the API and local files.';
        }

        if (!$ssh->configured()) {
            return 'Set Hostinger SSH key path (NEW_SETUP_HOSTINGER_SSH_KEY or .secrets/hostinger-ssh.env).';
        }

        if ((string) config('new_setup.hostinger.api_token', '') === '') {
            return 'Paste your Hostinger API token in the box below (hPanel → Profile → API). '
                . 'Without it, New Setup cannot create websites/databases.';
        }

        return 'Hostinger New Setup looks ready.';
    }

    public function needsHostingerApiToken(): bool
    {
        return $this->provider() === 'hostinger'
            && (string) config('new_setup.hostinger.api_token', '') === '';
    }

    public function refreshListWarning(): ?string
    {
        return $this->refreshListWarning;
    }

    /**
     * True when Hostinger accepts the stored API token.
     */
    public function hostingerApiTokenAccepted(): bool
    {
        if ($this->hostingerApiTokenAccepted !== null) {
            return $this->hostingerApiTokenAccepted;
        }

        if ($this->provider() !== 'hostinger' || $this->needsHostingerApiToken()) {
            return $this->hostingerApiTokenAccepted = false;
        }

        try {
            $this->hostingerApi()->listWebsites();

            return $this->hostingerApiTokenAccepted = true;
        } catch (Throwable $e) {
            report($e);

            return $this->hostingerApiTokenAccepted = false;
        }
    }

    /**
     * Persist API token into .env (and optional .secrets file) then refresh config.
     */
    public function saveHostingerApiToken(string $token): void
    {
        if (!config('new_setup.enabled')) {
            throw new RuntimeException('Hostinger API token can only be saved on the master POSMaster site.');
        }

        $token = trim($token);
        if (strlen($token) < 20) {
            throw new RuntimeException('API token looks too short.');
        }

        $envPath = base_path('.env');
        if (!is_file($envPath) || !is_writable($envPath)) {
            throw new RuntimeException('Cannot write .env on this server.');
        }

        $contents = file_get_contents($envPath);
        if ($contents === false) {
            throw new RuntimeException('Unable to read .env.');
        }

        $pairs = [
            'NEW_SETUP_PROVIDER' => 'hostinger',
            // Local PC uses SSH deploy; do not force LOCAL=true (that is for PHP running on Hostinger).
            'NEW_SETUP_HOSTINGER_LOCAL' => HostingerSshClient::detectLocalMode() ? 'true' : 'false',
            'NEW_SETUP_HOSTINGER_MCP_BRIDGE' => 'false',
            'NEW_SETUP_HOSTINGER_USERNAME' => (string) config('new_setup.hostinger.username', 'u627902364'),
            'NEW_SETUP_HOSTINGER_ORDER_ID' => (string) ((int) config('new_setup.hostinger.order_id', 1010329424)),
            'NEW_SETUP_HOSTINGER_API_TOKEN' => $token,
        ];

        foreach ($pairs as $key => $value) {
            $row = $key . '=' . $this->envValue($value);
            if (preg_match('/^' . preg_quote($key, '/') . '=.*$/m', $contents)) {
                $contents = preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $row, $contents, 1);
            } else {
                $contents = rtrim($contents) . "\n" . $row . "\n";
            }
        }

        if (file_put_contents($envPath, $contents) === false) {
            throw new RuntimeException('Failed writing API token to .env.');
        }

        $secretsDir = base_path('.secrets');
        if (is_dir($secretsDir) && is_writable($secretsDir)) {
            @file_put_contents($secretsDir . '/hostinger-api.token', $token . "\n");
        }

        config([
            'new_setup.provider' => 'hostinger',
            'new_setup.hostinger.api_token' => $token,
        ]);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($envPath, true);
        }
    }

    protected function hostingerApi(): HostingerApiClient
    {
        $cfg = (array) config('new_setup.hostinger', []);

        return new HostingerApiClient(
            (string) ($cfg['api_base'] ?? 'https://developers.hostinger.com'),
            (string) ($cfg['api_token'] ?? ''),
        );
    }

    protected function hostingerSsh(): HostingerSshClient
    {
        $cfg = (array) config('new_setup.hostinger', []);
        $user = (string) ($cfg['username'] ?? $cfg['ssh_user'] ?? '');
        $local = HostingerSshClient::detectLocalMode($user);

        return new HostingerSshClient(
            (string) ($cfg['ssh_host'] ?? ''),
            (int) ($cfg['ssh_port'] ?? 65002),
            $user !== '' ? $user : (string) ($cfg['ssh_user'] ?? ''),
            (string) ($cfg['ssh_identity_file'] ?? ''),
            $local,
        );
    }

    /**
     * Hostinger POS child sites that can receive a code/design refresh from this master.
     * Reserved / master subdomains are excluded. Incomplete empty shells are skipped.
     *
     * @return list<array{subdomain:string,domain:string,url:string}>
     */
    public function listRefreshableProjects(): array
    {
        $this->refreshListWarning = null;

        if ($this->provider() !== 'hostinger' || !config('new_setup.enabled')) {
            return [];
        }

        try {
            $ssh = $this->hostingerSsh();
            $cfg = (array) config('new_setup.hostinger', []);
            $username = (string) ($cfg['username'] ?? '');
            $baseDomain = strtolower((string) config('new_setup.base_domain', 'coditium.com'));
            $reserved = array_map('strtolower', (array) config('new_setup.reserved_subdomains', []));

            if ($username === '') {
                return [];
            }

            $candidates = [];

            // Live master can see sibling domain folders without calling Hostinger.
            if ($ssh->isLocalMode()) {
                foreach ($this->discoverHostingerDomainsFromDisk($username) as $domain) {
                    $candidate = $this->hostingerChildCandidate($domain, $username, $baseDomain, $reserved);
                    if ($candidate !== null) {
                        $candidates[$candidate['domain']] = $candidate;
                    }
                }
            }

            try {
                $api = $this->hostingerApi();
                $res = $api->listWebsites();
                $items = $res['data'] ?? $res;
                if (is_array($items)) {
                    foreach ($items as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $domain = strtolower(trim((string) ($row['domain'] ?? '')));
                        $candidate = $this->hostingerChildCandidate($domain, $username, $baseDomain, $reserved);
                        if ($candidate !== null) {
                            $candidates[$candidate['domain']] = $candidate;
                        }
                    }
                }
                $this->hostingerApiTokenAccepted = true;
            } catch (Throwable $e) {
                $this->hostingerApiTokenAccepted = false;
                report($e);
                $this->refreshListWarning = 'Hostinger API token was rejected, so New Setup listed child copies from this server instead. '
                    . 'Paste a new token above before creating another project.';

                if ($candidates === [] && !$ssh->isLocalMode() && $ssh->configured()) {
                    foreach ($this->discoverHostingerDomainsOverSsh($ssh, $username) as $domain) {
                        $candidate = $this->hostingerChildCandidate($domain, $username, $baseDomain, $reserved);
                        if ($candidate !== null) {
                            $candidates[$candidate['domain']] = $candidate;
                        }
                    }
                }
            }

            $candidates = array_values($candidates);
            $completeRoots = [];
            if ($ssh->isLocalMode()) {
                foreach ($candidates as $candidate) {
                    if ($this->isCompleteHostingerPosSite($candidate['root'], $ssh)) {
                        $completeRoots[$candidate['root']] = true;
                    }
                }
            } elseif ($candidates !== []) {
                // One SSH round-trip instead of two checks per site.
                $lines = [];
                foreach ($candidates as $candidate) {
                    $root = $candidate['root'];
                    $lines[] = 'if [ -f ' . escapeshellarg($root . '/artisan')
                        . ' ] && [ -f ' . escapeshellarg($root . '/.env')
                        . ' ]; then echo ' . escapeshellarg($root) . '; fi';
                }
                try {
                    $outCheck = $ssh->run(implode('; ', $lines), 120);
                    foreach (preg_split('/\R/', $outCheck) ?: [] as $line) {
                        $line = trim($line);
                        if ($line !== '') {
                            $completeRoots[$line] = true;
                        }
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }

            $out = [];
            foreach ($candidates as $candidate) {
                if (!isset($completeRoots[$candidate['root']])) {
                    continue;
                }
                $out[] = [
                    'subdomain' => $candidate['subdomain'],
                    'domain' => $candidate['domain'],
                    'url' => $candidate['url'],
                ];
            }

            usort($out, static fn (array $a, array $b): int => strcmp($a['subdomain'], $b['subdomain']));

            return $out;
        } catch (Throwable $e) {
            report($e);
            $this->refreshListWarning = 'Could not list child projects: ' . $e->getMessage();

            return [];
        }
    }

    /**
     * @return list<string>
     */
    protected function discoverHostingerDomainsFromDisk(string $username): array
    {
        $root = '/home/' . $username . '/domains';
        if (!is_dir($root)) {
            return [];
        }

        $domains = [];
        foreach (scandir($root) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (is_dir($root . '/' . $entry)) {
                $domains[] = strtolower($entry);
            }
        }

        return $domains;
    }

    /**
     * @return list<string>
     */
    protected function discoverHostingerDomainsOverSsh(HostingerSshClient $ssh, string $username): array
    {
        try {
            $out = $ssh->run('ls -1 ' . escapeshellarg('/home/' . $username . '/domains'), 30);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $domains = [];
        foreach (preg_split('/\R/', $out) ?: [] as $line) {
            $line = strtolower(trim($line));
            if ($line !== '') {
                $domains[] = $line;
            }
        }

        return $domains;
    }

    /**
     * @param  list<string>  $reserved
     * @return array{subdomain:string,domain:string,url:string,root:string}|null
     */
    protected function hostingerChildCandidate(
        string $domain,
        string $username,
        string $baseDomain,
        array $reserved
    ): ?array {
        $domain = strtolower(trim($domain));
        $suffix = '.' . $baseDomain;
        if ($domain === '' || !str_ends_with($domain, $suffix)) {
            return null;
        }

        $subdomain = substr($domain, 0, -strlen($suffix));
        if ($subdomain === '' || str_contains($subdomain, '.') || in_array($subdomain, $reserved, true)) {
            return null;
        }

        return [
            'subdomain' => $subdomain,
            'domain' => $domain,
            'url' => 'https://' . $domain,
            'root' => '/home/' . $username . '/domains/' . $domain,
        ];
    }

    /**
     * Push current master design/code onto an existing child Hostinger POS site.
     * Design/code only: never imports schema, migrates, seeds, or changes MySQL data.
     * Child .env (DB settings) and storage/app uploads are always preserved.
     *
     * @return array{domain:string,url:string,folder:string,provider:string,steps:list<string>,notes:list<string>}
     */
    public function refreshFromMaster(string $subdomain): array
    {
        if (!config('new_setup.enabled')) {
            throw new RuntimeException('Refresh from Master is only available on the master POSMaster site.');
        }
        if ($this->provider() !== 'hostinger') {
            throw new RuntimeException('Refresh from Master currently supports Hostinger projects only.');
        }

        $subdomain = strtolower(trim($subdomain));
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $subdomain) || strlen($subdomain) > 40) {
            throw new RuntimeException('Subdomain must be lowercase letters, numbers, and hyphens only.');
        }

        $reserved = array_map('strtolower', (array) config('new_setup.reserved_subdomains', []));
        if (in_array($subdomain, $reserved, true)) {
            throw new RuntimeException('That subdomain is reserved and cannot be refreshed from master.');
        }

        $api = $this->hostingerApi();
        $ssh = $this->hostingerSsh();
        if (!$api->configured() || !$ssh->configured()) {
            throw new RuntimeException('Hostinger New Setup is not fully configured for refresh.');
        }

        $cfg = (array) config('new_setup.hostinger', []);
        $username = (string) ($cfg['username'] ?? '');
        $baseDomain = (string) config('new_setup.base_domain', 'coditium.com');
        $fullDomain = $subdomain . '.' . $baseDomain;
        $domainRoot = '/home/' . $username . '/domains/' . $fullDomain;
        $gitRepo = (string) ($cfg['git_repo'] ?? 'git@github.com:coditiumsolutions/POSMaster.git');
        $gitBranch = (string) ($cfg['git_branch'] ?? 'main');

        if ($username === '') {
            throw new RuntimeException('Hostinger username missing in config.');
        }
        $siteOnDisk = $ssh->isLocalMode()
            ? is_dir($domainRoot)
            : $ssh->directoryExists($domainRoot);
        if (!$siteOnDisk) {
            $listed = false;
            try {
                $listed = $api->websiteExists($fullDomain);
            } catch (Throwable $e) {
                report($e);
            }
            if (!$listed) {
                throw new RuntimeException("Hostinger website not found: {$fullDomain}. Create it with New Setup first.");
            }
        }
        if (!$this->isCompleteHostingerPosSite($domainRoot, $ssh)) {
            throw new RuntimeException(
                "{$fullDomain} is not a complete POS copy yet. Finish Create New Project (or resume an incomplete shell) before refreshing."
            );
        }

        $envPath = $domainRoot . '/.env';
        $envSnapshot = $ssh->readFile($envPath);
        if ($envSnapshot === null || trim($envSnapshot) === '') {
            throw new RuntimeException(
                "Child .env is missing at {$envPath}. Refusing design refresh so the database settings cannot be lost."
            );
        }
        $dbNameBefore = $this->readEnvKey($envSnapshot, 'DB_DATABASE');
        $connectionBefore = $this->childConnectionFingerprint($envSnapshot);
        $uploadsBefore = $this->childUploadsFingerprint($ssh, $domainRoot);

        $steps = [];
        $steps[] = "Refreshing code only on {$fullDomain} from master…";
        $steps[] = 'Database, connection string, and images folder will not be replaced.';
        if ($dbNameBefore !== '') {
            $steps[] = "Keeping child database: {$dbNameBefore}";
        }

        @ignore_user_abort(true);
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $this->hostingerDeployCode(
            $api,
            $ssh,
            $username,
            $fullDomain,
            $domainRoot,
            $gitRepo,
            $gitBranch,
            true
        );
        $steps[] = 'Application code updated from master.';

        // Force-restore child .env after deploy so master credentials can never stick.
        $ssh->uploadString($envPath, $envSnapshot);
        $envAfter = $ssh->readFile($envPath) ?? '';
        $connectionAfter = $this->childConnectionFingerprint($envAfter);
        if ($connectionAfter !== $connectionBefore) {
            $ssh->uploadString($envPath, $envSnapshot);
            throw new RuntimeException(
                'Refresh refused because the child database connection string changed. Original .env was restored.'
            );
        }
        $steps[] = 'Child .env restored and verified (database connection string unchanged).';

        // Master file-cache / ActiveDatabase profile cache must never stay on the child —
        // that was causing chicken (etc.) to keep using the posmaster database at runtime.
        $this->wipeChildVolatileCaches($ssh, $domainRoot);
        $steps[] = 'Cleared child file caches (prevents master DB profile cache leaking).';

        $ssh->ensureDirs([
            $domainRoot . '/storage/framework/cache',
            $domainRoot . '/storage/framework/cache/data',
            $domainRoot . '/storage/framework/sessions',
            $domainRoot . '/storage/framework/views',
            $domainRoot . '/storage/logs',
            $domainRoot . '/bootstrap/cache',
            $domainRoot . '/storage/app/public',
        ]);

        $this->clearChildLaravelCaches($ssh, $domainRoot);
        $steps[] = 'Laravel caches cleared on child site.';

        // Final .env assertion after all post-steps. Refresh never writes MySQL.
        $ssh->uploadString($envPath, $envSnapshot);
        $finalConnection = $this->childConnectionFingerprint($ssh->readFile($envPath) ?? '');
        if ($finalConnection !== $connectionBefore) {
            $ssh->uploadString($envPath, $envSnapshot);
            throw new RuntimeException('Child database connection string drifted after refresh; original .env was restored.');
        }

        $uploadsAfter = $this->childUploadsFingerprint($ssh, $domainRoot);
        if ($uploadsAfter !== $uploadsBefore) {
            throw new RuntimeException('Child images folder changed during refresh. Refresh aborted so the previous images can be restored from backup if needed.');
        }
        $steps[] = 'Child images folder verified unchanged.';

        return [
            'domain' => $fullDomain,
            'url' => 'https://' . $fullDomain,
            'folder' => $domainRoot,
            'provider' => 'hostinger',
            'steps' => $steps,
            'notes' => [
                'Only application code was replaced.',
                'Child database was not imported, migrated, seeded, or rewritten.',
                'Child .env database connection string was locked and restored.',
                'Child images folder (public/uploads) was left in place.',
                'Uploaded files under storage/app were preserved.',
            ],
        ];
    }

    /**
     * Create a separate POS copy + blank database.
     * Never writes to the current (source) database.
     *
     * @param  array{
     *   project_name:string,
     *   subdomain:string,
     *   database_name:string,
     *   db_password:string,
     *   admin_username:string,
     *   admin_password:string
     * }  $input
     * @return array<string,mixed>
     */
    public function provision(array $input): array
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '1024M');

        if (!config('new_setup.enabled')) {
            throw new RuntimeException('New Setup is disabled.');
        }

        if ($this->provider() === 'hostinger') {
            return $this->provisionOnHostinger($input);
        }

        if (!$this->plesk->configured()) {
            throw new RuntimeException('New Setup is not configured. Ask Software to set NEW_SETUP_PLESK_* in .env.');
        }

        $projectName = trim($input['project_name']);
        $subdomain = strtolower(trim($input['subdomain']));
        $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', $input['database_name']) ?? '';
        $dbPassword = (string) $input['db_password'];
        $adminUser = trim($input['admin_username']);
        $adminPassword = (string) $input['admin_password'];

        $this->validateNames($subdomain, $dbName, $projectName, $adminUser);

        $baseDomain = (string) config('new_setup.base_domain');
        $fullDomain = $subdomain . '.' . $baseDomain;
        $folderName = $subdomain . '.' . $baseDomain;
        $sitesRoot = $this->normalizePath(rtrim((string) config('new_setup.sites_root'), "\\/"));
        $targetRoot = $this->normalizePath($sitesRoot . DIRECTORY_SEPARATOR . $folderName);
        $targetPublic = $this->normalizePath($targetRoot . DIRECTORY_SEPARATOR . 'public');
        $sourceRoot = $this->normalizePath(base_path());

        if ($this->samePath($sourceRoot, $targetRoot)) {
            throw new RuntimeException('Refusing to overwrite the current live project folder.');
        }

        // Avoid filesystem probes before Plesk creates the site (open_basedir can block sibling paths).
        if ($this->siteExists($fullDomain)) {
            throw new RuntimeException("Site already exists: {$fullDomain}");
        }
        if ($this->databaseExists($dbName)) {
            throw new RuntimeException("Database already exists: {$dbName}");
        }

        $steps = [];
        $dbId = null;
        $dbLogin = $dbName;

        // 1) Create blank MySQL database + user (new DB only)
        $steps[] = 'Creating MySQL database via Plesk…';
        $dbId = $this->createDatabase($dbName);
        $steps[] = "Database created: {$dbName} (id {$dbId})";

        $steps[] = 'Creating database user…';
        $this->createDatabaseUser($dbId, $dbLogin, $dbPassword);
        $steps[] = "Database user created: {$dbLogin}";

        // 2) Create site / subdomain in Plesk (creates folder under webspace)
        $steps[] = 'Creating website/subdomain in Plesk…';
        $wwwRoot = $targetPublic;
        $this->createSite($fullDomain, $wwwRoot);
        $steps[] = "Site created: https://{$fullDomain}";

        // 3) Copy application files via FTP (PHP cannot write sibling folders due to NTFS ACL)
        $steps[] = 'Copying application files via FTP…';
        $this->copyApplicationViaFtp($sourceRoot, $folderName);
        $steps[] = 'Application files copied.';

        // 4) Write new .env for the copy only
        $steps[] = 'Writing new .env for the copy…';
        $appKey = 'base64:' . base64_encode(random_bytes(32));
        $this->writeEnvViaFtp($folderName, [
            'APP_NAME' => $projectName,
            'APP_URL' => 'https://' . $fullDomain,
            'APP_KEY' => $appKey,
            'DB_DATABASE' => $dbName,
            'DB_USERNAME' => $dbLogin,
            'DB_PASSWORD' => $dbPassword,
        ]);
        $steps[] = '.env written for new project.';

        // 5) Blank schema into NEW database only (structure from live, no customer data)
        $steps[] = 'Importing blank schema into new database…';
        $schemaSql = $this->buildBlankSchemaSql();
        $this->importSqlIntoNewDatabase($dbName, $dbLogin, $dbPassword, $schemaSql);
        $steps[] = 'Blank schema imported.';

        // 6) Seed minimal blank data into NEW database only
        $steps[] = 'Seeding blank starter data…';
        $this->seedBlankDatabase($dbName, $dbLogin, $dbPassword, $projectName, $adminUser, $adminPassword);
        $steps[] = 'Blank starter data ready.';

        return [
            'project_name' => $projectName,
            'domain' => $fullDomain,
            'url' => 'https://' . $fullDomain,
            'folder' => $folderName,
            'target_root' => $targetRoot,
            'database' => $dbName,
            'db_user' => $dbLogin,
            'admin_username' => $adminUser,
            'steps' => $steps,
            'notes' => [
                'Live LipSip files and database were not modified.',
                'Point DNS A record for ' . $fullDomain . ' to the server IP if it is not already on this hosting.',
                'Issue SSL (Let\'s Encrypt) for the new domain in Plesk if HTTPS is required.',
            ],
        ];
    }

    /**
     * Hostinger: create addon website + MySQL DB via API/MCP, then deploy POS over SSH.
     *
     * @param  array{
     *   project_name:string,
     *   subdomain:string,
     *   database_name:string,
     *   db_password:string,
     *   admin_username:string,
     *   admin_password:string
     * }  $input
     * @return array<string,mixed>
     */
    protected function provisionOnHostinger(array $input): array
    {
        $api = $this->hostingerApi();
        $ssh = $this->hostingerSsh();

        if (!$api->configured()) {
            throw new RuntimeException(
                'Hostinger API is not configured. Set NEW_SETUP_HOSTINGER_API_TOKEN (or .secrets/hostinger-api.token), or keep the Cursor MCP bridge running.'
            );
        }
        if (!$ssh->configured()) {
            throw new RuntimeException(
                'Hostinger SSH is not configured. Check NEW_SETUP_HOSTINGER_SSH_* / .secrets/hostinger-ssh.env identity file.'
            );
        }

        $cfg = (array) config('new_setup.hostinger', []);
        $projectName = trim($input['project_name']);
        $subdomain = strtolower(trim($input['subdomain']));
        $dbNameShort = preg_replace('/[^a-zA-Z0-9_]/', '', $input['database_name']) ?? '';
        $dbPassword = (string) $input['db_password'];
        $adminUser = trim($input['admin_username']);
        $adminPassword = (string) $input['admin_password'];

        $this->validateNames($subdomain, $dbNameShort, $projectName, $adminUser);
        // Validate DB password BEFORE creating the Hostinger website (Hostinger rejects leaked passwords with 422)
        $this->validateHostingerDbPassword($dbPassword);

        $baseDomain = (string) config('new_setup.base_domain', 'coditium.com');
        $fullDomain = $subdomain . '.' . $baseDomain;
        $username = (string) ($cfg['username'] ?? '');
        $orderId = (int) ($cfg['order_id'] ?? 0);
        $gitRepo = (string) ($cfg['git_repo'] ?? 'git@github.com:coditiumsolutions/POSMaster.git');
        $gitBranch = (string) ($cfg['git_branch'] ?? 'main');
        $domainRoot = '/home/' . $username . '/domains/' . $fullDomain;
        $dbUserShort = $dbNameShort;

        if ($username === '' || $orderId <= 0) {
            throw new RuntimeException('Hostinger username/order_id missing in config.');
        }

        $steps = [];
        $createdWebsiteThisRun = false;
        $createdDatabaseThisRun = false;
        $fullDbName = $username . '_' . $dbNameShort;
        $readyCheck = fn (): bool => $ssh->directoryExists($domainRoot);

        try {
        // 1) Website — create new, or resume an incomplete empty shell from a previous failed attempt
        if ($api->websiteExists($fullDomain)) {
            if ($this->isCompleteHostingerPosSite($domainRoot)) {
                throw new RuntimeException(
                    "Hostinger website already exists and looks fully deployed: {$fullDomain}. Choose another subdomain."
                );
            }
            $steps[] = "Resuming incomplete Hostinger website {$fullDomain} (empty shell from a previous attempt)…";
            $api->waitForWebsiteReady($fullDomain, 240, $readyCheck);
            $steps[] = "Website ready: https://{$fullDomain}";
        } else {
            $steps[] = "Creating Hostinger website {$fullDomain}…";
            $api->startWebsiteSetup($orderId, $fullDomain);
            $createdWebsiteThisRun = true;
            $steps[] = 'Website setup started; waiting until ready…';
            $api->waitForWebsiteReady($fullDomain, 240, $readyCheck);
            $steps[] = "Website ready: https://{$fullDomain}";
        }

        // 2) Database
        $prefixedGuess = $username . '_' . $dbNameShort;
        $fullDbName = $prefixedGuess;
        $fullDbUser = $username . '_' . $dbUserShort;
        if ($api->databaseExists($username, $prefixedGuess)) {
            $fullDbName = $prefixedGuess;
            $steps[] = "Reusing existing database: {$fullDbName}";
            // Orphan DBs from failed runs keep the old password — sync to the form password.
            try {
                $api->changeDatabasePassword($username, $fullDbName, $dbPassword);
                $steps[] = 'Database password reset to match this setup.';
            } catch (Throwable $e) {
                $steps[] = 'Database password reset skipped: ' . $e->getMessage();
            }
        } elseif ($api->databaseExists($username, $dbNameShort)) {
            $fullDbName = $dbNameShort;
            $fullDbUser = $username . '_' . $dbUserShort;
            $steps[] = "Reusing existing database: {$fullDbName}";
            try {
                $api->changeDatabasePassword($username, $fullDbName, $dbPassword);
                $steps[] = 'Database password reset to match this setup.';
            } catch (Throwable $e) {
                $steps[] = 'Database password reset skipped: ' . $e->getMessage();
            }
        } else {
            $steps[] = 'Creating MySQL database on Hostinger…';
            try {
                $api->createDatabase($username, $dbNameShort, $dbUserShort, $dbPassword, $fullDomain);
            } catch (Throwable $e) {
                // Roll back empty website so the same subdomain can be retried cleanly
                throw $e;
            }
            $createdDatabaseThisRun = true;
            $fullDbName = $prefixedGuess;
            $fullDbUser = $username . '_' . $dbUserShort;
            if (!$api->waitForDatabaseReady($username, $fullDbName, 90)) {
                // Rare: Hostinger returns a non-prefixed name
                $resolved = $api->resolveFullDatabaseName($username, $dbNameShort);
                $fullDbName = $resolved;
            }
            $steps[] = "Database created: {$fullDbName}";
        }

        try {
            $api->allowRemoteDatabaseAccess($username, $fullDbName, '%');
            $steps[] = 'Remote DB access allowed (for schema seed).';
            // Give Hostinger a moment to apply remote grants before external PDO.
            usleep(1500000);
        } catch (Throwable $e) {
            $steps[] = 'Remote DB access skipped: ' . $e->getMessage();
        }

        // 3) Deploy code (local filesystem copy on Hostinger; SSH git clone from a PC)
        $steps[] = $ssh->isLocalMode()
            ? 'Copying POSMaster files from master site…'
            : 'Deploying POSMaster code over SSH…';
        $this->hostingerDeployCode($api, $ssh, $username, $fullDomain, $domainRoot, $gitRepo, $gitBranch);
        $steps[] = 'Application files deployed.';

        // 4) Write .env
        $steps[] = 'Writing .env for new project…';
        $appKey = 'base64:' . base64_encode(random_bytes(32));
        $envContent = $this->buildHostingerEnvContent([
            'APP_NAME' => $projectName,
            'APP_URL' => 'https://' . $fullDomain,
            'APP_KEY' => $appKey,
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '3306',
            'DB_DATABASE' => $fullDbName,
            'DB_USERNAME' => $fullDbUser,
            'DB_PASSWORD' => $dbPassword,
            // Client copies are never the master New Setup host
            'NEW_SETUP_ENABLED' => 'false',
            'NEW_SETUP_PROVIDER' => 'hostinger',
            'NEW_SETUP_HOSTINGER_API_TOKEN' => '',
            'NEW_SETUP_HOSTINGER_LOCAL' => 'false',
            'NEW_SETUP_HOSTINGER_MCP_BRIDGE' => 'false',
            'NEW_SETUP_HOSTINGER_SSH_KEY' => '',
            'NEW_SETUP_PLESK_PASSWORD' => '',
            'NEW_SETUP_FTP_PASSWORD' => '',
        ]);
        $ssh->uploadString($domainRoot . '/.env', $envContent);
        $steps[] = '.env written.';

        // 5) Schema + seed into NEW database only (never wipe an existing populated DB)
        $externalHost = (string) ($cfg['db_host_external'] ?? 'srv547.hstgr.io');
        $externalPort = (int) ($cfg['db_port'] ?? 3306);
        // From Hostinger itself, localhost MySQL is preferred
        if ($ssh->isLocalMode()) {
            $externalHost = '127.0.0.1';
        }

        $dbAlreadyPopulated = !$createdDatabaseThisRun && $this->hostingerDatabaseHasTables(
            $ssh,
            $fullDbName,
            $fullDbUser,
            $dbPassword,
            $externalHost,
            $externalPort
        );

        if ($dbAlreadyPopulated) {
            $steps[] = "Existing database {$fullDbName} already has tables — skipping schema import and seed (data preserved).";
            $steps[] = 'Use Refresh Project for design/code-only updates on this child.';
        } else {
            $steps[] = 'Importing blank schema into new database…';
            $schemaSql = $this->buildBlankSchemaSql();
            $this->importSqlIntoHostingerDatabase(
                $ssh,
                $fullDbName,
                $fullDbUser,
                $dbPassword,
                $schemaSql,
                $externalHost,
                $externalPort
            );
            $steps[] = 'Blank schema imported.';

            $steps[] = 'Seeding blank starter data…';
            $this->seedBlankDatabaseViaHostinger(
                $fullDbName,
                $fullDbUser,
                $dbPassword,
                $projectName,
                $adminUser,
                $adminPassword,
                $externalHost,
                $externalPort,
                $ssh
            );
            $steps[] = 'Blank starter data ready.';
        }

        // 6) Laravel post-install
        $steps[] = 'Preparing storage directories…';
        $ssh->ensureDirs([
            $domainRoot . '/storage/framework/cache',
            $domainRoot . '/storage/framework/sessions',
            $domainRoot . '/storage/framework/views',
            $domainRoot . '/storage/logs',
            $domainRoot . '/bootstrap/cache',
            $domainRoot . '/storage/app/public',
        ]);
        if (!$ssh->isLocalMode()) {
            $post = 'cd ' . $this->bashQuote($domainRoot)
                . ' && php artisan storage:link >/dev/null 2>&1 || true'
                . ' && php artisan config:clear >/dev/null 2>&1 || true'
                . ' && php artisan route:clear >/dev/null 2>&1 || true'
                . ' && php artisan view:clear >/dev/null 2>&1 || true';
            $ssh->run('bash -lc ' . $this->bashQuote($post), 180);
        }
        $steps[] = 'Storage directories ready.';

        return [
            'project_name' => $projectName,
            'domain' => $fullDomain,
            'url' => 'https://' . $fullDomain,
            'folder' => $domainRoot,
            'target_root' => $domainRoot,
            'database' => $fullDbName,
            'db_user' => $fullDbUser,
            'admin_username' => $adminUser,
            'provider' => 'hostinger',
            'steps' => $steps,
            'notes' => [
                'Live POSMaster / LipSip files and database were not modified.',
                'DNS for ' . $fullDomain . ' should already point at this Hostinger account (same as other *.coditium.com sites).',
                'SSL is usually issued automatically by Hostinger for the new addon domain.',
            ],
        ];
        } catch (Throwable $e) {
            // If this run (or an incomplete prior shell) never got a working POS, remove the empty website
            // so the same subdomain can be used again without "already exists".
            $shouldRollback = $createdWebsiteThisRun || !$this->isCompleteHostingerPosSite($domainRoot);
            if ($shouldRollback && $api->websiteExists($fullDomain) && !$this->isCompleteHostingerPosSite($domainRoot)) {
                try {
                    $api->deleteWebsite($fullDomain);
                } catch (Throwable $rollbackError) {
                    throw new RuntimeException(
                        $e->getMessage()
                        . ' Also failed to remove empty website '
                        . $fullDomain
                        . ': '
                        . $rollbackError->getMessage()
                        . ' Delete it in hPanel, then retry.'
                    );
                }
            }

            // Drop orphan DB created in this run so retry does not hit stale credentials.
            if (!empty($createdDatabaseThisRun) && !empty($fullDbName) && !$this->isProtectedHostingerDatabase($fullDbName)) {
                try {
                    if ($api->databaseExists($username, $fullDbName)) {
                        $api->deleteDatabase($username, $fullDbName);
                    }
                } catch (Throwable $dbRollbackError) {
                    throw new RuntimeException(
                        $e->getMessage()
                        . ' Also failed to remove orphan database '
                        . $fullDbName
                        . ': '
                        . $dbRollbackError->getMessage()
                        . ' Delete it in hPanel, then retry.',
                        0,
                        $e
                    );
                }
            }

            $extra = $shouldRollback
                ? ' The empty Hostinger website was removed so you can retry the same subdomain.'
                : '';
            throw new RuntimeException($e->getMessage() . $extra, 0, $e);
        }
    }

    protected function isProtectedHostingerDatabase(string $fullDbName): bool
    {
        $protected = [
            'u627902364_posmaster',
            'u627902364_poultry',
            'u627902364_pharmacy',
            'u627902364_MedicalStore',
            'u627902364_Shahzad',
            'u627902364_db_rms',
            'u627902364_ride',
        ];

        return in_array($fullDbName, $protected, true);
    }

    /**
     * Hostinger rejects weak/leaked DB passwords with HTTP 422 after the website is already created.
     * Validate up-front so we do not leave orphan empty domains.
     */
    protected function validateHostingerDbPassword(string $password): void
    {
        if (strlen($password) < 10) {
            throw new RuntimeException('Database password must be at least 10 characters.');
        }
        if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            throw new RuntimeException(
                'Database password must include uppercase, lowercase, and a number (Hostinger requirement).'
            );
        }
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            throw new RuntimeException('Database password must include at least one symbol (e.g. ! @ # $).');
        }

        // Skip slow breach lookup for the configured default New Setup password.
        $defaultPassword = (string) config('new_setup.default_db_password', '');
        if ($defaultPassword !== '' && hash_equals($defaultPassword, $password)) {
            return;
        }

        // Have I Been Pwned k-anonymity check (same class of filter Hostinger uses)
        try {
            $sha1 = strtoupper(sha1($password));
            $prefix = substr($sha1, 0, 5);
            $suffix = substr($sha1, 5);
            $response = \Illuminate\Support\Facades\Http::timeout(3)
                ->withHeaders(['Add-Padding' => 'true'])
                ->get('https://api.pwnedpasswords.com/range/' . $prefix);
            if ($response->successful()) {
                foreach (preg_split('/\R/', (string) $response->body()) ?: [] as $line) {
                    $parts = explode(':', trim($line));
                    if (isset($parts[0]) && strtoupper($parts[0]) === $suffix) {
                        throw new RuntimeException(
                            'That database password has appeared in a data leak. Choose a different, unique password.'
                        );
                    }
                }
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            // If the breach API is unreachable, continue — Hostinger will still enforce server-side.
        }
    }

    /**
     * True when POS files are present (not just Hostinger's default Coming Soon page).
     */
    protected function isCompleteHostingerPosSite(string $domainRoot, ?HostingerSshClient $ssh = null): bool
    {
        $ssh = $ssh ?: $this->hostingerSsh();

        if ($ssh->isLocalMode()) {
            if (is_file($domainRoot . '/artisan') && is_file($domainRoot . '/.env')) {
                return true;
            }
            // Symlinked layout
            if (is_file($domainRoot . '/public/index.php') && is_file($domainRoot . '/artisan')) {
                return true;
            }

            return false;
        }

        return $ssh->fileExists($domainRoot . '/artisan')
            && $ssh->fileExists($domainRoot . '/.env');
    }

    protected function hostingerDeployCode(
        HostingerApiClient $api,
        HostingerSshClient $ssh,
        string $username,
        string $fullDomain,
        string $domainRoot,
        string $gitRepo,
        string $gitBranch,
        bool $preserveClientData = false
    ): void {
        $uploadsStash = $preserveClientData
            ? $this->stashChildPublicUploads($ssh, $domainRoot)
            : null;

        try {
            if ($ssh->isLocalMode()) {
                // Hostinger Git deploy API often returns 500 on this account; copy from the master
                // site on the same server instead (proc_open/exec are disabled, so no shell git).
                @set_time_limit(0);
                $sourceRoot = base_path();
                if (!is_file($sourceRoot . DIRECTORY_SEPARATOR . 'artisan')) {
                    throw new RuntimeException('Master POSMaster files not found for local copy deploy.');
                }

                $publicHtml = $domainRoot . '/public_html';
                if (is_dir($publicHtml) || is_link($publicHtml) || is_file($publicHtml)) {
                    $ssh->deletePath($publicHtml);
                }

                $this->copyMasterApplicationTree($sourceRoot, $domainRoot, $preserveClientData);
                $this->publishPublicToPublicHtml($domainRoot);
            } else {
                // From a local PC: ship a tarball (includes vendor) instead of slow git clone + composer.
                @set_time_limit(0);
                $this->hostingerDeployCodeViaArchive($ssh, $domainRoot, $preserveClientData);
            }
        } finally {
            if ($uploadsStash !== null) {
                $this->restoreChildPublicUploads($ssh, $domainRoot, $uploadsStash);
            }
        }
    }

    /**
     * Package the local master tree and extract it on Hostinger over SCP/SSH.
     * Avoids remote git clone and composer install (the usual New Setup bottleneck).
     * When $preserveClientData is true (design refresh): overlay code only — never wipe
     * child .env / storage/app, and never touch MySQL.
     */
    protected function hostingerDeployCodeViaArchive(
        HostingerSshClient $ssh,
        string $domainRoot,
        bool $preserveClientData = false
    ): void {
        $sourceRoot = base_path();
        if (!is_file($sourceRoot . DIRECTORY_SEPARATOR . 'artisan')) {
            throw new RuntimeException('Master POSMaster files not found for archive deploy.');
        }
        if (!is_dir($sourceRoot . DIRECTORY_SEPARATOR . 'vendor')) {
            throw new RuntimeException(
                'Local vendor/ is missing. Run composer install once on this PC before New Setup.'
            );
        }

        $stamp = substr(sha1($domainRoot . microtime(true)), 0, 10);
        $localTar = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'posmaster_deploy_' . $stamp . '.tar.gz';
        $remoteTar = '/tmp/posmaster_deploy_' . $stamp . '.tar.gz';

        $excludes = [
            '.git',
            '.secrets',
            'node_modules',
            'public_html',
            '.idea',
            '.vscode',
            '.env',
            './.env',
            'storage/logs',
            'storage/framework/cache',
            'storage/framework/sessions',
            'storage/framework/views',
            'bootstrap/cache',
        ];
        if ($preserveClientData) {
            $excludes[] = 'storage/app';
            $excludes[] = 'public/uploads';
            $excludes[] = 'public/uploads/*';
        }

        $cmd = ['tar', '-czf', $localTar, '-C', $sourceRoot];
        foreach ($excludes as $exclude) {
            $cmd[] = '--exclude=' . $exclude;
        }
        $cmd[] = '.';

        $this->runLocalProcess($cmd, 300, 'TAR');

        try {
            $ssh->uploadFile($localTar, $remoteTar, 600);

            if ($preserveClientData) {
                // Design refresh: stage + rsync overlay. Never delete .env or storage/app.
                $script = <<<'BASH'
set -euo pipefail
DOMAIN_ROOT=__DOMAIN_ROOT__
REMOTE_TAR=__REMOTE_TAR__
STAMP=__STAMP__
ENV_BAK="/tmp/posmaster_refresh_env_${STAMP}"
STAGING="/tmp/posmaster_refresh_stage_${STAMP}"

mkdir -p "$DOMAIN_ROOT"
cd "$DOMAIN_ROOT"

if [ ! -f .env ]; then
  echo "MISSING_CHILD_ENV"
  exit 1
fi
cp -a .env "$ENV_BAK"

rm -rf "$STAGING"
mkdir -p "$STAGING"
tar -xzf "$REMOTE_TAR" -C "$STAGING"
rm -f "$REMOTE_TAR"

# Never allow a master .env (or cached config) to land on the child.
rm -f "$STAGING/.env" "$STAGING/.env.*" || true
rm -rf "$STAGING/bootstrap/cache"
mkdir -p "$STAGING/bootstrap/cache"
rm -rf "$STAGING/storage/app" || true
rm -rf "$STAGING/public/uploads" || true

if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete \
    --exclude '.env' \
    --exclude '.env.*' \
    --exclude 'storage/app' \
    --exclude 'storage/app/***' \
    --exclude 'public/uploads' \
    --exclude 'public/uploads/***' \
    --exclude 'public_html' \
    --exclude 'public_html/***' \
    --exclude '_panel_public_html_bak' \
    --exclude '_panel_public_html_bak/***' \
    "$STAGING"/ "$DOMAIN_ROOT"/
else
  # Fallback without rsync: replace code dirs only; keep .env, storage/app, and images.
  UPLOADS_BAK="/tmp/posmaster_refresh_uploads_${STAMP}"
  rm -rf "$UPLOADS_BAK"
  if [ -d "$DOMAIN_ROOT/public/uploads" ]; then
    cp -a "$DOMAIN_ROOT/public/uploads" "$UPLOADS_BAK"
  elif [ -d "$DOMAIN_ROOT/public_html/uploads" ]; then
    cp -a "$DOMAIN_ROOT/public_html/uploads" "$UPLOADS_BAK"
  fi
  for item in app bootstrap config css database img public resources routes scripts vendor \
      artisan composer.json composer.lock package.json vite.config.js phpunit.xml \
      .editorconfig .gitignore .user.ini web.config favicon.ico
  do
    if [ -e "$STAGING/$item" ] || [ -L "$STAGING/$item" ]; then
      rm -rf "$DOMAIN_ROOT/$item"
      cp -a "$STAGING/$item" "$DOMAIN_ROOT/$item"
    fi
  done
  if [ -d "$UPLOADS_BAK" ]; then
    rm -rf "$DOMAIN_ROOT/public/uploads"
    mkdir -p "$DOMAIN_ROOT/public"
    cp -a "$UPLOADS_BAK" "$DOMAIN_ROOT/public/uploads"
    rm -rf "$UPLOADS_BAK"
  fi
fi

# Force original child .env back (DB settings must not change).
cp -a "$ENV_BAK" "$DOMAIN_ROOT/.env"
rm -f "$ENV_BAK"
rm -rf "$STAGING"

# Never keep master's framework/file caches on the child (ActiveDatabase leak).
rm -rf storage/framework/cache storage/framework/sessions storage/framework/views
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
find bootstrap/cache -mindepth 1 ! -name .gitignore ! -name packages.php ! -name services.php -exec rm -rf {} + >/dev/null 2>&1 || true
chmod -R ug+rwx storage bootstrap/cache || true

# Hostinger cannot symlink; publish a real public_html from public/
rm -rf public_html
mkdir -p public_html
if command -v rsync >/dev/null 2>&1; then
  rsync -a public/ public_html/
else
  cp -a public/. public_html/
fi

echo DEPLOY_OK
BASH;
            } else {
                $script = <<<'BASH'
set -euo pipefail
DOMAIN_ROOT=__DOMAIN_ROOT__
REMOTE_TAR=__REMOTE_TAR__

mkdir -p "$DOMAIN_ROOT"
cd "$DOMAIN_ROOT"

if [ -d public_html ] && [ ! -L public_html ]; then
  rm -rf _panel_public_html_bak
  mv public_html _panel_public_html_bak || true
fi

# Clear previous app files but keep panel backups
find . -mindepth 1 -maxdepth 1 ! -name '_panel_public_html_bak' -exec rm -rf {} +

tar -xzf "$REMOTE_TAR" -C "$DOMAIN_ROOT"
rm -f "$REMOTE_TAR"
rm -f .env || true

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache || true

# Hostinger cannot symlink; publish a real public_html from public/
rm -rf public_html
mkdir -p public_html
if command -v rsync >/dev/null 2>&1; then
  rsync -a public/ public_html/
else
  cp -a public/. public_html/
fi

echo DEPLOY_OK
BASH;
            }

            $script = str_replace(
                ['__DOMAIN_ROOT__', '__REMOTE_TAR__', '__STAMP__'],
                [$domainRoot, $remoteTar, $stamp],
                $script
            );
            $remoteScript = '/tmp/posmaster_extract_' . $stamp . '.sh';
            $ssh->uploadString($remoteScript, $script);
            $out = $ssh->run('bash ' . escapeshellarg($remoteScript) . '; rm -f ' . escapeshellarg($remoteScript), 300);
            if (str_contains($out, 'MISSING_CHILD_ENV')) {
                throw new RuntimeException('Child .env missing — design refresh aborted to protect database settings.');
            }
            if (!str_contains($out, 'DEPLOY_OK')) {
                throw new RuntimeException('Hostinger archive deploy did not complete cleanly: ' . trim($out));
            }
        } finally {
            @unlink($localTar);
        }
    }

    /**
     * @param  list<string>  $cmd
     */
    protected function runLocalProcess(array $cmd, int $timeoutSeconds, string $label): void
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException("{$label} requires proc_open on this PHP.");
        }

        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($cmd, $descriptor, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException("Unable to start {$label} process.");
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
                throw new RuntimeException("{$label} timed out.");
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
            throw new RuntimeException("{$label} failed: " . ($detail !== '' ? $detail : "exit {$code}"));
        }
    }

    /**
     * After git clones into public_html, move Laravel to domain root and publish public/ as a real public_html
     * (Hostinger PHP disables symlink()).
     */
    protected function restructureLaravelDocumentRoot(string $domainRoot): void
    {
        $publicHtml = $domainRoot . '/public_html';
        if (!is_dir($publicHtml . '/artisan') && !is_file($publicHtml . '/artisan')) {
            // Already restructured, or unexpected layout
            if (is_file($domainRoot . '/artisan') && is_dir($domainRoot . '/public')) {
                $this->publishPublicToPublicHtml($domainRoot);

                return;
            }
            throw new RuntimeException('Git deploy did not place Laravel files in public_html.');
        }

        $skip = ['.', '..'];
        $items = scandir($publicHtml);
        if ($items === false) {
            throw new RuntimeException('Unable to read public_html after git deploy.');
        }
        foreach ($items as $item) {
            if (in_array($item, $skip, true)) {
                continue;
            }
            $from = $publicHtml . '/' . $item;
            $to = $domainRoot . '/' . $item;
            if (file_exists($to)) {
                $this->hostingerSsh()->deletePath($to);
            }
            if (!@rename($from, $to)) {
                throw new RuntimeException('Failed moving ' . $item . ' out of public_html.');
            }
        }
        @rmdir($publicHtml);
        $this->publishPublicToPublicHtml($domainRoot);
    }

    /**
     * Connection keys that must stay identical across a code refresh.
     */
    protected function childConnectionFingerprint(string $envContents): string
    {
        $keys = [
            'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
            'LOCAL_DB_HOST', 'LOCAL_DB_PORT', 'LOCAL_DB_DATABASE', 'LOCAL_DB_USERNAME', 'LOCAL_DB_PASSWORD',
            'SYSTEM_DB_HOST', 'SYSTEM_DB_PORT', 'SYSTEM_DB_DATABASE', 'SYSTEM_DB_USERNAME', 'SYSTEM_DB_PASSWORD',
        ];
        $parts = [];
        foreach ($keys as $key) {
            $parts[] = $key . '=' . $this->readEnvKey($envContents, $key);
        }

        return sha1(implode("\n", $parts));
    }

    /**
     * Hash of the child images folder so refresh can prove it was not replaced.
     */
    protected function childUploadsFingerprint(HostingerSshClient $ssh, string $domainRoot): string
    {
        $domainRoot = rtrim(str_replace('\\', '/', $domainRoot), '/');
        $root = $domainRoot . '/public/uploads';
        if (!$ssh->directoryExists($root) && $ssh->directoryExists($domainRoot . '/public_html/uploads')) {
            $root = $domainRoot . '/public_html/uploads';
        }
        if (!$ssh->directoryExists($root)) {
            return sha1('missing');
        }

        if ($ssh->isLocalMode()) {
            return $this->hashLocalDirectory($root);
        }

        try {
            $out = $ssh->run(
                'cd ' . escapeshellarg($root)
                . ' && find . -type f -print0 | sort -z | xargs -0 md5sum 2>/dev/null | md5sum',
                120
            );

            return trim($out) !== '' ? trim($out) : sha1('empty');
        } catch (Throwable $e) {
            report($e);

            return sha1('unreadable');
        }
    }

    protected function hashLocalDirectory(string $root): string
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $rows = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($path, strlen($root)), '/');
            $rows[] = $relative . '|' . $file->getSize() . '|' . md5_file($file->getPathname());
        }
        sort($rows);

        return sha1(implode("\n", $rows));
    }

    /**
     * Replace public/ from master without touching the child's uploads folder.
     */
    protected function replacePublicPreservingUploads(string $from, string $to): void
    {
        $from = rtrim(str_replace('\\', '/', $from), '/');
        $to = rtrim(str_replace('\\', '/', $to), '/');
        if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
            throw new RuntimeException('Could not create child public directory.');
        }

        foreach (scandir($to) ?: [] as $item) {
            if ($item === '.' || $item === '..' || $item === 'uploads') {
                continue;
            }
            $this->hostingerSsh()->deletePath($to . '/' . $item);
        }

        foreach (scandir($from) ?: [] as $item) {
            if ($item === '.' || $item === '..' || $item === 'uploads') {
                continue;
            }
            $src = $from . '/' . $item;
            $dst = $to . '/' . $item;
            if (is_dir($src)) {
                $this->copyDirectory($src, $dst);
            } elseif (!@copy($src, $dst)) {
                throw new RuntimeException('Could not copy public file: ' . $src);
            }
        }
    }

    /**
     * Copy child public/uploads aside before a design refresh replaces public/.
     */
    protected function stashChildPublicUploads(HostingerSshClient $ssh, string $domainRoot): ?string
    {
        $domainRoot = rtrim(str_replace('\\', '/', $domainRoot), '/');
        $source = null;
        foreach ([$domainRoot . '/public/uploads', $domainRoot . '/public_html/uploads'] as $candidate) {
            if ($ssh->directoryExists($candidate)) {
                $source = $candidate;
                break;
            }
        }
        if ($source === null) {
            return null;
        }

        $stash = $domainRoot . '/storage/app/_refresh_uploads_bak';
        $ssh->deletePath($stash);
        $ssh->ensureDirs([$domainRoot . '/storage/app']);

        if ($ssh->isLocalMode()) {
            $this->copyDirectory($source, $stash);

            return $stash;
        }

        $ssh->run(
            'mkdir -p ' . escapeshellarg(dirname($stash))
            . ' && cp -a ' . escapeshellarg($source) . ' ' . escapeshellarg($stash),
            180
        );

        return $stash;
    }

    /**
     * Put the child's product/category images back after master public/ is copied.
     */
    protected function restoreChildPublicUploads(HostingerSshClient $ssh, string $domainRoot, string $stash): void
    {
        $domainRoot = rtrim(str_replace('\\', '/', $domainRoot), '/');
        $stash = rtrim(str_replace('\\', '/', $stash), '/');
        if (!$ssh->directoryExists($stash)) {
            return;
        }

        foreach ([$domainRoot . '/public/uploads', $domainRoot . '/public_html/uploads'] as $target) {
            $ssh->ensureDirs([dirname($target)]);
            if ($ssh->isLocalMode()) {
                $this->copyDirectory($stash, $target);
                continue;
            }
            $ssh->run(
                'mkdir -p ' . escapeshellarg($target)
                . ' && cp -a ' . escapeshellarg($stash) . '/. ' . escapeshellarg($target) . '/',
                180
            );
        }

        $ssh->deletePath($stash);
    }

    protected function publishPublicToPublicHtml(string $domainRoot): void
    {
        $public = $domainRoot . '/public';
        $publicHtml = $domainRoot . '/public_html';
        if (!is_dir($public)) {
            throw new RuntimeException('Laravel public/ folder missing after deploy.');
        }
        if (is_link($publicHtml) || is_file($publicHtml)) {
            @unlink($publicHtml);
        }
        if (is_dir($publicHtml)) {
            $this->hostingerSsh()->deletePath($publicHtml);
        }
        if (!@mkdir($publicHtml, 0755, true) && !is_dir($publicHtml)) {
            throw new RuntimeException('Could not create public_html directory.');
        }
        $this->copyDirectory($public, $publicHtml);
    }

    protected function copyDirectory(string $src, string $dst): void
    {
        if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
            throw new RuntimeException('Could not create directory: ' . $dst);
        }
        $items = scandir($src);
        if ($items === false) {
            throw new RuntimeException('Could not read directory: ' . $src);
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $src . '/' . $item;
            $to = $dst . '/' . $item;
            if (is_dir($from)) {
                $this->copyDirectory($from, $to);
            } else {
                if (!@copy($from, $to)) {
                    throw new RuntimeException('Could not copy file: ' . $from);
                }
            }
        }
    }

    /**
     * Copy the running master POSMaster tree onto a new Hostinger domain root.
     * Skips secrets, VCS, and volatile cache/log files. Vendor is copied so composer is not required.
     * When $preserveClientData is true, keep the child's storage/app uploads (and never touch .env).
     */
    protected function copyMasterApplicationTree(
        string $sourceRoot,
        string $domainRoot,
        bool $preserveClientData = false
    ): void {
        $sourceRoot = rtrim(str_replace('\\', '/', $sourceRoot), '/');
        $domainRoot = rtrim(str_replace('\\', '/', $domainRoot), '/');
        if (!is_dir($domainRoot) && !@mkdir($domainRoot, 0755, true) && !is_dir($domainRoot)) {
            throw new RuntimeException('Could not create domain root: ' . $domainRoot);
        }

        $excludeTop = [
            '.env' => true,
            '.git' => true,
            '.secrets' => true,
            'node_modules' => true,
            'public_html' => true,
            '.idea' => true,
            '.vscode' => true,
        ];

        $items = scandir($sourceRoot);
        if ($items === false) {
            throw new RuntimeException('Could not read master application root.');
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || isset($excludeTop[$item])) {
                continue;
            }
            $from = $sourceRoot . '/' . $item;
            $to = $domainRoot . '/' . $item;
            if (is_dir($from)) {
                if ($item === 'storage' && $preserveClientData) {
                    // Design refresh: keep child uploads only. Never copy master's
                    // framework cache/sessions (ActiveDatabase profile cache was leaking
                    // posmaster DB credentials onto children).
                    $this->preserveChildStorageForRefresh($to);
                    continue;
                }
                if ($item === 'public' && $preserveClientData) {
                    // Replace public code/assets only. Never delete or overwrite child images.
                    $this->replacePublicPreservingUploads($from, $to);
                    continue;
                }
                if (is_dir($to) || is_file($to) || is_link($to)) {
                    $this->hostingerSsh()->deletePath($to);
                }
                if ($item === 'storage') {
                    $this->copyStorageSkeleton($from, $to, false);
                    continue;
                }
                if ($item === 'bootstrap') {
                    $this->copyBootstrapForDeploy($from, $to);
                    continue;
                }
                $this->copyDirectory($from, $to);
            } else {
                // Never overwrite child .env even if exclude list is bypassed.
                if ($preserveClientData && ($item === '.env' || str_starts_with($item, '.env.'))) {
                    continue;
                }
                if (is_dir($to)) {
                    $this->hostingerSsh()->deletePath($to);
                }
                if (!@copy($from, $to)) {
                    throw new RuntimeException('Could not copy file: ' . $from);
                }
            }
        }

        $this->hostingerSsh()->ensureDirs([
            $domainRoot . '/storage/framework/cache',
            $domainRoot . '/storage/framework/cache/data',
            $domainRoot . '/storage/framework/sessions',
            $domainRoot . '/storage/framework/views',
            $domainRoot . '/storage/logs',
            $domainRoot . '/storage/app/public',
            $domainRoot . '/bootstrap/cache',
        ]);

        if ($preserveClientData) {
            // Belt-and-suspenders: if a master .env was somehow copied, remove it.
            // Caller restores the snapshot afterward.
            foreach (['.env.backup', '.env.bak', '.env.copy'] as $envJunk) {
                $junk = $domainRoot . '/' . $envJunk;
                if (is_file($junk)) {
                    @unlink($junk);
                }
            }
        }
    }

    /**
     * Keep child storage/app uploads; recreate empty framework cache dirs.
     * Do not copy any files from the master's storage tree.
     */
    protected function preserveChildStorageForRefresh(string $childStorageRoot): void
    {
        $childStorageRoot = rtrim(str_replace('\\', '/', $childStorageRoot), '/');
        if (!is_dir($childStorageRoot) && !@mkdir($childStorageRoot, 0755, true) && !is_dir($childStorageRoot)) {
            throw new RuntimeException('Could not create child storage directory.');
        }

        // Wipe volatile dirs that may contain master's ActiveDatabase / config cache.
        foreach ([
            $childStorageRoot . '/framework/cache',
            $childStorageRoot . '/framework/sessions',
            $childStorageRoot . '/framework/views',
            $childStorageRoot . '/logs',
        ] as $volatile) {
            $this->deleteDirectoryContents($volatile);
            if (!is_dir($volatile) && !@mkdir($volatile, 0755, true) && !is_dir($volatile)) {
                throw new RuntimeException('Could not recreate storage dir: ' . $volatile);
            }
        }

        $cacheData = $childStorageRoot . '/framework/cache/data';
        if (!is_dir($cacheData) && !@mkdir($cacheData, 0755, true) && !is_dir($cacheData)) {
            throw new RuntimeException('Could not recreate storage/framework/cache/data.');
        }

        foreach ([
            $childStorageRoot . '/app',
            $childStorageRoot . '/app/public',
            $childStorageRoot . '/framework',
        ] as $keep) {
            if (!is_dir($keep) && !@mkdir($keep, 0755, true) && !is_dir($keep)) {
                throw new RuntimeException('Could not ensure storage path: ' . $keep);
            }
        }
    }

    protected function deleteDirectoryContents(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.gitignore') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->deleteDirectoryContents($path);
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
    }

    protected function copyStorageSkeleton(string $src, string $dst, bool $preserveApp = false): void
    {
        if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
            throw new RuntimeException('Could not create storage directory.');
        }
        $items = scandir($src);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $src . '/' . $item;
            $to = $dst . '/' . $item;

            // Keep child uploads/public files when refreshing from master.
            if ($preserveApp && $item === 'app') {
                if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
                    throw new RuntimeException('Could not create storage/app directory.');
                }
                if (!is_dir($to . '/public') && !@mkdir($to . '/public', 0755, true) && !is_dir($to . '/public')) {
                    throw new RuntimeException('Could not create storage/app/public directory.');
                }
                continue;
            }

            if (!is_dir($from)) {
                // Keep .gitignore placeholders; skip log/cache payloads
                if (str_ends_with($item, '.log') || $item === 'laravel.log') {
                    continue;
                }
                if (!@copy($from, $to)) {
                    throw new RuntimeException('Could not copy storage file: ' . $from);
                }
                continue;
            }
            // Recreate framework/cache/sessions/views/logs as empty-ish trees
            if (in_array($item, ['logs', 'cache', 'sessions', 'views'], true)
                || str_contains($from, '/framework/cache')
                || str_contains($from, '/framework/sessions')
                || str_contains($from, '/framework/views')
                || str_contains($from, '/logs')
            ) {
                $this->copyStorageSkeleton($from, $to, false);
                continue;
            }
            $this->copyDirectory($from, $to);
        }
    }

    protected function copyBootstrapForDeploy(string $src, string $dst): void
    {
        $this->copyDirectory($src, $dst);
        $cacheDir = $dst . '/cache';
        if (!is_dir($cacheDir)) {
            return;
        }
        foreach (scandir($cacheDir) ?: [] as $item) {
            if ($item === '.' || $item === '..' || $item === '.gitignore') {
                continue;
            }
            $path = $cacheDir . '/' . $item;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Remove volatile cache/session/view files on the child (local or remote).
     * Keeps bootstrap/cache/packages.php and services.php when present.
     */
    protected function wipeChildVolatileCaches(HostingerSshClient $ssh, string $domainRoot): void
    {
        $frameworkPaths = [
            $domainRoot . '/storage/framework/cache',
            $domainRoot . '/storage/framework/cache/data',
            $domainRoot . '/storage/framework/sessions',
            $domainRoot . '/storage/framework/views',
        ];
        $bootstrapCache = $domainRoot . '/bootstrap/cache';

        if ($ssh->isLocalMode()) {
            foreach ($frameworkPaths as $dir) {
                $this->deleteDirectoryContents($dir);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
            }
            if (is_dir($bootstrapCache)) {
                foreach (scandir($bootstrapCache) ?: [] as $item) {
                    if (in_array($item, ['.', '..', '.gitignore', 'packages.php', 'services.php'], true)) {
                        continue;
                    }
                    $path = $bootstrapCache . '/' . $item;
                    if (is_file($path) || is_link($path)) {
                        @unlink($path);
                    } elseif (is_dir($path)) {
                        $this->deleteDirectoryContents($path);
                        @rmdir($path);
                    }
                }
            }

            return;
        }

        $cmds = [];
        foreach ($frameworkPaths as $dir) {
            $cmds[] = 'mkdir -p ' . $this->bashQuote($dir);
            $cmds[] = 'find ' . $this->bashQuote($dir) . ' -mindepth 1 ! -name .gitignore -exec rm -rf {} + >/dev/null 2>&1 || true';
        }
        $cmds[] = 'mkdir -p ' . $this->bashQuote($bootstrapCache);
        $cmds[] = 'find ' . $this->bashQuote($bootstrapCache)
            . ' -mindepth 1 ! -name .gitignore ! -name packages.php ! -name services.php -exec rm -rf {} + >/dev/null 2>&1 || true';
        $ssh->run('bash -lc ' . $this->bashQuote(implode(' ; ', $cmds)), 180);
    }

    /**
     * Clear compiled/config caches on a child site after design refresh.
     * Avoids a stale config.php from master pointing the child at the wrong database.
     */
    protected function clearChildLaravelCaches(HostingerSshClient $ssh, string $domainRoot): void
    {
        if ($ssh->isLocalMode()) {
            $cacheDir = $domainRoot . '/bootstrap/cache';
            if (is_dir($cacheDir)) {
                foreach (scandir($cacheDir) ?: [] as $item) {
                    if ($item === '.' || $item === '..' || $item === '.gitignore') {
                        continue;
                    }
                    // Keep package discovery manifests; drop cached config/routes dumps that embed env.
                    if (in_array($item, ['packages.php', 'services.php'], true)) {
                        continue;
                    }
                    $path = $cacheDir . '/' . $item;
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }
            }
            $this->wipeChildVolatileCaches($ssh, $domainRoot);

            return;
        }

        $post = 'cd ' . $this->bashQuote($domainRoot)
            . ' && rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php >/dev/null 2>&1 || true'
            . ' && find storage/framework/cache storage/framework/sessions storage/framework/views -mindepth 1 ! -name .gitignore -exec rm -rf {} + >/dev/null 2>&1 || true'
            . ' && php artisan config:clear >/dev/null 2>&1 || true'
            . ' && php artisan route:clear >/dev/null 2>&1 || true'
            . ' && php artisan view:clear >/dev/null 2>&1 || true'
            . ' && php artisan cache:clear >/dev/null 2>&1 || true';
        $ssh->run('bash -lc ' . $this->bashQuote($post), 180);
    }

    /**
     * Force the child's configuration_profiles (and users.project_name) to the
     * database named in the preserved child .env — never posmaster/master.
     *
     * @return array{ok:bool,database?:string,error?:string}
     */
    protected function lockChildDatabaseProfilesToEnv(string $envSnapshot, string $subdomain): array
    {
        $dbHost = $this->readEnvKey($envSnapshot, 'DB_HOST') ?: '127.0.0.1';
        $dbPort = $this->readEnvKey($envSnapshot, 'DB_PORT') ?: '3306';
        $dbName = $this->readEnvKey($envSnapshot, 'DB_DATABASE');
        $dbUser = $this->readEnvKey($envSnapshot, 'DB_USERNAME');
        $dbPass = $this->readEnvKey($envSnapshot, 'DB_PASSWORD');

        if ($dbName === '' || $dbUser === '') {
            return ['ok' => false, 'error' => 'Child .env is missing DB_DATABASE/DB_USERNAME.'];
        }

        // Refuse to lock a child onto the master database name.
        $masterDb = trim((string) config('database.connections.mysql.database', ''));
        if ($masterDb !== '' && strcasecmp($dbName, $masterDb) === 0) {
            return [
                'ok' => false,
                'error' => "Child .env already points at master database [{$masterDb}]; fix the child .env first.",
            ];
        }
        if (stripos($dbName, 'posmaster') !== false && strcasecmp($subdomain, 'posmaster') !== 0) {
            return [
                'ok' => false,
                'error' => "Child .env DB_DATABASE [{$dbName}] looks like the master DB.",
            ];
        }

        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
            $pdo = new \PDO($dsn, $dbUser, $dbPass, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 15,
            ]);

            $hasProfiles = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = " . $pdo->quote($dbName) . "
                   AND table_name = 'configuration_profiles'"
            )->fetchColumn();

            if ($hasProfiles > 0) {
                $profileName = ucfirst($subdomain);
                $stmt = $pdo->prepare(
                    'UPDATE configuration_profiles
                     SET db_host = ?, db_port = ?, db_database = ?, db_username = ?, db_password = ?, updated_date = NOW()'
                );
                $stmt->execute([$dbHost, $dbPort, $dbName, $dbUser, $dbPass]);

                // Ensure one active profile for this child project.
                $pdo->exec('UPDATE configuration_profiles SET is_active = 0');
                $exists = (int) $pdo->query(
                    'SELECT COUNT(*) FROM configuration_profiles WHERE profile_name = ' . $pdo->quote($profileName)
                )->fetchColumn();
                if ($exists > 0) {
                    $pdo->prepare(
                        'UPDATE configuration_profiles
                         SET is_active = 1, db_host = ?, db_port = ?, db_database = ?, db_username = ?, db_password = ?, updated_date = NOW()
                         WHERE profile_name = ?'
                    )->execute([$dbHost, $dbPort, $dbName, $dbUser, $dbPass, $profileName]);
                } else {
                    $firstUid = (int) $pdo->query('SELECT uid FROM configuration_profiles ORDER BY uid ASC LIMIT 1')->fetchColumn();
                    if ($firstUid > 0) {
                        $pdo->prepare(
                            'UPDATE configuration_profiles
                             SET profile_name = ?, is_active = 1, db_host = ?, db_port = ?, db_database = ?, db_username = ?, db_password = ?, updated_date = NOW()
                             WHERE uid = ?'
                        )->execute([$profileName, $dbHost, $dbPort, $dbName, $dbUser, $dbPass, $firstUid]);
                    }
                }

                // Any profile still referencing posmaster gets forced back to this child DB and deactivated.
                $pdo->prepare(
                    "UPDATE configuration_profiles
                     SET db_host = ?, db_port = ?, db_database = ?, db_username = ?, db_password = ?, is_active = 0, updated_date = NOW()
                     WHERE (db_database LIKE '%posmaster%' OR db_username LIKE '%posmaster%')
                       AND profile_name <> ?"
                )->execute([$dbHost, $dbPort, $dbName, $dbUser, $dbPass, $profileName]);
            }

            $hasProjectName = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = " . $pdo->quote($dbName) . "
                   AND table_name = 'users' AND column_name = 'project_name'"
            )->fetchColumn();
            if ($hasProjectName > 0) {
                $profileName = ucfirst($subdomain);
                $pdo->prepare(
                    "UPDATE users
                     SET project_name = ?
                     WHERE project_name IS NULL
                        OR project_name = ''
                        OR project_name IN ('Default', 'Default Configuration', 'LipSip', 'posmaster', 'POSMaster', 'poultry')"
                )->execute([$profileName]);
            }

            return ['ok' => true, 'database' => $dbName];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function readEnvKey(string $envContents, string $key): string
    {
        $pattern = '/^\s*' . preg_quote($key, '/') . '\s*=\s*(.*)$/m';
        if (!preg_match($pattern, $envContents, $m)) {
            return '';
        }
        $value = trim($m[1]);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        return trim($value);
    }

    /**
     * True when the Hostinger MySQL database already has user tables (not empty/new).
     * If the probe fails, returns true so Create will not wipe an unknown database.
     */
    protected function hostingerDatabaseHasTables(
        HostingerSshClient $ssh,
        string $dbName,
        string $dbUser,
        string $dbPassword,
        string $host,
        int $port
    ): bool {
        try {
            $probeHost = $ssh->isLocalMode() ? '127.0.0.1' : $host;
            $probePort = $ssh->isLocalMode() ? 3306 : $port;
            $dsn = "mysql:host={$probeHost};port={$probePort};dbname={$dbName};charset=utf8mb4";
            $pdo = new \PDO($dsn, $dbUser, $dbPassword, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 15,
            ]);
            $count = (int) $pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $pdo->quote($dbName)
            )->fetchColumn();

            return $count > 0;
        } catch (Throwable $e) {
            return true;
        }
    }

    /**
     * @param  array<string,string>  $overrides
     */
    protected function buildHostingerEnvContent(array $overrides): string
    {
        $sourceEnv = base_path('.env');
        $lines = is_file($sourceEnv) ? file($sourceEnv, FILE_IGNORE_NEW_LINES) : [];
        if ($lines === false) {
            $lines = [];
        }

        // Never copy master provisioning secrets into client site .env
        $masterOnlyDefaults = [
            'NEW_SETUP_ENABLED' => 'false',
            'NEW_SETUP_HOSTINGER_API_TOKEN' => '',
            'NEW_SETUP_HOSTINGER_LOCAL' => 'false',
            'NEW_SETUP_HOSTINGER_MCP_BRIDGE' => 'false',
            'NEW_SETUP_HOSTINGER_SSH_KEY' => '',
            'NEW_SETUP_PLESK_PASSWORD' => '',
            'NEW_SETUP_FTP_PASSWORD' => '',
        ];
        $map = array_merge($masterOnlyDefaults, $overrides);
        $out = [];
        $seen = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $m)) {
                $key = $m[1];
                if (array_key_exists($key, $map)) {
                    $out[] = $key . '=' . $this->envValue($map[$key]);
                    $seen[$key] = true;
                    continue;
                }
            }
            $out[] = $line;
        }

        foreach ($map as $key => $value) {
            if (!isset($seen[$key])) {
                $out[] = $key . '=' . $this->envValue($value);
            }
        }

        return implode("\n", $out) . "\n";
    }

    protected function importSqlIntoHostingerDatabase(
        HostingerSshClient $ssh,
        string $dbName,
        string $dbUser,
        string $dbPassword,
        string $sql,
        string $externalHost,
        int $externalPort
    ): void {
        $pdoErrors = [];

        // 1) Prefer external MySQL host from this machine (after remote access grant).
        foreach (array_unique([$externalHost, 'srv547.hstgr.io']) as $host) {
            if ($host === '' || $host === '127.0.0.1' || strcasecmp($host, 'localhost') === 0) {
                continue;
            }
            try {
                $this->execSqlViaPdo($host, $externalPort, $dbName, $dbUser, $dbPassword, $sql);
                return;
            } catch (Throwable $e) {
                $pdoErrors[] = "{$host}: " . $e->getMessage();
            }
        }

        // 2) Server-side PHP PDO to 127.0.0.1 — reliable on Hostinger.
        // Do NOT use mysql CLI: ~/.my.cnf overrides --defaults-extra-file and can force a dead user@::1.
        try {
            $this->importSqlViaRemotePhpPdo($ssh, $dbName, $dbUser, $dbPassword, $sql);
            return;
        } catch (Throwable $e2) {
            $pdoErrors[] = 'SSH PHP PDO: ' . $e2->getMessage();
        }

        // 3) Last resort: mysql CLI with --defaults-file (ignores ~/.my.cnf) + TCP 127.0.0.1
        try {
            $remoteSql = '/tmp/posmaster_schema_' . substr(sha1($dbName), 0, 10) . '.sql';
            $remoteCnf = '/tmp/posmaster_my_' . substr(sha1($dbName), 0, 10) . '.cnf';
            $ssh->uploadString($remoteSql, $sql);
            $cnf = "[client]\nhost=127.0.0.1\nport=3306\nuser={$dbUser}\npassword=\""
                . str_replace(['\\', '"'], ['\\\\', '\\"'], $dbPassword)
                . "\"\n";
            $ssh->uploadString($remoteCnf, $cnf);
            $safe = 'mysql --defaults-file=' . $this->bashQuote($remoteCnf)
                . ' --skip-sandbox --protocol=TCP '
                . $this->bashQuote($dbName)
                . ' < ' . $this->bashQuote($remoteSql)
                . '; ec=$?; rm -f ' . $this->bashQuote($remoteSql) . ' ' . $this->bashQuote($remoteCnf)
                . '; exit $ec';
            $ssh->run('bash -lc ' . $this->bashQuote($safe), 600);
            return;
        } catch (Throwable $e3) {
            $pdoErrors[] = 'SSH mysql CLI: ' . $e3->getMessage();
        }

        throw new RuntimeException(
            'Could not import schema into Hostinger database. '
            . implode(' | ', $pdoErrors)
        );
    }

    protected function execSqlViaPdo(
        string $host,
        int $port,
        string $dbName,
        string $dbUser,
        string $dbPassword,
        string $sql
    ): void {
        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPassword, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 30,
        ]);
        $parts = preg_split('/;\s*\n/', $sql) ?: [];
        foreach ($parts as $part) {
            $stmt = trim($part);
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            $pdo->exec($stmt);
        }
    }

    /**
     * Import SQL on the Hostinger box via PHP PDO (avoids broken mysql CLI / ~/.my.cnf).
     */
    protected function importSqlViaRemotePhpPdo(
        HostingerSshClient $ssh,
        string $dbName,
        string $dbUser,
        string $dbPassword,
        string $sql
    ): void {
        $id = substr(sha1($dbName . microtime(true)), 0, 10);
        $remoteSql = '/tmp/posmaster_schema_' . $id . '.sql';
        $remotePhp = '/tmp/posmaster_import_' . $id . '.php';
        $ssh->uploadString($remoteSql, $sql);

        $php = <<<'PHP'
<?php
declare(strict_types=1);
$host = '127.0.0.1';
$port = 3306;
$db = getenv('PM_DB') ?: '';
$user = getenv('PM_USER') ?: '';
$pass = getenv('PM_PASS') ?: '';
$sqlFile = getenv('PM_SQL') ?: '';
if ($db === '' || $user === '' || $sqlFile === '' || !is_file($sqlFile)) {
    fwrite(STDERR, "Missing import env/files\n");
    exit(2);
}
$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 60]
);
$sql = file_get_contents($sqlFile);
if ($sql === false) {
    fwrite(STDERR, "Cannot read SQL file\n");
    exit(3);
}
$parts = preg_split('/;\s*\n/', $sql) ?: [];
$n = 0;
foreach ($parts as $part) {
    $stmt = trim($part);
    if ($stmt === '' || str_starts_with($stmt, '--')) {
        continue;
    }
    $pdo->exec($stmt);
    $n++;
}
echo "imported_statements={$n}\n";
PHP;
        $ssh->uploadString($remotePhp, $php);

        $env = 'PM_DB=' . $this->bashQuote($dbName)
            . ' PM_USER=' . $this->bashQuote($dbUser)
            . ' PM_PASS=' . $this->bashQuote($dbPassword)
            . ' PM_SQL=' . $this->bashQuote($remoteSql);
        $cmd = $env . ' php ' . $this->bashQuote($remotePhp)
            . '; ec=$?; rm -f ' . $this->bashQuote($remoteSql) . ' ' . $this->bashQuote($remotePhp)
            . '; exit $ec';

        try {
            $ssh->run('bash -lc ' . $this->bashQuote($cmd), 600);
        } catch (Throwable $e) {
            throw new RuntimeException('Remote PHP PDO import failed: ' . $e->getMessage(), 0, $e);
        }
    }

    protected function bashQuote(string $value): string
    {
        return "'" . str_replace("'", "'\"'\"'", $value) . "'";
    }

    protected function seedBlankDatabaseViaHostinger(
        string $dbName,
        string $user,
        string $password,
        string $projectName,
        string $adminUser,
        string $adminPassword,
        string $externalHost,
        int $externalPort,
        ?HostingerSshClient $ssh = null
    ): void {
        $errors = [];

        // Prefer external host (remote access).
        foreach (array_unique([$externalHost, 'srv547.hstgr.io']) as $host) {
            if ($host === '' || $host === '127.0.0.1' || strcasecmp($host, 'localhost') === 0) {
                continue;
            }
            try {
                $dsn = "mysql:host={$host};port={$externalPort};dbname={$dbName};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 20,
                ]);
                $this->seedBlankDatabaseWithPdo($pdo, $projectName, $adminUser, $adminPassword);
                return;
            } catch (Throwable $e) {
                $errors[] = "{$host}: " . $e->getMessage();
            }
        }

        // Local app connection (when this machine already talks to Hostinger MySQL)
        try {
            $this->seedBlankDatabase($dbName, $user, $password, $projectName, $adminUser, $adminPassword);
            return;
        } catch (Throwable $e) {
            $errors[] = 'local: ' . $e->getMessage();
        }

        // Server-side PHP seed via SSH (same approach as schema import)
        if ($ssh !== null && !$ssh->isLocalMode()) {
            try {
                $this->seedBlankDatabaseViaRemotePhpPdo(
                    $ssh,
                    $dbName,
                    $user,
                    $password,
                    $projectName,
                    $adminUser,
                    $adminPassword
                );
                return;
            } catch (Throwable $e) {
                $errors[] = 'SSH PHP seed: ' . $e->getMessage();
            }
        }

        throw new RuntimeException(
            'Could not seed new Hostinger database. Detail: ' . implode(' | ', $errors)
        );
    }

    protected function seedBlankDatabaseViaRemotePhpPdo(
        HostingerSshClient $ssh,
        string $dbName,
        string $user,
        string $password,
        string $projectName,
        string $adminUser,
        string $adminPassword
    ): void {
        $id = substr(sha1($dbName . 'seed' . microtime(true)), 0, 10);
        $remotePhp = '/tmp/posmaster_seed_' . $id . '.php';
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT);
        $now = date('Y-m-d H:i:s');
        $emailLocal = 'admin@' . Str::slug($projectName, '') . '.local';
        $role = AppRoles::Software;

        $php = <<<'PHP'
<?php
declare(strict_types=1);
$host = '127.0.0.1';
$port = 3306;
$db = getenv('PM_DB') ?: '';
$user = getenv('PM_USER') ?: '';
$pass = getenv('PM_PASS') ?: '';
$project = getenv('PM_PROJECT') ?: 'POS';
$admin = getenv('PM_ADMIN') ?: 'Admin';
$hash = getenv('PM_HASH') ?: '';
$email = getenv('PM_EMAIL') ?: 'admin@local';
$role = getenv('PM_ROLE') ?: 'Software';
$now = getenv('PM_NOW') ?: date('Y-m-d H:i:s');
$pdo = new PDO("mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 30,
]);
$has = function (string $table) use ($pdo): bool {
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return $stmt && $stmt->fetchColumn() !== false;
};
if ($has('branches')) {
    $pdo->exec("INSERT INTO branches (branch_code, branch_name, address, city, contact_person, mobile_no, is_active, created_date)
        VALUES ('MAIN', 'Main Branch', 'Main Street', 'City', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ')');
}
if ($has('users')) {
    $stmt = $pdo->prepare('INSERT INTO users (user_name, full_name, password_hash, email, role_name, branch, is_active, created_date)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?)');
    $stmt->execute([$admin, $project . ' Admin', $hash, $email, $role, 'Main Branch', $now]);
    $userId = (int) $pdo->lastInsertId();
    if ($userId > 0 && $has('user_roles')) {
        $roleStmt = $pdo->prepare('INSERT INTO user_roles (user_uid, role_name, created_date) VALUES (?, ?, ?)');
        $roleStmt->execute([$userId, $role, $now]);
    }
}
if ($has('warehouses')) {
    $pdo->exec("INSERT INTO warehouses (warehouse_code, warehouse_name, location, contact_person, mobile_no, is_active, created_date)
        VALUES ('WH01', 'Main Warehouse', 'Main Branch', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ')');
}
if ($has('terminals')) {
    $pdo->exec("INSERT INTO terminals (terminal_code, terminal_name, location, is_active, created_date)
        VALUES ('T01', 'Terminal 1', 'Counter 1', 1, " . $pdo->quote($now) . ')');
}
if ($has('payment_methods')) {
    $stmt = $pdo->prepare('INSERT INTO payment_methods (payment_method_name, is_active) VALUES (?, 1)');
    foreach (['Cash', 'EasyPaisa', 'JazzCash', 'UPaisa', 'Bank', 'Credit Card', 'Bank Transfer', 'Mobile Payment'] as $method) {
        $stmt->execute([$method]);
    }
}
if ($has('product_units')) {
    $stmt = $pdo->prepare('INSERT INTO product_units (unit_code, unit_name, is_active) VALUES (?, ?, 1)');
    foreach ([['PC', 'Piece'], ['KG', 'Kilogram'], ['LTR', 'Liter'], ['BOX', 'Box']] as [$code, $name]) {
        $stmt->execute([$code, $name]);
    }
}
if ($has('product_categories')) {
    $pdo->exec("INSERT INTO product_categories (category_code, category_name, description, is_active, created_date)
        VALUES ('GEN', 'General', 'General Products', 1, " . $pdo->quote($now) . ')');
}
if ($has('configurations')) {
    $stmt = $pdo->prepare('INSERT INTO configurations (config_key, config_value) VALUES (?, ?)');
    foreach ([
        ['system.top_navbar_title', $project],
        ['system.print_slip_heading', $project],
        ['system.print_slip_phone', ''],
        ['system.print_slip_image', ''],
    ] as [$key, $value]) {
        try { $stmt->execute([$key, $value]); } catch (Throwable $e) {}
    }
}
echo "seed_ok\n";
PHP;
        $ssh->uploadString($remotePhp, $php);
        $env = 'PM_DB=' . $this->bashQuote($dbName)
            . ' PM_USER=' . $this->bashQuote($user)
            . ' PM_PASS=' . $this->bashQuote($password)
            . ' PM_PROJECT=' . $this->bashQuote($projectName)
            . ' PM_ADMIN=' . $this->bashQuote($adminUser)
            . ' PM_HASH=' . $this->bashQuote($hash)
            . ' PM_EMAIL=' . $this->bashQuote($emailLocal)
            . ' PM_ROLE=' . $this->bashQuote($role)
            . ' PM_NOW=' . $this->bashQuote($now);
        $cmd = $env . ' php ' . $this->bashQuote($remotePhp)
            . '; ec=$?; rm -f ' . $this->bashQuote($remotePhp)
            . '; exit $ec';
        $ssh->run('bash -lc ' . $this->bashQuote($cmd), 180);
    }

    protected function seedBlankDatabaseWithPdo(
        PDO $pdo,
        string $projectName,
        string $adminUser,
        string $adminPassword
    ): void {
        $now = date('Y-m-d H:i:s');
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT);

        $has = function (string $table) use ($pdo): bool {
            $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
            return $stmt && $stmt->fetchColumn() !== false;
        };

        if ($has('branches')) {
            $pdo->exec("INSERT INTO branches (branch_code, branch_name, address, city, contact_person, mobile_no, is_active, created_date)
                VALUES ('MAIN', 'Main Branch', 'Main Street', 'City', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ')');
        }

        if ($has('users')) {
            $stmt = $pdo->prepare('INSERT INTO users (user_name, full_name, password_hash, email, role_name, branch, is_active, created_date)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?)');
            $stmt->execute([
                $adminUser,
                $projectName . ' Admin',
                $hash,
                'admin@' . Str::slug($projectName, '') . '.local',
                AppRoles::Software,
                'Main Branch',
                $now,
            ]);
            $userId = (int) $pdo->lastInsertId();
            if ($userId > 0 && $has('user_roles')) {
                $role = $pdo->prepare('INSERT INTO user_roles (user_uid, role_name, created_date) VALUES (?, ?, ?)');
                $role->execute([$userId, AppRoles::Software, $now]);
            }
        }

        if ($has('warehouses')) {
            $pdo->exec("INSERT INTO warehouses (warehouse_code, warehouse_name, location, contact_person, mobile_no, is_active, created_date)
                VALUES ('WH01', 'Main Warehouse', 'Main Branch', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ')');
        }

        if ($has('terminals')) {
            $pdo->exec("INSERT INTO terminals (terminal_code, terminal_name, location, is_active, created_date)
                VALUES ('T01', 'Terminal 1', 'Counter 1', 1, " . $pdo->quote($now) . ')');
        }

        if ($has('payment_methods')) {
            foreach (['Cash', 'EasyPaisa', 'JazzCash', 'UPaisa', 'Bank', 'Credit Card', 'Bank Transfer', 'Mobile Payment'] as $method) {
                $stmt = $pdo->prepare('INSERT INTO payment_methods (payment_method_name, is_active) VALUES (?, 1)');
                $stmt->execute([$method]);
            }
        }

        if ($has('product_units')) {
            $units = [['PC', 'Piece'], ['KG', 'Kilogram'], ['LTR', 'Liter'], ['BOX', 'Box']];
            $stmt = $pdo->prepare('INSERT INTO product_units (unit_code, unit_name, is_active) VALUES (?, ?, 1)');
            foreach ($units as [$code, $name]) {
                $stmt->execute([$code, $name]);
            }
        }

        if ($has('product_categories')) {
            $pdo->exec("INSERT INTO product_categories (category_code, category_name, description, is_active, created_date)
                VALUES ('GEN', 'General', 'General Products', 1, " . $pdo->quote($now) . ')');
        }

        if ($has('configurations')) {
            $configs = [
                ['system.top_navbar_title', $projectName],
                ['system.print_slip_heading', $projectName],
                ['system.print_slip_phone', ''],
                ['system.print_slip_image', ''],
            ];
            $stmt = $pdo->prepare('INSERT INTO configurations (config_key, config_value) VALUES (?, ?)');
            foreach ($configs as [$key, $value]) {
                try {
                    $stmt->execute([$key, $value]);
                } catch (Throwable $e) {
                    // ignore duplicate / schema variance
                }
            }
        }
    }

    protected function validateNames(string $subdomain, string $dbName, string $projectName, string $adminUser): void
    {
        if ($projectName === '' || strlen($projectName) > 80) {
            throw new RuntimeException('Project name is required (max 80 characters).');
        }
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $subdomain) || strlen($subdomain) > 40) {
            throw new RuntimeException('Subdomain must be lowercase letters, numbers, and hyphens only.');
        }
        $reserved = array_map('strtolower', (array) config('new_setup.reserved_subdomains', []));
        if (in_array($subdomain, $reserved, true)) {
            throw new RuntimeException('That subdomain is reserved and cannot be used.');
        }
        if ($dbName === '' || strlen($dbName) < 3 || strlen($dbName) > 40) {
            throw new RuntimeException('Database name must be 3–40 letters, numbers, or underscores.');
        }
        if (strcasecmp($dbName, (string) config('database.connections.mysql.database')) === 0) {
            throw new RuntimeException('Database name cannot be the same as the live LipSip database.');
        }
        if ($adminUser === '' || strlen($adminUser) > 50) {
            throw new RuntimeException('Admin username is required.');
        }
    }

    protected function createDatabase(string $dbName): int
    {
        $webspaceId = (int) config('new_setup.webspace_id');
        $packet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<packet>'
            . '<database><add-db>'
            . '<webspace-id>' . $webspaceId . '</webspace-id>'
            . '<name>' . htmlspecialchars($dbName, ENT_XML1) . '</name>'
            . '<type>mysql</type>'
            . '</add-db></database>'
            . '</packet>';

        $res = $this->plesk->request($packet);
        if (!$res['ok'] || !$res['xml']) {
            throw new RuntimeException('Create database failed: ' . ($res['error'] ?: 'unknown'));
        }
        $this->plesk->assertOk($res['xml'], 'Create database');
        $id = (int) ($res['xml']->database->{'add-db'}->result->id ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Create database failed: missing database id.');
        }

        return $id;
    }

    protected function createDatabaseUser(int $dbId, string $login, string $password): void
    {
        $packet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<packet>'
            . '<database><add-db-user>'
            . '<db-id>' . $dbId . '</db-id>'
            . '<login>' . htmlspecialchars($login, ENT_XML1) . '</login>'
            . '<password>' . htmlspecialchars($password, ENT_XML1) . '</password>'
            . '</add-db-user></database>'
            . '</packet>';

        $res = $this->plesk->request($packet);
        if (!$res['ok'] || !$res['xml']) {
            throw new RuntimeException('Create database user failed: ' . ($res['error'] ?: 'unknown'));
        }
        $this->plesk->assertOk($res['xml'], 'Create database user');
    }

    protected function createSite(string $fullDomain, string $wwwRoot): void
    {
        $webspaceId = (int) config('new_setup.webspace_id');
        $ip = (string) config('new_setup.ip_address');

        $packet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<packet>'
            . '<site><add>'
            . '<gen_setup>'
            . '<name>' . htmlspecialchars($fullDomain, ENT_XML1) . '</name>'
            . '<webspace-id>' . $webspaceId . '</webspace-id>'
            . '</gen_setup>'
            . '<hosting><vrt_hst>'
            . '<property><name>www_root</name><value>' . htmlspecialchars($wwwRoot, ENT_XML1) . '</value></property>'
            . '<property><name>php</name><value>true</value></property>'
            . '<property><name>php_handler_id</name><value>fastcgi-8.3</value></property>'
            . '<property><name>ssl</name><value>true</value></property>'
            . '<ip_address>' . htmlspecialchars($ip, ENT_XML1) . '</ip_address>'
            . '</vrt_hst></hosting>'
            . '</add></site>'
            . '</packet>';

        $res = $this->plesk->request($packet);
        if (!$res['ok'] || !$res['xml']) {
            throw new RuntimeException('Create site failed: ' . ($res['error'] ?: 'unknown'));
        }
        $this->plesk->assertOk($res['xml'], 'Create site');
    }

    protected function normalizePath(string $path): string
    {
        return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $path), "\\/");
    }

    protected function samePath(string $a, string $b): bool
    {
        return strcasecmp($this->normalizePath($a), $this->normalizePath($b)) === 0;
    }

    protected function siteExists(string $fullDomain): bool
    {
        $packet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<packet><site><get><filter><name>' . htmlspecialchars($fullDomain, ENT_XML1) . '</name></filter>'
            . '<dataset><gen_info/></dataset></get></site></packet>';
        $res = $this->plesk->request($packet);
        if (!$res['ok'] || !$res['xml']) {
            return false;
        }
        $status = strtolower((string) ($res['xml']->site->get->result->status ?? ''));

        return $status === 'ok';
    }

    protected function databaseExists(string $dbName): bool
    {
        $webspaceId = (int) config('new_setup.webspace_id');
        $packet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<packet><database><get-db><filter><webspace-id>' . $webspaceId . '</webspace-id></filter>'
            . '</get-db></database></packet>';
        $res = $this->plesk->request($packet);
        if (!$res['ok'] || !$res['xml']) {
            return false;
        }
        foreach ($res['xml']->xpath('//database/get-db/result') ?: [] as $row) {
            if (strcasecmp((string) ($row->name ?? ''), $dbName) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return resource
     */
    protected function ftpConnect()
    {
        $host = (string) config('new_setup.ftp_host');
        $port = (int) config('new_setup.ftp_port', 21);
        $user = (string) config('new_setup.ftp_user');
        $pass = (string) config('new_setup.ftp_password');
        if ($user === '' || $pass === '') {
            throw new RuntimeException('FTP credentials for New Setup are not configured (NEW_SETUP_FTP_USER / NEW_SETUP_FTP_PASSWORD).');
        }

        $conn = @ftp_connect($host, $port, 30);
        if ($conn === false) {
            // Fallback to public IP if localhost FTP is blocked inside PHP
            $conn = @ftp_connect((string) config('new_setup.ip_address'), $port, 30);
        }
        if ($conn === false) {
            throw new RuntimeException('Could not connect to FTP host for file copy.');
        }
        if (!@ftp_login($conn, $user, $pass)) {
            ftp_close($conn);
            throw new RuntimeException('FTP login failed for New Setup copy.');
        }
        if (config('new_setup.ftp_passive')) {
            @ftp_pasv($conn, true);
        }

        return $conn;
    }

    protected function ftpEnsureDir($conn, string $remoteDir): void
    {
        $remoteDir = trim(str_replace('\\', '/', $remoteDir), '/');
        if ($remoteDir === '') {
            return;
        }
        $parts = explode('/', $remoteDir);
        $path = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $path .= '/' . $part;
            if (@ftp_chdir($conn, $path)) {
                @ftp_chdir($conn, '/');
                continue;
            }
            if (!@ftp_mkdir($conn, $path)) {
                // Ignore "already exists" races
                if (!@ftp_chdir($conn, $path)) {
                    throw new RuntimeException('FTP could not create folder: ' . $path);
                }
                @ftp_chdir($conn, '/');
            }
        }
    }

    protected function copyApplicationViaFtp(string $sourceRoot, string $folderName): void
    {
        $conn = $this->ftpConnect();
        $remoteRoot = trim(str_replace('\\', '/', $folderName), '/');
        $this->ftpEnsureDir($conn, $remoteRoot);

        $skipNames = [
            '.env' => true,
            '.git' => true,
            'node_modules' => true,
            '.idea' => true,
            '.vscode' => true,
        ];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $relative = substr($item->getPathname(), strlen($sourceRoot) + 1);
            $relative = str_replace('\\', '/', $relative);
            $parts = explode('/', $relative);
            if (isset($skipNames[$parts[0]])) {
                continue;
            }
            if (str_starts_with($relative, 'storage/logs/')) {
                continue;
            }
            if (str_starts_with($relative, 'storage/framework/cache/')) {
                continue;
            }
            if (str_starts_with($relative, 'storage/framework/sessions/')) {
                continue;
            }
            if (str_starts_with($relative, 'storage/framework/views/')) {
                continue;
            }

            $remotePath = $remoteRoot . '/' . $relative;
            if ($item->isDir()) {
                $this->ftpEnsureDir($conn, $remotePath);
            } else {
                $this->ftpEnsureDir($conn, dirname($remotePath));
                if (!@ftp_put($conn, $remotePath, $item->getPathname(), FTP_BINARY)) {
                    ftp_close($conn);
                    throw new RuntimeException('FTP failed copying file: ' . $relative);
                }
            }
        }

        foreach ([
            'storage/app/public',
            'storage/framework/cache',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ] as $dir) {
            $this->ftpEnsureDir($conn, $remoteRoot . '/' . $dir);
        }

        ftp_close($conn);
    }

    /**
     * @param  array<string,string>  $overrides
     */
    protected function writeEnvViaFtp(string $folderName, array $overrides): void
    {
        $sourceEnv = base_path('.env');
        if (!is_file($sourceEnv)) {
            throw new RuntimeException('Source .env not found; cannot build new project env.');
        }

        $lines = file($sourceEnv, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read source .env.');
        }

        $map = $overrides;
        $out = [];
        $seen = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $m)) {
                $key = $m[1];
                if (array_key_exists($key, $map)) {
                    $out[] = $key . '=' . $this->envValue($map[$key]);
                    $seen[$key] = true;
                    continue;
                }
            }
            $out[] = $line;
        }

        foreach ($map as $key => $value) {
            if (!isset($seen[$key])) {
                $out[] = $key . '=' . $this->envValue($value);
            }
        }

        $forced = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'NEW_SETUP_ENABLED' => 'false',
            'NEW_SETUP_PLESK_PASSWORD' => '',
            'NEW_SETUP_FTP_PASSWORD' => '',
        ];
        $final = [];
        $forcedSeen = [];
        foreach ($out as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $m) && array_key_exists($m[1], $forced)) {
                $final[] = $m[1] . '=' . $this->envValue($forced[$m[1]]);
                $forcedSeen[$m[1]] = true;
                continue;
            }
            $final[] = $line;
        }
        foreach ($forced as $key => $value) {
            if (!isset($forcedSeen[$key])) {
                $final[] = $key . '=' . $this->envValue($value);
            }
        }

        $content = implode("\n", $final) . "\n";
        $tmp = tempnam(sys_get_temp_dir(), 'env');
        if ($tmp === false || file_put_contents($tmp, $content) === false) {
            throw new RuntimeException('Could not stage new .env content.');
        }

        $conn = $this->ftpConnect();
        $remoteRoot = trim(str_replace('\\', '/', $folderName), '/');
        $this->ftpEnsureDir($conn, $remoteRoot);
        $ok = @ftp_put($conn, $remoteRoot . '/.env', $tmp, FTP_BINARY);
        ftp_close($conn);
        @unlink($tmp);
        if (!$ok) {
            throw new RuntimeException('FTP failed writing new .env file.');
        }
    }

    protected function envValue(string $value): string
    {
        if ($value === '') {
            return '';
        }
        if (preg_match('/\s|"|\'|#/', $value)) {
            return '"' . str_replace('"', '\"', $value) . '"';
        }

        return $value;
    }

    /**
     * READ-ONLY against live DB: export CREATE TABLE statements only (no data).
     */
    protected function buildBlankSchemaSql(): string
    {
        $tables = DB::select('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'');
        if ($tables === []) {
            throw new RuntimeException('No tables found to build blank schema.');
        }

        $key = array_key_first((array) $tables[0]);
        $sql = "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $row) {
            $arr = (array) $row;
            $name = (string) reset($arr);
            if ($name === '') {
                continue;
            }
            $createRows = DB::select('SHOW CREATE TABLE `' . str_replace('`', '``', $name) . '`');
            if ($createRows === []) {
                continue;
            }
            $createArr = (array) $createRows[0];
            $createSql = (string) ($createArr['Create Table'] ?? $createArr['Create table'] ?? '');
            if ($createSql === '') {
                // Fallback: second column
                $vals = array_values($createArr);
                $createSql = (string) ($vals[1] ?? '');
            }
            if ($createSql === '') {
                throw new RuntimeException('Could not read CREATE TABLE for ' . $name);
            }
            $sql .= 'DROP TABLE IF EXISTS `' . str_replace('`', '``', $name) . "`;\n";
            $sql .= $createSql . ";\n\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $sql;
    }

    protected function newPdo(string $dbName, string $user, string $password): PDO
    {
        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        return $pdo;
    }

    protected function importSqlIntoNewDatabase(string $dbName, string $user, string $password, string $sql): void
    {
        $pdo = $this->newPdo($dbName, $user, $password);
        // Split on ;\n boundaries carefully enough for CREATE TABLE statements
        $parts = preg_split('/;\s*\n/', $sql) ?: [];
        foreach ($parts as $part) {
            $stmt = trim($part);
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            $pdo->exec($stmt);
        }
    }

    protected function seedBlankDatabase(
        string $dbName,
        string $user,
        string $password,
        string $projectName,
        string $adminUser,
        string $adminPassword
    ): void {
        $pdo = $this->newPdo($dbName, $user, $password);
        $now = date('Y-m-d H:i:s');
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT);

        $has = function (string $table) use ($pdo): bool {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            return $stmt && $stmt->fetchColumn() !== false;
        };

        if ($has('branches')) {
            $pdo->exec("INSERT INTO branches (branch_code, branch_name, address, city, contact_person, mobile_no, is_active, created_date)
                VALUES ('MAIN', 'Main Branch', 'Main Street', 'City', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ")");
        }

        if ($has('users')) {
            $stmt = $pdo->prepare("INSERT INTO users (user_name, full_name, password_hash, email, role_name, branch, is_active, created_date)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?)");
            $stmt->execute([
                $adminUser,
                $projectName . ' Admin',
                $hash,
                'admin@' . Str::slug($projectName, '') . '.local',
                AppRoles::Software,
                'Main Branch',
                $now,
            ]);
            $userId = (int) $pdo->lastInsertId();
            if ($userId > 0 && $has('user_roles')) {
                $role = $pdo->prepare('INSERT INTO user_roles (user_uid, role_name, created_date) VALUES (?, ?, ?)');
                $role->execute([$userId, AppRoles::Software, $now]);
            }
        }

        if ($has('warehouses')) {
            $pdo->exec("INSERT INTO warehouses (warehouse_code, warehouse_name, location, contact_person, mobile_no, is_active, created_date)
                VALUES ('WH01', 'Main Warehouse', 'Main Branch', 'Admin', '0300-0000000', 1, " . $pdo->quote($now) . ")");
        }

        if ($has('terminals')) {
            $pdo->exec("INSERT INTO terminals (terminal_code, terminal_name, location, is_active, created_date)
                VALUES ('T01', 'Terminal 1', 'Counter 1', 1, " . $pdo->quote($now) . ")");
        }

        if ($has('payment_methods')) {
            foreach (['Cash', 'EasyPaisa', 'JazzCash', 'UPaisa', 'Bank', 'Credit Card', 'Bank Transfer', 'Mobile Payment'] as $method) {
                $stmt = $pdo->prepare('INSERT INTO payment_methods (payment_method_name, is_active) VALUES (?, 1)');
                $stmt->execute([$method]);
            }
        }

        if ($has('product_units')) {
            $units = [
                ['PC', 'Piece'], ['KG', 'Kilogram'], ['LTR', 'Liter'], ['BOX', 'Box'],
            ];
            $stmt = $pdo->prepare('INSERT INTO product_units (unit_code, unit_name, is_active) VALUES (?, ?, 1)');
            foreach ($units as [$code, $name]) {
                $stmt->execute([$code, $name]);
            }
        }

        if ($has('product_categories')) {
            $pdo->exec("INSERT INTO product_categories (category_code, category_name, description, is_active, created_date)
                VALUES ('GEN', 'General', 'General Products', 1, " . $pdo->quote($now) . ")");
        }

        if ($has('configurations')) {
            $configs = [
                ['system.top_navbar_title', $projectName],
                ['system.print_slip_heading', $projectName],
                ['system.print_slip_phone', ''],
                ['system.print_slip_image', ''],
            ];
            $stmt = $pdo->prepare('INSERT INTO configurations (config_key, config_value) VALUES (?, ?)');
            foreach ($configs as [$key, $value]) {
                try {
                    $stmt->execute([$key, $value]);
                } catch (Throwable $e) {
                    // ignore duplicate / schema variance
                }
            }
        }
    }
}
