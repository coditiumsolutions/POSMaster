<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AspNetIdentityPasswordHasher;
use App\Support\ActiveDatabase;
use App\Support\ConnectionMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class LoginController extends Controller
{
    public function showLoginForm(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('pos.cash');
        }

        $ctx = $this->loginDbContext();

        // Net gone while still marked Online → go Offline immediately (no button click).
        if (empty($ctx['connectionOffline'])
            && !empty($ctx['onlineUnreachable'])
            && !empty($ctx['canForceOffline'])
            && ConnectionMode::tryGoOffline()
        ) {
            return redirect()
                ->route('login')
                ->with('success', 'Internet unavailable — switched to Offline. Login and keep working. Push when net returns.');
        }

        // Keep the existing session CSRF token stable across duplicate GETs
        // (browser prefetch / double load). Regenerating here caused 419 Page Expired.
        return response()
            ->view('auth.login', $ctx)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function login(Request $request)
    {
        $request->validate([
            'user_name' => 'required|string',
            'password' => 'required|string',
        ]);

        $userName = trim((string) $request->input('user_name'));
        $password = (string) $request->input('password');

        try {
            $user = User::whereRaw('LOWER(user_name) = ?', [mb_strtolower($userName)])
                ->where('is_active', true)
                ->first();
        } catch (\Throwable $e) {
            if (!ConnectionMode::isOffline() && ConnectionMode::isConnectivityFailure($e)) {
                if (ConnectionMode::tryGoOffline()) {
                    return redirect()
                        ->route('login')
                        ->with('success', 'Internet lost — switched to Offline. Enter your password again to continue.')
                        ->withInput(['user_name' => $userName]);
                }

                return redirect()
                    ->route('connection-mode.force-offline')
                    ->withInput(['user_name' => $userName]);
            }

            throw $e;
        }

        if ($user && $this->passwordMatches($password, $user->password_hash)) {
            // Upgrade ASP.NET / legacy SHA-256 hashes to bcrypt after a successful login.
            if (AspNetIdentityPasswordHasher::isAspNetHash($user->password_hash)
                || AspNetIdentityPasswordHasher::isLegacySha256Hash($user->password_hash)) {
                $user->password_hash = Hash::make($password);
            }

            Auth::login($user);
            $request->session()->regenerate();

            $user->last_login_date = now();
            $user->save();

            // Load this user's configuration profile (or the default active one).
            ActiveDatabase::applyFromProjectName($user->project_name);

            return redirect()->intended(route('pos.cash'));
        }

        $message = 'Invalid credentials or user is inactive.';
        $ctx = $this->loginDbContext();
        if (!empty($ctx['connectionOffline']) && (int) ($ctx['localUserCount'] ?? 0) === 0) {
            $message = 'Offline database has no users yet. Switch to Online (button below), login, open Connection-Mode, click Pull from Online, then Go Offline.';
        } elseif (!empty($ctx['connectionOffline'])) {
            $message = 'Invalid credentials on the Offline database. If this is a new PC install, switch to Online, login, Pull from Online, then Go Offline.';
        }

        return back()->withErrors([
            'user_name' => $message,
        ])->withInput(['user_name' => $userName]);
    }

    /**
     * @return array{
     *   connectionOffline:bool,
     *   localUserCount:int,
     *   localDatabase:string,
     *   onlineUnreachable:bool,
     *   canForceOffline:bool
     * }
     */
    private function loginDbContext(): array
    {
        $offline = ConnectionMode::isOffline();
        $count = 0;
        $database = '';
        $onlineUnreachable = false;
        $canForceOffline = false;

        try {
            $database = (string) config('database.connections.system.database', '');
            if (Schema::connection('system')->hasTable('users')) {
                $count = (int) User::query()->count();
            }
        } catch (\Throwable $e) {
            $count = 0;
            if (!$offline) {
                $onlineUnreachable = true;
            }
        }

        if (!$offline) {
            $canForceOffline = ConnectionMode::localCopyUsable();

            if (!$onlineUnreachable) {
                // Quick probe of configured online host if login still thinks online works.
                $online = ConnectionMode::onlineCredentials();
                $host = $online['host'] ?? '';
                if ($host !== '' && !in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true)) {
                    $errno = 0;
                    $errstr = '';
                    $fp = @fsockopen($host, (int) ($online['port'] ?: 3306), $errno, $errstr, 1.5);
                    if (!is_resource($fp)) {
                        $onlineUnreachable = true;
                    } else {
                        fclose($fp);
                    }
                }
            }
        }

        return [
            'connectionOffline' => $offline,
            'localUserCount' => $count,
            'localDatabase' => $database,
            'onlineUnreachable' => $onlineUnreachable,
            'canForceOffline' => $canForceOffline,
        ];
    }

    private function passwordMatches(string $plain, ?string $hashed): bool
    {
        if ($hashed === null || $hashed === '') {
            return false;
        }

        if (AspNetIdentityPasswordHasher::isAspNetHash($hashed)) {
            return AspNetIdentityPasswordHasher::verify($plain, $hashed);
        }

        // bcrypt / argon (Laravel Hash::make)
        if (str_starts_with($hashed, '$2y$')
            || str_starts_with($hashed, '$2a$')
            || str_starts_with($hashed, '$2b$')
            || str_starts_with($hashed, '$argon')) {
            return Hash::check($plain, $hashed);
        }

        // Older POS_MT passwords: uppercase SHA-256 hex
        if (AspNetIdentityPasswordHasher::isLegacySha256Hash($hashed)) {
            return AspNetIdentityPasswordHasher::verifyLegacySha256($plain, $hashed);
        }

        return false;
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
