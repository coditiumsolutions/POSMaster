<?php

namespace App\Http\Controllers;

use App\Services\AppRoles;
use App\Services\NavigationCatalog;
use App\Services\NewClientSetupService;
use App\Services\ProjectBackupService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class SetupController extends Controller
{
    public function index(NewClientSetupService $service, ProjectBackupService $backup)
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole(AppRoles::Software)) {
            abort(403, 'Access denied. Software role required.');
        }

        session([NavigationCatalog::SessionKey => 'Setup']);

        $modules = array_values(array_filter(NavigationCatalog::setupModules(), function ($m) {
            return !empty($m['route']) && Route::has($m['route']);
        }));

        $refreshEnabled = (bool) config('new_setup.enabled');
        $refreshConfigured = $refreshEnabled && $service->isConfigured();
        $refreshTargets = $refreshEnabled ? $service->listRefreshableProjects() : [];

        return view('setup.index', [
            'modules' => $modules,
            'refreshEnabled' => $refreshEnabled,
            'refreshConfigured' => $refreshConfigured,
            'refreshConfigurationHint' => $refreshEnabled ? $service->configurationHint() : null,
            'baseDomain' => (string) config('new_setup.base_domain'),
            'refreshTargets' => $refreshTargets,
            'refreshListWarning' => $refreshEnabled ? $service->refreshListWarning() : null,
            'refreshResult' => session('new_setup_refresh_result'),
            'backupSources' => $backup->sources($refreshTargets),
            'backupDestination' => old('destination_folder', $backup->defaultDestination()),
            'backupCanWriteLocalFolder' => $backup->canWriteToComputerFolder(),
            'backupHostedPullAvailable' => $backup->hostedPullAvailable(),
            'backupResult' => session('project_backup_result'),
        ]);
    }
}
