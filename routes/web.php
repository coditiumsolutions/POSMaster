<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\VendorsController;
use App\Http\Controllers\SalesInvoicesController;
use App\Http\Controllers\PurchaseInvoicesController;
use App\Http\Controllers\SalesReturnsController;
use App\Http\Controllers\InventoriesController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\UsersController;
use App\Http\Controllers\BranchesController;
use App\Http\Controllers\CustomerPaymentsController;
use App\Http\Controllers\VendorPaymentsController;
use App\Http\Controllers\StockAdjustmentsController;
use App\Http\Controllers\WastageController;
use App\Http\Controllers\ProductCategoriesController;
use App\Http\Controllers\ExpenseCategoriesController;
use App\Http\Controllers\WarehousesController;
use App\Http\Controllers\EmployeesController;
use App\Http\Controllers\MonthlySupplyController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\YogurtProductionController;
use App\Http\Controllers\ConfigurationsController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\AuditLogsController;
use App\Http\Controllers\NavController;
use App\Http\Controllers\ModulesController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SystemSetupController;
use App\Http\Controllers\NewSetupController;
use App\Http\Controllers\ProjectBackupController;
use App\Http\Controllers\ConnectionModeController;
use Illuminate\Support\Facades\Route;

// Authentication Routes
Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('login', [LoginController::class, 'login']);
Route::match(['get', 'post'], 'logout', [LoginController::class, 'logout'])->name('logout');

// Guest recovery: Offline has no users → go Online to Pull; Online down → go Offline if Pull exists
// GET allowed so a stuck/error page can switch without a working CSRF session.
Route::match(['get', 'post'], 'connection-mode/force-online', [ConnectionModeController::class, 'forceOnline'])
    ->name('connection-mode.force-online');
Route::match(['get', 'post'], 'connection-mode/force-offline', [ConnectionModeController::class, 'forceOffline'])
    ->name('connection-mode.force-offline');

// Protected Routes
Route::middleware(['auth'])->group(function () {
    
    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');

    // Top / side navigation (POS_MT parity)
    Route::get('/nav/select/{key}', [NavController::class, 'select'])->name('nav.select');
    Route::get('/nav/clear', [NavController::class, 'clear'])->name('nav.clear');
    Route::get('/modules', [ModulesController::class, 'index'])->name('modules.index');

    // Online / Offline connection mode + sync
    Route::prefix('connection-mode')->name('connection-mode.')->group(function () {
        Route::get('/', [ConnectionModeController::class, 'index'])->name('index');
        Route::post('/switch', [ConnectionModeController::class, 'switch'])->name('switch');
        Route::post('/pull', [ConnectionModeController::class, 'pull'])->name('pull');
        Route::post('/push', [ConnectionModeController::class, 'push'])->name('push');
        Route::get('/offline-site-package', [ConnectionModeController::class, 'downloadOfflineSitePackage'])
            ->name('offline-site-package');
        Route::get('/offline-installer', [ConnectionModeController::class, 'downloadOfflineInstaller'])
            ->name('offline-installer');
        Route::get('/offline-extract', [ConnectionModeController::class, 'downloadOfflineExtractHelper'])
            ->name('offline-extract');
    });

    // Setup: Software role only
    Route::middleware(['role.software'])->group(function () {
        Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
        Route::get('/setup/system', [SystemSetupController::class, 'edit'])->name('setup.system');
        Route::post('/setup/system', [SystemSetupController::class, 'update'])->name('setup.system.update');
        Route::get('/setup/new', [NewSetupController::class, 'create'])->name('setup.new');
        Route::post('/setup/new', [NewSetupController::class, 'store'])->name('setup.new.store');
        Route::post('/setup/new/hostinger-token', [NewSetupController::class, 'storeHostingerToken'])->name('setup.new.hostinger-token');
        Route::post('/setup/refresh', [NewSetupController::class, 'refresh'])->name('setup.refresh');
        Route::post('/setup/new/refresh', [NewSetupController::class, 'refresh'])->name('setup.new.refresh');
        Route::post('/setup/backup', [ProjectBackupController::class, 'store'])->name('setup.backup');
        Route::get('/setup/backup/{backup}/download', [ProjectBackupController::class, 'download'])->name('setup.backup.download');
    });


    // POS Routes
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [POSController::class, 'index']);
        Route::get('/cash', [POSController::class, 'cash'])->name('cash');
        Route::get('/credit', [POSController::class, 'credit'])->name('credit');
        Route::get('/barcode', [POSController::class, 'barcode'])->name('barcode');
        Route::get('/search-products', [POSController::class, 'searchProducts'])->name('search-products');
        Route::post('/create-sale', [POSController::class, 'createSale'])->name('create-sale');
        Route::get('/print-invoice/{uid}', [POSController::class, 'printInvoice'])->name('print-invoice');
    });

    // Products Routes
    Route::get('/products/{uid}/usage', [ProductsController::class, 'usage'])->name('products.usage');
    Route::post('/products/{uid}/deactivate', [ProductsController::class, 'deactivate'])->name('products.deactivate');
    Route::delete('/products/{uid}/sales-lines/{lineUid}', [ProductsController::class, 'destroySalesLine'])->name('products.sales-lines.destroy');
    Route::delete('/products/{uid}/sales-lines', [ProductsController::class, 'destroyAllSalesLines'])->name('products.sales-lines.destroy-all');
    Route::resource('products', ProductsController::class);

    // Customers Routes
    Route::resource('customers', CustomersController::class);
    Route::post('/customers/{uid}/arrears', [CustomersController::class, 'updateArrears'])->name('customers.update-arrears');

    // Vendors Routes
    Route::resource('vendors', VendorsController::class);

    // Sales Invoices
    Route::resource('sales-invoices', SalesInvoicesController::class);
    Route::get('/sales-invoices/{uid}/print', [SalesInvoicesController::class, 'print'])->name('sales-invoices.print');
    Route::post('/sales-invoices/{uid}/mark-unpaid', [SalesInvoicesController::class, 'markUnpaid'])->name('sales-invoices.mark-unpaid');

    // Purchase Invoices
    Route::resource('purchase-invoices', PurchaseInvoicesController::class);
    Route::get('/purchase-invoices/{uid}/print', [PurchaseInvoicesController::class, 'print'])->name('purchase-invoices.print');

    // Inventory
    Route::get('/inventories', [InventoriesController::class, 'index'])->name('inventories.index');
    Route::get('/inventories/print', [InventoriesController::class, 'printBalance'])->name('inventories.print');
    Route::get('/inventories/create', [InventoriesController::class, 'create'])->name('inventories.create');
    Route::post('/inventories', [InventoriesController::class, 'store'])->name('inventories.store');
    Route::get('/inventories/{uid}', [InventoriesController::class, 'show'])->name('inventories.show');
    Route::get('/inventories/{uid}/edit', [InventoriesController::class, 'edit'])->name('inventories.edit');
    Route::put('/inventories/{uid}', [InventoriesController::class, 'update'])->name('inventories.update');
    Route::delete('/inventories/{uid}', [InventoriesController::class, 'destroy'])->name('inventories.destroy');

    // Expenses
    Route::resource('expenses', ExpensesController::class);

    // Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportsController::class, 'index'])->name('index');
        Route::get('/sales-items', [ReportsController::class, 'salesItems'])->name('sales-items');
        Route::get('/daily', [ReportsController::class, 'daily'])->name('daily');
        Route::get('/payments', [ReportsController::class, 'payments'])->name('payments');
        Route::get('/vendor-payments', [ReportsController::class, 'vendorPayments'])->name('vendor-payments');
        Route::get('/terminal', [ReportsController::class, 'terminal'])->name('terminal');
        Route::get('/financial', [ReportsController::class, 'financial'])->name('financial');
        Route::get('/sales', [ReportsController::class, 'sales'])->name('sales');
        Route::get('/purchases', [ReportsController::class, 'purchases'])->name('purchases');
        Route::get('/expenses', [ReportsController::class, 'expenses'])->name('expenses');
        Route::get('/inventory', [ReportsController::class, 'inventory'])->name('inventory');
        Route::get('/branch', [ReportsController::class, 'branch'])->name('branch');
        Route::get('/user', [ReportsController::class, 'user'])->name('user');
    });

    // Users: Software role only (blocks self-elevation via Modules)
    Route::middleware(['role.software'])->prefix('users')->name('users.')->group(function () {
        Route::get('/', [UsersController::class, 'index'])->name('index');
        Route::get('/create', [UsersController::class, 'create'])->name('create');
        Route::post('/', [UsersController::class, 'store'])->name('store');
        Route::get('/{uid}', [UsersController::class, 'show'])->name('show');
        Route::get('/{uid}/edit', [UsersController::class, 'edit'])->name('edit');
        Route::put('/{uid}', [UsersController::class, 'update'])->name('update');
        Route::delete('/{uid}', [UsersController::class, 'destroy'])->name('destroy');
    });

    // Branches (Admin only)
    Route::resource('branches', BranchesController::class);

    // Sales Returns
    Route::resource('sales-returns', SalesReturnsController::class);
    
    // Customer & Vendor Payments
    Route::resource('customer-payments', CustomerPaymentsController::class);
    Route::resource('vendor-payments', VendorPaymentsController::class);
    
    // Stock Adjustments
    Route::resource('stock-adjustments', StockAdjustmentsController::class);
    
    // Wastage
    Route::resource('wastage', WastageController::class);
    
    // Product Categories & Expense Categories
    Route::resource('product-categories', ProductCategoriesController::class);
    Route::resource('expense-categories', ExpenseCategoriesController::class);
    
    // Warehouses
    Route::resource('warehouses', WarehousesController::class);

    // Employees & Payroll
    Route::get('/employees/salary-payments', [EmployeesController::class, 'salaryPayments'])->name('employees.salary-payments');
    Route::resource('employees', EmployeesController::class);
    Route::get('/employees/{uid}/payroll', [EmployeesController::class, 'payroll'])->name('employees.payroll');
    Route::post('/employees/{uid}/allowances', [EmployeesController::class, 'storeAllowance'])->name('employees.store-allowance');
    Route::delete('/employees/{uid}/allowances/{allowanceUid}', [EmployeesController::class, 'destroyAllowance'])->name('employees.destroy-allowance');
    Route::post('/employees/{uid}/deductions', [EmployeesController::class, 'storeDeduction'])->name('employees.store-deduction');
    Route::delete('/employees/{uid}/deductions/{deductionUid}', [EmployeesController::class, 'destroyDeduction'])->name('employees.destroy-deduction');
    Route::post('/employees/payment', [EmployeesController::class, 'storePayment'])->name('employees.store-payment');
    Route::delete('/employees/{uid}/payments/{paymentUid}', [EmployeesController::class, 'destroyPayment'])->name('employees.destroy-payment');
    
    // Billing (monthly bills, collections, invoices, arrears/advance)
    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/', [BillingController::class, 'monthlyBills'])->name('index');
        Route::get('/monthly-bills', [BillingController::class, 'monthlyBills'])->name('monthly-bills');
        Route::get('/collections', [BillingController::class, 'collections'])->name('collections');
        Route::get('/invoices', [BillingController::class, 'invoices'])->name('invoices');
        Route::get('/add-balance', [BillingController::class, 'addBalance'])->name('add-balance');
        Route::post('/add-balance', [BillingController::class, 'storeBalance'])->name('store-balance');
        Route::get('/generate-bill', [BillingController::class, 'generateBill'])->name('generate-bill');
    });

    // Monthly Supply (daily board + assignments + month bills)
    Route::prefix('monthly-supply')->name('monthly-supply.')->group(function () {
        Route::get('/', [MonthlySupplyController::class, 'index'])->name('index');
        Route::get('/create', [MonthlySupplyController::class, 'create'])->name('create');
        Route::post('/', [MonthlySupplyController::class, 'store'])->name('store');
        Route::get('/month-bill', [MonthlySupplyController::class, 'monthBill'])->name('month-bill');
        Route::post('/mark-supplied', [MonthlySupplyController::class, 'markSupplied'])->name('mark-supplied');
        Route::post('/skip', [MonthlySupplyController::class, 'skip'])->name('skip');
        Route::get('/{uid}/edit', [MonthlySupplyController::class, 'edit'])->name('edit');
        Route::put('/{uid}', [MonthlySupplyController::class, 'update'])->name('update');
        Route::delete('/{uid}', [MonthlySupplyController::class, 'destroyAssignment'])->name('destroy-assignment');
    });
    
    // Yogurt Production
    Route::prefix('yogurt-production')->name('yogurt-production.')->group(function () {
        Route::get('/', [YogurtProductionController::class, 'index'])->name('index');
        Route::get('/create', [YogurtProductionController::class, 'create'])->name('create');
        Route::post('/', [YogurtProductionController::class, 'store'])->name('store');
        Route::post('/calculate-yield', [YogurtProductionController::class, 'calculateYield'])->name('calculate-yield');
    });
    
    // Config key/value table (Admin only)
    Route::prefix('config')->name('config.')->group(function () {
        Route::get('/', [ConfigController::class, 'index'])->name('index');
        Route::post('/', [ConfigController::class, 'store'])->name('store');
        Route::delete('/{configkey}', [ConfigController::class, 'destroy'])->name('destroy');
    });

    // Configurations (Admin only)
    Route::prefix('configurations')->name('configurations.')->group(function () {
        Route::get('/', [ConfigurationsController::class, 'index'])->name('index');
        Route::get('/create', [ConfigurationsController::class, 'create'])->name('create');
        Route::post('/', [ConfigurationsController::class, 'store'])->name('store');
        Route::post('/test-connection', [ConfigurationsController::class, 'testConnection'])->name('test-connection');
        Route::get('/{uid}/edit', [ConfigurationsController::class, 'edit'])->name('edit');
        Route::put('/{uid}', [ConfigurationsController::class, 'update'])->name('update');
        Route::delete('/{uid}', [ConfigurationsController::class, 'destroy'])->name('destroy');
        Route::post('/{uid}/activate', [ConfigurationsController::class, 'activate'])->name('activate');
        Route::post('/{uid}/deactivate', [ConfigurationsController::class, 'deactivate'])->name('deactivate');
    });
    
    // Audit Logs (View only)
    Route::prefix('audit-logs')->name('audit-logs.')->group(function () {
        Route::get('/', [AuditLogsController::class, 'index'])->name('index');
        Route::get('/{uid}', [AuditLogsController::class, 'show'])->name('show');
    });
});



