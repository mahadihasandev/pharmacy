<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<div class="grid-charts">
    {{-- Left 6 cols: Cart & Checkout --}}
    <x-ui.card class="col-6">
        <div style="display:flex;flex-wrap:wrap;gap:0.45rem;align-items:center;margin-bottom:0.65rem;">
            <div style="display:flex;flex:1 1 11rem;min-width:0;gap:0.35rem;align-items:center;">
                <select id="pos-customer" aria-label="POS Customer" class="erp-select"></select>
                <button type="button" id="pos-add-customer-btn" class="erp-btn erp-btn-secondary erp-btn-sm" aria-label="Quick add customer" title="Add Customer">+</button>
            </div>
            <button type="button" id="pos-holds-btn" class="erp-btn erp-btn-secondary erp-btn-sm">Holds (0)</button>
            <button type="button" id="pos-clear-btn" class="erp-btn erp-btn-ghost erp-btn-sm">F1 Reset</button>
        </div>

        <input id="pos-barcode-search" type="search" aria-label="Scan barcode or search product" placeholder="Scan barcode or search product (F2)..." class="erp-input" style="margin-bottom:0.65rem;">

        <div class="erp-table-wrap" style="margin-bottom:0.75rem;">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Medicine</th><th class="text-center">Box</th><th class="text-center">Pcs</th>
                    <th class="text-right">Disc</th><th class="text-right">Subtotal</th><th></th>
                </tr>
                </thead>
                <tbody id="pos-cart-body">
                <tr><td colspan="6" class="text-center" style="padding:1.5rem;color:var(--text-muted);">Click a medicine card on the right to start billing.</td></tr>
                </tbody>
            </table>
        </div>

        <div class="grid-2 font-small" style="padding:0.75rem;border-radius:0.75rem;background:var(--bg-subtle);border:1px solid var(--border-color);margin-bottom:0.75rem;font-size:0.76rem;">
            <div style="display:flex;flex-direction:column;gap:0.35rem;">
                <div style="display:flex;justify-content:space-between;"><span style="color:var(--text-muted);">Subtotal (<span id="pos-line-count">0</span> lines)</span><strong class="tabular-nums" id="pos-subtotal">৳ 0.00</strong></div>
                <div style="display:flex;justify-content:space-between;color:#e11d48;"><span>Discounts</span><span class="tabular-nums" id="pos-discounts">- ৳ 0.00</span></div>
                <div class="font-display" style="display:flex;justify-content:space-between;border-top:1px solid var(--border-color);padding-top:0.35rem;font-weight:700;font-size:0.9rem;color:var(--accent);"><span>Payable</span><span class="tabular-nums" id="pos-payable">৳ 0.00</span></div>
                <div class="font-small" style="display:flex;justify-content:space-between;font-size:0.7rem;color:var(--text-muted);"><span>Est. Margin</span><span class="tabular-nums" id="pos-margin">৳ 0.00</span></div>
                <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;margin-top:0.2rem;">
                    <input type="checkbox" id="pos-no-disc-print"> Print without discount
                </label>
            </div>

            <div style="display:flex;flex-direction:column;gap:0.4rem;">
                <div class="grid-3 pos-discount-row" style="gap:0.35rem;">
                    <select id="pos-disc-type" aria-label="Discount type" class="erp-select">
                        <option value="flat">Disc ৳</option>
                        <option value="percent">Disc %</option>
                    </select>
                    <input id="pos-disc-val" type="number" min="0" step="0.01" aria-label="Discount value (F4)" value="0" class="erp-input">
                    <input id="pos-vat" type="number" min="0" step="0.01" aria-label="VAT amount" value="0" placeholder="VAT" class="erp-input">
                </div>
                <div class="grid-2" style="gap:0.35rem;">
                    <select id="pos-spl-type" aria-label="Special discount type" class="erp-select">
                        <option value="flat">Special ৳</option>
                        <option value="percent">Special %</option>
                    </select>
                    <input id="pos-spl-val" type="number" min="0" step="0.01" aria-label="Special discount value" value="0" class="erp-input">
                </div>
                <div class="grid-2" style="gap:0.35rem;">
                    <select id="pos-pay-acc" aria-label="Payment account" class="erp-select"></select>
                    <input id="pos-received" type="number" min="0" step="0.01" aria-label="Received amount" value="0" class="erp-input">
                </div>
                <div class="font-small" style="display:flex;justify-content:space-between;font-size:0.72rem;">
                    <span style="color:#e11d48;">Due: <strong id="pos-due" class="tabular-nums">৳ 0.00</strong></span>
                    <span style="color:#047857;">Change: <strong id="pos-change" class="tabular-nums">৳ 0.00</strong></span>
                </div>
            </div>
        </div>

        <div class="grid-3 pos-actions-grid" style="gap:0.5rem;">
            <button type="button" id="pos-hold-btn" class="erp-btn erp-btn-secondary">Hold</button>
            <button type="button" id="pos-pay-print-btn" class="erp-btn erp-btn-outline">Pay &amp; Print</button>
            <button type="button" id="pos-pay-save-btn" class="erp-btn erp-btn-primary">Pay &amp; Save</button>
        </div>
    </x-ui.card>

    {{-- Right 6 cols: 4-Column Product Card Grid --}}
    <x-ui.card class="col-6">
        <div class="erp-filter-bar" style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-bottom:0.75rem;">
            <select id="pos-type-filter" aria-label="Filter product type" class="erp-select" style="width:8rem;">
                <option value="">All Types</option>
            </select>
            <input id="pos-catalog-filter" type="search" placeholder="Filter catalog..." class="erp-input" style="flex:1 1 9rem;min-width:0;">
            <button type="button" id="pos-instant-btn" class="erp-btn erp-btn-outline erp-btn-sm">Instant Purchase</button>
        </div>
        <div id="pos-catalog-area"></div>
    </x-ui.card>
</div>

<x-ui.modal id="pos-customer-modal" title="Quick Add Customer">
    <form id="pos-customer-form" style="display:flex;flex-direction:column;gap:0.65rem;">
        <div class="erp-field-group"><label class="erp-label">Customer Name *</label><input name="name" class="erp-input" required></div>
        <div class="erp-field-group"><label class="erp-label">Mobile</label><input name="mobile" class="erp-input"></div>
        <div class="erp-field-group"><label class="erp-label">Address</label><input name="address" class="erp-input"></div>
        <div style="display:flex;justify-content:flex-end;gap:0.4rem;"><button type="button" class="erp-btn erp-btn-secondary" data-modal-close="pos-customer-modal">Cancel</button><button type="submit" class="erp-btn erp-btn-primary">Save Customer</button></div>
    </form>
</x-ui.modal>

<x-ui.modal id="pos-holds-modal" title="Held Sales Orders">
    <div id="pos-holds-list"></div>
</x-ui.modal>

<x-ui.modal id="pos-instant-modal" title="Instant Purchase" subtitle="Quickly restock out-of-stock medicine and add to cart">
    <form id="pos-instant-form" style="display:flex;flex-direction:column;gap:0.65rem;">
        <div class="erp-field-group"><label class="erp-label">Medicine *</label><select name="product_id" id="inst-product" class="erp-select" required></select></div>
        <div class="erp-field-group"><label class="erp-label">Supplier *</label><select name="supplier_id" id="inst-supplier" class="erp-select" required></select></div>
        <div class="grid-3">
            <div class="erp-field-group"><label class="erp-label">Box Qty *</label><input name="big_qty" type="number" min="1" value="1" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Unit Cost *</label><input name="unit_price" id="inst-cost" type="number" min="0.01" step="0.01" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Paid Amount</label><input name="paid_amount" id="inst-paid" type="number" min="0" step="0.01" class="erp-input" required></div>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:0.4rem;"><button type="button" class="erp-btn erp-btn-secondary" data-modal-close="pos-instant-modal">Cancel</button><button type="submit" class="erp-btn erp-btn-primary">Save &amp; Add to Cart</button></div>
    </form>
</x-ui.modal>

<x-ui.modal id="pos-receipt-modal" title="POS Sale Receipt" maxWidth="28rem">
    <div id="pos-receipt-body" style="font-size:0.78rem;"></div>
    <div class="no-print" style="display:flex;justify-content:flex-end;gap:0.45rem;margin-top:0.75rem;">
        <button type="button" class="erp-btn erp-btn-secondary" data-modal-close="pos-receipt-modal">Close</button>
        <button type="button" onclick="window.print()" class="erp-btn erp-btn-primary">Print Receipt</button>
    </div>
</x-ui.modal>

@push('scripts')
<script>
(() => {
    const state = {
        products: [],
        customers: [],
        suppliers: [],
        accounts: [],
        holds: [],
        cart: [],
        search: '',
        typeId: '',
        receivedTouched: false,
    };

    const POS_INIT = @json($posInit ?? null);

    const hydrateControls = (lookupsData) => {
        document.getElementById('pos-customer').innerHTML = state.customers
            .map(c => `<option value="${c.id}">${ERP.esc(c.name)}${c.current_due > 0 ? ` (Due: ${ERP.money(c.current_due)})` : ''}</option>`)
            .join('');
        document.getElementById('pos-pay-acc').innerHTML = state.accounts
            .map(a => `<option value="${a.id}">${ERP.esc(a.name)}</option>`)
            .join('');
        document.getElementById('pos-type-filter').innerHTML = '<option value="">All Types</option>' +
            (lookupsData?.product_types || []).map(pt => `<option value="${pt.id}">${ERP.esc(pt.name)}</option>`).join('');
        document.getElementById('inst-supplier').innerHTML = state.suppliers
            .map(s => `<option value="${s.id}">${ERP.esc(s.name)}</option>`).join('');
        document.getElementById('pos-holds-btn').textContent = `Holds (${state.holds.length})`;
    };

    const loadAll = async () => {
        if (POS_INIT) {
            state.customers = POS_INIT.customers || [];
            state.suppliers = POS_INIT.suppliers || [];
            state.accounts = POS_INIT.accounts || [];
            state.holds = POS_INIT.holds || [];
            state.products = POS_INIT.products || [];
            hydrateControls(POS_INIT.lookups || {});
            document.getElementById('inst-product').innerHTML = state.products
                .map(p => `<option value="${p.id}">${ERP.esc(p.name)} (${ERP.esc(p.code)})</option>`).join('');
            renderCatalog();
            return;
        }
        try {
            const [custRes, supRes, lookRes, accRes, holdsRes] = await Promise.all([
                ERP.api('/api/v1/parties?type=customer'),
                ERP.api('/api/v1/parties?type=supplier'),
                ERP.api('/api/v1/catalog/lookups'),
                ERP.api('/api/v1/accounting/accounts?payment_only=1'),
                ERP.api('/api/v1/pos-holds'),
            ]);
            state.customers = custRes.data || [];
            state.suppliers = supRes.data || [];
            state.accounts = accRes.data || [];
            state.holds = holdsRes.data || [];
            hydrateControls(lookRes.data || {});
            await loadProducts();
        } catch (err) {
            ERP.toast(ERP.firstError(err, 'Failed to initialize POS.'), 'error');
        }
    };

    const loadProducts = async () => {
        const area = document.getElementById('pos-catalog-area');
        area.innerHTML = ERP.skeletonCards(8);
        const q = new URLSearchParams({ active_only: '1', per_page: '24' });
        if (state.search) q.set('search', state.search);
        if (state.typeId) q.set('product_type_id', state.typeId);

        try {
            const res = await ERP.api(`/api/v1/products?${q.toString()}`);
            state.products = res.data || [];
            document.getElementById('inst-product').innerHTML = state.products
                .map(p => `<option value="${p.id}">${ERP.esc(p.name)} (${ERP.esc(p.code)})</option>`).join('');
            renderCatalog();
        } catch (err) {
            area.innerHTML = ERP.errorStateHtml('Unable to load product catalog', ERP.firstError(err), 'pos-retry-catalog');
            document.getElementById('pos-retry-catalog')?.addEventListener('click', loadProducts);
        }
    };

    const renderCatalog = () => {
        const area = document.getElementById('pos-catalog-area');
        if (!state.products.length) {
            area.innerHTML = ERP.emptyStateHtml(
                'No medicines match your filter',
                'Try clearing the search query or use Instant Purchase to add stock.',
                '<button type="button" id="pos-clear-filters" class="erp-btn erp-btn-secondary erp-btn-xs">Clear Filters</button>'
            );
            document.getElementById('pos-clear-filters')?.addEventListener('click', () => {
                state.search = '';
                state.typeId = '';
                document.getElementById('pos-barcode-search').value = '';
                document.getElementById('pos-catalog-filter').value = '';
                document.getElementById('pos-type-filter').value = '';
                loadProducts();
            });
            return;
        }

        area.innerHTML = `<div class="pos-product-grid">${state.products.map(p => {
            const inStock = p.stock_small_qty > 0;
            return `
            <button type="button" class="pos-product-card" data-pos-product="${p.id}">
                <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <span style="font-family:monospace;font-size:0.68rem;color:var(--text-muted);">${ERP.esc(p.code)}</span>
                        ${p.is_pinned_pos ? '<span class="erp-badge tone-info">Pinned</span>' : ''}
                    </div>
                    <p style="margin:0.3rem 0 0.1rem;font-size:0.76rem;font-weight:700;color:var(--text-main);">${ERP.esc(p.name)}</p>
                    <p class="font-small" style="margin:0;font-size:0.68rem;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${ERP.esc(p.generic?.name || '')} · ${ERP.esc(p.supplier?.name || '')}</p>
                </div>
                <div style="margin-top:0.5rem;">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:0.3rem;">
                        <strong class="tabular-nums" style="color:var(--accent);font-size:0.78rem;">${ERP.money(p.mrp)}</strong>
                        <span class="font-small" style="font-size:0.68rem;color:var(--text-muted);">/${ERP.esc(p.big_unit?.name || 'Box')}</span>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:0.25rem;">
                        <span class="erp-badge ${inStock ? 'tone-success' : 'tone-danger'}">${p.big_stock_whole} ${ERP.esc(p.big_unit?.name || 'Box')}</span>
                        ${p.small_stock_rem > 0 ? `<span class="erp-badge tone-info">+${p.small_stock_rem} ${ERP.esc(p.small_unit?.name || 'Pcs')}</span>` : ''}
                    </div>
                </div>
            </button>`;
        }).join('')}</div>`;

        area.querySelectorAll('[data-pos-product]').forEach(btn => {
            btn.addEventListener('click', () => {
                const prod = state.products.find(x => x.id === Number(btn.getAttribute('data-pos-product')));
                if (!prod) return;
                if (prod.stock_small_qty <= 0) {
                    openInstant(prod);
                    return;
                }
                const existing = state.cart.find(c => c.product_id === prod.id);
                if (existing) {
                    existing.big_qty += 1;
                } else {
                    state.cart.push({
                        product_id: prod.id,
                        name: prod.name,
                        pack_conversion: Math.max(1, prod.pack_conversion || 1),
                        unit_mrp: Number(prod.mrp),
                        unit_cost: Number(prod.unit_price),
                        big_qty: 1,
                        small_qty: 0,
                        line_discount: 0,
                    });
                }
                renderCart();
            });
        });
    };

    const recalcTotals = () => {
        let subtotal = 0;
        let totalCost = 0;
        state.cart.forEach(item => {
            const bigEquiv = (item.big_qty * item.pack_conversion + item.small_qty) / item.pack_conversion;
            subtotal += Math.max(0, Number((bigEquiv * item.unit_mrp - item.line_discount).toFixed(2)));
            totalCost += bigEquiv * item.unit_cost;
        });

        const dType = document.getElementById('pos-disc-type').value;
        const dVal = Number(document.getElementById('pos-disc-val').value || 0);
        const sType = document.getElementById('pos-spl-type').value;
        const sVal = Number(document.getElementById('pos-spl-val').value || 0);
        const vat = Math.max(0, Number(document.getElementById('pos-vat').value || 0));

        const mainDisc = ERP.computeDiscount(subtotal, dType, dVal);
        const afterMain = Math.max(0, subtotal - mainDisc);
        const splDisc = ERP.computeDiscount(afterMain, sType, sVal);
        const payable = Number((Math.max(0, afterMain - splDisc) + vat).toFixed(2));

        if (!state.receivedTouched) {
            document.getElementById('pos-received').value = payable.toFixed(2);
        }
        const received = Math.max(0, Number(document.getElementById('pos-received').value || 0));
        const paid = Math.min(payable, received);
        const due = Math.max(0, payable - paid);
        const change = Math.max(0, received - payable);

        document.getElementById('pos-line-count').textContent = state.cart.length;
        document.getElementById('pos-subtotal').textContent = ERP.money(subtotal);
        document.getElementById('pos-discounts').textContent = `- ${ERP.money(mainDisc + splDisc)}`;
        document.getElementById('pos-payable').textContent = ERP.money(payable);
        document.getElementById('pos-margin').textContent = ERP.money(payable - totalCost);
        document.getElementById('pos-due').textContent = ERP.money(due);
        document.getElementById('pos-change').textContent = ERP.money(change);

        return { payable, paid, received, totalDiscount: mainDisc + splDisc };
    };

    const renderCart = () => {
        const tbody = document.getElementById('pos-cart-body');
        if (!state.cart.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center" style="padding:1.5rem;color:var(--text-muted);">Click a medicine card on the right to start billing.</td></tr>';
            recalcTotals();
            return;
        }
        tbody.innerHTML = state.cart.map((item, idx) => {
            const bigEquiv = (item.big_qty * item.pack_conversion + item.small_qty) / item.pack_conversion;
            const sub = Math.max(0, Number((bigEquiv * item.unit_mrp - item.line_discount).toFixed(2)));
            return `<tr>
                <td><strong>${ERP.esc(item.name)}</strong><br><span class="font-small" style="font-size:0.68rem;color:var(--text-muted);">MRP ${ERP.money(item.unit_mrp)} · 1x${item.pack_conversion}</span></td>
                <td class="text-center"><input type="number" min="0" aria-label="Big qty for ${ERP.esc(item.name)}" value="${item.big_qty}" data-cart-idx="${idx}" data-field="big_qty" class="erp-input" style="width:3.4rem;text-align:center;padding:0.25rem;"></td>
                <td class="text-center"><input type="number" min="0" aria-label="Small qty for ${ERP.esc(item.name)}" value="${item.small_qty}" data-cart-idx="${idx}" data-field="small_qty" class="erp-input" style="width:3.4rem;text-align:center;padding:0.25rem;"></td>
                <td class="text-right"><input type="number" min="0" step="0.01" aria-label="Discount for ${ERP.esc(item.name)}" value="${item.line_discount}" data-cart-idx="${idx}" data-field="line_discount" class="erp-input" style="width:4rem;text-align:right;padding:0.25rem;"></td>
                <td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(sub)}</td>
                <td class="text-right"><button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" aria-label="Remove ${ERP.esc(item.name)}" data-cart-del="${idx}" style="color:#e11d48;">✕</button></td>
            </tr>`;
        }).join('');

        tbody.querySelectorAll('[data-cart-idx]').forEach(inp => {
            inp.addEventListener('input', () => {
                const idx = Number(inp.getAttribute('data-cart-idx'));
                const field = inp.getAttribute('data-field');
                state.cart[idx][field] = Math.max(0, Number(inp.value || 0));
                const item = state.cart[idx];
                const bigEquiv = (item.big_qty * item.pack_conversion + item.small_qty) / item.pack_conversion;
                const sub = Math.max(0, Number((bigEquiv * item.unit_mrp - item.line_discount).toFixed(2)));
                inp.closest('tr').children[4].textContent = ERP.money(sub);
                recalcTotals();
            });
        });

        tbody.querySelectorAll('[data-cart-del]').forEach(btn => {
            btn.addEventListener('click', () => {
                state.cart.splice(Number(btn.getAttribute('data-cart-del')), 1);
                renderCart();
            });
        });
        recalcTotals();
    };

    const resetCart = () => {
        state.cart = [];
        state.receivedTouched = false;
        document.getElementById('pos-disc-val').value = '0';
        document.getElementById('pos-spl-val').value = '0';
        document.getElementById('pos-vat').value = '0';
        renderCart();
    };

    const openInstant = (prod) => {
        if (prod) {
            document.getElementById('inst-product').value = String(prod.id);
            document.getElementById('inst-supplier').value = String(prod.supplier_id);
            document.getElementById('inst-cost').value = String(prod.unit_price);
            document.getElementById('inst-paid').value = String(prod.unit_price);
        }
        ERP.openModal('pos-instant-modal');
    };

    const submitSale = async (printAfter) => {
        if (!state.cart.length) {
            ERP.toast('Add at least one medicine first.', 'error');
            return;
        }
        const { paid, received } = recalcTotals();
        try {
            const res = await ERP.api('/api/v1/sales', {
                method: 'POST',
                body: {
                    customer_id: Number(document.getElementById('pos-customer').value),
                    sale_channel: 'pos',
                    date: ERP.todayIso(),
                    discount_type: document.getElementById('pos-disc-type').value,
                    discount_value: Number(document.getElementById('pos-disc-val').value || 0),
                    spl_discount_type: document.getElementById('pos-spl-type').value,
                    spl_discount_value: Number(document.getElementById('pos-spl-val').value || 0),
                    total_vat: Number(document.getElementById('pos-vat').value || 0),
                    paid_amount: paid,
                    received_amount: received,
                    payment_account_id: Number(document.getElementById('pos-pay-acc').value),
                    print_without_discount: document.getElementById('pos-no-disc-print').checked,
                    items: state.cart.map(c => ({
                        product_id: c.product_id,
                        big_qty: c.big_qty,
                        small_qty: c.small_qty,
                        line_discount: c.line_discount,
                    })),
                },
            });
            ERP.toast(`Sale ${res.data.invoice_no} completed.`);
            if (printAfter) {
                const s = res.data;
                const hideDisc = !!s.print_without_discount;
                document.getElementById('pos-receipt-body').innerHTML = `
                    <div style="text-align:center;margin-bottom:0.65rem;padding-bottom:0.5rem;border-bottom:1px dashed var(--border-strong);">
                        <strong style="font-size:0.95rem;">{{ $companyName }}</strong>
                        <p class="font-small" style="margin:0.15rem 0 0;font-size:0.72rem;color:var(--text-muted);">${ERP.esc(s.invoice_no)} · ${ERP.esc(s.date)}</p>
                        <p class="font-small" style="margin:0.1rem 0 0;font-size:0.72rem;color:var(--text-muted);">Customer: ${ERP.esc(s.customer?.name || 'Walk-in')}</p>
                    </div>
                    <div class="erp-table-wrap"><table class="erp-table">
                        <thead><tr><th>Medicine</th><th class="text-center">Box</th><th class="text-center">Pcs</th><th class="text-right">Total</th></tr></thead>
                        <tbody>${(s.items || []).map(i => `<tr><td>${ERP.esc(i.product_name)}</td><td class="text-center">${i.big_qty}</td><td class="text-center">${i.small_qty}</td><td class="text-right tabular-nums">${ERP.money(i.subtotal)}</td></tr>`).join('')}</tbody>
                    </table></div>
                    <div style="margin-top:0.65rem;display:flex;flex-direction:column;gap:0.2rem;text-align:right;font-size:0.76rem;">
                        ${!hideDisc && s.discount_amount > 0 ? `<span>Gross: <span class="tabular-nums">${ERP.money(s.gross_amount)}</span> · Discount: <span class="tabular-nums">- ${ERP.money(s.discount_amount)}</span></span>` : ''}
                        ${s.total_vat > 0 ? `<span>VAT: <span class="tabular-nums">${ERP.money(s.total_vat)}</span></span>` : ''}
                        <span style="font-size:0.88rem;">Grand Total: <strong class="tabular-nums">${ERP.money(s.grand_total)}</strong></span>
                        <span>Paid: <strong class="tabular-nums">${ERP.money(s.paid_amount)}</strong>${s.change_amount > 0 ? ` · Change: <strong class="tabular-nums">${ERP.money(s.change_amount)}</strong>` : ''}${s.due_amount > 0 ? ` · Due: <strong class="tabular-nums" style="color:#dc2626;">${ERP.money(s.due_amount)}</strong>` : ''}</span>
                    </div>`;
                ERP.openModal('pos-receipt-modal');
            }
            resetCart();
            loadProducts();
            ERP.api('/api/v1/parties?type=customer', { noCache: true }).then((cRes) => {
                const prevVal = document.getElementById('pos-customer').value;
                state.customers = cRes.data || [];
                const sel = document.getElementById('pos-customer');
                sel.innerHTML = state.customers
                    .map(c => `<option value="${c.id}">${ERP.esc(c.name)}${c.current_due > 0 ? ` (Due: ${ERP.money(c.current_due)})` : ''}</option>`)
                    .join('');
                if (prevVal) sel.value = prevVal;
            }).catch(() => {});
        } catch (err) {
            ERP.toast(ERP.firstError(err, 'Checkout failed.'), 'error');
        }
    };

    const debouncedSearch = ERP.debounce((val) => {
        state.search = val;
        loadProducts();
    }, 220);

    document.getElementById('pos-barcode-search').addEventListener('input', (e) => {
        document.getElementById('pos-catalog-filter').value = e.target.value;
        debouncedSearch(e.target.value);
    });
    document.getElementById('pos-catalog-filter').addEventListener('input', (e) => {
        document.getElementById('pos-barcode-search').value = e.target.value;
        debouncedSearch(e.target.value);
    });
    document.getElementById('pos-type-filter').addEventListener('change', (e) => {
        state.typeId = e.target.value;
        loadProducts();
    });

    ['pos-disc-type', 'pos-disc-val', 'pos-spl-type', 'pos-spl-val', 'pos-vat'].forEach(id => {
        document.getElementById(id).addEventListener('input', recalcTotals);
        document.getElementById(id).addEventListener('change', recalcTotals);
    });
    document.getElementById('pos-received').addEventListener('input', () => {
        state.receivedTouched = true;
        recalcTotals();
    });

    document.getElementById('pos-clear-btn').addEventListener('click', resetCart);
    document.getElementById('pos-pay-save-btn').addEventListener('click', (e) => ERP.withLoading(e.currentTarget, () => submitSale(false), 'Saving...'));
    document.getElementById('pos-pay-print-btn').addEventListener('click', (e) => ERP.withLoading(e.currentTarget, () => submitSale(true), 'Processing...'));
    document.getElementById('pos-instant-btn').addEventListener('click', () => openInstant(state.products[0]));
    document.getElementById('pos-add-customer-btn').addEventListener('click', () => ERP.openModal('pos-customer-modal'));

    document.getElementById('pos-hold-btn').addEventListener('click', async (e) => {
        if (!state.cart.length) {
            ERP.toast('Cart is empty.', 'error');
            return;
        }
        await ERP.withLoading(e.currentTarget, async () => {
            try {
                const res = await ERP.api('/api/v1/pos-holds', {
                    method: 'POST',
                    body: { customer_id: Number(document.getElementById('pos-customer').value), cart_payload: state.cart },
                });
                resetCart();
                const holdsRes = await ERP.api('/api/v1/pos-holds');
                state.holds = holdsRes.data || [];
                document.getElementById('pos-holds-btn').textContent = `Holds (${state.holds.length})`;
                ERP.toast(res.message);
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        });
    });

    document.getElementById('pos-holds-btn').addEventListener('click', () => {
        const list = document.getElementById('pos-holds-list');
        if (!state.holds.length) {
            list.innerHTML = ERP.emptyStateHtml('No held orders', 'Click Hold to park an active cart for later.');
        } else {
            list.innerHTML = state.holds.map(h => `
                <div style="display:flex;justify-content:space-between;align-items:center;gap:0.5rem;padding:0.55rem;border:1px solid var(--border-color);border-radius:0.85rem;margin-bottom:0.5rem;">
                    <div>
                        <strong>${ERP.esc(h.reference)}</strong>
                        <p class="font-small" style="margin:0;font-size:0.72rem;color:var(--text-muted);">${ERP.esc(h.customer?.name || 'Walk-in')} · ${(h.cart_payload || []).length} lines</p>
                    </div>
                    <div style="display:flex;gap:0.35rem;">
                        <button type="button" class="erp-btn erp-btn-primary erp-btn-xs" data-resume-hold="${h.id}">Resume</button>
                        <button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-delete-hold="${h.id}" style="color:#dc2626;">Delete</button>
                    </div>
                </div>`).join('');
            list.querySelectorAll('[data-resume-hold]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-resume-hold'));
                    const hold = state.holds.find(x => x.id === id);
                    if (!hold) return;
                    if (hold.customer_id) {
                        document.getElementById('pos-customer').value = String(hold.customer_id);
                    }
                    state.cart = Array.isArray(hold.cart_payload) ? hold.cart_payload : [];
                    renderCart();
                    await ERP.api(`/api/v1/pos-holds/${id}`, { method: 'DELETE' });
                    state.holds = state.holds.filter(x => x.id !== id);
                    document.getElementById('pos-holds-btn').textContent = `Holds (${state.holds.length})`;
                    ERP.closeModal('pos-holds-modal');
                    ERP.toast('Held order restored.');
                });
            });
            list.querySelectorAll('[data-delete-hold]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-delete-hold'));
                    await ERP.api(`/api/v1/pos-holds/${id}`, { method: 'DELETE' });
                    state.holds = state.holds.filter(x => x.id !== id);
                    document.getElementById('pos-holds-btn').textContent = `Holds (${state.holds.length})`;
                    btn.closest('div[style]')?.remove();
                    if (!state.holds.length) {
                        list.innerHTML = ERP.emptyStateHtml('No held orders', 'Click Hold to park an active cart for later.');
                    }
                    ERP.toast('Held order discarded.', 'info');
                });
            });
        }
        ERP.openModal('pos-holds-modal');
    });

    document.getElementById('pos-customer-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        try {
            const res = await ERP.api('/api/v1/parties', {
                method: 'POST',
                body: { type: 'customer', name: fd.get('name'), mobile: fd.get('mobile'), address: fd.get('address') },
            });
            state.customers.push(res.data);
            const sel = document.getElementById('pos-customer');
            sel.innerHTML = state.customers.map(c => `<option value="${c.id}">${ERP.esc(c.name)}</option>`).join('');
            sel.value = String(res.data.id);
            ERP.closeModal('pos-customer-modal');
            e.target.reset();
            ERP.toast(res.message);
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    });

    const syncInstantTotal = () => {
        const qty = Math.max(1, Number(document.querySelector('#pos-instant-form input[name="big_qty"]')?.value || 1));
        const cost = Math.max(0, Number(document.getElementById('inst-cost')?.value || 0));
        document.getElementById('inst-paid').value = (qty * cost).toFixed(2);
    };
    document.getElementById('inst-product').addEventListener('change', (e) => {
        const prod = state.products.find(p => p.id === Number(e.target.value));
        if (prod) {
            document.getElementById('inst-supplier').value = String(prod.supplier_id);
            document.getElementById('inst-cost').value = String(prod.unit_price);
            syncInstantTotal();
        }
    });
    document.querySelector('#pos-instant-form input[name="big_qty"]')?.addEventListener('input', syncInstantTotal);
    document.getElementById('inst-cost')?.addEventListener('input', syncInstantTotal);

    document.getElementById('pos-instant-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const productId = Number(fd.get('product_id'));
        const restockedQty = Number(fd.get('big_qty'));
        try {
            await ERP.api('/api/v1/purchases', {
                method: 'POST',
                body: {
                    supplier_id: Number(fd.get('supplier_id')),
                    purchase_type: 'instant',
                    date: ERP.todayIso(),
                    paid_amount: Number(fd.get('paid_amount')),
                    payment_account_id: Number(document.getElementById('pos-pay-acc').value),
                    items: [{
                        product_id: productId,
                        big_qty: restockedQty,
                        small_qty: 0,
                        unit_price: Number(fd.get('unit_price')),
                        batch_no: `INST-${Date.now().toString().slice(-4)}`,
                    }],
                },
            });
            ERP.closeModal('pos-instant-modal');
            await loadProducts();
            const prod = state.products.find(p => p.id === productId);
            if (prod) {
                const existing = state.cart.find(c => c.product_id === prod.id);
                if (existing) {
                    existing.big_qty += 1;
                } else {
                    state.cart.push({
                        product_id: prod.id,
                        name: prod.name,
                        pack_conversion: Math.max(1, prod.pack_conversion || 1),
                        unit_mrp: Number(prod.mrp),
                        unit_cost: Number(prod.unit_price),
                        big_qty: 1,
                        small_qty: 0,
                        line_discount: 0,
                    });
                }
                renderCart();
            }
            ERP.toast('Instant purchase recorded, stock updated & added to cart.');
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    });

    window.addEventListener('keydown', (e) => {
        if (e.key === 'F1') { e.preventDefault(); resetCart(); ERP.toast('Cart cleared.', 'info'); }
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('pos-barcode-search')?.focus(); }
        if (e.key === 'F4') { e.preventDefault(); document.getElementById('pos-disc-val')?.focus(); }
    }, { signal: ERP.pageSignal?.() });

    loadAll();
})();
</script>
@endpush
</x-layouts.erp>
