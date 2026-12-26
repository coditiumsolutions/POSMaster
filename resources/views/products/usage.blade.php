@extends('layouts.app')

@section('title', 'Product Delete Blocked')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 page-heading mb-1">Cannot delete product</h1>
            <p class="text-muted mb-0">{{ $label }}</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('products.edit', $product->uid) }}" class="btn btn-outline-primary">Edit Product</a>
            <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Back to Products</a>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="alert alert-warning">
        This product is still used in other records. Open a related invoice, or delete the sales invoice lines below.
        After every blocking record is removed, you can delete the product. You can also mark it inactive so it no longer appears on POS.
    </div>

    <div class="d-flex gap-2 flex-wrap mb-3">
        @if($product->is_active)
            <form method="POST" action="{{ route('products.deactivate', $product->uid) }}"
                  onsubmit="return confirm('Mark this product inactive? It will stay in history but hide from POS.');">
                @csrf
                <button type="submit" class="btn btn-outline-secondary">Mark Inactive</button>
            </form>
        @endif

        @if($usage['sales']->isNotEmpty())
            <form method="POST" action="{{ route('products.sales-lines.destroy-all', $product->uid) }}"
                  onsubmit="return confirm('Delete all {{ $usage['sales']->count() }} related sales invoice line(s) for this product? Invoice totals will be updated, and invoices with no remaining items will be cancelled.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Delete all related sales invoice lines</button>
            </form>
        @endif

        @if(!$usage['blocked'])
            <form method="POST" action="{{ route('products.destroy', $product->uid) }}"
                  onsubmit="return confirm('Permanently delete this product? This cannot be undone.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">Delete Product Now</button>
            </form>
        @endif
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h5 mb-3">Sales invoice lines ({{ $usage['sales']->count() }})</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Line Total</th>
                            <th class="text-nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($usage['sales'] as $line)
                            <tr>
                                <td>
                                    @if($line->sales_invoice_uid)
                                        <a href="{{ route('sales-invoices.show', ['sales_invoice' => $line->sales_invoice_uid, 'return_to' => '/products/' . $product->uid . '/usage']) }}">
                                            {{ $line->invoice_no ?: ('Invoice #' . $line->sales_invoice_uid) }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $line->invoice_date ? \Illuminate\Support\Carbon::parse($line->invoice_date)->format('d-M-Y H:i') : '—' }}</td>
                                <td>{{ $line->invoice_status ?: '—' }} / {{ $line->payment_status ?: '—' }}</td>
                                <td class="text-end">{{ number_format((float) $line->quantity, 3) }}</td>
                                <td class="text-end">Rs. {{ number_format((float) $line->total_amount, 2) }}</td>
                                <td class="text-nowrap">
                                    @if($line->sales_invoice_uid)
                                        <a href="{{ route('sales-invoices.show', ['sales_invoice' => $line->sales_invoice_uid, 'return_to' => '/products/' . $product->uid . '/usage']) }}"
                                           class="btn btn-sm btn-outline-primary">Open Invoice</a>
                                    @endif
                                    <form method="POST" action="{{ route('products.sales-lines.destroy', [$product->uid, $line->line_uid]) }}" class="d-inline"
                                          onsubmit="return confirm('Delete this sales invoice line from {{ $line->invoice_no ?: 'the invoice' }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete Line</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">No sales invoice lines.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if($usage['purchases']->isNotEmpty())
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h5 mb-3">Purchase invoice lines ({{ $usage['purchases']->count() }})</h2>
                <ul class="mb-0">
                    @foreach($usage['purchases'] as $line)
                        <li>
                            @if($line->purchase_invoice_uid)
                                <a href="{{ route('purchase-invoices.show', ['purchase_invoice' => $line->purchase_invoice_uid]) }}">
                                    {{ $line->purchase_invoice_no ?: ('Purchase #' . $line->purchase_invoice_uid) }}
                                </a>
                            @else
                                Purchase line #{{ $line->line_uid }}
                            @endif
                            — Qty {{ number_format((float) $line->quantity, 3) }}
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if($usage['adjustments']->isNotEmpty())
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h5 mb-3">Stock adjustments ({{ $usage['adjustments']->count() }})</h2>
                <ul class="mb-0">
                    @foreach($usage['adjustments'] as $line)
                        <li>
                            @if($line->stock_adjustment_uid)
                                <a href="{{ route('stock-adjustments.show', ['stock_adjustment' => $line->stock_adjustment_uid]) }}">
                                    {{ $line->adjustment_no ?: ('Adjustment #' . $line->stock_adjustment_uid) }}
                                </a>
                            @else
                                Adjustment line #{{ $line->line_uid }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if($usage['supplies']->isNotEmpty())
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h5 mb-3">Monthly supply records ({{ $usage['supplies']->count() }})</h2>
                <p class="mb-0 text-muted">Remove these monthly supply records before deleting the product.</p>
            </div>
        </div>
    @endif
</div>
@endsection
