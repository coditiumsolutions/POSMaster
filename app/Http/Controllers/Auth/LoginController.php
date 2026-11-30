<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AspNetIdentityPasswordHasher;
use App\Support\ActiveDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function showLoginForm(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('pos.cash');
        }

        // Keep the existing session CSRF token stable across duplicate GETs
        // (browser prefetch / double load). Regenerating here caused 419 Page Expired.
        return response()
            ->view('auth.login')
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

        $user = User::whereRaw('LOWER(user_name) = ?', [mb_strtolower($userName)])
            ->where('is_active', true)
            ->first();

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

        return back()->withErrors([
            'user_name' => 'Invalid credentials or user is inactive.',
        ])->withInput(['user_name' => $userName]);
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
