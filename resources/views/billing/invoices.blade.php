@extends('layouts.app')

@section('title', 'Sale Invoices')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Sale Invoices</h1>
            <p class="text-muted mb-0">
                {{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} – {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }}
            </p>
        </div>
    </div>

    <div class="bg-white border rounded p-3 mb-3">
        <form method="GET" action="{{ route('billing.invoices') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small mb-0" for="start_date">Start Date</label>
                <input type="date" id="start_date" name="start_date" class="form-control form-control-sm"
                       value="{{ $from }}">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0" for="end_date">End Date</label>
                <input type="date" id="end_date" name="end_date" class="form-control form-control-sm"
                       value="{{ $to }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0" for="customer_type">Customer Type</label>
                <select id="customer_type" name="customer_type" class="form-select form-select-sm">
                    <option value="">All customers</option>
                    <option value="walkin" @selected(($customerType ?? '') === 'walkin')>Walkin</option>
                    <option value="monthly" @selected(($customerType ?? '') === 'monthly')>Monthly</option>
                    <option value="credit" @selected(($customerType ?? '') === 'credit')>Credit Customers</option>
                </select>
            </div>
            @if(!empty($customerUid))
                <input type="hidden" name="customer_uid" value="{{ $customerUid }}">
            @endif
            <div class="col-md-3">
                <label class="form-label small mb-0" for="filter">Filter</label>
                <input type="text" id="filter" name="filter" class="form-control form-control-sm"
                       value="{{ $filter }}" placeholder="Invoice no, customer…">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Invoice No</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Type</th>
                            <th class="text-end">Net</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Balance</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                            <tr>
                                <td>{{ $invoice->invoice_no }}</td>
                                <td>{{ optional($invoice->invoice_date)->format('d-M-Y') }}</td>
                                <td>{{ optional($invoice->customer)->customer_name ?: 'Walk-in' }}</td>
                                <td>{{ $invoice->pos_type ?: '—' }}</td>
                                <td class="text-end">{{ number_format($invoice->net_amount, 2) }}</td>
                                <td class="text-end">{{ number_format($invoice->paid_amount, 2) }}</td>
                                <td class="text-end">{{ number_format($invoice->balance_amount, 2) }}</td>
                                <td>
                                    <span class="badge bg-{{ $invoice->payment_status == 'Paid' ? 'success' : 'warning' }}">
                                        {{ $invoice->payment_status }}
                                    </span>
                                </td>
                                <td class="text-nowrap">
                                    <a href="{{ route('sales-invoices.show', $invoice->uid) }}" class="btn btn-sm btn-info">View</a>
                                    <a href="{{ route('sales-invoices.print', $invoice->uid) }}" class="btn btn-sm btn-secondary" target="_blank">Print</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">No invoices found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 d-flex justify-content-between flex-wrap gap-2">
                <div>
                    <strong>Net:</strong> Rs. {{ number_format($totals['net'], 2) }}
                    · <strong>Paid:</strong> Rs. {{ number_format($totals['paid'], 2) }}
                    · <strong>Balance:</strong> Rs. {{ number_format($totals['balance'], 2) }}
                </div>
                {{ $invoices->links() }}
            </div>
        </div>
    </div>
</div>
@endsection
