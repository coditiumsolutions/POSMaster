<?php

namespace App\Http\Controllers;

use App\Services\DatabaseSyncService;
use App\Services\OfflineSitePackageService;
use App\Support\ActiveDatabase;
use App\Support\ConnectionMode;
use App\Support\SiteDatabase;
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

        $profileDatabase = null;
        try {
            $profile = ActiveDatabase::activeProfileConnection();
            $profileDatabase = $profile['db_database'] ?? null;
        } catch (Throwable $e) {
            $profileDatabase = null;
        }

        return view('connection-mode.index', [
            'summary' => ConnectionMode::summary(),
            'pending' => $this->sync->pendingOutboxCount(),
            'localReachable' => $this->sync->localReachable(),
            'onlineReachable' => $this->sync->onlineReachable(),
            'localDbReady' => $this->sync->localDatabaseReady() || ConnectionMode::isLocalReady(),
            'offlineSite' => $site,
            'siteBinding' => SiteDatabase::bindingSummary($profileDatabase),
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

    public function downloadOfflineExtractHelper(): BinaryFileResponse|RedirectResponse
    {
        try {
            $built = $this->offlinePackage->buildExtractHelperZip();

            return response()
                ->download($built['path'], $built['filename'])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return back()->with('error', 'Could not build extract helper: ' . $e->getMessage());
        }
    }

    public function downloadOfflineInstaller(): BinaryFileResponse|RedirectResponse
    {
        try {
            @set_time_limit(600);
            $built = $this->offlinePackage->buildStandaloneInstallerZip();

            return response()
                ->download($built['path'], $built['filename'])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return back()->with('error', 'Could not build offline installer: ' . $e->getMessage());
        }
    }

    /**
     * Guest recovery: leave Offline mode so login can use the Online DB
     * (needed when local DB was never Pulled and has no users).
     */
    public function forceOnline(Request $request): RedirectResponse
    {
        try {
            ConnectionMode::setMode(ConnectionMode::ONLINE);
            ConnectionMode::applyOnlineBaseConnections();

            return redirect()
                ->route('login')
                ->with('success', 'Switched to Online. Login with your normal username/password, then open Connection-Mode and Pull from Online.');
        } catch (Throwable $e) {
            return redirect()
                ->route('login')
                ->with('error', 'Could not switch to Online: ' . $e->getMessage());
        }
    }

    /**
     * Guest recovery: go Offline when internet/online DB is down.
     * Requires a previous successful Pull (local_ready).
     */
    public function forceOffline(Request $request): RedirectResponse
    {
        try {
            if (!ConnectionMode::localCopyUsable() && !$this->sync->localDatabaseReady()) {
                return redirect()
                    ->route('login')
                    ->with(
                        'error',
                        'No offline database copy yet. When internet is available: login Online, open Connection-Mode, Pull from Online once. After that, Offline works even when net is gone.'
                    );
            }

            if (!ConnectionMode::tryGoOffline()) {
                return redirect()
                    ->route('login')
                    ->with('error', 'Could not open Offline database. Start XAMPP MySQL, then try again.');
            }

            $target = auth()->check() ? route('pos.cash') : route('login');

            return redirect()
                ->to($target)
                ->with('success', 'Switched to Offline. Keep working locally; Push when internet returns.');
        } catch (Throwable $e) {
            return redirect()
                ->route('login')
                ->with('error', 'Could not switch to Offline: ' . $e->getMessage());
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
                // Never touch Online MySQL here — net may already be down.
                if (!ConnectionMode::localCopyUsable() && !$this->sync->localDatabaseReady()) {
                    return back()->with(
                        'error',
                        'Offline database is not ready. On this PC: start XAMPP MySQL, set LOCAL_DB_* in .env, '
                        . 'click “Pull from Online”, then try Go Offline again. '
                        . 'Offline mode is for a local MySQL copy — not for Hostinger live sites.'
                    );
                }

                if (!ConnectionMode::tryGoOffline()) {
                    return back()->with(
                        'error',
                        'Could not open Offline database. Start XAMPP MySQL, then try again.'
                    );
                }

                return back()->with('success', 'Switched to Offline. Using local database. Push when internet returns.');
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
