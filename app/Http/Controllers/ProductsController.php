<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceDetail;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $search = $request->get('search');
        $categoryUid = $request->get('category_uid');
        $branchUid = $request->get('branch_uid');

        $query = Product::with(['category', 'unit', 'branch']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        if ($categoryUid) {
            $query->where('category_uid', $categoryUid);
        }

        if ($branchUid) {
            $query->where('branch_uid', $branchUid);
        }

        $products = $query->orderBy('product_name')->paginate(50)->withQueryString();
        $categories = ProductCategory::where('is_active', true)->orderBy('category_name')->get();
        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();

        return view('products.index', compact('products', 'categories', 'branches'));
    }

    public function create()
    {
        $categories = ProductCategory::where('is_active', true)->orderBy('category_name')->get();
        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();
        $units = ProductUnit::where('is_active', true)->orderBy('unit_name')->get();

        return view('products.create', compact('categories', 'branches', 'units'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'product_code')->where(fn ($q) => $q->where('branch_uid', $request->branch_uid)),
            ],
            'product_name' => 'required|string|max:200',
            'barcode' => 'nullable|string|max:100',
            'category_uid' => 'required|exists:product_categories,uid',
            'branch_uid' => 'required|exists:branches,uid',
            'unit_uid' => 'nullable|exists:product_units,uid',
            'brand_name' => 'nullable|string|max:100',
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'minimum_stock' => 'nullable|numeric|min:0',
            'maximum_stock' => 'nullable|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'is_taxable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
            'product_image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
        ], [
            'branch_uid.required' => 'Branch is required. Each product belongs to one branch.',
            'product_code.unique' => 'This product code already exists for the selected branch.',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['is_taxable'] = $request->boolean('is_taxable');
        $validated['created_date'] = now();
        unset($validated['product_image']);
        $product = Product::create($validated);

        if ($request->hasFile('product_image')) {
            $this->storeProductImage($product, $request->file('product_image'));
        }

        // One inventory record for this product + branch (starting at 0).
        Inventory::firstOrCreate(
            [
                'product_uid' => $product->uid,
                'branch_uid' => $product->branch_uid,
            ],
            [
                'warehouse_uid' => null,
                'quantity_in_stock' => 0,
                'quantity_available' => 0,
                'quantity_reserved' => 0,
                'average_cost' => $product->purchase_price ?? 0,
                'quantity_in' => 0,
                'quantity_out' => 0,
                'updated_date' => now(),
            ]
        );

        return redirect()->route('products.index')->with('success', 'Product created for the selected branch. Inventory row added.');
    }

    public function edit($uid)
    {
        $product = Product::findOrFail($uid);
        $categories = ProductCategory::where('is_active', true)->orderBy('category_name')->get();
        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();
        $units = ProductUnit::where('is_active', true)->orderBy('unit_name')->get();

        return view('products.edit', compact('product', 'categories', 'branches', 'units'));
    }

    public function update(Request $request, $uid)
    {
        $product = Product::findOrFail($uid);

        $validated = $request->validate([
            'product_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'product_code')
                    ->ignore($uid, 'uid')
                    ->where(fn ($q) => $q->where('branch_uid', $request->branch_uid)),
            ],
            'product_name' => 'required|string|max:200',
            'barcode' => 'nullable|string|max:100',
            'category_uid' => 'required|exists:product_categories,uid',
            'branch_uid' => 'required|exists:branches,uid',
            'unit_uid' => 'nullable|exists:product_units,uid',
            'brand_name' => 'nullable|string|max:100',
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'minimum_stock' => 'nullable|numeric|min:0',
            'maximum_stock' => 'nullable|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'is_taxable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
            'product_image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'remove_product_image' => 'nullable|boolean',
        ], [
            'branch_uid.required' => 'Branch is required. Each product belongs to one branch.',
            'product_code.unique' => 'This product code already exists for the selected branch.',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['is_taxable'] = $request->boolean('is_taxable');
        $validated['updated_date'] = now();
        unset($validated['product_image'], $validated['remove_product_image']);

        if ($request->boolean('remove_product_image') && !empty($product->image_path)) {
            $this->deleteProductImageFile($product->image_path);
            $validated['image_path'] = null;
            $validated['image_name'] = null;
        }

        $product->update($validated);

        if ($request->hasFile('product_image')) {
            $this->storeProductImage($product, $request->file('product_image'));
        }

        Inventory::firstOrCreate(
            [
                'product_uid' => $product->uid,
                'branch_uid' => $product->branch_uid,
            ],
            [
                'warehouse_uid' => null,
                'quantity_in_stock' => 0,
                'quantity_available' => 0,
                'quantity_reserved' => 0,
                'average_cost' => $product->purchase_price ?? 0,
                'quantity_in' => 0,
                'quantity_out' => 0,
                'updated_date' => now(),
            ]
        );

        return redirect()->route('products.index')->with('success', 'Product updated successfully!');
    }

    public function destroy($uid)
    {
        $product = Product::findOrFail($uid);
        $label = trim(($product->product_code ? $product->product_code . ' - ' : '') . ($product->product_name ?? 'Product'));

        $reasons = [];
        $salesCount = DB::table('sales_invoice_details')->where('product_uid', $uid)->count();
        if ($salesCount > 0) {
            $reasons[] = "{$salesCount} sales invoice line(s)";
        }
        $purchaseCount = DB::table('purchase_invoice_details')->where('product_uid', $uid)->count();
        if ($purchaseCount > 0) {
            $reasons[] = "{$purchaseCount} purchase invoice line(s)";
        }
        $adjustmentCount = DB::table('stock_adjustment_details')->where('product_uid', $uid)->count();
        if ($adjustmentCount > 0) {
            $reasons[] = "{$adjustmentCount} stock adjustment line(s)";
        }
        $supplyCount = DB::table('customer_monthly_supplies')->where('product_uid', $uid)->count();
        if ($supplyCount > 0) {
            $reasons[] = "{$supplyCount} monthly supply record(s)";
        }

        if ($reasons) {
            return redirect()
                ->route('products.usage', $uid)
                ->with(
                    'error',
                    "Cannot delete \"{$label}\" because it is used in " . implode(', ', $reasons) . '. Remove those records first, or mark the product inactive instead.'
                );
        }

        try {
            DB::transaction(function () use ($product, $uid) {
                DB::table('inventory_transactions')->where('product_uid', $uid)->delete();
                Inventory::where('product_uid', $uid)->delete();
                DB::table('customer_monthly_supply_overrides')->where('product_uid', $uid)->delete();
                $imagePath = $product->image_path;
                $product->delete();
                $this->deleteProductImageFile($imagePath);
            });
        } catch (QueryException $e) {
            return back()->with(
                'error',
                "Could not delete \"{$label}\" because it is still referenced by other records in the database."
            );
        }

        return back()->with('success', "Product \"{$label}\" deleted successfully!");
    }

    public function usage($uid)
    {
        $product = Product::findOrFail($uid);
        $label = $this->productLabel($product);
        $usage = $this->productUsage($uid);

        return view('products.usage', compact('product', 'label', 'usage'));
    }

    public function deactivate($uid)
    {
        $product = Product::findOrFail($uid);
        $product->is_active = false;
        $product->save();

        return redirect()
            ->route('products.index')
            ->with('success', 'Product "' . $this->productLabel($product) . '" marked inactive. It will no longer appear on POS.');
    }

    public function destroySalesLine($uid, $lineUid)
    {
        $product = Product::findOrFail($uid);
        $line = SalesInvoiceDetail::where('uid', $lineUid)
            ->where('product_uid', $uid)
            ->firstOrFail();

        DB::transaction(function () use ($product, $line) {
            $this->removeSalesInvoiceLine($product, $line);
        });

        return redirect()
            ->route('products.usage', $uid)
            ->with('success', 'Sales invoice line deleted. Stock was restored if the invoice was still active.');
    }

    public function destroyAllSalesLines($uid)
    {
        $product = Product::findOrFail($uid);
        $lines = SalesInvoiceDetail::where('product_uid', $uid)->orderBy('uid')->get();

        DB::transaction(function () use ($product, $lines) {
            foreach ($lines as $line) {
                $this->removeSalesInvoiceLine($product, $line);
            }
        });

        $remaining = $this->productUsage($uid);
        if (!$remaining['blocked']) {
            return redirect()
                ->route('products.usage', $uid)
                ->with('success', 'All related sales invoice lines were deleted. You can delete the product now.');
        }

        return redirect()
            ->route('products.usage', $uid)
            ->with('success', 'Related sales invoice lines were deleted. Other records still block product delete.');
    }

    private function productLabel(Product $product): string
    {
        return trim(($product->product_code ? $product->product_code . ' - ' : '') . ($product->product_name ?? 'Product'));
    }

    /**
     * @return array{
     *   blocked:bool,
     *   sales: \Illuminate\Support\Collection,
     *   purchases: \Illuminate\Support\Collection,
     *   adjustments: \Illuminate\Support\Collection,
     *   supplies: \Illuminate\Support\Collection
     * }
     */
    private function productUsage($uid): array
    {
        $sales = DB::table('sales_invoice_details as d')
            ->leftJoin('sales_invoices as i', 'i.uid', '=', 'd.sales_invoice_uid')
            ->where('d.product_uid', $uid)
            ->orderByDesc('i.invoice_date')
            ->orderByDesc('d.uid')
            ->get([
                'd.uid as line_uid',
                'd.sales_invoice_uid',
                'd.quantity',
                'd.unit_price',
                'd.total_amount',
                'i.invoice_no',
                'i.invoice_date',
                'i.invoice_status',
                'i.payment_status',
                'i.net_amount',
            ]);

        $purchases = DB::table('purchase_invoice_details as d')
            ->leftJoin('purchase_invoices as i', 'i.uid', '=', 'd.purchase_invoice_uid')
            ->where('d.product_uid', $uid)
            ->orderByDesc('d.uid')
            ->get([
                'd.uid as line_uid',
                'd.purchase_invoice_uid',
                'd.quantity',
                'd.total_amount',
                'i.purchase_invoice_no',
            ]);

        $adjustments = DB::table('stock_adjustment_details as d')
            ->leftJoin('stock_adjustments as a', 'a.uid', '=', 'd.stock_adjustment_uid')
            ->where('d.product_uid', $uid)
            ->orderByDesc('d.uid')
            ->get([
                'd.uid as line_uid',
                'd.stock_adjustment_uid',
                'd.quantity',
                'a.adjustment_no',
            ]);

        $supplies = DB::table('customer_monthly_supplies')
            ->where('product_uid', $uid)
            ->orderByDesc('uid')
            ->get(['uid', 'customer_uid', 'quantity']);

        return [
            'blocked' => $sales->isNotEmpty() || $purchases->isNotEmpty() || $adjustments->isNotEmpty() || $supplies->isNotEmpty(),
            'sales' => $sales,
            'purchases' => $purchases,
            'adjustments' => $adjustments,
            'supplies' => $supplies,
        ];
    }

    private function removeSalesInvoiceLine(Product $product, SalesInvoiceDetail $line): void
    {
        $invoice = SalesInvoice::with('details')->find($line->sales_invoice_uid);
        $cancelled = $invoice && strcasecmp((string) $invoice->invoice_status, 'Cancelled') === 0;

        if (!$cancelled) {
            $this->restoreProductStock($product, (float) $line->quantity, $invoice?->invoice_no ?: ('Line-' . $line->uid));
        }

        $line->delete();

        if (!$invoice) {
            return;
        }

        $remaining = SalesInvoiceDetail::where('sales_invoice_uid', $invoice->uid)->get();
        if ($remaining->isEmpty()) {
            $invoice->invoice_status = 'Cancelled';
            $invoice->payment_status = 'Cancelled';
            $invoice->updated_date = now();
            $invoice->save();
            return;
        }

        $subTotal = 0.0;
        $discount = 0.0;
        $tax = 0.0;
        $net = 0.0;
        foreach ($remaining as $detail) {
            $subTotal += round((float) $detail->quantity * (float) $detail->unit_price, 2);
            $discount += (float) $detail->discount_amount;
            $tax += (float) $detail->tax_amount;
            $net += (float) $detail->total_amount;
        }

        $paid = min((float) $invoice->paid_amount, $net);
        $invoice->sub_total = round($subTotal, 2);
        $invoice->discount_amount = round($discount, 2);
        $invoice->tax_amount = round($tax, 2);
        $invoice->net_amount = round($net, 2);
        $invoice->paid_amount = round($paid, 2);
        $invoice->balance_amount = round(max(0, $net - $paid), 2);
        $invoice->payment_status = $invoice->balance_amount <= 0 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');
        $invoice->updated_date = now();
        $invoice->save();
    }

    private function restoreProductStock(Product $product, float $quantity, string $referenceNo): void
    {
        if ($quantity == 0.0) {
            return;
        }

        $branchUid = (int) ($product->branch_uid ?: 0);
        $inventory = $branchUid > 0
            ? Inventory::findForProductBranch((int) $product->uid, $branchUid)
            : Inventory::where('product_uid', $product->uid)->whereNull('warehouse_uid')->first();

        if ($inventory) {
            $inventory->quantity_in_stock = (float) $inventory->quantity_in_stock + $quantity;
            $inventory->quantity_available = (float) $inventory->quantity_available + $quantity;
            $inventory->quantity_in = (float) ($inventory->quantity_in ?? 0) + $quantity;
            $inventory->updated_date = now();
            $inventory->save();
        }

        InventoryTransaction::create([
            'product_uid' => $product->uid,
            'warehouse_uid' => null,
            'transaction_type' => 'Return',
            'reference_no' => $referenceNo,
            'transaction_date' => now(),
            'quantity' => abs($quantity),
            'remarks' => 'Removed sales line ' . $referenceNo,
            'created_date' => now(),
        ]);
    }

    private function storeProductImage(Product $product, UploadedFile $file): void
    {
        $dir = public_path('uploads/products');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        if (!empty($product->image_path)) {
            $this->deleteProductImageFile($product->image_path);
        }

        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $storedName = 'product-' . $product->uid . '-' . Str::lower(Str::random(8)) . '.' . $ext;
        $file->move($dir, $storedName);

        $product->update([
            'image_path' => 'uploads/products/' . $storedName,
            'image_name' => $originalName,
            'updated_date' => now(),
        ]);

        $publicHtmlDir = base_path('public_html/uploads/products');
        if (File::isDirectory(base_path('public_html'))) {
            if (!File::isDirectory($publicHtmlDir)) {
                File::makeDirectory($publicHtmlDir, 0755, true);
            }
            $src = $dir . DIRECTORY_SEPARATOR . $storedName;
            if (is_file($src)) {
                @copy($src, $publicHtmlDir . DIRECTORY_SEPARATOR . $storedName);
            }
        }
    }

    private function deleteProductImageFile(?string $relativePath): void
    {
        $relativePath = trim((string) $relativePath);
        if ($relativePath === '' || preg_match('#^https?://#i', $relativePath)) {
            return;
        }

        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        foreach ([public_path($relativePath), base_path('public_html/' . $relativePath)] as $full) {
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
}
