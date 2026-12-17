<?php

namespace App\Http\Controllers;

use App\Services\DatabaseSyncService;
use App\Services\OfflineSitePackageService;
use App\Support\ConnectionMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ConnectionModeController extends Controller
{
    public function __construct(
        private DatabaseSyncService $sync,
        private OfflineSitePackageService $offlinePackage
    ) {
    }

    public function index(): View
    {
        $site = null;
        try {
            $site = $this->offlinePackage->sitePayload();
        } catch (Throwable $e) {
            $site = null;
        }

        return view('connection-mode.index', [
            'summary' => ConnectionMode::summary(),
            'pending' => $this->sync->pendingOutboxCount(),
            'localReachable' => $this->sync->localReachable(),
            'onlineReachable' => $this->sync->onlineReachable(),
            'localDbReady' => $this->sync->localDatabaseReady() || ConnectionMode::isLocalReady(),
            'offlineSite' => $site,
        ]);
    }

    public function downloadOfflineSitePackage(): BinaryFileResponse|RedirectResponse
    {
        try {
            $built = $this->offlinePackage->buildDownloadableZip();

            return response()
                ->download($built['path'], $built['filename'])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return back()->with('error', 'Could not build offline site package: ' . $e->getMessage());
        }
    }

    public function switch(Request $request): RedirectResponse
    {
        $mode = strtolower(trim((string) $request->input('mode', '')));
        if (!in_array($mode, [ConnectionMode::ONLINE, ConnectionMode::OFFLINE], true)) {
            return back()->with('error', 'Invalid connection mode.');
        }

        if (ConnectionMode::syncBusy() !== null) {
            return back()->with('error', 'Cannot switch mode while a sync is running.');
        }

        try {
            if ($mode === ConnectionMode::OFFLINE) {
                // Require a real PDO login + tables — port-open alone is not enough
                // (Hostinger opens 127.0.0.1:3306 but LOCAL_DB root/empty usually fails).
                if (!$this->sync->localDatabaseReady()) {
                    return back()->with(
                        'error',
                        'Offline database is not ready. On this PC: start XAMPP MySQL, set LOCAL_DB_* in .env, '
                        . 'click “Pull from Online”, then try Go Offline again. '
                        . 'Offline mode is for a local MySQL copy — not for Hostinger live sites.'
                    );
                }

                if (!ConnectionMode::isLocalReady()) {
                    ConnectionMode::markLocalReady();
                }

                // Probe after applying local credentials before locking the mode.
                ConnectionMode::applyLocalConnections();
                try {
                    \Illuminate\Support\Facades\DB::connection('system')->select('SELECT 1 AS ok');
                } catch (Throwable $e) {
                    ConnectionMode::applyOnlineBaseConnections();

                    return back()->with(
                        'error',
                        'Could not use LOCAL_DB credentials: ' . $e->getMessage()
                    );
                }

                ConnectionMode::setMode(ConnectionMode::OFFLINE);

                return back()->with('success', 'Switched to Offline. Using local database.');
            }

            // Online
            if (!$this->sync->onlineReachable()) {
                return back()->with(
                    'error',
                    'Online database is unreachable. Staying Offline so POS keeps working.'
                );
            }

            ConnectionMode::setMode(ConnectionMode::ONLINE);
            ConnectionMode::applyOnlineBaseConnections();

            return back()->with('success', 'Switched to Online. Using Hostinger database.');
        } catch (Throwable $e) {
            return back()->with('error', 'Could not switch mode: ' . $e->getMessage());
        }
    }

    public function pull(): RedirectResponse
    {
        try {
            @set_time_limit(600);
            $result = $this->sync->pullFromOnline();

            return back()->with('success', $result['message']);
        } catch (Throwable $e) {
            return back()->with('error', 'Pull failed: ' . $e->getMessage());
        }
    }

    public function push(): RedirectResponse
    {
        try {
            @set_time_limit(300);
            $result = $this->sync->pushToOnline();

            return back()->with(
                $result['failed'] > 0 ? 'error' : 'success',
                $result['message']
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Push failed: ' . $e->getMessage());
        }
    }
}
