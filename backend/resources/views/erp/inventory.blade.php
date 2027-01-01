<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Stock, Batches & Adjustments" subtitle="Live dual-unit inventory valuation, FEFO batch tracking, adjustments, and item movement ledgers" icon="boxes" />

<x-ui.tabs id="inv-tabs" :options="[
    ['key' => 'stock', 'label' => 'Stock Valuation'],
    ['key' => 'batches', 'label' => 'Batches & Expiry'],
    ['key' => 'adjustments', 'label' => 'Stock Adjustments'],
    ['key' => 'ledger', 'label' => 'Item Ledger'],
]" />

<div data-tab-panel="stock" style="display:flex;flex-direction:column;gap:0.75rem;">
    <div id="inv-summary" style="font-size:0.82rem;font-weight:600;color:var(--text-body);"></div>
    <div class="erp-filter-bar" style="display:flex;gap:0.5rem;flex-wrap:wrap;">
        <select id="inv-status-filter" class="erp-select" style="width:11rem;">
            <option value="">All Stock</option>
            <option value="low">Low Stock</option>
            <option value="out">Out of Stock</option>
        </select>
        <input id="inv-search" type="search" placeholder="Search stock..." class="erp-input" style="max-width:20rem;">
    </div>
    <div id="inv-stock-box"></div>
</div>

<div data-tab-panel="batches" class="hidden" id="inv-batches-box"></div>

<div data-tab-panel="adjustments" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Record Stock Adjustment">
        <form id="adj-form" class="grid-4">
            <div class="erp-field-group"><label class="erp-label">Product *</label><select id="adj-prod" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Direction *</label><select id="adj-dir" class="erp-select"><option value="in">Stock In (+)</option><option value="out">Stock Out (-)</option></select></div>
            <div class="erp-field-group"><label class="erp-label">Box Qty *</label><input id="adj-big" type="number" min="1" value="1" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Note</label><input id="adj-note" class="erp-input" placeholder="Damage / physical count"></div>
            <div class="col-span-full" style="display:flex;justify-content:flex-end;"><button type="submit" class="erp-btn erp-btn-primary">Post Adjustment</button></div>
        </form>
    </x-ui.card>
    <x-ui.card title="Adjustment History"><div id="adj-list-box"></div></x-ui.card>
</div>

<div data-tab-panel="ledger" class="hidden" style="display:flex;flex-direction:column;gap:0.75rem;">
    <select id="led-prod" class="erp-select" style="max-width:22rem;"></select>
    <div id="led-box"></div>
</div>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let batchesLoaded = false, adjLoaded = false, prodsLoaded = false;

    const renderStock = (rows) => {
        const box = document.getElementById('inv-stock-box');
        const totalMrp = rows.reduce((acc, r) => acc + Number(r.mrp_stock_value || 0), 0);
        document.getElementById('inv-summary').innerHTML = `Total MRP Valuation: <strong class="tabular-nums" style="color:var(--accent);">${ERP.money(totalMrp)}</strong> (${rows.length} medicines)`;
        box.innerHTML = !rows.length
            ? ERP.emptyStateHtml('No matching stock records')
            : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Medicine</th><th>Supplier</th><th class="text-center">Stock</th><th class="text-right">MRP</th><th class="text-right">Valuation</th></tr></thead><tbody>${rows.map(r => `<tr><td><strong>${ERP.esc(r.name)}</strong> <span class="font-small" style="font-size:0.7rem;color:var(--text-muted);">${ERP.esc(r.code)}</span></td><td>${ERP.esc(r.supplier_name)}</td><td class="text-center"><span class="erp-badge ${r.is_low_stock ? 'tone-danger' : 'tone-success'}">${r.big_stock_float} ${ERP.esc(r.big_unit)}</span></td><td class="text-right tabular-nums">${ERP.money(r.mrp)}</td><td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(r.mrp_stock_value)}</td></tr>`).join('')}</tbody></table></div>`;
    };

    const loadStock = async () => {
        const q = new URLSearchParams();
        const st = document.getElementById('inv-status-filter').value;
        const s = document.getElementById('inv-search').value;
        if (st) q.set('stock_status', st);
        if (s) q.set('search', s);
        const box = document.getElementById('inv-stock-box');
        box.innerHTML = ERP.skeletonTable(6, 5);
        try {
            const res = await ERP.api(`/api/v1/inventory/stock-in-hand?${q.toString()}`);
            renderStock(res.data || []);
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load stock', ERP.firstError(err));
        }
    };

    const loadBatches = async () => {
        batchesLoaded = true;
        const box = document.getElementById('inv-batches-box');
        box.innerHTML = ERP.skeletonTable(5, 5);
        try {
            const bRes = await ERP.api('/api/v1/inventory/batch-details?only_available=1');
            const batches = bRes.data || [];
            box.innerHTML = !batches.length
                ? ERP.emptyStateHtml('No active batches')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Medicine</th><th>Batch</th><th>Expiry Date</th><th class="text-center">Remaining</th><th class="text-center">Status</th></tr></thead><tbody>${batches.map(b => `<tr><td><strong>${ERP.esc(b.product_name)}</strong></td><td style="font-family:monospace;">${ERP.esc(b.batch_no)}</td><td>${ERP.esc(b.expiry_date || '-')}</td><td class="text-center tabular-nums">${b.remaining_big_qty}</td><td class="text-center"><span class="erp-badge ${b.expiry_status === 'expired' ? 'tone-danger' : b.expiry_status === 'expiring_soon' ? 'tone-warning' : 'tone-success'}">${ERP.esc(b.expiry_status)}</span></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load batches', ERP.firstError(err));
        }
    };

    const ensureProducts = async () => {
        if (prodsLoaded) return;
        prodsLoaded = true;
        const pRes = await ERP.api('/api/v1/products?per_page=50');
        const prods = pRes.data || [];
        const opts = prods.map(p => `<option value="${p.id}">${ERP.esc(p.name)} (${ERP.esc(p.code)})</option>`).join('');
        document.getElementById('adj-prod').innerHTML = opts;
        document.getElementById('led-prod').innerHTML = opts;
        return prods;
    };

    const loadAdjustments = async () => {
        adjLoaded = true;
        const box = document.getElementById('adj-list-box');
        box.innerHTML = ERP.skeletonTable(4, 5);
        try {
            const [aRes] = await Promise.all([ERP.api('/api/v1/inventory/adjustments'), ensureProducts()]);
            const adjs = aRes.data || [];
            box.innerHTML = !adjs.length
                ? ERP.emptyStateHtml('No adjustments posted')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Ref</th><th>Date</th><th>Type</th><th>Note</th><th class="text-center">Lines</th></tr></thead><tbody>${adjs.map(a => `<tr><td style="font-family:monospace;">${ERP.esc(a.invoice_no)}</td><td>${ERP.esc(a.date)}</td><td>${ERP.esc(a.type)}</td><td>${ERP.esc(a.note || '-')}</td><td class="text-center">${a.items_count}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load adjustments', ERP.firstError(err));
        }
    };

    const loadLedger = async (pid) => {
        const box = document.getElementById('led-box');
        box.innerHTML = ERP.skeletonTable(5, 6);
        try {
            const res = await ERP.api(`/api/v1/inventory/item-ledger?product_id=${pid}`);
            const rows = res.data || [];
            box.innerHTML = !rows.length
                ? ERP.emptyStateHtml('No movements for this item')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Date</th><th>Type</th><th>Ref</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th></tr></thead><tbody>${rows.map(r => `<tr><td>${ERP.esc(r.date)}</td><td><span class="erp-badge tone-info">${ERP.esc(r.movement_type)}</span></td><td style="font-family:monospace;">${ERP.esc(r.invoice_no || '-')}</td><td class="text-right tabular-nums">${r.paid_in_big}</td><td class="text-right tabular-nums">${r.out_big}</td><td class="text-right tabular-nums"><strong>${r.balance_big}</strong></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load item ledger', ERP.firstError(err));
        }
    };

    ERP.initTabs('#inv-tabs', async (tab) => {
        if (tab === 'batches' && !batchesLoaded) loadBatches();
        if (tab === 'adjustments' && !adjLoaded) loadAdjustments();
        if (tab === 'ledger') {
            await ensureProducts();
            const pid = document.getElementById('led-prod').value;
            if (pid) loadLedger(pid);
        }
    });

    document.getElementById('inv-status-filter').addEventListener('change', loadStock);
    document.getElementById('inv-search').addEventListener('input', ERP.debounce(loadStock, 250));
    document.getElementById('led-prod').addEventListener('change', (e) => loadLedger(e.target.value));

    document.getElementById('adj-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        await ERP.withLoading(btn, async () => {
            try {
                const res = await ERP.api('/api/v1/inventory/adjustments', {
                    method: 'POST',
                    body: {
                        date: ERP.todayIso(),
                        note: document.getElementById('adj-note').value || 'Adjustment',
                        items: [{
                            product_id: Number(document.getElementById('adj-prod').value),
                            direction: document.getElementById('adj-dir').value,
                            big_qty: Number(document.getElementById('adj-big').value),
                            small_qty: 0,
                        }],
                    },
                });
                ERP.toast(res.message);
                document.getElementById('adj-note').value = '';
                document.getElementById('adj-big').value = '1';
                batchesLoaded = false;
                loadStock();
                loadAdjustments();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Posting...');
    });

    if (PAGE_INIT?.stock) {
        renderStock(PAGE_INIT.stock);
    } else {
        loadStock();
    }
})();
</script>
@endpush
</x-layouts.erp>
