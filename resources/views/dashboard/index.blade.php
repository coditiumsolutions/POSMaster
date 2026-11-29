@extends('layouts.app')

@section('title', 'Dashboard - LipSip POS')

@section('content')
@php
    $topLabels = $topInventoryRemaining->pluck('product_name')->map(fn ($n) => \Illuminate\Support\Str::limit((string) $n, 22))->values();
    $topValues = $topInventoryRemaining->pluck('quantity_in_stock')->map(fn ($q) => (float) $q)->values();
    $lowLabels = $lowInventoryRemaining->pluck('product_name')->map(fn ($n) => \Illuminate\Support\Str::limit((string) $n, 22))->values();
    $lowValues = $lowInventoryRemaining->pluck('quantity_in_stock')->map(fn ($q) => (float) $q)->values();
@endphp
<div class="container-fluid dash-page">
    <div class="dash-page-header mb-3 mb-md-4">
        <h1 class="h3 page-heading mb-0">Dashboard</h1>
    </div>

    <div class="row g-2 g-md-3 mb-3 mb-md-4">
        <div class="col-6 col-lg-3">
            <div class="card bg-primary text-white h-100 dash-summary-card">
                <div class="card-body">
                    <h5 class="card-title">Today's Sales</h5>
                    <div class="dash-summary-value">Rs. {{ number_format($todaySales, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-success text-white h-100 dash-summary-card">
                <div class="card-body">
                    <h5 class="card-title">Month Sales</h5>
                    <div class="dash-summary-value">Rs. {{ number_format($monthSales, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-warning text-white h-100 dash-summary-card">
                <div class="card-body">
                    <h5 class="card-title">Today's Purchases</h5>
                    <div class="dash-summary-value">Rs. {{ number_format($todayPurchases, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-danger text-white h-100 dash-summary-card">
                <div class="card-body">
                    <h5 class="card-title">Today's Expenses</h5>
                    <div class="dash-summary-value">Rs. {{ number_format($todayExpenses, 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-2 g-md-3 mb-3 mb-md-4">
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                    <h5 class="card-title mb-0">Top Inventory Remaining</h5>
                    <a href="{{ route('inventories.index') }}" class="small">View all</a>
                </div>
                <div class="card-body">
                    @if($topInventoryRemaining->isEmpty())
                        <p class="text-muted mb-0 text-center py-4">No stock available</p>
                    @else
                        <div class="dash-chart-wrap">
                            <canvas id="topInventoryChart" aria-label="Top inventory remaining bar chart"></canvas>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                    <h5 class="card-title mb-0">Lowest Inventory Remaining</h5>
                    <a href="{{ route('inventories.index') }}" class="small">View all</a>
                </div>
                <div class="card-body">
                    @if($lowInventoryRemaining->isEmpty())
                        <p class="text-muted mb-0 text-center py-4">No inventory records</p>
                    @else
                        <div class="dash-chart-wrap">
                            <canvas id="lowInventoryChart" aria-label="Lowest inventory remaining bar chart"></canvas>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-2 g-md-3">
        <div class="col-12 col-lg-6 mb-3 mb-lg-0">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">Recent Sales</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive dash-table-wrap">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Invoice No</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentSales as $sale)
                                <tr>
                                    <td>{{ $sale->invoice_no }}</td>
                                    <td>{{ $sale->customer ? $sale->customer->customer_name : 'Walk-in' }}</td>
                                    <td class="text-nowrap">Rs. {{ number_format($sale->net_amount, 2) }}</td>
                                    <td class="text-nowrap">{{ $sale->invoice_date->format('Y-m-d H:i') }}</td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="text-center">No sales found</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">Low Stock Products</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive dash-table-wrap">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Current Stock</th>
                                    <th>Min Stock</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($lowStockProducts as $product)
                                <tr>
                                    <td>{{ $product->product_name }}</td>
                                    <td class="text-danger">{{ $product->quantity_in_stock }}</td>
                                    <td>{{ $product->minimum_stock }}</td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="3" class="text-center">All products are well stocked</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const topLabels = @json($topLabels);
    const topValues = @json($topValues);
    const lowLabels = @json($lowLabels);
    const lowValues = @json($lowValues);
    const isNarrow = window.matchMedia('(max-width: 767.98px)').matches;

    function makeBarChart(canvasId, labels, values, color) {
        const el = document.getElementById(canvasId);
        if (!el || !labels.length) return;

        new Chart(el, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Qty Remaining',
                    data: values,
                    backgroundColor: color,
                    borderRadius: 4,
                    maxBarThickness: isNarrow ? 18 : 28
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return 'Qty: ' + Number(ctx.raw).toLocaleString(undefined, {
                                    minimumFractionDigits: 0,
                                    maximumFractionDigits: 3
                                });
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            maxRotation: isNarrow ? 60 : 45,
                            minRotation: isNarrow ? 60 : 45,
                            autoSkip: true,
                            maxTicksLimit: isNarrow ? 8 : 15,
                            font: { size: isNarrow ? 9 : 10 }
                        },
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { font: { size: isNarrow ? 10 : 11 } },
                        title: { display: !isNarrow, text: 'Remaining Qty' }
                    }
                }
            }
        });
    }

    makeBarChart('topInventoryChart', topLabels, topValues, 'rgba(15, 118, 110, 0.75)');
    makeBarChart('lowInventoryChart', lowLabels, lowValues, 'rgba(220, 38, 38, 0.7)');
});
</script>
@endpush
