<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || !$user->isAdmin()) {
                abort(403, 'Only administrators can access the admin overview.');
            }
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $dateFrom = trim((string) $request->get('date_from', now()->toDateString()));
        $dateTo = trim((string) $request->get('date_to', now()->toDateString()));

        try {
            $dateFrom = \Carbon\Carbon::parse($dateFrom)->toDateString();
        } catch (\Throwable $e) {
            $dateFrom = now()->toDateString();
        }
        try {
            $dateTo = \Carbon\Carbon::parse($dateTo)->toDateString();
        } catch (\Throwable $e) {
            $dateTo = now()->toDateString();
        }

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $salesByTerminal = SalesInvoice::query()
            ->whereDate('invoice_date', '>=', $dateFrom)
            ->whereDate('invoice_date', '<=', $dateTo)
            ->where('invoice_status', '!=', 'Cancelled')
            ->select(
                'terminal',
                DB::raw('COUNT(*) as invoice_count'),
                DB::raw('COALESCE(SUM(net_amount), 0) as total_sales'),
                DB::raw('COALESCE(SUM(paid_amount), 0) as total_paid'),
                DB::raw('COALESCE(SUM(balance_amount), 0) as total_balance')
            )
            ->groupBy('terminal')
            ->orderByDesc('total_sales')
            ->get()
            ->map(function ($row) {
                $name = trim((string) ($row->terminal ?? ''));
                $row->terminal_name = $name !== '' ? $name : 'Unassigned';
                return $row;
            })
            ->sortByDesc(fn ($row) => (float) $row->total_sales)
            ->values();

        $salesSummary = [
            'terminals' => $salesByTerminal->count(),
            'invoices' => (int) $salesByTerminal->sum('invoice_count'),
            'sales' => (float) $salesByTerminal->sum('total_sales'),
            'paid' => (float) $salesByTerminal->sum('total_paid'),
            'balance' => (float) $salesByTerminal->sum('total_balance'),
        ];

        $qtyColumn = Schema::hasColumn('inventories', 'quantity_available')
            ? 'quantity_available'
            : 'quantity_in_stock';

        $availableQty = (float) Inventory::query()
            ->join('products', 'inventories.product_uid', '=', 'products.uid')
            ->where('products.is_active', true)
            ->sum('inventories.' . $qtyColumn);

        $activeProductCount = (int) Product::where('is_active', true)->count();
        $productsWithStock = (int) Inventory::query()
            ->join('products', 'inventories.product_uid', '=', 'products.uid')
            ->where('products.is_active', true)
            ->where('inventories.' . $qtyColumn, '>', 0)
            ->selectRaw('COUNT(DISTINCT inventories.product_uid) as c')
            ->value('c');

        return view('admin.index', compact(
            'salesByTerminal',
            'salesSummary',
            'availableQty',
            'activeProductCount',
            'productsWithStock',
            'dateFrom',
            'dateTo'
        ));
    }
}
