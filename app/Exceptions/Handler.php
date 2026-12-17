<?php

namespace App\Exceptions;

use App\Support\ConnectionMode;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (TokenMismatchException $e, Request $request) {
            if ($request->is('login') || $request->routeIs('login')) {
                return redirect()
                    ->route('login')
                    ->withErrors(['user_name' => 'Your login session expired. Please try again.']);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Page expired. Please refresh and try again.'], 419);
            }

            return redirect()
                ->back()
                ->withInput($request->except('password', 'password_confirmation', '_token'))
                ->withErrors(['form' => 'Page expired. Please refresh and try again.']);
        });

        // Internet dropped while Online → switch Offline (if Pull exists) instead of a 500 error page.
        $this->renderable(function (Throwable $e, Request $request) {
            if (ConnectionMode::isOffline()) {
                return null;
            }

            if (!$this->isDatabaseConnectivityException($e)) {
                return null;
            }

            // Avoid loops on recovery routes.
            if ($request->is('connection-mode/force-offline', 'connection-mode/force-online')) {
                return null;
            }

            if (!ConnectionMode::localCopyUsable()) {
                return redirect()
                    ->route('login')
                    ->with(
                        'error',
                        'Internet/online database is down, and no Offline copy is ready yet. When net returns: login Online → Connection-Mode → Pull from Online once.'
                    );
            }

            if (!ConnectionMode::tryGoOffline()) {
                return redirect()
                    ->route('connection-mode.force-offline')
                    ->with('error', 'Could not open Offline database. Check XAMPP MySQL is running.');
            }

            Log::warning('DB connectivity failure while Online; auto-switched to Offline.', [
                'path' => $request->path(),
                'message' => $e->getMessage(),
            ]);

            $message = 'Internet lost — switched to Offline automatically. Keep working; Push when the network is back.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'mode' => ConnectionMode::OFFLINE,
                    'retry' => true,
                ], 503);
            }

            // Prefer returning the user to the same page so work continues without re-login.
            $target = url()->previous();
            if ($target === '' || $target === url()->current()) {
                $target = route('login');
            }

            return redirect()
                ->to($target)
                ->with('success', $message);
        });
    }

    private function isDatabaseConnectivityException(Throwable $e): bool
    {
        if ($e instanceof QueryException || $e instanceof PDOException) {
            return ConnectionMode::isConnectivityFailure($e);
        }

        // Some drivers wrap PDO deeper than one level.
        $prev = $e->getPrevious();
        while ($prev !== null) {
            if ($prev instanceof QueryException || $prev instanceof PDOException) {
                return ConnectionMode::isConnectivityFailure($prev);
            }
            $prev = $prev->getPrevious();
        }

        return ConnectionMode::isConnectivityFailure($e);
    }
}
