<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\SalesInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class BillingController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /** Monthly Bills grid: Billing Month / Year / Filter + row actions. */
    public function monthlyBills(Request $request)
    {
        [$billingMonth, $billingYear, $from, $to] = $this->resolveBillingPeriod($request);
        $filter = trim((string) $request->get('filter', ''));

        $customersQuery = Customer::query()
            ->where('is_active', true)
            ->where('customer_type', 'monthly')
            ->orderBy('customer_name');

        if ($filter !== '') {
            $customersQuery->where(function ($q) use ($filter) {
                $q->where('customer_name', 'like', "%{$filter}%")
                    ->orWhere('customer_code', 'like', "%{$filter}%")
                    ->orWhere('mobile_no', 'like', "%{$filter}%");
            });
        }

        $customers = $customersQuery->get();
        $customerUids = $customers->pluck('uid');

        $invoiceAgg = collect();
        if ($customerUids->isNotEmpty()) {
            $invoiceAgg = SalesInvoice::query()
                ->selectRaw('customer_uid, COUNT(*) as invoice_count, COALESCE(SUM(net_amount),0) as total_amount, COALESCE(SUM(paid_amount),0) as total_paid, COALESCE(SUM(balance_amount),0) as total_balance')
                ->whereIn('customer_uid', $customerUids)
                ->whereDate('invoice_date', '>=', $from)
                ->whereDate('invoice_date', '<=', $to)
                ->where('invoice_status', '!=', 'Cancelled')
                ->where(function ($q) {
                    $q->where('pos_type', 'Monthly')
                        ->orWhere('remarks', 'like', 'Monthly Supply%');
                })
                ->groupBy('customer_uid')
                ->get()
                ->keyBy('customer_uid');
        }

        $rows = $customers->map(function (Customer $customer) use ($invoiceAgg) {
            $agg = $invoiceAgg->get($customer->uid);
            $opening = (float) ($customer->opening_balance ?? 0);
            $advance = (float) ($customer->advance_balance ?? 0);
            $monthBalance = (float) ($agg->total_balance ?? 0);
            $billTotal = max(0, $opening + $monthBalance - $advance);

            return [
                'customer' => $customer,
                'invoice_count' => (int) ($agg->invoice_count ?? 0),
                'total_amount' => (float) ($agg->total_amount ?? 0),
                'total_paid' => (float) ($agg->total_paid ?? 0),
                'total_balance' => $monthBalance,
                'opening' => $opening,
                'advance' => $advance,
                'bill_total' => $billTotal,
            ];
        });

        return view('billing.monthly-bills', [
            'rows' => $rows,
            'billingMonth' => $billingMonth,
            'billingYear' => $billingYear,
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
            'months' => $this->monthOptions(),
            'years' => $this->yearOptions($billingYear),
        ]);
    }

    /** Collections summary for Billing Month / Year (POS paid invoices + receipt payments). */
    public function collections(Request $request)
    {
        [$billingMonth, $billingYear, $from, $to] = $this->resolveBillingPeriod($request);
        $customerType = strtolower(trim((string) $request->get('customer_type', '')));
        if (!in_array($customerType, ['walkin', 'monthly', 'credit'], true)) {
            $customerType = '';
        }

        // POS cash/credit receipts live on sales_invoices.paid_amount (createSale does not
        // write customer_payments). Include those, plus explicit CustomerPayment receipts.
        $invoiceBase = SalesInvoice::query()
            ->where('invoice_status', '!=', 'Cancelled')
            ->where('invoice_status', '!=', 'Return')
            ->where('invoice_status', '!=', 'Wastage')
            ->where('paid_amount', '>', 0)
            ->whereDate('invoice_date', '>=', $from)
            ->whereDate('invoice_date', '<=', $to);

        $receiptBase = CustomerPayment::query()
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to);

        $invoiceRows = (clone $invoiceBase)
            ->with(['customer', 'paymentMethod'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('uid')
            ->get()
            ->map(function (SalesInvoice $invoice) {
                return (object) [
                    'ref_no' => $invoice->invoice_no,
                    'collection_date' => $invoice->invoice_date,
                    'customer_name' => optional($invoice->customer)->customer_name ?: 'Walk-in',
                    'customer_type' => $this->collectionCustomerType(
                        $invoice->customer,
                        $invoice->pos_type,
                        $invoice->remarks
                    ),
                    'payment_mode' => optional($invoice->paymentMethod)->payment_method_name
                        ?: ($invoice->pos_type ?: 'Cash'),
                    'amount' => (float) $invoice->paid_amount,
                    'reference' => trim(($invoice->pos_type ?: '') . ($invoice->remarks ? ' · ' . $invoice->remarks : '')),
                    'source' => 'invoice',
                    'unapplied_amount' => 0.0,
                    'sort_ts' => optional($invoice->invoice_date)->timestamp ?? 0,
                    'sort_uid' => (int) $invoice->uid,
                ];
            });

        $receiptRows = (clone $receiptBase)
            ->with('customer')
            ->orderByDesc('payment_date')
            ->orderByDesc('uid')
            ->get()
            ->map(function (CustomerPayment $payment) {
                $amount = (float) $payment->amount;
                $applied = (float) ($payment->applied_to_invoice_amount ?? 0);
                return (object) [
                    'ref_no' => $payment->payment_no,
                    'collection_date' => $payment->payment_date,
                    'customer_name' => optional($payment->customer)->customer_name ?: '—',
                    'customer_type' => $this->collectionCustomerType($payment->customer),
                    'payment_mode' => $payment->payment_mode ?: 'Receipt',
                    'amount' => $amount,
                    'reference' => $payment->reference_no ?: ($payment->remarks ?: 'Customer payment'),
                    'source' => 'receipt',
                    // Applied receipt amounts are already on invoice.paid_amount — keep only unapplied for totals.
                    'unapplied_amount' => max(0, $amount - $applied),
                    'sort_ts' => optional($payment->payment_date)->timestamp ?? 0,
                    'sort_uid' => (int) $payment->uid,
                ];
            });

        if ($customerType !== '') {
            $invoiceRows = $invoiceRows->where('customer_type', $customerType)->values();
            $receiptRows = $receiptRows->where('customer_type', $customerType)->values();
        }

        $invoicePaid = (float) $invoiceRows->sum('amount');
        $receiptUnapplied = (float) $receiptRows->sum('unapplied_amount');

        $summary = [
            'payment_count' => $invoiceRows->count() + $receiptRows->count(),
            'total_collected' => $invoicePaid + $receiptUnapplied,
            'applied_to_invoices' => $invoicePaid,
            'unapplied' => $receiptUnapplied,
        ];

        $allRows = $invoiceRows->concat($receiptRows)
            ->sortByDesc(fn ($row) => sprintf('%015d-%010d', $row->sort_ts, $row->sort_uid))
            ->values();

        $byMode = $allRows
            ->groupBy(fn ($row) => $row->payment_mode ?: '—')
            ->map(function ($group, $mode) {
                $invoiceTotal = (float) $group->where('source', 'invoice')->sum('amount');
                $receiptUnapplied = (float) $group->where('source', 'receipt')->sum('unapplied_amount');
                return (object) [
                    'payment_mode' => $mode,
                    'cnt' => $group->count(),
                    'total' => $invoiceTotal + $receiptUnapplied,
                ];
            })
            ->filter(fn ($row) => $row->cnt > 0)
            ->sortBy('payment_mode')
            ->values();

        $byDay = $allRows
            ->groupBy(function ($row) {
                return optional($row->collection_date)->format('Y-m-d') ?: '';
            })
            ->filter(fn ($group, $day) => $day !== '')
            ->map(function ($group, $day) {
                $invoiceTotal = (float) $group->where('source', 'invoice')->sum('amount');
                $receiptUnapplied = (float) $group->where('source', 'receipt')->sum('unapplied_amount');
                return (object) [
                    'pay_day' => $day,
                    'cnt' => $group->count(),
                    'total' => $invoiceTotal + $receiptUnapplied,
                ];
            })
            ->sortBy('pay_day')
            ->values();

        $page = max(1, (int) $request->get('page', 1));
        $perPage = 50;
        $payments = new LengthAwarePaginator(
            $allRows->forPage($page, $perPage)->values(),
            $allRows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('billing.collections', [
            'payments' => $payments,
            'summary' => $summary,
            'byMode' => $byMode,
            'byDay' => $byDay,
            'billingMonth' => $billingMonth,
            'billingYear' => $billingYear,
            'from' => $from,
            'to' => $to,
            'customerType' => $customerType,
            'months' => $this->monthOptions(),
            'years' => $this->yearOptions($billingYear),
        ]);
    }

    /** All invoices (billing-focused list). */
    public function invoices(Request $request)
    {
        [$billingMonth, $billingYear, $from, $to] = $this->resolveBillingPeriod($request);
        $filter = trim((string) $request->get('filter', ''));
        $customerUid = $request->get('customer_uid');
        $customerType = strtolower(trim((string) $request->get('customer_type', '')));
        if (!in_array($customerType, ['walkin', 'monthly', 'credit'], true)) {
            $customerType = '';
        }

        $query = SalesInvoice::with('customer')
            ->where('invoice_status', '!=', 'Cancelled')
            ->where('invoice_status', '!=', 'Return')
            ->where('invoice_status', '!=', 'Wastage')
            ->whereDate('invoice_date', '>=', $from)
            ->whereDate('invoice_date', '<=', $to);

        if ($customerUid) {
            $query->where('customer_uid', $customerUid);
        }

        $this->applyInvoiceCustomerTypeFilter($query, $customerType);

        if ($filter !== '') {
            $query->where(function ($q) use ($filter) {
                $q->where('invoice_no', 'like', "%{$filter}%")
                    ->orWhere('remarks', 'like', "%{$filter}%")
                    ->orWhereHas('customer', function ($cq) use ($filter) {
                        $cq->where('customer_name', 'like', "%{$filter}%")
                            ->orWhere('customer_code', 'like', "%{$filter}%");
                    });
            });
        }

        $invoices = (clone $query)
            ->orderByDesc('invoice_date')
            ->orderByDesc('uid')
            ->paginate(50)
            ->withQueryString();

        $totals = [
            'net' => (float) (clone $query)->sum('net_amount'),
            'paid' => (float) (clone $query)->sum('paid_amount'),
            'balance' => (float) (clone $query)->sum('balance_amount'),
        ];

        return view('billing.invoices', [
            'invoices' => $invoices,
            'totals' => $totals,
            'billingMonth' => $billingMonth,
            'billingYear' => $billingYear,
            'from' => $from,
            'to' => $to,
            'filter' => $filter,
            'customerUid' => $customerUid,
            'customerType' => $customerType,
            'months' => $this->monthOptions(),
            'years' => $this->yearOptions($billingYear),
        ]);
    }

    /** Add / edit Arrears and Advance for monthly customers. */
    public function addBalance(Request $request)
    {
        $filter = trim((string) $request->get('filter', ''));

        $customersQuery = Customer::query()
            ->where('is_active', true)
            ->where('customer_type', 'monthly')
            ->orderBy('customer_name');

        if ($filter !== '') {
            $customersQuery->where(function ($q) use ($filter) {
                $q->where('customer_name', 'like', "%{$filter}%")
                    ->orWhere('customer_code', 'like', "%{$filter}%")
                    ->orWhere('mobile_no', 'like', "%{$filter}%");
            });
        }

        $customers = $customersQuery->paginate(40)->withQueryString();

        return view('billing.add-balance', [
            'customers' => $customers,
            'filter' => $filter,
        ]);
    }

    public function storeBalance(Request $request)
    {
        $validated = $request->validate([
            'customer_uid' => 'required|integer|exists:customers,uid',
            'opening_balance' => 'nullable|numeric|min:0',
            'advance_balance' => 'nullable|numeric|min:0',
        ], [], [
            'opening_balance' => 'arrears amount',
            'advance_balance' => 'advance amount',
        ]);

        $customer = Customer::findOrFail($validated['customer_uid']);
        $customer->opening_balance = (float) ($validated['opening_balance'] ?? 0);
        $customer->advance_balance = (float) ($validated['advance_balance'] ?? 0);
        $customer->updated_date = now();
        $customer->save();

        return redirect()
            ->route('billing.add-balance', array_filter([
                'filter' => $request->get('filter'),
            ]))
            ->with('success', 'Arrears and Advance saved for ' . $customer->customer_name . '.');
    }

    /** Generate / open month bill for one customer (print view). */
    public function generateBill(Request $request)
    {
        [$billingMonth, $billingYear, $from, $to] = $this->resolveBillingPeriod($request);

        $validated = $request->validate([
            'customer_uid' => 'required|integer|exists:customers,uid',
        ]);

        $customer = Customer::findOrFail($validated['customer_uid']);

        $invoices = SalesInvoice::with(['details.product'])
            ->where('customer_uid', $customer->uid)
            ->whereDate('invoice_date', '>=', $from)
            ->whereDate('invoice_date', '<=', $to)
            ->where('invoice_status', '!=', 'Cancelled')
            ->where(function ($q) {
                $q->where('pos_type', 'Monthly')
                    ->orWhere('remarks', 'like', 'Monthly Supply%');
            })
            ->orderBy('invoice_date')
            ->orderBy('uid')
            ->get();

        $itemTotals = [];
        foreach ($invoices as $inv) {
            foreach ($inv->details as $d) {
                $pid = $d->product_uid;
                if (!isset($itemTotals[$pid])) {
                    $itemTotals[$pid] = [
                        'product_name' => optional($d->product)->product_name ?: ('#' . $pid),
                        'quantity' => 0.0,
                        'amount' => 0.0,
                    ];
                }
                $itemTotals[$pid]['quantity'] += (float) $d->quantity;
                $itemTotals[$pid]['amount'] += (float) $d->total_amount;
            }
        }

        $opening = (float) ($customer->opening_balance ?? 0);
        $advance = (float) ($customer->advance_balance ?? 0);
        $totalAmount = (float) $invoices->sum('net_amount');
        $totalPaid = (float) $invoices->sum('paid_amount');
        $totalBalance = (float) $invoices->sum('balance_amount');
        $billTotal = max(0, $opening + $totalBalance - $advance);

        $print = $request->boolean('print');

        return view($print ? 'billing.bill-print' : 'billing.bill', [
            'customer' => $customer,
            'invoices' => $invoices,
            'items' => collect($itemTotals)->values(),
            'billingMonth' => $billingMonth,
            'billingYear' => $billingYear,
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'advance' => $advance,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalBalance' => $totalBalance,
            'billTotal' => $billTotal,
            'months' => $this->monthOptions(),
        ]);
    }

    private function resolveBillingPeriod(Request $request): array
    {
        $from = $this->parseFilterDate($request->get('start_date'));
        $to = $this->parseFilterDate($request->get('end_date'));

        // Keep old month/year links working if dates are not supplied.
        if ($from === null && $to === null && ($request->filled('billing_month') || $request->filled('billing_year'))) {
            $billingMonth = (int) $request->get('billing_month', (int) now()->format('n'));
            $billingYear = (int) $request->get('billing_year', (int) now()->format('Y'));
            if ($billingMonth < 1 || $billingMonth > 12) {
                $billingMonth = (int) now()->format('n');
            }
            if ($billingYear < 2000 || $billingYear > 2100) {
                $billingYear = (int) now()->format('Y');
            }
            $from = Carbon::create($billingYear, $billingMonth, 1)->startOfDay()->format('Y-m-d');
            $to = Carbon::create($billingYear, $billingMonth, 1)->endOfMonth()->format('Y-m-d');
        }

        if ($from === null) {
            $from = now()->startOfMonth()->format('Y-m-d');
        }
        if ($to === null) {
            $to = now()->endOfMonth()->format('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $fromDate = Carbon::parse($from);

        return [(int) $fromDate->format('n'), (int) $fromDate->format('Y'), $from, $to];
    }

    private function applyInvoiceCustomerTypeFilter($query, string $customerType): void
    {
        if ($customerType === 'monthly') {
            $query->where(function ($q) {
                $q->where('pos_type', 'Monthly')
                    ->orWhere('remarks', 'like', 'Monthly Supply%')
                    ->orWhereHas('customer', function ($cq) {
                        $cq->where('customer_type', 'monthly');
                    });
            });

            return;
        }

        if ($customerType === 'walkin') {
            $query->where(function ($q) {
                $q->whereNull('customer_uid')
                    ->orWhere('pos_type', 'Walk-In')
                    ->orWhereHas('customer', function ($cq) {
                        $cq->where('customer_code', 'C001')
                            ->orWhere('customer_name', 'like', '%Walk-in%');
                    });
            })->where(function ($q) {
                $q->whereNull('pos_type')->orWhere('pos_type', '!=', 'Monthly');
            })->where(function ($q) {
                $q->whereNull('remarks')->orWhere('remarks', 'not like', 'Monthly Supply%');
            })->whereDoesntHave('customer', function ($cq) {
                $cq->where('customer_type', 'monthly');
            });

            return;
        }

        if ($customerType === 'credit') {
            $query->where(function ($q) {
                $q->where('pos_type', 'Credit')
                    ->orWhereHas('customer', function ($cq) {
                        $cq->where('customer_code', '!=', 'C001')
                            ->where('customer_name', 'not like', '%Walk-in%')
                            ->where(function ($tq) {
                                $tq->whereNull('customer_type')
                                    ->orWhere('customer_type', '!=', 'monthly');
                            });
                    });
            })->where(function ($q) {
                $q->whereNull('pos_type')->orWhere('pos_type', '!=', 'Monthly');
            })->where(function ($q) {
                $q->whereNull('remarks')->orWhere('remarks', 'not like', 'Monthly Supply%');
            });
        }
    }

    private function collectionCustomerType($customer, ?string $posType = null, ?string $remarks = null): string
    {
        $code = strtoupper(trim((string) optional($customer)->customer_code));
        $name = (string) optional($customer)->customer_name;
        $type = strtolower(trim((string) optional($customer)->customer_type));
        $pos = strtolower(trim((string) $posType));
        $remarks = (string) $remarks;

        if ($type === 'monthly' || $pos === 'monthly' || stripos($remarks, 'Monthly Supply') === 0) {
            return 'monthly';
        }

        if (
            $customer === null
            || $pos === 'walk-in'
            || $code === 'C001'
            || stripos($name, 'walk-in') !== false
        ) {
            return 'walkin';
        }

        return 'credit';
    }

    private function parseFilterDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function monthOptions(): array
    {
        return [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
    }

    private function yearOptions(int $current): array
    {
        $years = [];
        for ($y = $current + 1; $y >= $current - 10; $y--) {
            $years[] = $y;
        }
        return $years;
    }
}
