<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Purchases & Requisitions" subtitle="Supplier-wise restocking with batch expiry, bonus stock, and automatic ledger posting" icon="shopping-bag" />

<x-ui.tabs id="pur-tabs" :options="[
    ['key' => 'list', 'label' => 'Purchases List'],
    ['key' => 'create', 'label' => 'New Purchase'],
    ['key' => 'requisitions', 'label' => 'Auto Requisitions'],
]" />

<div data-tab-panel="list" id="pur-list-box"></div>

<div data-tab-panel="create" class="hidden">
    <x-ui.card title="Record Purchase">
        <x-slot:action>
            <button type="button" id="pur-add-row" class="erp-btn erp-btn-outline erp-btn-sm">+ Add Item Line</button>
        </x-slot:action>
        <form id="pur-form" style="display:flex;flex-direction:column;gap:0.85rem;">
            <div class="grid-4">
                <div class="erp-field-group"><label class="erp-label">Supplier *</label><select id="pur-supplier" class="erp-select" required></select></div>
                <div class="erp-field-group"><label class="erp-label">Reference Bill No</label><input id="pur-ref" class="erp-input" placeholder="SQ-1029"></div>
                <div class="erp-field-group"><label class="erp-label">Date *</label><input id="pur-date" type="date" class="erp-input" required></div>
                <div class="erp-field-group"><label class="erp-label">Payment Account *</label><select id="pur-pay-acc" class="erp-select" required></select></div>
            </div>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead><tr><th>Medicine</th><th>Batch No</th><th>Expiry</th><th class="text-center">Box</th><th class="text-center">Bonus</th><th class="text-right">Unit Cost</th><th class="text-right">Subtotal</th><th></th></tr></thead>
                    <tbody id="pur-rows-body"></tbody>
                </table>
            </div>
            <div class="grid-4">
                <div class="erp-field-group"><label class="erp-label">Discount Type</label><select id="pur-disc-type" class="erp-select"><option value="flat">Flat ৳</option><option value="percent">Percent %</option></select></div>
                <div class="erp-field-group"><label class="erp-label">Discount Value</label><input id="pur-disc-val" type="number" min="0" step="0.01" value="0" class="erp-input"></div>
                <div class="erp-field-group"><label class="erp-label">Paid Amount</label><input id="pur-paid" type="number" min="0" step="0.01" value="0" class="erp-input"></div>
                <div style="display:flex;flex-direction:column;justify-content:flex-end;align-items:flex-end;gap:0.15rem;">
                    <span class="font-small" style="font-size:0.75rem;color:var(--text-muted);">Grand Total: <strong id="pur-grand" class="tabular-nums">৳ 0.00</strong></span>
                    <span class="font-small" style="font-size:0.72rem;color:var(--text-muted);">Due to Supplier: <strong id="pur-due" class="tabular-nums" style="color:var(--tone-warning-text);">৳ 0.00</strong></span>
                    <button type="submit" class="erp-btn erp-btn-primary" style="margin-top:0.25rem;">Post Purchase</button>
                </div>
            </div>
        </form>
    </x-ui.card>
</div>

<div data-tab-panel="requisitions" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Generate Auto Requisition">
        <div class="erp-filter-bar" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:0.75rem;">
            <div class="erp-field-group" style="min-width:12rem;flex:1 1 12rem;"><label class="erp-label">Supplier</label><select id="req-supplier" class="erp-select"></select></div>
            <button type="button" id="req-load-btn" class="erp-btn erp-btn-outline">Load Low-Stock Candidates</button>
            <button type="button" id="req-save-btn" class="erp-btn erp-btn-primary hidden">Create Requisition</button>
        </div>
        <div id="req-candidates-box"></div>
    </x-ui.card>
    <x-ui.card title="Purchase Requisitions"><div id="req-list-box"></div></x-ui.card>
</div>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let suppliers = [], products = [], accounts = [], rows = [], reqCandidates = [], reqsLoaded = false;
    document.getElementById('pur-date').value = ERP.todayIso();

    const renderPurchasesList = (pList) => {
        document.getElementById('pur-list-box').innerHTML = !pList.length
            ? ERP.emptyStateHtml('No purchases recorded', 'Switch to New Purchase to restock medicines from a supplier.')
            : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Invoice</th><th>Date</th><th>Supplier</th><th class="text-center">Items</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Due</th></tr></thead><tbody>${pList.map(p => `<tr><td style="font-family:monospace;font-weight:600;">${ERP.esc(p.invoice_no)}</td><td>${ERP.esc(p.date)}</td><td>${ERP.esc(p.supplier_name)}</td><td class="text-center">${p.items_count}</td><td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(p.grand_total)}</td><td class="text-right tabular-nums">${ERP.money(p.paid_amount)}</td><td class="text-right"><span class="erp-badge ${p.due_amount > 0 ? 'tone-warning' : 'tone-success'}">${ERP.money(p.due_amount)}</span></td></tr>`).join('')}</tbody></table></div>`;
    };

    const hydrateBase = (pList, sList, prList, aList) => {
        suppliers = sList || [];
        products = prList || [];
        accounts = aList || [];
        const supOpts = suppliers.map(s => `<option value="${s.id}">${ERP.esc(s.name)}</option>`).join('');
        document.getElementById('pur-supplier').innerHTML = supOpts;
        document.getElementById('req-supplier').innerHTML = supOpts;
        document.getElementById('pur-pay-acc').innerHTML = accounts.map(a => `<option value="${a.id}">${ERP.esc(a.name)}</option>`).join('');
        renderPurchasesList(pList || []);
        if (!rows.length && products.length) addRow();
    };

    const loadRequisitions = async () => {
        reqsLoaded = true;
        const box = document.getElementById('req-list-box');
        box.innerHTML = ERP.skeletonTable(4, 7);
        try {
            const rRes = await ERP.api('/api/v1/purchase-requisitions');
            const rList = rRes.data || [];
            const toneFor = (st) => st === 'approved' ? 'tone-success' : (st === 'rejected' ? 'tone-danger' : 'tone-warning');
            box.innerHTML = !rList.length
                ? ERP.emptyStateHtml('No requisitions yet', 'Generate an auto requisition above.')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Requisition</th><th>Supplier</th><th>Date</th><th class="text-center">Items</th><th class="text-right">Total</th><th class="text-center">Status</th><th class="text-right">Action</th></tr></thead><tbody>${rList.map(r => `<tr>
                    <td style="font-family:monospace;">${ERP.esc(r.invoice_no)}</td>
                    <td>${ERP.esc(r.supplier_name)}</td>
                    <td>${ERP.esc(r.date)}</td>
                    <td class="text-center">${r.items_count}</td>
                    <td class="text-right tabular-nums">${ERP.money(r.total_amount)}</td>
                    <td class="text-center"><span class="erp-badge ${toneFor(r.status)}">${ERP.esc(r.status)}</span></td>
                    <td class="text-right" style="white-space:nowrap;">${r.status === 'pending'
                        ? `<button type="button" class="erp-btn erp-btn-primary erp-btn-xs" data-req-act="approved" data-req-id="${r.id}">Approve</button> <button type="button" class="erp-btn erp-btn-outline erp-btn-xs" data-req-act="rejected" data-req-id="${r.id}">Reject</button>`
                        : '<span class="font-small" style="color:var(--text-muted);">Processed</span>'}</td>
                </tr>`).join('')}</tbody></table></div>`;
            box.querySelectorAll('[data-req-act]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = btn.getAttribute('data-req-id');
                    const status = btn.getAttribute('data-req-act');
                    await ERP.withLoading(btn, async () => {
                        try {
                            const res = await ERP.api(`/api/v1/purchase-requisitions/${id}/status`, { method: 'PATCH', body: { status } });
                            ERP.toast(res.message);
                            loadRequisitions();
                        } catch (err) {
                            ERP.toast(ERP.firstError(err), 'error');
                        }
                    }, '...');
                });
            });
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load requisitions', ERP.firstError(err));
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    const loadAll = async () => {
        document.getElementById('pur-list-box').innerHTML = ERP.skeletonTable(5, 7);
        try {
            const [pRes, sRes, prRes, aRes] = await Promise.all([
                ERP.api('/api/v1/purchases'),
                ERP.api('/api/v1/parties?type=supplier'),
                ERP.api('/api/v1/products?active_only=1&per_page=50'),
                ERP.api('/api/v1/accounting/accounts?payment_only=1'),
            ]);
            hydrateBase(pRes.data, sRes.data, prRes.data, aRes.data);
            if (reqsLoaded) loadRequisitions();
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    const tabCtl = ERP.initTabs('#pur-tabs', (tab) => {
        if (tab === 'requisitions' && !reqsLoaded) loadRequisitions();
    });

    const recalcPurchase = () => {
        const gross = rows.reduce((s, r) => s + r.big_qty * r.unit_price, 0);
        const disc = ERP.computeDiscount(gross, document.getElementById('pur-disc-type').value, document.getElementById('pur-disc-val').value);
        const grand = Math.max(0, gross - disc);
        const paid = Math.max(0, Number(document.getElementById('pur-paid').value || 0));
        const due = Math.max(0, grand - paid);
        document.getElementById('pur-grand').textContent = ERP.money(grand);
        const dueEl = document.getElementById('pur-due');
        if (dueEl) {
            dueEl.textContent = ERP.money(due);
            dueEl.style.color = due > 0 ? 'var(--tone-warning-text)' : 'var(--tone-success-text)';
        }
    };

    const renderRows = () => {
        const prodOpts = (selId) => products.map(p => `<option value="${p.id}" ${p.id === selId ? 'selected' : ''}>${ERP.esc(p.name)}</option>`).join('');
        document.getElementById('pur-rows-body').innerHTML = rows.map((r, idx) => `<tr>
            <td><select data-pr="${idx}" data-k="product_id" class="erp-select">${prodOpts(r.product_id)}</select></td>
            <td><input data-pr="${idx}" data-k="batch_no" value="${ERP.esc(r.batch_no)}" class="erp-input" style="width:7rem;"></td>
            <td><input type="date" data-pr="${idx}" data-k="expiry_date" value="${ERP.esc(r.expiry_date)}" class="erp-input"></td>
            <td class="text-center"><input type="number" min="1" data-pr="${idx}" data-k="big_qty" value="${r.big_qty}" class="erp-input" style="width:4rem;text-align:center;"></td>
            <td class="text-center"><input type="number" min="0" data-pr="${idx}" data-k="bonus_big_qty" value="${r.bonus_big_qty}" class="erp-input" style="width:4rem;text-align:center;"></td>
            <td class="text-right"><input type="number" min="0.01" step="0.01" data-pr="${idx}" data-k="unit_price" value="${r.unit_price}" class="erp-input" style="width:5.5rem;text-align:right;"></td>
            <td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(r.big_qty * r.unit_price)}</td>
            <td class="text-right"><button type="button" data-pr-del="${idx}" class="erp-btn erp-btn-ghost erp-btn-xs" style="color:#e11d48;">✕</button></td>
        </tr>`).join('');

        document.querySelectorAll('[data-pr]').forEach(el => {
            el.addEventListener('change', () => {
                const idx = Number(el.getAttribute('data-pr'));
                const k = el.getAttribute('data-k');
                if (k === 'product_id') {
                    const p = products.find(x => x.id === Number(el.value));
                    rows[idx].product_id = Number(el.value);
                    if (p) rows[idx].unit_price = Number(p.unit_price);
                    renderRows();
                    return;
                }
                rows[idx][k] = ['big_qty', 'bonus_big_qty', 'unit_price'].includes(k) ? Number(el.value || 0) : el.value;
                renderRows();
            });
        });
        document.querySelectorAll('[data-pr-del]').forEach(btn => {
            btn.addEventListener('click', () => {
                rows.splice(Number(btn.getAttribute('data-pr-del')), 1);
                renderRows();
            });
        });
        recalcPurchase();
    };

    const addRow = () => {
        const p = products[0];
        if (!p) return;
        rows.push({ product_id: p.id, batch_no: `B-${Date.now().toString().slice(-4)}`, expiry_date: '', big_qty: 1, bonus_big_qty: 0, unit_price: Number(p.unit_price) });
        renderRows();
    };

    document.getElementById('pur-add-row').addEventListener('click', addRow);
    document.getElementById('pur-disc-type').addEventListener('change', recalcPurchase);
    document.getElementById('pur-disc-val').addEventListener('input', recalcPurchase);
    document.getElementById('pur-paid').addEventListener('input', recalcPurchase);

    document.getElementById('pur-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!rows.length) {
            ERP.toast('Add at least one medicine line before posting.', 'error');
            return;
        }
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        await ERP.withLoading(btn, async () => {
            try {
                const res = await ERP.api('/api/v1/purchases', {
                    method: 'POST',
                    body: {
                        supplier_id: Number(document.getElementById('pur-supplier').value),
                        purchase_type: 'supplier_wise',
                        reference_bill_no: document.getElementById('pur-ref').value || undefined,
                        date: document.getElementById('pur-date').value,
                        discount_type: document.getElementById('pur-disc-type').value,
                        discount_value: Number(document.getElementById('pur-disc-val').value || 0),
                        paid_amount: Number(document.getElementById('pur-paid').value || 0),
                        payment_account_id: Number(document.getElementById('pur-pay-acc').value),
                        items: rows,
                    },
                });
                ERP.toast(res.message);
                rows = [];
                document.getElementById('pur-ref').value = '';
                document.getElementById('pur-disc-val').value = '0';
                document.getElementById('pur-paid').value = '0';
                tabCtl.setTab('list');
                loadAll();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Posting...');
    });

    document.getElementById('req-load-btn').addEventListener('click', async (e) => {
        const sid = document.getElementById('req-supplier').value;
        const box = document.getElementById('req-candidates-box');
        box.innerHTML = ERP.skeletonTable(4, 4);
        await ERP.withLoading(e.currentTarget, async () => {
            try {
                const res = await ERP.api(`/api/v1/purchase-requisitions/auto-candidates?supplier_id=${sid}`);
                reqCandidates = res.data || [];
                document.getElementById('req-save-btn').classList.toggle('hidden', !reqCandidates.length);
                box.innerHTML = !reqCandidates.length
                    ? ERP.emptyStateHtml('No low-stock medicines for this supplier', 'All products for the selected supplier are above alert levels.')
                    : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Medicine</th><th class="text-center">Stock</th><th class="text-center">Order Box Qty</th><th class="text-right">Unit Cost</th></tr></thead><tbody>${reqCandidates.map(c => `<tr><td>${ERP.esc(c.name)}</td><td class="text-center">${c.current_stock}</td><td class="text-center">${c.big_qty}</td><td class="text-right tabular-nums">${ERP.money(c.unit_price)}</td></tr>`).join('')}</tbody></table></div>`;
            } catch (err) {
                box.innerHTML = ERP.errorStateHtml('Failed to load candidates', ERP.firstError(err));
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Loading...');
    });

    document.getElementById('req-save-btn').addEventListener('click', async (e) => {
        await ERP.withLoading(e.currentTarget, async () => {
            try {
                const res = await ERP.api('/api/v1/purchase-requisitions', {
                    method: 'POST',
                    body: {
                        supplier_id: Number(document.getElementById('req-supplier').value),
                        requisition_type: 'auto',
                        date: ERP.todayIso(),
                        items: reqCandidates.map(c => ({ product_id: c.product_id, big_qty: c.big_qty, small_qty: 0, unit_price: c.unit_price })),
                    },
                });
                ERP.toast(res.message);
                reqCandidates = [];
                document.getElementById('req-save-btn').classList.add('hidden');
                document.getElementById('req-candidates-box').innerHTML = '';
                loadRequisitions();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Saving...');
    });

    if (PAGE_INIT) {
        hydrateBase(PAGE_INIT.purchases, PAGE_INIT.suppliers, PAGE_INIT.products, PAGE_INIT.accounts);
    } else {
        loadAll();
    }
})();
</script>
@endpush
</x-layouts.erp>
