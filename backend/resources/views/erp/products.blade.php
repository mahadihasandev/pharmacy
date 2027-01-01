<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Medicines & Catalog" subtitle="Dual-unit SKUs, barcodes, racks, categories, units, generics, and dosage forms" icon="pill">
    <x-slot:actions>
        <button type="button" id="prod-new-btn" class="erp-btn erp-btn-primary erp-btn-sm">+ Add Medicine</button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.tabs id="prod-tabs" :options="[
    ['key' => 'products', 'label' => 'Products'],
    ['key' => 'categories', 'label' => 'Categories'],
    ['key' => 'units', 'label' => 'Units'],
    ['key' => 'generics', 'label' => 'Generics'],
    ['key' => 'product-types', 'label' => 'Product Types'],
]" />

<div data-tab-panel="products" style="display:flex;flex-direction:column;gap:0.75rem;">
    <input id="prod-search" type="search" placeholder="Search name, code, barcode or rack..." class="erp-input" style="max-width:22rem;">
    <div id="prod-table-box"></div>
</div>

@foreach(['categories', 'units', 'generics', 'product-types'] as $dictKey)
    <div data-tab-panel="{{ $dictKey }}" class="hidden" style="display:flex;flex-direction:column;gap:0.75rem;">
        <form data-dict-form="{{ $dictKey }}" style="display:flex;gap:0.5rem;max-width:24rem;">
            <input name="name" class="erp-input" placeholder="Add new item..." required>
            <button type="submit" class="erp-btn erp-btn-primary erp-btn-sm">Add</button>
        </form>
        <div id="dict-box-{{ $dictKey }}"></div>
    </div>
@endforeach

<x-ui.modal id="prod-modal" title="Medicine Details">
    <form id="prod-form" style="display:flex;flex-direction:column;gap:0.7rem;">
        <input type="hidden" id="pm-id">
        <div class="grid-2">
            <div class="erp-field-group"><label class="erp-label">Medicine Name *</label><input id="pm-name" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">SKU Code *</label><input id="pm-code" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Barcode</label><input id="pm-barcode" class="erp-input" placeholder="EAN / Barcode"></div>
            <div class="erp-field-group"><label class="erp-label">Rack / Shelf No</label><input id="pm-rack" class="erp-input" placeholder="e.g. A-02"></div>
            <div class="erp-field-group"><label class="erp-label">Supplier *</label><select id="pm-sup" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Category</label><select id="pm-cat" class="erp-select"></select></div>
            <div class="erp-field-group"><label class="erp-label">Generic *</label><select id="pm-gen" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Product Type *</label><select id="pm-type" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Big Unit *</label><select id="pm-big" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Small Unit *</label><select id="pm-small" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Pack Conversion *</label><input id="pm-conv" type="number" min="1" value="10" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Unit Cost (Big) *</label><input id="pm-cost" type="number" min="0.01" step="0.01" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">MRP (Big) *</label><input id="pm-mrp" type="number" min="0.01" step="0.01" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Alert Qty (Boxes)</label><input id="pm-alert" type="number" min="0" value="5" class="erp-input"></div>
            <div id="pm-open-wrap" class="erp-field-group"><label class="erp-label">Opening Stock (Boxes)</label><input id="pm-open" type="number" min="0" value="0" class="erp-input"></div>
        </div>
        <label class="font-small" style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.76rem;"><input type="checkbox" id="pm-pin"> Pin to POS first page</label>
        <div style="display:flex;justify-content:flex-end;gap:0.45rem;">
            <button type="button" class="erp-btn erp-btn-secondary" data-modal-close="prod-modal">Cancel</button>
            <button type="submit" class="erp-btn erp-btn-primary">Save Medicine</button>
        </div>
    </form>
</x-ui.modal>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let lookups = {}, suppliers = [], products = [];
    ERP.initTabs('#prod-tabs');

    const renderProductsTable = (list) => {
        const box = document.getElementById('prod-table-box');
        products = list || [];
        if (!products.length) {
            box.innerHTML = ERP.emptyStateHtml('No medicines found', 'Try adjusting your search or add a new medicine.');
            return;
        }
        box.innerHTML = `<div class="erp-table-wrap"><table class="erp-table">
            <thead><tr><th>Product</th><th>Supplier</th><th class="text-center">Pack</th><th class="text-right">Cost</th><th class="text-right">MRP</th><th class="text-center">Stock</th><th class="text-center">Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>${products.map(p => `<tr>
                <td><strong>${ERP.esc(p.name)}</strong><br><span class="font-small" style="font-size:0.7rem;color:var(--text-muted);">${ERP.esc(p.code)}${p.rack_no ? ` · Rack ${ERP.esc(p.rack_no)}` : ''} · ${ERP.esc(p.generic?.name || '')} · ${ERP.esc(p.product_type?.name || '')}</span></td>
                <td>${ERP.esc(p.supplier?.name || '')}</td>
                <td class="text-center">${p.pack_conversion} ${ERP.esc(p.small_unit?.name || '')}/${ERP.esc(p.big_unit?.name || '')}</td>
                <td class="text-right tabular-nums">${ERP.money(p.unit_price)}</td>
                <td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(p.mrp)}</td>
                <td class="text-center"><span class="erp-badge ${p.is_low_stock ? 'tone-danger' : 'tone-success'}">${p.big_stock_whole} ${ERP.esc(p.big_unit?.name || '')}</span></td>
                <td class="text-center"><span class="erp-badge ${p.is_active ? 'tone-success' : 'tone-neutral'}">${p.is_active ? 'Active' : 'Inactive'}</span></td>
                <td class="text-right">
                    <button type="button" class="erp-btn erp-btn-secondary erp-btn-xs" data-edit-prod="${p.id}">Edit</button>
                    <button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-toggle-prod="${p.id}">${p.is_active ? 'Disable' : 'Enable'}</button>
                </td>
            </tr>`).join('')}</tbody>
        </table></div>`;

        box.querySelectorAll('[data-edit-prod]').forEach(btn => {
            btn.addEventListener('click', () => openModal(products.find(x => x.id === Number(btn.getAttribute('data-edit-prod')))));
        });
        box.querySelectorAll('[data-toggle-prod]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const res = await ERP.api(`/api/v1/products/${btn.getAttribute('data-toggle-prod')}/toggle-status`, { method: 'PATCH' });
                ERP.toast(res.message);
                loadProducts(document.getElementById('prod-search').value);
            });
        });
    };

    const loadProducts = async (search = '') => {
        const box = document.getElementById('prod-table-box');
        box.innerHTML = ERP.skeletonTable(6, 8);
        try {
            const res = await ERP.api(`/api/v1/products?per_page=50${search ? `&search=${encodeURIComponent(search)}` : ''}`);
            renderProductsTable(res.data || []);
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load products', ERP.firstError(err));
        }
    };

    const renderDicts = () => {
        const map = { categories: lookups.categories || [], units: lookups.units || [], generics: lookups.generics || [], 'product-types': lookups.product_types || [] };
        for (const [k, items] of Object.entries(map)) {
            const box = document.getElementById(`dict-box-${k}`);
            box.innerHTML = !items.length ? ERP.emptyStateHtml('No entries yet') : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Name</th><th>Slug</th><th class="text-right">Action</th></tr></thead><tbody>${items.map(i => `<tr><td><strong>${ERP.esc(i.name)}</strong></td><td style="font-family:monospace;">${ERP.esc(i.slug)}</td><td class="text-right"><button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-del-dict="${k}:${i.id}" style="color:#e11d48;">Delete</button></td></tr>`).join('')}</tbody></table></div>`;
        }
        document.querySelectorAll('[data-del-dict]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const [resKey, id] = btn.getAttribute('data-del-dict').split(':');
                try {
                    const r = await ERP.api(`/api/v1/catalog/${resKey}/${id}`, { method: 'DELETE' });
                    ERP.toast(r.message);
                    loadLookups();
                } catch (err) {
                    ERP.toast(ERP.firstError(err), 'error');
                }
            });
        });
    };

    const hydrateLookups = (lData, sData) => {
        lookups = lData || {};
        suppliers = sData || [];
        document.getElementById('pm-sup').innerHTML = suppliers.map(s => `<option value="${s.id}">${ERP.esc(s.name)}</option>`).join('');
        document.getElementById('pm-cat').innerHTML = '<option value="">-- None --</option>' + (lookups.categories || []).map(c => `<option value="${c.id}">${ERP.esc(c.name)}</option>`).join('');
        document.getElementById('pm-gen').innerHTML = (lookups.generics || []).map(g => `<option value="${g.id}">${ERP.esc(g.name)}</option>`).join('');
        document.getElementById('pm-type').innerHTML = (lookups.product_types || []).map(t => `<option value="${t.id}">${ERP.esc(t.name)}</option>`).join('');
        document.getElementById('pm-big').innerHTML = (lookups.units || []).map(u => `<option value="${u.id}">${ERP.esc(u.name)}</option>`).join('');
        document.getElementById('pm-small').innerHTML = (lookups.units || []).map(u => `<option value="${u.id}">${ERP.esc(u.name)}</option>`).join('');
        renderDicts();
    };

    const loadLookups = async () => {
        const [lRes, sRes] = await Promise.all([ERP.api('/api/v1/catalog/lookups'), ERP.api('/api/v1/parties?type=supplier')]);
        hydrateLookups(lRes.data || {}, sRes.data || []);
    };

    const openModal = (p = null) => {
        document.getElementById('pm-id').value = p ? p.id : '';
        document.getElementById('pm-name').value = p ? p.name : '';
        document.getElementById('pm-code').value = p ? p.code : '';
        document.getElementById('pm-barcode').value = p ? (p.barcode || '') : '';
        document.getElementById('pm-rack').value = p ? (p.rack_no || '') : '';
        document.getElementById('pm-open').value = '0';
        document.getElementById('pm-open-wrap').classList.toggle('hidden', !!p);
        if (p) {
            document.getElementById('pm-sup').value = p.supplier_id;
            document.getElementById('pm-cat').value = p.category_id || '';
            document.getElementById('pm-gen').value = p.generic_id;
            document.getElementById('pm-type').value = p.product_type_id;
            document.getElementById('pm-big').value = p.big_unit_id;
            document.getElementById('pm-small').value = p.small_unit_id;
            document.getElementById('pm-conv').value = p.pack_conversion;
            document.getElementById('pm-cost').value = p.unit_price;
            document.getElementById('pm-mrp').value = p.mrp;
            document.getElementById('pm-alert').value = p.alert_quantity;
            document.getElementById('pm-pin').checked = !!p.is_pinned_pos;
        }
        ERP.openModal('prod-modal');
    };

    document.getElementById('prod-new-btn').addEventListener('click', () => openModal(null));
    document.getElementById('prod-search').addEventListener('input', ERP.debounce((e) => loadProducts(e.target.value), 250));

    document.getElementById('prod-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        const id = document.getElementById('pm-id').value;
        const body = {
            name: document.getElementById('pm-name').value,
            code: document.getElementById('pm-code').value,
            barcode: document.getElementById('pm-barcode').value || null,
            rack_no: document.getElementById('pm-rack').value || null,
            supplier_id: Number(document.getElementById('pm-sup').value),
            category_id: document.getElementById('pm-cat').value ? Number(document.getElementById('pm-cat').value) : null,
            generic_id: Number(document.getElementById('pm-gen').value),
            product_type_id: Number(document.getElementById('pm-type').value),
            big_unit_id: Number(document.getElementById('pm-big').value),
            small_unit_id: Number(document.getElementById('pm-small').value),
            pack_conversion: Number(document.getElementById('pm-conv').value),
            unit_price: Number(document.getElementById('pm-cost').value),
            mrp: Number(document.getElementById('pm-mrp').value),
            alert_quantity: Number(document.getElementById('pm-alert').value),
            is_pinned_pos: document.getElementById('pm-pin').checked,
            ...(!id ? { opening_big_qty: Number(document.getElementById('pm-open').value || 0) } : {}),
        };
        await ERP.withLoading(btn, async () => {
            try {
                const res = id
                    ? await ERP.api(`/api/v1/products/${id}`, { method: 'PUT', body })
                    : await ERP.api('/api/v1/products', { method: 'POST', body });
                ERP.toast(res.message);
                ERP.closeModal('prod-modal');
                loadProducts();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Saving...');
    });

    document.querySelectorAll('[data-dict-form]').forEach(form => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const key = form.getAttribute('data-dict-form');
            const name = form.querySelector('input[name="name"]').value;
            try {
                const res = await ERP.api(`/api/v1/catalog/${key}`, { method: 'POST', body: { name } });
                ERP.toast(res.message);
                form.reset();
                loadLookups();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        });
    });

    if (PAGE_INIT) {
        hydrateLookups(PAGE_INIT.lookups, PAGE_INIT.suppliers);
        renderProductsTable(PAGE_INIT.products);
    } else {
        loadLookups();
        loadProducts();
    }
})();
</script>
@endpush
</x-layouts.erp>
