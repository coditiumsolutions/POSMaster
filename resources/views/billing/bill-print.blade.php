<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Bill — {{ $customer->customer_name }} — {{ $months[$billingMonth] ?? $billingMonth }} {{ $billingYear }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 13px; color: #111; margin: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { color: #555; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; }
        th { background: #f3f4f6; text-align: left; }
        .text-end { text-align: right; }
        .totals { margin-top: 16px; width: 320px; margin-left: auto; }
        .totals td { border: none; padding: 4px 0; }
        .totals .strong td { font-weight: bold; border-top: 1px solid #999; padding-top: 8px; }
        @media print {
            .no-print { display: none !important; }
            body { margin: 12px; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px;">
        <button type="button" onclick="window.print()">Print</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <h1>Monthly Bill</h1>
    <div class="meta">
        <div><strong>{{ $customer->customer_name }}</strong> ({{ $customer->customer_code }})</div>
        <div>Period: {{ $months[$billingMonth] ?? $billingMonth }} {{ $billingYear }}
            ({{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} – {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }})</div>
        @if($customer->mobile_no)
            <div>Mobile: {{ $customer->mobile_no }}</div>
        @endif
        @if($customer->address)
            <div>Address: {{ $customer->address }}</div>
        @endif
    </div>

    <table>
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
                <tr><td colspan="3">No items</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Month Amount</td>
            <td class="text-end">Rs. {{ number_format($totalAmount, 2) }}</td>
        </tr>
        <tr>
            <td>Paid</td>
            <td class="text-end">Rs. {{ number_format($totalPaid, 2) }}</td>
        </tr>
        <tr>
            <td>Balance</td>
            <td class="text-end">Rs. {{ number_format($totalBalance, 2) }}</td>
        </tr>
        <tr>
            <td>Arrears</td>
            <td class="text-end">Rs. {{ number_format($opening, 2) }}</td>
        </tr>
        <tr>
            <td>Advance</td>
            <td class="text-end">Rs. {{ number_format($advance, 2) }}</td>
        </tr>
        <tr class="strong">
            <td>Bill Total</td>
            <td class="text-end">Rs. {{ number_format($billTotal, 2) }}</td>
        </tr>
    </table>

    <script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
