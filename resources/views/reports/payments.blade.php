@extends('layouts.app')

@section('title', 'Payment Report')

@section('content')
<div class="container-fluid">
    <h1 class="h3 page-heading mb-3">Payment Report</h1>

    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-auto">
            <label class="form-label mb-0 small" for="date_from">From</label>
            <input type="text" id="date_from" name="date_from"
                   class="form-control form-control-sm report-date-input"
                   value="{{ $dateFromDisplay }}" placeholder="24-Nov-2026" autocomplete="off">
        </div>
        <div class="col-auto">
            <label class="form-label mb-0 small" for="date_to">To</label>
            <input type="text" id="date_to" name="date_to"
                   class="form-control form-control-sm report-date-input"
                   value="{{ $dateToDisplay }}" placeholder="24-Nov-2026" autocomplete="off">
        </div>
        <div class="col-md-3 col-lg-2">
            <label class="form-label mb-0 small" for="customer_type">Customers</label>
            <select id="customer_type" name="customer_type" class="form-select form-select-sm">
                <option value="">All</option>
                @foreach($allowedCustomerTypes as $type)
                    <option value="{{ $type }}" @selected(($customerType ?? '') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
            <a href="{{ route('reports.payments') }}" class="btn btn-sm btn-outline-secondary">Clear</a>
        </div>
    </form>

    @if(!empty($isAccountType))
        <div class="row g-2 mb-3">
            <div class="col-md-3"><div class="border rounded bg-white p-2">Invoices<br><strong>{{ $accountSummary['invoices'] }}</strong></div></div>
            <div class="col-md-3"><div class="border rounded bg-white p-2">Sales<br><strong>Rs. {{ number_format($accountSummary['sales'], 2) }}</strong></div></div>
            <div class="col-md-3"><div class="border rounded bg-white p-2">Paid<br><strong>Rs. {{ number_format($accountSummary['paid'], 2) }}</strong></div></div>
            <div class="col-md-3"><div class="border rounded bg-white p-2">Balance<br><strong>Rs. {{ number_format($accountSummary['balance'], 2) }}</strong></div></div>
        </div>
    @else
        <h2 class="h6 text-muted mb-2">Received by Payment Type</h2>
        <div class="row g-2 mb-3">
            @forelse($byMethod as $method => $stats)
                <div class="col-md-3">
                    <div class="border rounded bg-white p-2">
                        {{ $method }} = {{ number_format($stats['amount'], 0) }}<br>
                        <strong>Rs. {{ number_format($stats['amount'], 2) }}</strong>
                        <div class="small text-muted">{{ $stats['count'] }} payments</div>
                    </div>
                </div>
            @empty
                <div class="col-12 text-muted">No payments in range</div>
            @endforelse
        </div>
        <div class="table-responsive bg-white border rounded mb-3">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Payment Type</th>
                        <th class="text-end">Received</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($byMethod as $method => $stats)
                        <tr>
                            <td>{{ $method }}</td>
                            <td class="text-end">Rs. {{ number_format($stats['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <th>Total</th>
                        <th class="text-end">Rs. {{ number_format(collect($byMethod)->sum('amount'), 2) }}</th>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    <div class="table-responsive bg-white border rounded">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>POS Type</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th>Method</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Net</th>
                    <th class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>
                            <a href="{{ route('pos.print-invoice', $row->uid) }}" target="_blank">{{ $row->invoice_no }}</a>
                        </td>
                        <td>{{ optional($row->invoice_date)->format('d-M-Y') }}</td>
                        <td>{{ optional($row->customer)->customer_name ?: '—' }}</td>
                        <td>{{ $row->pos_type ?: 'Walk-In' }}</td>
                        <td>{{ $row->branch ?: '—' }}</td>
                        <td>{{ $row->payment_status ?: '—' }}</td>
                        <td>{{ optional($row->paymentMethod)->payment_method_name ?: ($row->pos_type === 'Credit' || $row->pos_type === 'Monthly' ? 'On Account' : '—') }}</td>
                        <td class="text-end">{{ number_format((float) $row->paid_amount, 2) }}</td>
                        <td class="text-end">{{ number_format((float) $row->net_amount, 2) }}</td>
                        <td class="text-end">{{ number_format((float) $row->balance_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">No records found</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($rows, 'links'))
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    flatpickr('.report-date-input', { dateFormat: 'd-M-Y', allowInput: true, disableMobile: true });
});
</script>
@endpush
