<?php

namespace App\Providers;

use App\Support\ActiveDatabase;
use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // App UI uses Bootstrap 5; default Tailwind pagination SVGs look broken.
        Paginator::useBootstrapFive();

        // HTTP requests apply the profile once in UseActiveConfigurationDatabase.
        // Doing it again here doubles remote MySQL round-trips and makes every page crawl.
        if ($this->app->runningInConsole()) {
            ActiveDatabase::applyFromActiveProfile();
        }

        // Business day closes on Pakistan Standard Time (UTC+5).
        $tz = config('app.timezone', 'Asia/Karachi') ?: 'Asia/Karachi';
        date_default_timezone_set($tz);
        Carbon::setLocale(config('app.locale', 'en'));

        // Defer timezone SET until a real DB connection is needed (avoid boot hang).
        if (!$this->app->runningInConsole()) {
            return;
        }

        try {
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                DB::statement("SET time_zone = '+05:00'");
            }
        } catch (\Throwable $e) {
            // Ignore if DB is unavailable during early boot/artisan packaging.
        }
    }
}
