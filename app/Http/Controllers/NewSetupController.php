<?php

namespace App\Http\Controllers;

use App\Services\AppRoles;
use App\Services\NewClientSetupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class NewSetupController extends Controller
{
    public function create(NewClientSetupService $service)
    {
        $this->authorizeMasterSetup();

        return view('setup.new', [
            'configured' => $service->isConfigured(),
            'provider' => $service->provider(),
            'configurationHint' => $service->configurationHint(),
            'baseDomain' => (string) config('new_setup.base_domain'),
            'defaultDbPassword' => (string) config('new_setup.default_db_password'),
            'defaultAdminUsername' => (string) config('new_setup.default_admin_username'),
            'defaultAdminPassword' => (string) config('new_setup.default_admin_password'),
            'result' => session('new_setup_result'),
            'refreshResult' => session('new_setup_refresh_result'),
            'refreshTargets' => $service->listRefreshableProjects(),
            'refreshListWarning' => $service->refreshListWarning(),
            // Master always shows token management (add or replace)
            'showHostingerTokenForm' => true,
            'hostingerTokenSaved' => !$service->needsHostingerApiToken(),
            'hostingerTokenAccepted' => $service->hostingerApiTokenAccepted(),
        ]);
    }

    public function store(Request $request, NewClientSetupService $service)
    {
        $this->authorizeMasterSetup();

        // New Setup talks to Hostinger + SCP; default PHP 60s kills the request with no flash message.
        @ignore_user_abort(true);
        @ini_set('max_execution_time', '0');
        @ini_set('max_input_time', '0');
        @set_time_limit(0);

        $validated = $request->validate([
            'project_name' => ['required', 'string', 'max:80'],
            'subdomain' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'database_name' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_]+$/'],
            'confirm_isolated' => ['accepted'],
        ], [
            'confirm_isolated.accepted' => 'You must confirm this will create a separate copy and will not change LipSip.',
            'subdomain.regex' => 'Subdomain may use lowercase letters, numbers, and hyphens only.',
        ]);

        try {
            $result = $service->provision([
                'project_name' => $validated['project_name'],
                'subdomain' => strtolower($validated['subdomain']),
                'database_name' => $validated['database_name'],
                'db_password' => (string) config('new_setup.default_db_password'),
                'admin_username' => (string) config('new_setup.default_admin_username'),
                'admin_password' => (string) config('new_setup.default_admin_password'),
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors(['setup' => $e->getMessage()]);
        }

        return redirect()
            ->route('setup.new')
            ->with('new_setup_result', $result)
            ->with('success', 'New project created successfully.');
    }

    public function storeHostingerToken(Request $request, NewClientSetupService $service)
    {
        $this->authorizeMasterSetup();

        if ($service->provider() !== 'hostinger') {
            return back()->withErrors(['token' => 'Hostinger is not the active New Setup provider.']);
        }

        $validated = $request->validate([
            'hostinger_api_token' => ['required', 'string', 'min:20', 'max:500'],
        ]);

        try {
            $service->saveHostingerApiToken(trim($validated['hostinger_api_token']));
        } catch (Throwable $e) {
            return back()->withErrors(['token' => $e->getMessage()]);
        }

        return redirect()
            ->route('setup.new')
            ->with('success', 'Hostinger API token saved. New Setup is ready.');
    }

    public function refresh(Request $request, NewClientSetupService $service)
    {
        $this->authorizeMasterSetup();

        @ignore_user_abort(true);
        @ini_set('max_execution_time', '0');
        @ini_set('max_input_time', '0');
        @set_time_limit(0);

        $validated = $request->validate([
            'subdomain' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'confirm_refresh' => ['accepted'],
        ], [
            'confirm_refresh.accepted' => 'You must confirm this will replace code only, and will not replace the database, connection string, or images folder.',
            'subdomain.regex' => 'Subdomain may use lowercase letters, numbers, and hyphens only.',
        ]);

        try {
            $result = $service->refreshFromMaster(strtolower($validated['subdomain']));
        } catch (Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors(['refresh' => $e->getMessage()]);
        }

        return redirect()
            ->route('setup.new')
            ->with('new_setup_refresh_result', $result)
            ->with('success', 'Project code refreshed from master. Database, connection string, and images were left unchanged.');
    }

    /**
     * New Setup + Hostinger API token UI is master-only (posmaster), never client copies.
     */
    protected function authorizeMasterSetup(): void
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole(AppRoles::Software)) {
            abort(403);
        }

        if (!config('new_setup.enabled')) {
            abort(404, 'New Setup is only available on the master POSMaster site.');
        }
    }
}
