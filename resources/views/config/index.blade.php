@extends('layouts.app')

@section('title', 'Config')

@section('content')
<div class="container-fluid">
    <h1 class="h3 page-heading mb-2">Config</h1>
    <p class="text-muted mb-3">Store lists such as cities or payment types. Separate values with commas.</p>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('config.store') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-3">
                    <label class="form-label mb-0 small" for="configkey">Config Key</label>
                    <input type="text" id="configkey" name="configkey" class="form-control form-control-sm" maxlength="100" required placeholder="paymentmethod">
                </div>
                <div class="col-md-7">
                    <label class="form-label mb-0 small" for="configvalue">Config Value</label>
                    <input type="text" id="configvalue" name="configvalue" class="form-control form-control-sm" maxlength="2000" placeholder="Cash, EasyPaisa, JazzCash, UPaisa, Bank">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100">Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive bg-white border rounded">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th style="width:70px;">ID</th>
                    <th style="width:180px;">Config Key</th>
                    <th>Config Value</th>
                    <th style="width:90px;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row->id }}</td>
                        <td><strong>{{ $row->configkey }}</strong></td>
                        <td>{{ $row->configvalue }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('config.destroy', $row->configkey) }}" onsubmit="return confirm('Delete this config key?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">No config rows yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
