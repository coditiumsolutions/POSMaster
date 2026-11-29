@extends('layouts.app')

@section('title', 'Admin Overview')

@section('content')
<div class="container-fluid admin-page dash-page">
    <div class="dash-page-header mb-3">
        <h1 class="h3 page-heading mb-1">Admin Overview</h1>
        <p class="text-muted mb-0">Terminal sales totals and available product quantity.</p>
    </div>

    <form method="GET" class="dash-filter-bar row g-2 align-items-end mb-3">
        <div class="col-6 col-sm-auto">
            <label class="form-label mb-0 small" for="date_from">From</label>
            <input type="date" id="date_from" name="date_from" class="form-control form-control-sm" value="{{ $dateFrom }}">
        </div>
        <div class="col-6 col-sm-auto">
            <label class="form-label mb-0 small" for="date_to">To</label>
            <input type="date" id="date_to" name="date_to" class="form-control form-control-sm" value="{{ $dateTo }}">
        </div>
        <div class="col-12 col-sm-auto dash-filter-actions">
            <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
            <a href="{{ route('admin.index') }}" class="btn btn-sm btn-outline-secondary">Today</a>
        </div>
    </form>

    <div class="row g-2 g-md-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="dash-metric-card border rounded bg-white p-3 h-100">
                <div class="text-muted small">Available Product Qty</div>
                <strong class="dash-metric-value">{{ number_format($availableQty, 0) }}</strong>
                <div class="small text-muted mt-1">
                    {{ $productsWithStock }} of {{ $activeProductCount }} active products in stock
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dash-metric-card border rounded bg-white p-3 h-100">
                <div class="text-muted small">Terminals with Sales</div>
                <strong class="dash-metric-value">{{ $salesSummary['terminals'] }}</strong>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dash-metric-card border rounded bg-white p-3 h-100">
                <div class="text-muted small">Invoices</div>
                <strong class="dash-metric-value">{{ number_format($salesSummary['invoices']) }}</strong>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dash-metric-card border rounded bg-white p-3 h-100">
                <div class="text-muted small">Total Sales</div>
                <strong class="dash-metric-value">Rs. {{ number_format($salesSummary['sales'], 2) }}</strong>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded dash-panel">
        <div class="px-3 py-2 border-bottom fw-semibold">Sales by Terminal</div>

        <div class="d-none d-md-block table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Terminal</th>
                        <th class="text-end">Invoices</th>
                        <th class="text-end">Sales</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salesByTerminal as $row)
                        <tr>
                            <td>{{ $row->terminal_name }}</td>
                            <td class="text-end">{{ number_format((int) $row->invoice_count) }}</td>
                            <td class="text-end">Rs. {{ number_format((float) $row->total_sales, 2) }}</td>
                            <td class="text-end">Rs. {{ number_format((float) $row->total_paid, 2) }}</td>
                            <td class="text-end">Rs. {{ number_format((float) $row->total_balance, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No sales for this date range</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($salesByTerminal->isNotEmpty())
                    <tfoot>
                        <tr class="fw-semibold">
                            <td>Total</td>
                            <td class="text-end">{{ number_format($salesSummary['invoices']) }}</td>
                            <td class="text-end">Rs. {{ number_format($salesSummary['sales'], 2) }}</td>
                            <td class="text-end">Rs. {{ number_format($salesSummary['paid'], 2) }}</td>
                            <td class="text-end">Rs. {{ number_format($salesSummary['balance'], 2) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <div class="d-md-none admin-terminal-cards p-2">
            @forelse($salesByTerminal as $row)
                <div class="admin-terminal-card border rounded p-3 mb-2">
                    <div class="fw-semibold mb-2">{{ $row->terminal_name }}</div>
                    <div class="row g-2 small">
                        <div class="col-6">
                            <div class="text-muted">Invoices</div>
                            <div class="fw-semibold">{{ number_format((int) $row->invoice_count) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Sales</div>
                            <div class="fw-semibold">Rs. {{ number_format((float) $row->total_sales, 2) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Paid</div>
                            <div class="fw-semibold">Rs. {{ number_format((float) $row->total_paid, 2) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Balance</div>
                            <div class="fw-semibold">Rs. {{ number_format((float) $row->total_balance, 2) }}</div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-4">No sales for this date range</div>
            @endforelse

            @if($salesByTerminal->isNotEmpty())
                <div class="admin-terminal-card border rounded p-3 bg-light">
                    <div class="fw-semibold mb-2">Total</div>
                    <div class="row g-2 small">
                        <div class="col-6">
                            <div class="text-muted">Invoices</div>
                            <div class="fw-semibold">{{ number_format($salesSummary['invoices']) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Sales</div>
                            <div class="fw-semibold">Rs. {{ number_format($salesSummary['sales'], 2) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Paid</div>
                            <div class="fw-semibold">Rs. {{ number_format($salesSummary['paid'], 2) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Balance</div>
                            <div class="fw-semibold">Rs. {{ number_format($salesSummary['balance'], 2) }}</div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
