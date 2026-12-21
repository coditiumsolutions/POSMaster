<?php

namespace App\Http\Middleware;

use App\Support\ActiveDatabase;
use App\Support\ConnectionMode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UseActiveConfigurationDatabase
{
    public function handle(Request $request, Closure $next)
    {
        // Guest recovery routes: apply the target connection without requiring the other side.
        if ($request->is('connection-mode/force-online')) {
            ConnectionMode::applyOnlineBaseConnections();

            return $next($request);
        }
        if ($request->is('connection-mode/force-offline')) {
            ConnectionMode::applyLocalConnections();

            return $next($request);
        }

        // Offline: force system + mysql onto local copy (no Hostinger needed).
        // If local DB is broken/unreachable, auto-recover to Online so the site
        // does not stay on HTTP 500 (common on Hostinger when LOCAL_DB_* is wrong).
        if (ConnectionMode::isOffline()) {
            ConnectionMode::applyLocalConnections();

            if (!$this->connectionWorks('system')) {
                Log::warning('Offline local DB unreachable; forcing Online mode to recover.');
                ConnectionMode::setMode(ConnectionMode::ONLINE);
                ConnectionMode::applyOnlineBaseConnections();
                // Fall through to normal online profile apply below.
            } else {
                return $next($request);
            }
        }

        // Online: restore env base credentials, then apply tenant profile as usual.
        ConnectionMode::applyOnlineBaseConnections();

        // Internet lost while Online: if a Pull already exists, auto-failover to Offline
        // so the user can keep working without opening Connection-Mode.
        $online = ConnectionMode::onlineCredentials();
        if (!$this->hostReachable((string) ($online['host'] ?? ''), (int) ($online['port'] ?? 3306), 1.2)) {
            if ($this->canFailoverToOffline() && ConnectionMode::tryGoOffline()) {
                Log::warning('Online DB host unreachable; auto-failing over to offline local copy.');
                try {
                    session()->flash(
                        'success',
                        'Internet lost — switched to Offline automatically. Keep working; Push when net returns.'
                    );
                } catch (\Throwable $e) {
                    // Session may not be ready yet on some requests.
                }

                return $next($request);
            }
            // Restore online config; login / exception handler can recover.
            ConnectionMode::applyOnlineBaseConnections();
        }

        $projectName = null;

        // New Setup must stay on the default/system DB. Switching to a user's project
        // (e.g. LipSip on a slow/unreachable host) can hang the request until PHP dies at 60s
        // with no success/error flash — which looks like "Creating forever".
        $isNewSetup = $request->is('setup/new', 'setup/new/*');

        // Login/logout should use .env DB only — never block on tenant profile lookup.
        $isAuthPage = $request->is('login', 'logout');

        // Connection-mode routes need online base credentials but must not hang on profile switch.
        $isConnectionMode = $request->is('connection-mode', 'connection-mode/*');

        if (!$isNewSetup && !$isAuthPage && !$isConnectionMode && Auth::check()) {
            $projectName = Auth::user()->project_name ?? null;
        }

        // Guest pages: keep .env connection (already loaded). Skip remote profile switch.
        // Prefer the globally Active profile when the user's project_name matches it
        // (or is empty). A different project_name still selects that tenant explicitly.
        if (!$isAuthPage && !$isNewSetup && !$isConnectionMode && Auth::check()) {
            if ($projectName !== null && $projectName !== '') {
                ActiveDatabase::applyFromProjectName($projectName);
            } else {
                ActiveDatabase::applyFromActiveProfile();
            }
        }

        // Keep this host on its matching database even if a profile points elsewhere.
        if (!ConnectionMode::isOffline()) {
            $runtimeDb = (string) config('database.connections.mysql.database', '');
            if (!\App\Support\SiteDatabase::allowsDatabase($runtimeDb)) {
                ConnectionMode::applyOnlineBaseConnections();
            }
        }

        return $next($request);
    }

    private function canFailoverToOffline(): bool
    {
        return ConnectionMode::localCopyUsable();
    }

    private function hostReachable(string $host, int $port, float $timeoutSeconds = 1.2): bool
    {
        if ($host === '' || $port <= 0) {
            return false;
        }

        // Local MySQL on this machine — do not treat as "internet lost".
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

    private function connectionWorks(string $name = 'system', int $timeoutSeconds = 3): bool
    {
        $previousSocketTimeout = ini_get('default_socket_timeout');
        @ini_set('default_socket_timeout', (string) max(1, $timeoutSeconds));

        try {
            config([
                "database.connections.{$name}.options" => [
                    \PDO::ATTR_TIMEOUT => $timeoutSeconds,
                ],
            ]);
            DB::purge($name);
            DB::connection($name)->getPdo();
            DB::connection($name)->select('SELECT 1 AS ok');

            return true;
        } catch (\Throwable $e) {
            return false;
        } finally {
            if ($previousSocketTimeout !== false && $previousSocketTimeout !== null) {
                @ini_set('default_socket_timeout', (string) $previousSocketTimeout);
            }
        }
    }
}
