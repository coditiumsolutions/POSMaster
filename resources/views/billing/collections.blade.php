@extends('layouts.app')

@section('title', 'Collections')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Collections</h1>
            <p class="text-muted mb-0">
                POS sales and customer payment collections for
                {{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} – {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }}
            </p>
        </div>
    </div>

    <div class="bg-white border rounded p-3 mb-3">
        <form method="GET" action="{{ route('billing.collections') }}" class="row g-2 align-items-end">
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

    <ul class="nav nav-tabs" id="collectionsTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="payment-detail-tab" data-bs-toggle="tab"
                    data-bs-target="#payment-detail" type="button" role="tab"
                    aria-controls="payment-detail" aria-selected="true">
                Payment Detail
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="day-wise-tab" data-bs-toggle="tab"
                    data-bs-target="#day-wise" type="button" role="tab"
                    aria-controls="day-wise" aria-selected="false">
                Day-wise Collection
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="payment-mode-tab" data-bs-toggle="tab"
                    data-bs-target="#payment-mode" type="button" role="tab"
                    aria-controls="payment-mode" aria-selected="false">
                By Payment Mode
            </button>
        </li>
    </ul>

    <div class="tab-content border border-top-0 rounded-bottom bg-white mb-3" id="collectionsTabsContent">
        <div class="tab-pane fade show active" id="payment-detail" role="tabpanel" aria-labelledby="payment-detail-tab">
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

        <div class="tab-pane fade" id="day-wise" role="tabpanel" aria-labelledby="day-wise-tab">
            <div class="table-responsive">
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

        <div class="tab-pane fade" id="payment-mode" role="tabpanel" aria-labelledby="payment-mode-tab">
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
@endsection
