<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Allow logout even when the session/CSRF token has already expired.
        'logout',
        // Login POST can 419 when the browser keeps a stale session cookie
        // (localhost vs 127.0.0.1, cached tab, expired file session).
        'login',
        // Net-down recovery must work even when the session/CSRF is broken.
        'connection-mode/force-offline',
        'connection-mode/force-online',
    ];
}
