@extends('layouts.app')

@section('title', 'Monthly Bills')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Monthly Bills</h1>
            <p class="text-muted mb-0">
                {{ $months[$billingMonth] ?? $billingMonth }} {{ $billingYear }}
                ({{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} – {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }})
            </p>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="bg-white border rounded p-3 mb-3">
        <form method="GET" action="{{ route('billing.monthly-bills') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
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
            <div class="col-md-4">
                <label class="form-label small mb-0" for="filter">Filter</label>
                <input type="text" id="filter" name="filter" class="form-control form-control-sm"
                       value="{{ $filter }}" placeholder="Customer name, code, or mobile…">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
                @if($filter !== '')
                    <a href="{{ route('billing.monthly-bills', ['billing_month' => $billingMonth, 'billing_year' => $billingYear]) }}"
                       class="btn btn-sm btn-outline-secondary">Clear</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Customer</th>
                            <th class="text-end">Invoices</th>
                            <th class="text-end">Month Amount</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Balance</th>
                            <th class="text-end">Arrears</th>
                            <th class="text-end">Advance</th>
                            <th class="text-end">Bill Total</th>
                            <th class="text-nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            @php $c = $row['customer']; @endphp
                            <tr>
                                <td>{{ $c->customer_code }}</td>
                                <td>{{ $c->customer_name }}</td>
                                <td class="text-end">{{ $row['invoice_count'] }}</td>
                                <td class="text-end">{{ number_format($row['total_amount'], 2) }}</td>
                                <td class="text-end">{{ number_format($row['total_paid'], 2) }}</td>
                                <td class="text-end">{{ number_format($row['total_balance'], 2) }}</td>
                                <td class="text-end text-danger">{{ number_format($row['opening'], 2) }}</td>
                                <td class="text-end text-success">{{ number_format($row['advance'], 2) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($row['bill_total'], 2) }}</td>
                                <td class="text-nowrap">
                                    <a class="btn btn-sm btn-success"
                                       href="{{ route('customer-payments.create', [
                                           'customer_uid' => $c->uid,
                                           'return_to' => route('billing.monthly-bills', [
                                               'billing_month' => $billingMonth,
                                               'billing_year' => $billingYear,
                                               'filter' => $filter,
                                           ], false),
                                       ]) }}">Add Payment</a>
                                    <a class="btn btn-sm btn-outline-primary"
                                       href="{{ route('billing.invoices', [
                                           'billing_month' => $billingMonth,
                                           'billing_year' => $billingYear,
                                           'customer_uid' => $c->uid,
                                           'scope' => 'period',
                                       ]) }}">Open Invoices</a>
                                    <a class="btn btn-sm btn-primary"
                                       href="{{ route('billing.generate-bill', [
                                           'customer_uid' => $c->uid,
                                           'billing_month' => $billingMonth,
                                           'billing_year' => $billingYear,
                                       ]) }}">Generate Bill</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">No monthly customers found for this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
