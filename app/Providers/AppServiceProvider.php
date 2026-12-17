<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceDetail;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceDetail;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentDetail;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Models\Warehouse;
use App\Services\SyncOutboxRecorder;
use App\Support\ActiveDatabase;
use App\Support\ConnectionMode;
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
            if (ConnectionMode::isOffline()) {
                ConnectionMode::applyLocalConnections();
            } else {
                ActiveDatabase::applyFromActiveProfile();
            }
        }

        SyncOutboxRecorder::register([
            ProductCategory::class,
            ExpenseCategory::class,
            ProductUnit::class,
            Product::class,
            Customer::class,
            Vendor::class,
            Warehouse::class,
            Inventory::class,
            SalesInvoice::class,
            SalesInvoiceDetail::class,
            PurchaseInvoice::class,
            PurchaseInvoiceDetail::class,
            CustomerPayment::class,
            VendorPayment::class,
            Expense::class,
            StockAdjustment::class,
            StockAdjustmentDetail::class,
        ]);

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
