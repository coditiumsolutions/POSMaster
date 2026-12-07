@extends('layouts.app')

@section('title', 'Generate Bill — ' . $customer->customer_name)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Monthly Bill</h1>
            <p class="text-muted mb-0">
                {{ $customer->customer_name }} ({{ $customer->customer_code }})
                · {{ $months[$billingMonth] ?? $billingMonth }} {{ $billingYear }}
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('billing.monthly-bills', ['billing_month' => $billingMonth, 'billing_year' => $billingYear]) }}"
               class="btn btn-outline-secondary">Back to Monthly Bills</a>
            <a href="{{ route('billing.generate-bill', [
                    'customer_uid' => $customer->uid,
                    'billing_month' => $billingMonth,
                    'billing_year' => $billingYear,
                    'print' => 1,
                ]) }}"
               class="btn btn-primary" target="_blank">Print Bill</a>
            <a href="{{ route('customer-payments.create', [
                    'customer_uid' => $customer->uid,
                    'return_to' => url()->full(),
                ]) }}"
               class="btn btn-success">Add Payment</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Month Amount</div>
                <div class="h5 mb-0">Rs. {{ number_format($totalAmount, 2) }}</div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Paid</div>
                <div class="h5 mb-0">Rs. {{ number_format($totalPaid, 2) }}</div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Balance</div>
                <div class="h5 mb-0">Rs. {{ number_format($totalBalance, 2) }}</div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Arrears</div>
                <div class="h5 mb-0 text-danger">Rs. {{ number_format($opening, 2) }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-3 bg-white">
                <div class="text-muted small">Bill Total (Arrears + Balance − Advance)</div>
                <div class="h5 mb-0">Rs. {{ number_format($billTotal, 2) }}</div>
                <div class="small text-muted">Advance: Rs. {{ number_format($advance, 2) }}</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><strong>Supplied Items</strong></div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr>
                            <td>{{ $item['product_name'] }}</td>
                            <td class="text-end">{{ number_format($item['quantity'], 3) }}</td>
                            <td class="text-end">{{ number_format($item['amount'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-3">No supplied items for this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><strong>Daily Invoices ({{ $invoices->count() }})</strong></div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th class="text-end">Net</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $invoice)
                        <tr>
                            <td>{{ $invoice->invoice_no }}</td>
                            <td>{{ optional($invoice->invoice_date)->format('d-M-Y') }}</td>
                            <td class="text-end">{{ number_format($invoice->net_amount, 2) }}</td>
                            <td class="text-end">{{ number_format($invoice->paid_amount, 2) }}</td>
                            <td class="text-end">{{ number_format($invoice->balance_amount, 2) }}</td>
                            <td>
                                <a href="{{ route('sales-invoices.show', $invoice->uid) }}" class="btn btn-sm btn-outline-secondary">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">No invoices in this billing period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
