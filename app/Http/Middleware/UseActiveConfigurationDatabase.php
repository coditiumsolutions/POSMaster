<?php

namespace App\Http\Middleware;

use App\Support\ActiveDatabase;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UseActiveConfigurationDatabase
{
    public function handle(Request $request, Closure $next)
    {
        $projectName = null;

        // New Setup must stay on the default/system DB. Switching to a user's project
        // (e.g. LipSip on a slow/unreachable host) can hang the request until PHP dies at 60s
        // with no success/error flash — which looks like "Creating forever".
        $isNewSetup = $request->is('setup/new', 'setup/new/*');

        // Login/logout should use .env DB only — never block on tenant profile lookup.
        $isAuthPage = $request->is('login', 'logout');

        if (!$isNewSetup && !$isAuthPage && Auth::check()) {
            $projectName = Auth::user()->project_name ?? null;
        }

        // Guest pages: keep .env connection (already loaded). Skip remote profile switch.
        // Prefer the globally Active profile when the user's project_name matches it
        // (or is empty). A different project_name still selects that tenant explicitly.
        if (!$isAuthPage && !$isNewSetup && Auth::check()) {
            if ($projectName !== null && $projectName !== '') {
                ActiveDatabase::applyFromProjectName($projectName);
            } else {
                ActiveDatabase::applyFromActiveProfile();
            }
        }

        return $next($request);
    }
}
