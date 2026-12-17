<?php

namespace App\Http\Middleware;

use App\Support\ConnectionMode;
use Closure;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }

    /**
     * When Online MySQL is down, Auth::user() throws — switch Offline instead of a 500.
     */
    public function handle($request, Closure $next, ...$guards)
    {
        try {
            return parent::handle($request, $next, ...$guards);
        } catch (\Throwable $e) {
            if (ConnectionMode::isOffline() || !ConnectionMode::isConnectivityFailure($e)) {
                throw $e;
            }

            if (ConnectionMode::tryGoOffline()) {
                return redirect()
                    ->to($request->getRequestUri())
                    ->with('success', 'Internet lost — switched to Offline. Continue working; Push when net returns.');
            }

            return redirect()
                ->route('connection-mode.force-offline')
                ->with('error', 'Internet/online DB is down. Open Offline if a Pull already exists.');
        }
    }
}
