@extends('layouts.app')

@section('title', 'Add Balance')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Add Balance</h1>
            <p class="text-muted mb-0">Set Arrears and Advance for monthly customers.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="bg-white border rounded p-3 mb-3">
        <form method="GET" action="{{ route('billing.add-balance') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small mb-0" for="filter">Filter</label>
                <input type="text" id="filter" name="filter" class="form-control form-control-sm"
                       value="{{ $filter }}" placeholder="Customer name, code, or mobile…">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
                @if($filter !== '')
                    <a href="{{ route('billing.add-balance') }}" class="btn btn-sm btn-outline-secondary">Clear</a>
                @endif
            </div>
        </form>
    </div>

    @foreach($customers as $customer)
        <form id="balance-form-{{ $customer->uid }}" method="POST" action="{{ route('billing.store-balance') }}" class="d-none">
            @csrf
            <input type="hidden" name="customer_uid" value="{{ $customer->uid }}">
            <input type="hidden" name="filter" value="{{ $filter }}">
        </form>
    @endforeach

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Customer</th>
                            <th style="min-width: 140px;">Arrears</th>
                            <th style="min-width: 140px;">Advance</th>
                            <th class="text-nowrap">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            <tr>
                                <td>{{ $customer->customer_code }}</td>
                                <td>{{ $customer->customer_name }}</td>
                                <td>
                                    <input form="balance-form-{{ $customer->uid }}"
                                           type="number" step="0.01" min="0" name="opening_balance"
                                           class="form-control form-control-sm"
                                           value="{{ number_format((float) ($customer->opening_balance ?? 0), 2, '.', '') }}">
                                </td>
                                <td>
                                    <input form="balance-form-{{ $customer->uid }}"
                                           type="number" step="0.01" min="0" name="advance_balance"
                                           class="form-control form-control-sm"
                                           value="{{ number_format((float) ($customer->advance_balance ?? 0), 2, '.', '') }}">
                                </td>
                                <td>
                                    <button form="balance-form-{{ $customer->uid }}" type="submit" class="btn btn-sm btn-primary">Save</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No monthly customers found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $customers->links() }}</div>
        </div>
    </div>
</div>
@endsection
