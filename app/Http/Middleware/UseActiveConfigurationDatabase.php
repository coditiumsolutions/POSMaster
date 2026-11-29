<?php

namespace App\Http\Middleware;

use App\Support\ActiveDatabase;
use Closure;
use Illuminate\Http\Request;

class UseActiveConfigurationDatabase
{
    public function handle(Request $request, Closure $next)
    {
        ActiveDatabase::applyFromActiveProfile();

        return $next($request);
    }
}
