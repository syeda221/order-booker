@extends('admin_panel.layout.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 mb-4 rounded-4 shadow-sm"
         style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 55%, #b91c1c 100%); color: #fff;">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <a href="{{ route('sale.returns.index') }}" class="text-white-50 text-decoration-none small">
                    <i class="bi bi-arrow-left me-1"></i> Back to Sale Returns
                </a>
                <span class="text-white-50">•</span>
                <span class="badge rounded-pill px-3 py-1" style="background: rgba(239, 68, 68, 0.25); border: 1px solid rgba(239, 68, 68, 0.45); color: #fca5a5;">
                    No-Bill / Initial Stock Return
                </span>
            </div>
            <h4 class="mb-0 fw-bold text-white">Direct Sale Return (Without Bill)</h4>
            <p class="mb-0 text-white-50 small">Return customer's previous / initial stock without an invoice — updates stock and adjusts customer ledger</p>
        </div>
    </div>

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
        <i class="bi bi-exclamation-circle me-1"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if($errors->any())
    <div class="alert alert-danger rounded-3 border-0 shadow-sm">
        <ul class="mb-0 small">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form action="{{ route('sales.return.store') }}" method="POST" id="directReturnForm">
        @csrf
        <input type="hidden" name="sale_id" value="">
        <input type="hidden" name="total_subtotal" id="hiddenTotalSubtotal" value="0">
        <input type="hidden" name="total_extra_cost" value="0">
        <input type="hidden" name="total_net" id="hiddenTotalNet" value="0">
        <input type="hidden" name="total_amount_Words" id="hiddenAmountWords" value="">
        <input type="hidden" name="card" value="0">
        <input type="hidden" name="change" value="0">

        <div class="row g-4">
            <!-- Left: Items Table -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-box-seam me-2 text-danger"></i> Returned Products
                        </h6>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold" onclick="addReturnRow()">
                            <i class="bi bi-plus-lg me-1"></i> Add Product
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="directReturnTable">
                            <thead style="background: #f8fafc; font-size: 0.76rem; text-transform: uppercase; color: #475569;">
                                <tr>
                                    <th class="ps-3" style="width: 42%;">Product & Variant</th>
                                    <th class="text-center" style="width: 12%;">Return Qty</th>
                                    <th class="text-end" style="width: 14%;">Rate (Rs.)</th>
                                    <th class="text-end" style="width: 14%;">Total (Rs.)</th>
                                    <th style="width: 13%;">Condition</th>
                                    <th class="text-center pe-2" style="width: 5%;"></th>
                                </tr>
                            </thead>
                            <tbody id="returnItemsBody" style="font-size: 0.88rem;">
                                <!-- Initial row injected via JS -->
                            </tbody>
                            <tfoot style="background: #f8fafc;">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold text-dark py-3">Total Return Value:</td>
                                    <td class="text-end fw-bold text-danger fs-6 py-3" id="displayGrandTotal">PKR 0.00</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right: Customer & Settlement -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                    <h6 class="fw-bold text-dark mb-3">
                        <i class="bi bi-person-badge me-2 text-danger"></i> Customer & Settlement
                    </h6>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-secondary">Customer / Party <span class="text-danger">*</span></label>
                        <select name="customer" id="customerSelect" class="form-select select2-direct">
                            <option value="">Walk-in Customer (No Ledger)</option>
                            @if($customers->count() > 0)
                            <optgroup label="Regular Customers">
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->customer_name }} {{ $c->mobile ? '(' . $c->mobile . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                            @endif
                            @if($distributors->count() > 0)
                            <optgroup label="Distributors">
                                @foreach($distributors as $d)
                                    <option value="dist_{{ $d->id }}">{{ $d->name }} {{ $d->phone ? '(' . $d->phone . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                            @endif
                            @if($orderBookers->count() > 0)
                            <optgroup label="Order Bookers">
                                @foreach($orderBookers as $ob)
                                    <option value="booker_{{ $ob->id }}">{{ $ob->name }} {{ $ob->phone ? '(' . $ob->phone . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                            @endif
                            @if($distributorCustomers->count() > 0)
                            <optgroup label="Retail Outlets">
                                @foreach($distributorCustomers as $dc)
                                    <option value="dc_{{ $dc->id }}">{{ $dc->shop_name }} {{ $dc->phone ? '(' . $dc->phone . ')' : '' }}</option>
                                @endforeach
                            </optgroup>
                            @endif
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold small text-secondary">Return Date</label>
                            <input type="date" name="return_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small text-secondary">Reference</label>
                            <input type="text" name="reference" class="form-control form-control-sm" placeholder="e.g. Initial Stock">
                        </div>
                    </div>

                    @if(is_all_branches())
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-secondary">Branch</label>
                        <select name="branch_id" class="form-select form-select-sm">
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}" {{ ($branchId == $b->id) ? 'selected' : '' }}>{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @else
                        <input type="hidden" name="branch_id" value="{{ $branchId ?? 1 }}">
                    @endif

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-secondary">Return Stock To (Warehouse / Shop)</label>
                        <select name="warehouse_id" class="form-select form-select-sm">
                            <option value="">Main Shop / Branch Stock</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-secondary">Settlement Mode</label>
                        <select id="settlementMode" class="form-select form-select-sm" onchange="toggleRefundFields()">
                            <option value="ledger" selected>Adjust in Customer Ledger (Credit)</option>
                            <option value="cash">Pay Cash / Bank Refund Now</option>
                        </select>
                    </div>

                    <div id="cashRefundBox" style="display: none;">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-secondary">Refund Paid (PKR)</label>
                            <input type="number" step="0.01" min="0" name="cash" id="refundCashInput" class="form-control form-control-sm fw-bold" value="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-secondary">Pay From Account</label>
                            <select name="payment_account" class="form-select form-select-sm">
                                @foreach($bankAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->title }} (Bal: {{ number_format($acc->opening_balance, 2) }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small text-secondary">Return Note / Reason</label>
                        <textarea name="return_note" rows="2" class="form-control form-control-sm" placeholder="e.g. Customer initial/old stock return without bill"></textarea>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 py-2 fw-bold rounded-3 shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i> Save Direct Return & Print Slip
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@php
    $catalogJson = collect();
    foreach ($products as $p) {
        if ($p->variants && $p->variants->count() > 0) {
            foreach ($p->variants as $v) {
                $vLabel = $v->size_label ?: ($v->variant_name ?: 'Variant');
                $catalogJson->push([
                    'key'        => $p->id . '_' . $v->id,
                    'product_id' => $p->id,
                    'variant_id' => $v->id,
                    'label'      => $p->item_name . ' - ' . $vLabel . ($p->item_code ? ' [' . $p->item_code . ']' : ''),
                    'name'       => $p->item_name,
                    'code'       => $p->item_code ?? '',
                    'brand'      => $p->brand->name ?? '',
                    'unit'       => $p->unit ?? '',
                    'price'      => (float)($v->wholesale_price ?: ($v->price ?: ($p->wholesale_price ?: ($p->price ?? 0)))),
                ]);
            }
        } else {
            $catalogJson->push([
                'key'        => (string)$p->id,
                'product_id' => $p->id,
                'variant_id' => '',
                'label'      => $p->item_name . ($p->item_code ? ' [' . $p->item_code . ']' : ''),
                'name'       => $p->item_name,
                'code'       => $p->item_code ?? '',
                'brand'      => $p->brand->name ?? '',
                'unit'       => $p->unit ?? '',
                'price'      => (float)($p->wholesale_price ?: ($p->price ?? 0)),
            ]);
        }
    }
    $catalogJson = $catalogJson->values();
@endphp

<script>
const PRODUCTS_CATALOG = @json($catalogJson);

function buildProductOptions() {
    let html = '<option value="">-- Choose Product & Variant --</option>';
    PRODUCTS_CATALOG.forEach(item => {
        html += `<option value="${escapeHtml(item.key)}">${escapeHtml(item.label)}</option>`;
    });
    return html;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function addReturnRow() {
    const tbody = document.getElementById('returnItemsBody');
    const tr = document.createElement('tr');
    tr.className = 'return-row';
    tr.innerHTML = `
        <td class="ps-3">
            <select class="form-select form-select-sm row-product-select" onchange="onProductChange(this)" required>
                ${buildProductOptions()}
            </select>
            <input type="hidden" name="product_id[]" class="h-pid" value="">
            <input type="hidden" name="variant_id[]" class="h-vid" value="">
            <input type="hidden" name="product[]" class="h-pname" value="">
            <input type="hidden" name="item_code[]" class="h-pcode" value="">
            <input type="hidden" name="brand[]" class="h-pbrand" value="">
            <input type="hidden" name="unit[]" class="h-punit" value="">
            <input type="hidden" name="item_disc[]" value="0">
            <input type="hidden" name="trade_offer[]" value="0">
        </td>
        <td>
            <input type="number" step="0.01" min="0.01" name="qty[]" value="1" class="form-control form-control-sm text-center fw-bold row-qty" oninput="recalcTotals()" required>
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="price[]" value="0.00" class="form-control form-control-sm text-end row-price" oninput="recalcTotals()" required>
        </td>
        <td>
            <input type="number" step="0.01" name="total[]" value="0.00" class="form-control form-control-sm text-end fw-bold text-danger bg-light row-total" readonly>
        </td>
        <td>
            <select name="item_condition[]" class="form-select form-select-sm">
                <option value="restockable">Good (Restock)</option>
                <option value="damaged">Damaged / Expired</option>
            </select>
        </td>
        <td class="text-center pe-2">
            <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeReturnRow(this)" title="Remove">
                <i class="bi bi-x-circle-fill fs-6"></i>
            </button>
        </td>
    `;
    tbody.appendChild(tr);
    if (window.jQuery && $.fn.select2) {
        $(tr).find('.row-product-select').select2({ width: '100%' });
    }
}

function removeReturnRow(btn) {
    const tbody = document.getElementById('returnItemsBody');
    if (tbody.querySelectorAll('tr.return-row').length <= 1) {
        alert('At least one product row is required.');
        return;
    }
    btn.closest('tr').remove();
    recalcTotals();
}

function onProductChange(selectEl) {
    const tr = selectEl.closest('tr');
    const key = selectEl.value;
    const item = PRODUCTS_CATALOG.find(p => String(p.key) === String(key));

    const hPid    = tr.querySelector('.h-pid');
    const hVid    = tr.querySelector('.h-vid');
    const hPname  = tr.querySelector('.h-pname');
    const hPcode  = tr.querySelector('.h-pcode');
    const hPbrand = tr.querySelector('.h-pbrand');
    const hPunit  = tr.querySelector('.h-punit');
    const pInput  = tr.querySelector('.row-price');

    if (!item) {
        hPid.value = '';
        hVid.value = '';
        hPname.value = '';
        hPcode.value = '';
        hPbrand.value = '';
        hPunit.value = '';
        pInput.value = '0.00';
        recalcTotals();
        return;
    }

    hPid.value    = item.product_id;
    hVid.value    = item.variant_id;
    hPname.value  = item.name;
    hPcode.value  = item.code;
    hPbrand.value = item.brand;
    hPunit.value  = item.unit;
    pInput.value  = parseFloat(item.price || 0).toFixed(2);

    recalcTotals();
}

function recalcTotals() {
    let grand = 0;
    document.querySelectorAll('#returnItemsBody tr.return-row').forEach(tr => {
        const qty   = parseFloat(tr.querySelector('.row-qty').value) || 0;
        const price = parseFloat(tr.querySelector('.row-price').value) || 0;
        const rowTotal = qty * price;
        tr.querySelector('.row-total').value = rowTotal.toFixed(2);
        grand += rowTotal;
    });

    document.getElementById('displayGrandTotal').textContent = 'PKR ' + grand.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('hiddenTotalSubtotal').value = grand.toFixed(2);
    document.getElementById('hiddenTotalNet').value = grand.toFixed(2);

    if (document.getElementById('settlementMode').value === 'cash') {
        document.getElementById('refundCashInput').value = grand.toFixed(2);
    }
}

function toggleRefundFields() {
    const mode = document.getElementById('settlementMode').value;
    const box = document.getElementById('cashRefundBox');
    const cashInput = document.getElementById('refundCashInput');
    if (mode === 'cash') {
        box.style.display = 'block';
        cashInput.value = document.getElementById('hiddenTotalNet').value || '0';
    } else {
        box.style.display = 'none';
        cashInput.value = '0';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    addReturnRow();
    if (window.jQuery && $.fn.select2) {
        $('.select2-direct').select2({ width: '100%' });
    }
});
</script>
@endsection
