@extends('layouts.app')

@section('title', $pageTitle ?? 'POS - Credit Sale')

@section('pos_top_categories')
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

    <div class="pos-credit-toolbar no-print">
        <div class="pos-credit-toolbar-field">
            <label class="form-label mb-0 small text-muted" for="creditInvoiceDate">Sale Date</label>
            <input type="date"
                   id="creditInvoiceDate"
                   class="form-control form-control-sm"
                   value="{{ $defaultInvoiceDate }}"
                   max="{{ now()->toDateString() }}">
        </div>
        <div class="pos-credit-toolbar-selected" id="creditSelectedCustomerBox" aria-live="polite">
            <span class="small text-muted">Customer</span>
            <strong id="creditSelectedCustomerName">Select a customer</strong>
        </div>
    </div>

    <div class="pos-sale-split pos-sale-layout pos-sale-layout--credit pos-sale-layout--cards" id="posSaleLayout">
        <div class="pos-sale-pane pos-sale-pane--customers" id="posCustomersPane">
            <div class="card h-100">
                <div class="card-body pos-credit-customers-body">
                    <div class="mb-2">
                        <input type="text"
                               id="customerSearch"
                               class="form-control form-control-sm"
                               placeholder="Search customers…">
                    </div>
                    <div class="pos-credit-customer-list" id="creditCustomerList" role="listbox" aria-label="Customers">
                        @forelse($customers as $customer)
                            <button type="button"
                                    class="pos-credit-customer-item customer-pick"
                                    role="option"
                                    data-uid="{{ $customer->uid }}"
                                    data-name="{{ $customer->customer_name }}"
                                    data-code="{{ $customer->customer_code }}"
                                    data-mobile="{{ $customer->mobile_no }}"
                                    data-type="{{ $customer->customer_type ?? 'regular' }}">
                                <span class="pos-credit-customer-name">{{ $customer->customer_name }}</span>
                                <span class="pos-credit-customer-meta">
                                    {{ $customer->customer_code ?: '—' }}
                                    @if($customer->mobile_no)
                                        · {{ $customer->mobile_no }}
                                    @endif
                                    · {{ ucfirst($customer->customer_type ?? 'regular') }}
                                </span>
                            </button>
                        @empty
                            <div class="text-muted small p-2">No active customers found.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="pos-sale-splitter"
             id="posCustomerSplitter"
             role="separator"
             aria-orientation="vertical"
             aria-label="Resize customers and items"
             tabindex="0"
             title="Drag to resize"></div>

        <div class="pos-sale-pane pos-sale-pane--items" id="posItemsPane">
            <div class="card h-100">
                <div class="card-body pos-cash-catalog-body">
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

        <div class="pos-sale-pane pos-sale-pane--basket" id="posBasketPane">
            <div class="card h-100">
                <div class="card-body pos-basket-body">
                    <div class="pos-basket-actions">
                        <button type="button" id="completeSaleBtn" class="btn btn-success btn-sm pos-basket-action-btn">
                            <i class="bi bi-check-circle"></i> Complete Credit Sale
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
                            <strong>Total (Credit):</strong>
                            <strong id="totalDisplay">Rs. 0.00</strong>
                        </div>
                        <div class="pos-basket-total-row small text-muted">
                            <span>Payment status</span>
                            <span>Unpaid / On account</span>
                        </div>
                    </div>

                    <hr class="pos-basket-divider">

                    <div class="pos-pay-fields">
                        <div class="pos-pay-row">
                            <label class="pos-pay-label" for="discountAmount">Discount</label>
                            <input type="number" id="discountAmount" class="form-control form-control-sm bg-light text-end pos-pay-input" value="0.00"
                                   step="0.01" min="0" readonly tabindex="-1" aria-readonly="true">
                            <span id="discountDisplay" class="d-none">Rs. 0.00</span>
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
let selectedCustomerUid = null;
let selectedCustomerName = '';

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
        if (nodes[i].hasAttribute('data-stock') && nodes[i].classList.contains('product-item')) {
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
    if (!selectedCustomerUid) {
        showAlert('warning', 'Select a customer first.');
        return;
    }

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
            quantity: 1
        });
    }
    updateCart();
}

function selectCustomer(btn) {
    selectedCustomerUid = btn.getAttribute('data-uid');
    selectedCustomerName = btn.getAttribute('data-name') || 'Customer';
    document.querySelectorAll('.customer-pick').forEach(function (el) {
        el.classList.toggle('active', el === btn);
    });
    var nameEl = document.getElementById('creditSelectedCustomerName');
    if (nameEl) {
        nameEl.textContent = selectedCustomerName
            + (btn.getAttribute('data-code') ? ' (' + btn.getAttribute('data-code') + ')' : '');
    }
}

function initCreditSplitters() {
    const layout = document.getElementById('posSaleLayout');
    const customersPane = document.getElementById('posCustomersPane');
    const itemsPane = document.getElementById('posItemsPane');
    const basketPane = document.getElementById('posBasketPane');
    const customerSplitter = document.getElementById('posCustomerSplitter');
    const saleSplitter = document.getElementById('posSaleSplitter');
    if (!layout || !customersPane || !itemsPane || !basketPane || !customerSplitter || !saleSplitter) return;

    const STORAGE_CUSTOMERS = 'posCreditCustomersPct';
    const STORAGE_ITEMS = 'posCreditItemsPct';

    function apply() {
        const customersPct = Math.min(34, Math.max(16, parseFloat(localStorage.getItem(STORAGE_CUSTOMERS) || '22') || 22));
        const itemsPct = Math.min(62, Math.max(28, parseFloat(localStorage.getItem(STORAGE_ITEMS) || '48') || 48));
        customersPane.style.flex = '0 0 ' + customersPct + '%';
        itemsPane.style.flex = '0 0 ' + itemsPct + '%';
        basketPane.style.flex = '1 1 0';
    }

    apply();

    function bindSplitter(splitter, key, getPctFromX) {
        let dragging = false;
        splitter.addEventListener('pointerdown', function (e) {
            if (window.matchMedia('(max-width: 991.98px)').matches) return;
            dragging = true;
            splitter.setPointerCapture(e.pointerId);
            layout.classList.add('is-resizing');
            e.preventDefault();
        });
        splitter.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            const pct = getPctFromX(e.clientX);
            if (!isFinite(pct)) return;
            try { localStorage.setItem(key, String(pct)); } catch (err) {}
            apply();
        });
        function endDrag(e) {
            if (!dragging) return;
            dragging = false;
            layout.classList.remove('is-resizing');
            try { splitter.releasePointerCapture(e.pointerId); } catch (err) {}
        }
        splitter.addEventListener('pointerup', endDrag);
        splitter.addEventListener('pointercancel', endDrag);
    }

    bindSplitter(customerSplitter, STORAGE_CUSTOMERS, function (clientX) {
        const rect = layout.getBoundingClientRect();
        if (rect.width <= 0) return NaN;
        return ((clientX - rect.left) / rect.width) * 100;
    });

    bindSplitter(saleSplitter, STORAGE_ITEMS, function (clientX) {
        const rect = layout.getBoundingClientRect();
        if (rect.width <= 0) return NaN;
        const customersPct = parseFloat(localStorage.getItem(STORAGE_CUSTOMERS) || '22') || 22;
        return ((clientX - rect.left) / rect.width) * 100 - customersPct;
    });
}

$(document).ready(function() {
    initCreditSplitters();

    $('#customerSearch').on('keyup', function () {
        const search = String($(this).val() || '').toLowerCase();
        $('.customer-pick').each(function () {
            const name = String($(this).data('name') || '').toLowerCase();
            const code = String($(this).data('code') || '').toLowerCase();
            const mobile = String($(this).data('mobile') || '').toLowerCase();
            $(this).toggle(!search || name.includes(search) || code.includes(search) || mobile.includes(search));
        });
    });

    $(document).on('click', '.customer-pick', function () {
        selectCustomer(this);
    });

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

    $('#completeSaleBtn').on('click', function() {
        if (!selectedCustomerUid) {
            alert('Select a customer first.');
            return;
        }
        if (cart.length === 0) {
            alert('Cart is empty!');
            return;
        }

        const invoiceDate = String($('#creditInvoiceDate').val() || '').trim();
        if (!invoiceDate) {
            alert('Select a sale date.');
            return;
        }

        const subtotal = parseFloat($('#subtotalDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;
        const discount = parseFloat($('#discountAmount').val()) || parseFloat(String($('#discountDisplay').text() || '').replace(/Rs\.\s*/i, '').replace(/,/g, '')) || 0;
        const tax = parseFloat($('#taxDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;
        const total = parseFloat($('#totalDisplay').text().replace('Rs. ', '').replace(',', '')) || 0;

        const saleData = {
            pos_type: 'Credit',
            invoice_date: invoiceDate,
            customer_uid: parseInt(selectedCustomerUid, 10),
            payment_method_uid: null,
            items: cart.map(item => saleItemPayload(item)),
            sub_total: subtotal,
            discount_amount: discount,
            tax_amount: tax,
            net_amount: total,
            paid_amount: 0,
            remarks: 'Credit sale for ' + selectedCustomerName + ' on ' + invoiceDate,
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
                    alert('Credit sale completed! Invoice: ' + response.invoice_no);
                    applyPosStock(response.stock);
                    cart = [];
                    updateCart();
                    $('#discountAmount').val('0.00');
                    if (confirm('Print invoice?')) {
                        window.open('{{ url("pos/print-invoice") }}/' + response.invoice_uid, '_blank');
                    }
                }
            },
            error: function(xhr) {
                let message = xhr.responseJSON?.message || 'Failed to create credit sale';
                if (xhr.responseJSON?.errors) {
                    message = Object.values(xhr.responseJSON.errors).flat().join(' ');
                }
                alert('Error: ' + message);
            }
        });
    });
});

function formatCartPrice(price) {
    const n = Number(price) || 0;
    return Number.isInteger(n) ? String(n) : n.toFixed(2);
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
        updateRemainingQtyDisplay();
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
    updateRemainingQtyDisplay();
}
</script>
@endpush
