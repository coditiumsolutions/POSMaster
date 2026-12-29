@extends('layouts.app')

@section('title', $pageTitle ?? 'POS - Cash Sale')

@php
    $barcodeMode = !empty($enableBarcodeScan);
@endphp

@section('pos_top_categories')
@unless($barcodeMode)
<header class="pos-topbar-tertiary no-print">
    <div class="pos-category-tiles" id="productCategories" role="group" aria-label="Product categories">
        <button type="button"
                class="btn btn-sm pos-category-btn active category-btn"
                data-category="">
            All Items
        </button>
        @foreach($categories as $category)
        <button type="button"
                class="btn btn-sm pos-category-btn category-btn"
                data-category="{{ $category->uid }}">
            {{ $category->category_name }}
        </button>
        @endforeach
    </div>
</header>
@endunless
@endsection

@section('content')
@php
    $cardPrice = function ($price): string {
        $price = (float) $price;
        return fmod($price, 1.0) == 0.0
            ? 'Rs: ' . number_format($price, 0)
            : 'Rs: ' . number_format($price, 2);
    };
@endphp
<div class="container-fluid">
    <div id="posAlert" class="alert d-none" role="alert"></div>

    <div class="pos-sale-split pos-sale-layout {{ $barcodeMode ? 'pos-sale-layout--barcode-only' : 'pos-sale-layout--cards' }}" id="posSaleLayout">
        <!-- Product / Barcode Selection -->
        <div class="pos-sale-pane pos-sale-pane--items {{ $barcodeMode ? 'pos-sale-panel--barcode-only' : '' }}" id="posItemsPane">
            <div class="card h-100">
                <div class="card-body {{ $barcodeMode ? 'pos-barcode-catalog-body' : 'pos-cash-catalog-body' }}">
                    @if($barcodeMode)
                        <div class="pos-barcode-scan-bar">
                            <div class="pos-barcode-scan-wrap">
                                <label class="form-label small text-muted mb-1" for="posBarcodeScan">Barcode</label>
                                <input type="text"
                                       id="posBarcodeScan"
                                       class="form-control pos-barcode-scan-input"
                                       placeholder="Scan barcode…"
                                       autocomplete="off"
                                       autofocus
                                       inputmode="none"
                                       spellcheck="false" />
                            </div>
                            <p class="pos-barcode-hint text-muted small mb-0">
                                Keep this field focused. Scan to add. Same barcode waits 2 seconds before it can add again.
                            </p>
                        </div>
                        <div id="barcodeAddedCards" class="pos-product-cards pos-barcode-added-cards" aria-live="polite">
                            <div class="pos-barcode-added-empty text-muted">Scan a barcode. Each added item appears here as a card with its picture.</div>
                        </div>
                        {{-- Hidden catalog for barcode/code lookup and card images. --}}
                        <div id="productsCatalog" class="d-none" aria-hidden="true">
                            @foreach($products as $product)
                            <div class="pos-product-row"
                                 data-uid="{{ $product->uid }}"
                                 data-code="{{ $product->product_code }}"
                                 data-barcode="{{ $product->barcode ?: $product->product_code }}"
                                 data-name="{{ $product->product_name }}"
                                 data-price="{{ $product->sale_price }}"
                                 data-tax="{{ $product->tax_percent }}"
                                 data-discount="{{ $product->discount_percent }}"
                                 data-stock="{{ ($stockByProduct ?? [])[$product->uid] ?? 0 }}"
                                 data-image="{{ \App\Support\ProductFoodImage::url(
                                     $product->image_path,
                                     $product->product_name,
                                     optional($product->category)->category_name,
                                     optional($product->category)->image_path
                                 ) }}"></div>
                            @endforeach
                        </div>
                        @if($products->isEmpty())
                            <div class="p-3 text-muted">No active products found.</div>
                        @endif
                    @else
                        <div class="mb-2">
                            <input type="text" id="productSearch" class="form-control form-control-sm"
                                   placeholder="Search product by name, code, or barcode...">
                        </div>

                        <div class="pos-product-cards" id="productsGrid">
                            @foreach($products as $product)
                                <button type="button"
                                        class="pos-item-card product-item add-product"
                                        data-category="{{ $product->category_uid }}"
                                        data-uid="{{ $product->uid }}"
                                        data-name="{{ $product->product_name }}"
                                        data-barcode="{{ $product->barcode }}"
                                        data-code="{{ $product->product_code }}"
                                        data-price="{{ $product->sale_price }}"
                                        data-tax="{{ $product->tax_percent }}"
                                        data-discount="{{ $product->discount_percent }}"
                                        data-stock="{{ ($stockByProduct ?? [])[$product->uid] ?? 0 }}"
                                        title="{{ $product->product_code }}">
                                    <img class="pos-item-card-photo"
                                         src="{{ \App\Support\ProductFoodImage::url(
                                             $product->image_path,
                                             $product->product_name,
                                             optional($product->category)->category_name,
                                             optional($product->category)->image_path
                                         ) }}"
                                         alt="{{ $product->product_name }}"
                                         loading="lazy">
                                    <span class="pos-item-card-name">{{ $product->product_name }}</span>
                                    <span class="pos-item-card-price">{{ $cardPrice($product->sale_price) }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if($products->isEmpty())
                            <div class="p-3 text-muted">No active products found.</div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        <div class="pos-sale-splitter"
             id="posSaleSplitter"
             role="separator"
             aria-orientation="vertical"
             aria-label="Resize items and basket"
             tabindex="0"
             title="Drag to resize"></div>

        <!-- Cart Section -->
        <div class="pos-sale-pane pos-sale-pane--basket" id="posBasketPane">
            <div class="card h-100">
                <div class="card-body pos-basket-body">
                    <input type="hidden" id="cashPaymentMethodUid" value="{{ $cashPaymentMethodUid }}">

                    <div class="pos-basket-actions">
                        <button type="button" id="completeSaleBtn" class="btn btn-success btn-sm pos-basket-action-btn">
                            <i class="bi bi-check-circle"></i> Complete Sale
                        </button>
                        <button type="button" id="clearCartBtn" class="btn btn-outline-danger btn-sm pos-basket-action-btn">
                            <i class="bi bi-x-circle"></i> Clear Cart
                        </button>
                    </div>

                    <hr class="pos-basket-divider">

                    <div class="table-responsive pos-basket-table-wrap">
                        <table class="table table-sm align-middle mb-0" id="cartTable">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th width="120" class="text-center">Qty</th>
                                    <th width="96" class="text-end">Total</th>
                                    <th width="28"></th>
                                </tr>
                            </thead>
                            <tbody id="cartItems">
                                <tr id="emptyCart">
                                    <td colspan="4" class="text-center text-muted py-2">Cart is empty</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <hr class="pos-basket-divider">

                    <hr class="pos-basket-divider">
                    <div class="pos-basket-totals">
                        <div class="pos-basket-total-row">
                            <strong>Subtotal:</strong>
                            <span id="subtotalDisplay">Rs. 0.00</span>
                        </div>
                        <div class="pos-basket-total-row">
                            <strong>Tax:</strong>
                            <span id="taxDisplay">Rs. 0.00</span>
                        </div>
                        <hr class="pos-basket-divider pos-basket-divider--totals">
                        <div class="pos-basket-total-row pos-basket-total-row--net">
                            <strong>Total:</strong>
                            <strong id="totalDisplay">Rs. 0.00</strong>
                        </div>
                    </div>
                    <hr class="pos-basket-divider">

                    <div class="pos-pay-fields">
                        <div class="pos-pay-row">
                            <label class="pos-pay-label" for="paymentMethodUid">Payment Type</label>
                            <select id="paymentMethodUid" class="form-select form-select-sm pos-pay-select" aria-label="Payment Type">
                                @forelse(($posPaymentMethods ?? []) as $method)
                                    <option value="{{ $method->uid }}" @selected((int) $method->uid === (int) $cashPaymentMethodUid)>
                                        {{ $method->payment_method_name }}
                                    </option>
                                @empty
                                    <option value="{{ $cashPaymentMethodUid }}">Cash</option>
                                @endforelse
                            </select>
                        </div>
                        <div class="pos-pay-row">
                            <label class="pos-pay-label" for="discountAmount">Discount</label>
                            <input type="number" id="discountAmount" class="form-control form-control-sm bg-light text-end pos-pay-input" value="0.00"
                                   step="0.01" min="0" readonly tabindex="-1" aria-readonly="true">
                            <span id="discountDisplay" class="d-none">Rs. 0.00</span>
                        </div>
                        <div class="pos-pay-row">
                            <label class="pos-pay-label" for="customerGivenAmount">Customer Given</label>
                            <input type="number" id="customerGivenAmount" class="form-control form-control-sm text-end pos-pay-input"
                                   placeholder="0.00" step="0.01" min="0">
                        </div>
                        <div class="pos-pay-row">
                            <label class="pos-pay-label" for="changeAmountInput">Change</label>
                            <input type="text" id="changeAmountInput" class="form-control form-control-sm bg-light text-end pos-pay-input" value="Rs. 0.00"
                                   readonly tabindex="-1" aria-readonly="true">
                            <span id="changeAmount" class="d-none">Rs. 0.00</span>
                        </div>
                        <div class="pos-remaining-qty" id="remainingQtyBox" aria-live="polite">
                            <div class="pos-remaining-qty-title">Quantity Remaining</div>
                            <div id="remainingQtyList" class="pos-remaining-qty-list">
                                <div class="pos-remaining-qty-empty text-muted">Add items to see remaining stock</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let cart = [];
const barcodeMode = {{ $barcodeMode ? 'true' : 'false' }};
const cashPaymentMethodUid = @json($cashPaymentMethodUid);

function showAlert(type, message) {
    const el = document.getElementById('posAlert');
    if (!el) { alert(message); return; }
    el.className = 'alert alert-' + type;
    el.textContent = message;
    el.classList.remove('d-none');
    window.setTimeout(function () { el.classList.add('d-none'); }, 2500);
}

function formatStockQty(n) {
    const v = Number(n);
    if (!isFinite(v)) return '0';
    if (Math.abs(v - Math.round(v)) < 0.0005) return String(Math.round(v));
    return (Math.round(v * 1000) / 1000).toFixed(3).replace(/\.?0+$/, '');
}

function escapeHtml(text) {
    return String(text == null ? '' : text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function lookupProductStock(uid) {
    var nodes = document.querySelectorAll('[data-uid="' + String(uid) + '"]');
    for (var i = 0; i < nodes.length; i++) {
        if (nodes[i].hasAttribute('data-stock')) {
            var stock = parseFloat(nodes[i].getAttribute('data-stock'));
            if (isFinite(stock)) return stock;
        }
    }
    return 0;
}

function applyPosStock(stockMap) {
    if (!stockMap) return;
    Object.keys(stockMap).forEach(function (uid) {
        var stock = parseFloat(stockMap[uid]);
        if (!isFinite(stock)) return;
        document.querySelectorAll('[data-uid="' + String(uid) + '"]').forEach(function (node) {
            if (node.hasAttribute('data-stock')) {
                node.setAttribute('data-stock', String(stock));
            }
        });
    });
}

function lookupProductImage(uid) {
    var catalog = document.getElementById('productsCatalog');
    var row = catalog
        ? catalog.querySelector('.pos-product-row[data-uid="' + String(uid) + '"]')
        : document.querySelector('[data-uid="' + String(uid) + '"][data-image]');
    return row ? String(row.getAttribute('data-image') || '') : '';
}

function formatCardPrice(price) {
    var n = Number(price) || 0;
    return Math.abs(n - Math.round(n)) < 0.001
        ? 'Rs: ' + Math.round(n).toLocaleString()
        : 'Rs: ' + n.toFixed(2);
}

function renderBarcodeAddedCards() {
    var wrap = document.getElementById('barcodeAddedCards');
    if (!wrap) return;

    if (!cart || !cart.length) {
        wrap.innerHTML = '<div class="pos-barcode-added-empty text-muted">Scan a barcode. Each added item appears here as a card with its picture.</div>';
        return;
    }

    var html = '';
    for (var i = 0; i < cart.length; i++) {
        var item = cart[i];
        var image = item.image || lookupProductImage(item.uid);
        html += '<div class="pos-item-card pos-barcode-added-card" data-index="' + i + '" data-uid="' + escapeHtml(item.uid) + '">'
            + '<button type="button" class="pos-barcode-added-remove remove-item" data-index="' + i + '" aria-label="Remove ' + escapeHtml(item.name) + '">×</button>'
            + '<button type="button" class="pos-barcode-added-hit" data-index="' + i + '" title="Add one more">'
            + '<img class="pos-item-card-photo" src="' + escapeHtml(image) + '" alt="' + escapeHtml(item.name) + '">'
            + '<span class="pos-barcode-added-qty">Qty ' + escapeHtml(formatCartQty(item.quantity)) + '</span>'
            + '<span class="pos-item-card-name">' + escapeHtml(item.name) + '</span>'
            + '<span class="pos-item-card-price">' + escapeHtml(formatCardPrice(item.price)) + '</span>'
            + '</button>'
            + '</div>';
    }
    wrap.innerHTML = html;
}

function resolveItemStock(item) {
    var raw = item && item.stock;
    var stock = parseFloat(raw);
    if (isFinite(stock)) return stock;
    return lookupProductStock(item && item.uid);
}

function updateRemainingQtyDisplay() {
    var listEl = document.getElementById('remainingQtyList');
    if (!listEl) return;

    if (!cart || !cart.length) {
        listEl.innerHTML = '<div class="pos-remaining-qty-empty text-muted">Add items to see remaining stock</div>';
        return;
    }

    var html = '';
    for (var i = 0; i < cart.length; i++) {
        var item = cart[i];
        var stock = lookupProductStock(item.uid);
        if (!isFinite(stock)) stock = resolveItemStock(item);
        var inCart = parseFloat(item.quantity);
        if (!isFinite(inCart)) inCart = 0;
        var remaining = stock - inCart;
        var qtyClass = remaining < 0 ? 'is-negative' : (remaining <= 5 ? 'is-low' : 'is-ok');
        var label = String(item.name || 'Item') + ' ' + formatCartPrice(item.price);
        html += '<div class="pos-remaining-qty-line ' + qtyClass + '">'
            + '<span class="pos-remaining-qty-name">' + escapeHtml(label) + '</span>'
            + '<strong class="pos-remaining-qty-left">' + formatStockQty(remaining) + ' left</strong>'
            + '</div>';
    }
    listEl.innerHTML = html;
}

function addProductToCart(product) {
    var stock = lookupProductStock(product && product.uid);
    if (!isFinite(stock)) {
        stock = parseFloat(product && product.stock);
    }
    if (!isFinite(stock)) {
        stock = 0;
    }
    var existingIndex = cart.findIndex(function (item) {
        return String(item.uid) === String(product.uid);
    });
    if (existingIndex >= 0) {
        cart[existingIndex].quantity++;
        cart[existingIndex].stock = stock;
    } else {
        cart.push({
            uid: product.uid,
            name: product.name,
            price: parseFloat(product.price) || 0,
            tax_percent: parseFloat(product.tax_percent) || 0,
            discount_percent: parseFloat(product.discount_percent) || 0,
            stock: stock,
            image: product.image || lookupProductImage(product.uid),
            quantity: 1
        });
    }
    updateCart();
}

function initPosSaleSplitter() {
    const layout = document.getElementById('posSaleLayout');
    const itemsPane = document.getElementById('posItemsPane');
    const basketPane = document.getElementById('posBasketPane');
    const splitter = document.getElementById('posSaleSplitter');
    if (!layout || !itemsPane || !basketPane || !splitter) return;

    const STORAGE_KEY = 'posCashSplitPct';
    const MIN_PCT = 28;
    const MAX_PCT = 78;

    function applySplit(itemsPct) {
        const pct = Math.min(MAX_PCT, Math.max(MIN_PCT, Number(itemsPct) || 58));
        itemsPane.style.flex = '0 0 ' + pct + '%';
        basketPane.style.flex = '1 1 0';
        layout.style.setProperty('--pos-split-items', pct + '%');
        splitter.setAttribute('aria-valuenow', String(Math.round(pct)));
        try { localStorage.setItem(STORAGE_KEY, String(pct)); } catch (e) {}
    }

    const saved = parseFloat(localStorage.getItem(STORAGE_KEY) || '');
    applySplit(Number.isFinite(saved) ? saved : 58);

    let dragging = false;

    function splitFromClientX(clientX) {
        const rect = layout.getBoundingClientRect();
        if (rect.width <= 0) return;
        const splitterWidth = splitter.offsetWidth || 8;
        const pct = ((clientX - rect.left - splitterWidth / 2) / rect.width) * 100;
        applySplit(pct);
    }

    splitter.addEventListener('pointerdown', function (e) {
        if (window.matchMedia('(max-width: 767.98px)').matches) return;
        dragging = true;
        splitter.setPointerCapture(e.pointerId);
        layout.classList.add('is-resizing');
        e.preventDefault();
    });

    splitter.addEventListener('pointermove', function (e) {
        if (!dragging) return;
        splitFromClientX(e.clientX);
    });

    function endDrag(e) {
        if (!dragging) return;
        dragging = false;
        layout.classList.remove('is-resizing');
        try { splitter.releasePointerCapture(e.pointerId); } catch (err) {}
    }

    splitter.addEventListener('pointerup', endDrag);
    splitter.addEventListener('pointercancel', endDrag);

    splitter.addEventListener('keydown', function (e) {
        const current = parseFloat(localStorage.getItem(STORAGE_KEY) || '58') || 58;
        if (e.key === 'ArrowLeft') {
            e.preventDefault();
            applySplit(current - 2);
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            applySplit(current + 2);
        } else if (e.key === 'Home') {
            e.preventDefault();
            applySplit(58);
        }
    });

    splitter.setAttribute('aria-valuemin', String(MIN_PCT));
    splitter.setAttribute('aria-valuemax', String(MAX_PCT));
}

$(document).ready(function() {
    initPosSaleSplitter();

    if (!barcodeMode) {
        $('#productSearch').on('keyup', function() {
            const search = $(this).val().toLowerCase();
            const activeCategory = String($('.category-btn.active').data('category') || '');
            $('.product-item').each(function() {
                const name = String($(this).data('name') || '').toLowerCase();
                const code = String($(this).data('code') || '').toLowerCase();
                const barcode = String($(this).data('barcode') || '').toLowerCase();
                const category = String($(this).data('category') || '');
                const matchesSearch = !search || name.includes(search) || code.includes(search) || barcode.includes(search);
                const matchesCategory = !activeCategory || category === activeCategory;
                $(this).toggle(matchesSearch && matchesCategory);
            });
        });

        $('.category-btn').on('click', function() {
            const categoryUid = String($(this).data('category') || '');
            $('.category-btn').removeClass('active');
            $(this).addClass('active');

            const search = String($('#productSearch').val() || '').toLowerCase();
            $('.product-item').each(function() {
                const name = String($(this).data('name') || '').toLowerCase();
                const code = String($(this).data('code') || '').toLowerCase();
                const barcode = String($(this).data('barcode') || '').toLowerCase();
                const category = String($(this).data('category') || '');
                const matchesSearch = !search || name.includes(search) || code.includes(search) || barcode.includes(search);
                const matchesCategory = !categoryUid || category === categoryUid;
                $(this).toggle(matchesSearch && matchesCategory);
            });
        });

        $(document).on('click', '.add-product', function() {
            var el = this;
            addProductToCart({
                uid: el.getAttribute('data-uid'),
                name: el.getAttribute('data-name'),
                price: el.getAttribute('data-price'),
                tax_percent: el.getAttribute('data-tax'),
                discount_percent: el.getAttribute('data-discount'),
                stock: el.getAttribute('data-stock')
            });
        });
    }

    $(document).on('change', '.qty-input', function() {
        const index = $(this).data('index');
        if (!cart[index]) return;
        const qty = parseFloat($(this).val());
        if (qty > 0) {
            clearLockedTotal(cart[index]);
            cart[index].quantity = roundCartQty(qty);
            updateCart();
        } else {
            $(this).val(formatCartQty(cart[index].quantity));
        }
    });

    $(document).on('change', '.line-total-input', function() {
        const index = $(this).data('index');
        if (!cart[index]) return;
        const amount = roundMoney($(this).val());
        if (!(amount > 0)) {
            $(this).val(lineItemNetTotal(cart[index]).toFixed(2));
            return;
        }
        const qty = quantityFromLineTotal(cart[index], amount);
        if (!(qty > 0)) {
            $(this).val(lineItemNetTotal(cart[index]).toFixed(2));
            return;
        }
        // Keep the exact rupees entered; derive qty from amount (do not re-round amount via qty × price).
        cart[index].locked_total = amount;
        cart[index].quantity = qty;
        updateCart();
    });

    $(document).on('focus', '.line-total-input', function() {
        this.select();
    });

    $(document).on('keydown', '.line-total-input', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $(this).blur();
        }
    });

    $(document).on('click', '.qty-minus', function() {
        const index = $(this).data('index');
        if (!cart[index]) return;
        clearLockedTotal(cart[index]);
        if (cart[index].quantity <= 1) {
            cart.splice(index, 1);
        } else {
            cart[index].quantity = roundCartQty(cart[index].quantity - 1);
        }
        updateCart();
    });

    $(document).on('click', '.qty-plus', function() {
        const index = $(this).data('index');
        if (!cart[index]) return;
        clearLockedTotal(cart[index]);
        cart[index].quantity = roundCartQty(cart[index].quantity + 1);
        updateCart();
    });

    $(document).on('click', '.remove-item', function() {
        const index = $(this).data('index');
        cart.splice(index, 1);
        updateCart();
    });

    $('#clearCartBtn').on('click', function() {
        if (confirm('Clear all items from cart?')) {
            cart = [];
            updateCart();
        }
    });

    $('#customerGivenAmount').on('input', refreshChangeAmount);

    $('#completeSaleBtn').on('click', function() {
        if (cart.length === 0) {
            alert('Cart is empty!');
            return;
        }

        const paymentMethodUid = parseInt($('#paymentMethodUid').val(), 10) || cashPaymentMethodUid;
        if (!paymentMethodUid) {
            alert('Select a payment type.');
            return;
        }

        const subtotal = parseFloat($('#subtotalDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;
        const discount = parseFloat($('#discountAmount').val()) || parseFloat(String($('#discountDisplay').text() || '').replace(/Rs\.\s*/i, '').replace(/,/g, '')) || 0;
        const tax = parseFloat($('#taxDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;
        const total = parseFloat($('#totalDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;

        const saleData = {
            customer_uid: null,
            payment_method_uid: paymentMethodUid,
            items: cart.map(item => saleItemPayload(item)),
            sub_total: subtotal,
            discount_amount: discount,
            tax_amount: tax,
            net_amount: total,
            paid_amount: total,
            customer_given_amount: parseFloat($('#customerGivenAmount').val()) || null,
        };

        $.ajax({
            url: '{{ route("pos.create-sale") }}',
            method: 'POST',
            data: JSON.stringify(saleData),
            contentType: 'application/json',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            success: function(response) {
                if (response.success) {
                    alert('Sale completed successfully! Invoice: ' + response.invoice_no);
                    applyPosStock(response.stock);
                    cart = [];
                    updateCart();
                    $('#customerGivenAmount').val('');
                    $('#changeAmount').text('Rs. 0.00');
                    $('#changeAmountInput').val('Rs. 0.00');
                    $('#discountAmount').val('0.00');
                    if (cashPaymentMethodUid) {
                        $('#paymentMethodUid').val(String(cashPaymentMethodUid));
                    }
                    if (confirm('Print invoice?')) {
                        window.open('{{ url("pos/print-invoice") }}/' + response.invoice_uid, '_blank');
                    }
                    if (barcodeMode) {
                        const scan = document.getElementById('posBarcodeScan');
                        if (scan) { scan.focus(); scan.select(); }
                    }
                }
            },
            error: function(xhr) {
                alert('Error: ' + (xhr.responseJSON?.message || 'Failed to create sale'));
            }
        });
    });

    // POS_MT Barcode scan behaviour
    const barcodeScanInput = document.getElementById('posBarcodeScan');
    if (barcodeScanInput) {
        const productsCatalog = document.getElementById('productsCatalog');
        let scanIdleTimer = null;
        let lastScanKeyAt = 0;
        let rapidKeyCount = 0;
        let scanBusy = false;
        let lastAcceptedCode = '';
        let lastAcceptedAt = 0;
        const SCAN_IDLE_MS = 120;
        const RAPID_KEY_MS = 55;
        const SAME_CODE_COOLDOWN_MS = 2000;

        function normalizeScanCode(rawCode) {
            return String(rawCode || '')
                .replace(/[\u0000-\u001F\u007F]/g, '')
                .replace(/^\*+|\*+$/g, '')
                .trim();
        }

        function findProductRowByScanCode(rawCode) {
            const code = normalizeScanCode(rawCode);
            if (!code || !productsCatalog) return null;
            const lower = code.toLowerCase();
            const rows = Array.from(productsCatalog.querySelectorAll('.pos-product-row'));
            let match = rows.find(function (row) {
                return (row.getAttribute('data-barcode') || '').trim().toLowerCase() === lower;
            });
            if (match) return match;
            match = rows.find(function (row) {
                return (row.getAttribute('data-code') || '').trim().toLowerCase() === lower;
            });
            return match || null;
        }

        function addProductFromBarcode(rawCode) {
            const code = normalizeScanCode(rawCode);
            const row = findProductRowByScanCode(code);
            if (!row) {
                showAlert('warning', 'No product found for "' + code + '".');
                return false;
            }
            addProductToCart({
                uid: row.getAttribute('data-uid'),
                name: row.getAttribute('data-name'),
                price: row.getAttribute('data-price'),
                tax_percent: row.getAttribute('data-tax'),
                discount_percent: row.getAttribute('data-discount'),
                stock: row.getAttribute('data-stock'),
                image: row.getAttribute('data-image')
            });
            showAlert('success', 'Added: ' + (row.getAttribute('data-name') || code));
            return true;
        }

        function focusBarcodeScan() {
            window.setTimeout(function () {
                if (document.activeElement === barcodeScanInput) {
                    barcodeScanInput.select();
                    return;
                }
                const active = document.activeElement;
                if (active && active !== document.body && active !== document.documentElement) {
                    const tag = (active.tagName || '').toLowerCase();
                    if (tag === 'input' || tag === 'textarea' || tag === 'select' || active.isContentEditable) {
                        if (active !== barcodeScanInput) return;
                    }
                }
                barcodeScanInput.focus();
                barcodeScanInput.select();
            }, 0);
        }

        function commitBarcodeScan() {
            if (scanBusy) return;
            if (scanIdleTimer) {
                clearTimeout(scanIdleTimer);
                scanIdleTimer = null;
            }
            rapidKeyCount = 0;
            lastScanKeyAt = 0;
            const code = normalizeScanCode(barcodeScanInput.value);
            barcodeScanInput.value = '';
            if (!code) {
                focusBarcodeScan();
                return;
            }
            const now = Date.now();
            if (code.toLowerCase() === lastAcceptedCode && (now - lastAcceptedAt) < SAME_CODE_COOLDOWN_MS) {
                focusBarcodeScan();
                return;
            }
            scanBusy = true;
            try {
                const added = addProductFromBarcode(code);
                if (added) {
                    lastAcceptedCode = code.toLowerCase();
                    lastAcceptedAt = now;
                }
            } finally {
                window.setTimeout(function () { scanBusy = false; }, 250);
            }
            focusBarcodeScan();
        }

        function noteScanKey() {
            const now = Date.now();
            if (lastScanKeyAt && (now - lastScanKeyAt) <= RAPID_KEY_MS) {
                rapidKeyCount += 1;
            } else {
                rapidKeyCount = 1;
            }
            lastScanKeyAt = now;
            if (scanIdleTimer) clearTimeout(scanIdleTimer);
            scanIdleTimer = setTimeout(function () {
                scanIdleTimer = null;
                const code = normalizeScanCode(barcodeScanInput.value);
                if (rapidKeyCount >= 4 && code.length >= 3) {
                    commitBarcodeScan();
                }
            }, SCAN_IDLE_MS);
        }

        barcodeScanInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                commitBarcodeScan();
                return;
            }
            if (e.key.length === 1) {
                noteScanKey();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.altKey || e.metaKey) return;
            const active = document.activeElement;
            if (active === barcodeScanInput) return;
            if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT' || active.isContentEditable)) {
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab') {
                if (normalizeScanCode(barcodeScanInput.value)) {
                    e.preventDefault();
                    commitBarcodeScan();
                }
                return;
            }
            if (e.key.length !== 1) return;
            e.preventDefault();
            barcodeScanInput.focus();
            barcodeScanInput.value = (barcodeScanInput.value || '') + e.key;
            noteScanKey();
        }, true);

        document.getElementById('posSaleLayout')?.addEventListener('mouseup', function (e) {
            if (e.target.closest('input, select, textarea, button, a')) return;
            focusBarcodeScan();
        });

        focusBarcodeScan();
    }

    $(document).on('click', '.pos-barcode-added-hit', function() {
        const index = $(this).data('index');
        if (!cart[index]) return;
        clearLockedTotal(cart[index]);
        cart[index].quantity = roundCartQty(cart[index].quantity + 1);
        updateCart();
        const scan = document.getElementById('posBarcodeScan');
        if (scan) { scan.focus(); scan.select(); }
    });
});

function formatCartPrice(price) {
    const n = Number(price) || 0;
    return Number.isInteger(n) ? String(n) : n.toFixed(2);
}

function refreshChangeAmount() {
    const given = parseFloat($('#customerGivenAmount').val()) || 0;
    const totalText = String($('#totalDisplay').text() || '').replace(/Rs\.\s*/i, '').replace(/,/g, '');
    const total = parseFloat(totalText) || 0;
    const change = given - total;
    const label = 'Rs. ' + change.toFixed(2);
    $('#changeAmount').text(label);
    $('#changeAmountInput').val(label);
}

function roundMoney(value) {
    return Math.round((parseFloat(value) || 0) * 100) / 100;
}

function roundCartQty(qty) {
    return Math.round((parseFloat(qty) || 0) * 1000) / 1000;
}

function formatCartQty(qty) {
    const n = parseFloat(qty) || 0;
    if (Number.isInteger(n)) return String(n);
    return String(parseFloat(n.toFixed(3)));
}

function clearLockedTotal(item) {
    if (!item) return;
    delete item.locked_total;
}

function lineNetFactor(item) {
    const discountFactor = 1 - ((parseFloat(item.discount_percent) || 0) / 100);
    const taxFactor = 1 + ((parseFloat(item.tax_percent) || 0) / 100);
    return discountFactor * taxFactor;
}

function lineItemNetTotal(item) {
    if (item && item.locked_total != null) {
        return roundMoney(item.locked_total);
    }
    const lineTotal = (parseFloat(item.quantity) || 0) * (parseFloat(item.price) || 0);
    const discount = lineTotal * ((parseFloat(item.discount_percent) || 0) / 100);
    const taxable = lineTotal - discount;
    const tax = taxable * ((parseFloat(item.tax_percent) || 0) / 100);
    return taxable + tax;
}

/** Derive quantity from a desired line total: qty = amount / (unit price × discount/tax factor). */
function quantityFromLineTotal(item, desiredTotal) {
    const price = parseFloat(item.price) || 0;
    if (price <= 0) return 0;
    const divisor = price * lineNetFactor(item);
    if (divisor <= 0) return 0;
    // Keep full precision so amount ÷ price does not drift when amount is locked.
    return desiredTotal / divisor;
}

function saleItemPayload(item) {
    const qty = parseFloat(item.quantity) || 0;
    let unitPrice = parseFloat(item.price) || 0;
    if (item.locked_total != null && qty > 0) {
        // Adjust unit price slightly so qty × price lands on the exact entered amount.
        const factor = lineNetFactor(item);
        const gross = factor > 0 ? roundMoney(item.locked_total) / factor : roundMoney(item.locked_total);
        unitPrice = gross / qty;
    }
    return {
        product_uid: item.uid,
        quantity: qty,
        unit_price: unitPrice,
        discount_percent: item.discount_percent,
        tax_percent: item.tax_percent
    };
}

function updateCart() {
    const tbody = $('#cartItems');
    tbody.empty();

    if (cart.length === 0) {
        tbody.append('<tr id="emptyCart"><td colspan="4" class="text-center text-muted">Cart is empty</td></tr>');
        $('#subtotalDisplay').text('Rs. 0.00');
        $('#discountDisplay').text('Rs. 0.00');
        $('#discountAmount').val('0.00');
        $('#taxDisplay').text('Rs. 0.00');
        $('#totalDisplay').text('Rs. 0.00');
        refreshChangeAmount();
        updateRemainingQtyDisplay();
        renderBarcodeAddedCards();
        return;
    }

    let subtotal = 0;
    let totalDiscount = 0;
    let totalTax = 0;

    cart.forEach((item, index) => {
        let lineTotal;
        let discount;
        let tax;
        let itemTotal;

        if (item.locked_total != null) {
            itemTotal = roundMoney(item.locked_total);
            const factor = lineNetFactor(item);
            lineTotal = factor > 0 ? itemTotal / factor : itemTotal;
            discount = lineTotal * ((parseFloat(item.discount_percent) || 0) / 100);
            tax = (lineTotal - discount) * ((parseFloat(item.tax_percent) || 0) / 100);
            item.quantity = quantityFromLineTotal(item, itemTotal);
        } else {
            lineTotal = item.quantity * item.price;
            discount = lineTotal * (item.discount_percent / 100);
            const taxable = lineTotal - discount;
            tax = taxable * (item.tax_percent / 100);
            itemTotal = taxable + tax;
        }

        subtotal += lineTotal;
        totalDiscount += discount;
        totalTax += tax;

        const label = `${item.name} ${formatCartPrice(item.price)}`;
        const row = `
            <tr>
                <td><span class="pos-cart-item-name">${label}</span></td>
                <td>
                    <div class="pos-qty-stepper">
                        <button type="button" class="btn btn-sm btn-outline-secondary qty-minus" data-index="${index}" aria-label="Decrease quantity">−</button>
                        <input type="number" class="form-control form-control-sm qty-input" value="${formatCartQty(item.quantity)}"
                               min="0.001" step="0.001" data-index="${index}">
                        <button type="button" class="btn btn-sm btn-outline-secondary qty-plus" data-index="${index}" aria-label="Increase quantity">+</button>
                    </div>
                </td>
                <td class="text-end">
                    <input type="number" class="form-control form-control-sm line-total-input pos-line-total-input" value="${roundMoney(itemTotal).toFixed(2)}"
                           min="0.01" step="0.01" data-index="${index}" title="Enter amount to recalculate quantity" inputmode="decimal">
                </td>
                <td><button type="button" class="btn btn-sm btn-danger remove-item" data-index="${index}">×</button></td>
            </tr>
        `;
        tbody.append(row);
    });

    const netTotal = roundMoney(subtotal - totalDiscount + totalTax);

    $('#subtotalDisplay').text('Rs. ' + roundMoney(subtotal).toFixed(2));
    $('#discountDisplay').text('Rs. ' + roundMoney(totalDiscount).toFixed(2));
    $('#discountAmount').val(roundMoney(totalDiscount).toFixed(2));
    $('#taxDisplay').text('Rs. ' + roundMoney(totalTax).toFixed(2));
    $('#totalDisplay').text('Rs. ' + netTotal.toFixed(2));
    refreshChangeAmount();
    updateRemainingQtyDisplay();
    renderBarcodeAddedCards();
}
</script>
@endpush
