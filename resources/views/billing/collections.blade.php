@extends('layouts.app')

@section('title', 'Collections')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Collections</h1>
            <p class="text-muted mb-0">
                POS sales and customer payment collections for {{ $months[$billingMonth] ?? $billingMonth }} {{ $billingYear }}
            </p>
        </div>
    </div>

    <div class="bg-white border rounded p-3 mb-3">
        <form method="GET" action="{{ route('billing.collections') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-0" for="billing_month">Billing Month</label>
                <select id="billing_month" name="billing_month" class="form-select form-select-sm">
                    @foreach($months as $num => $label)
                        <option value="{{ $num }}" @selected((int)$billingMonth === (int)$num)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0" for="billing_year">Billing Year</label>
                <select id="billing_year" name="billing_year" class="form-select form-select-sm">
                    @foreach($years as $y)
                        <option value="{{ $y }}" @selected((int)$billingYear === (int)$y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Payments</div>
                <div class="h4 mb-0">{{ number_format($summary['payment_count']) }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Total Collected</div>
                <div class="h4 mb-0 text-success">Rs. {{ number_format($summary['total_collected'], 2) }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Applied to Invoices</div>
                <div class="h4 mb-0">Rs. {{ number_format($summary['applied_to_invoices'], 2) }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Unapplied / Advance</div>
                <div class="h4 mb-0">Rs. {{ number_format($summary['unapplied'], 2) }}</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><strong>By Payment Mode</strong></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Mode</th>
                                <th class="text-end">Count</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($byMode as $row)
                                <tr>
                                    <td>{{ $row->payment_mode ?: '—' }}</td>
                                    <td class="text-end">{{ $row->cnt }}</td>
                                    <td class="text-end">{{ number_format($row->total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-3">No collections this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><strong>Day-wise Collection</strong></div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 280px;">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th class="text-end">Payments</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($byDay as $row)
                                    <tr>
                                        <td>{{ \Carbon\Carbon::parse($row->pay_day)->format('d-M-Y') }}</td>
                                        <td class="text-end">{{ $row->cnt }}</td>
                                        <td class="text-end">{{ number_format($row->total, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-3">No day-wise data.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><strong>Payment Detail</strong></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Ref No</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Mode</th>
                            <th class="text-end">Amount</th>
                            <th>Source / Reference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payments as $payment)
                            <tr>
                                <td>{{ $payment->ref_no }}</td>
                                <td>{{ optional($payment->collection_date)->format('d-M-Y') }}</td>
                                <td>{{ $payment->customer_name ?: '—' }}</td>
                                <td>{{ $payment->payment_mode ?: '—' }}</td>
                                <td class="text-end">{{ number_format($payment->amount, 2) }}</td>
                                <td>
                                    <small>
                                        {{ ($payment->source ?? '') === 'receipt' ? 'Receipt' : 'POS / Invoice' }}
                                        @if(!empty($payment->reference))
                                            · {{ $payment->reference }}
                                        @endif
                                    </small>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No collections found for this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $payments->links() }}</div>
        </div>
    </div>
</div>
@endsection
