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
        // Offline: force system + mysql onto local copy (no Hostinger needed).
        // If local DB is broken/unreachable, auto-recover to Online so the site
        // does not stay on HTTP 500 (common on Hostinger when LOCAL_DB_* is wrong).
        if (ConnectionMode::isOffline()) {
            ConnectionMode::applyLocalConnections();

            if (!$this->localConnectionWorks()) {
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

        return $next($request);
    }

    private function localConnectionWorks(): bool
    {
        try {
            DB::connection('system')->getPdo();
            DB::connection('system')->select('SELECT 1 AS ok');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
