<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Customers & Suppliers" subtitle="AR/AP sub-ledger linked parties, credit tracking, and supplier payments" icon="users">
    <x-slot:actions>
        <button type="button" id="party-new-btn" class="erp-btn erp-btn-primary erp-btn-sm">+ Add Customer</button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.tabs id="parties-tabs" :options="[
    ['key' => 'customer', 'label' => 'Customers'],
    ['key' => 'supplier', 'label' => 'Suppliers'],
    ['key' => 'supplier_payment', 'label' => 'Supplier Payments'],
]" />

<div data-tab-panel="customer" id="parties-cust-box"></div>
<div data-tab-panel="supplier" class="hidden" id="parties-sup-box"></div>

<div data-tab-panel="supplier_payment" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Pay Supplier">
        <form id="sup-pay-form" class="grid-4">
            <div class="erp-field-group"><label class="erp-label">Supplier *</label><select id="sp-supplier" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Payment Account *</label><select id="sp-acc" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Date *</label><input id="sp-date" type="date" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Amount *</label><input id="sp-amt" type="number" min="0.01" step="0.01" class="erp-input" required></div>
            <div class="erp-field-group col-span-full"><label class="erp-label">Remarks</label><input id="sp-rem" class="erp-input"></div>
            <div class="col-span-full" style="display:flex;justify-content:flex-end;"><button type="submit" class="erp-btn erp-btn-primary">Post Supplier Payment</button></div>
        </form>
    </x-ui.card>
    <x-ui.card title="Supplier Payments History"><div id="sp-history-box"></div></x-ui.card>
</div>

<x-ui.modal id="party-modal" title="New Party">
    <form id="party-form" style="display:flex;flex-direction:column;gap:0.65rem;">
        <input type="hidden" id="pt-id">
        <input type="hidden" id="pt-type">
        <div class="erp-field-group"><label class="erp-label">Name *</label><input id="pt-name" class="erp-input" required></div>
        <div class="erp-field-group"><label class="erp-label">Mobile</label><input id="pt-mobile" class="erp-input"></div>
        <div class="erp-field-group"><label class="erp-label">Address</label><input id="pt-address" class="erp-input"></div>
        <div style="display:flex;justify-content:flex-end;gap:0.45rem;">
            <button type="button" class="erp-btn erp-btn-secondary" data-modal-close="party-modal">Cancel</button>
            <button type="submit" class="erp-btn erp-btn-primary">Save</button>
        </div>
    </form>
</x-ui.modal>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let activeTab = 'customer', paymentsLoaded = false, allCustomers = [], allSuppliers = [];
    document.getElementById('sp-date').value = ERP.todayIso();

    const openPartyModal = (type, party = null) => {
        document.getElementById('pt-id').value = party ? party.id : '';
        document.getElementById('pt-type').value = type;
        document.getElementById('party-modal-title').textContent = party
            ? `Edit ${type === 'supplier' ? 'Supplier' : 'Customer'}`
            : `New ${type === 'supplier' ? 'Supplier' : 'Customer'}`;
        document.getElementById('pt-name').value = party ? party.name : '';
        document.getElementById('pt-mobile').value = party ? (party.mobile || '') : '';
        document.getElementById('pt-address').value = party ? (party.address || '') : '';
        ERP.openModal('party-modal');
    };

    const renderPartyTable = (rows, label, type) => !rows.length
        ? ERP.emptyStateHtml(`No ${label.toLowerCase()} yet`)
        : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Name</th><th>Mobile</th><th>Address</th><th>COA Code</th><th class="text-right">${label === 'Suppliers' ? 'Payable Due' : 'Receivable Due'}</th><th class="text-right">Action</th></tr></thead><tbody>${rows.map(p => `<tr><td><strong>${ERP.esc(p.name)}</strong></td><td>${ERP.esc(p.mobile || '-')}</td><td>${ERP.esc(p.address || '-')}</td><td style="font-family:monospace;">${ERP.esc(p.account?.code || 'Walk-in')}</td><td class="text-right"><span class="erp-badge ${p.current_due > 0 ? 'tone-warning' : 'tone-success'}">${ERP.money(p.current_due)}</span></td><td class="text-right">${p.is_walk_in ? '<span style="color:var(--text-muted);font-size:0.72rem;">System</span>' : `<button type="button" class="erp-btn erp-btn-secondary erp-btn-xs" data-edit-party="${type}:${p.id}">Edit</button>`}</td></tr>`).join('')}</tbody></table></div>`;

    const hydrateParties = (customers, suppliers) => {
        allCustomers = customers || [];
        allSuppliers = suppliers || [];
        document.getElementById('parties-cust-box').innerHTML = renderPartyTable(allCustomers, 'Customers', 'customer');
        document.getElementById('parties-sup-box').innerHTML = renderPartyTable(allSuppliers, 'Suppliers', 'supplier');
        document.getElementById('sp-supplier').innerHTML = allSuppliers.map(s => `<option value="${s.id}">${ERP.esc(s.name)} (Due: ${ERP.money(s.current_due)})</option>`).join('');
        document.querySelectorAll('[data-edit-party]').forEach(btn => {
            btn.addEventListener('click', () => {
                const [type, idStr] = btn.getAttribute('data-edit-party').split(':');
                const list = type === 'supplier' ? allSuppliers : allCustomers;
                const found = list.find(x => x.id === Number(idStr));
                if (found) openPartyModal(type, found);
            });
        });
    };

    const loadSupplierPayments = async () => {
        paymentsLoaded = true;
        document.getElementById('sp-history-box').innerHTML = ERP.skeletonTable(4, 5);
        try {
            const [spRes, aRes] = await Promise.all([
                ERP.api('/api/v1/party-payments?direction=supplier_payment'),
                ERP.api('/api/v1/accounting/accounts?payment_only=1'),
            ]);
            document.getElementById('sp-acc').innerHTML = (aRes.data || []).map(a => `<option value="${a.id}">${ERP.esc(a.name)}</option>`).join('');
            const spRows = spRes.data || [];
            document.getElementById('sp-history-box').innerHTML = !spRows.length
                ? ERP.emptyStateHtml('No supplier payments recorded')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Voucher</th><th>Date</th><th>Supplier</th><th>Account</th><th class="text-right">Amount</th></tr></thead><tbody>${spRows.map(r => `<tr><td style="font-family:monospace;">${ERP.esc(r.invoice_no)}</td><td>${ERP.esc(r.date)}</td><td>${ERP.esc(r.party_name)}</td><td>${ERP.esc(r.payment_account)}</td><td class="text-right tabular-nums">${ERP.money(r.amount)}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    const loadAll = async () => {
        document.getElementById('parties-cust-box').innerHTML = ERP.skeletonTable(5, 5);
        document.getElementById('parties-sup-box').innerHTML = ERP.skeletonTable(4, 5);
        try {
            const [cRes, sRes] = await Promise.all([
                ERP.api('/api/v1/parties?type=customer'),
                ERP.api('/api/v1/parties?type=supplier'),
            ]);
            hydrateParties(cRes.data, sRes.data);
            if (paymentsLoaded) loadSupplierPayments();
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    ERP.initTabs('#parties-tabs', (k) => {
        activeTab = k === 'supplier' ? 'supplier' : 'customer';
        document.getElementById('party-new-btn').textContent = `+ Add ${activeTab === 'supplier' ? 'Supplier' : 'Customer'}`;
        if (k === 'supplier_payment' && !paymentsLoaded) loadSupplierPayments();
    });

    document.getElementById('party-new-btn').addEventListener('click', () => openPartyModal(activeTab, null));

    document.getElementById('party-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        const id = document.getElementById('pt-id').value;
        const type = document.getElementById('pt-type').value || activeTab;
        const body = {
            type,
            name: document.getElementById('pt-name').value,
            mobile: document.getElementById('pt-mobile').value || undefined,
            address: document.getElementById('pt-address').value || undefined,
        };
        await ERP.withLoading(btn, async () => {
            try {
                const res = id
                    ? await ERP.api(`/api/v1/parties/${id}`, { method: 'PUT', body })
                    : await ERP.api('/api/v1/parties', { method: 'POST', body });
                ERP.toast(res.message);
                ERP.closeModal('party-modal');
                e.target.reset();
                loadAll();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Saving...');
    });

    document.getElementById('sup-pay-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const res = await ERP.api('/api/v1/party-payments/supplier_payment', {
                method: 'POST',
                body: {
                    party_id: Number(document.getElementById('sp-supplier').value),
                    payment_account_id: Number(document.getElementById('sp-acc').value),
                    date: document.getElementById('sp-date').value,
                    amount: Number(document.getElementById('sp-amt').value),
                    remarks: document.getElementById('sp-rem').value || undefined,
                },
            });
            ERP.toast(res.message);
            e.target.reset();
            document.getElementById('sp-date').value = ERP.todayIso();
            loadAll();
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    });

    if (PAGE_INIT) {
        hydrateParties(PAGE_INIT.customers, PAGE_INIT.suppliers);
    } else {
        loadAll();
    }
})();
</script>
@endpush
</x-layouts.erp>
