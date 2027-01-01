<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Sales, Returns & Collections" subtitle="Invoice archive, partial/full returns with stock restock, and customer due collections" icon="receipt">
    <x-slot:actions>
        <a href="/pos" class="erp-btn erp-btn-primary erp-btn-sm">+ New POS Sale</a>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.tabs id="sales-tabs" :options="[
    ['key' => 'invoices', 'label' => 'Sales Invoices'],
    ['key' => 'returns', 'label' => 'Sale Returns'],
    ['key' => 'collections', 'label' => 'Customer Collections'],
]" />

<div data-tab-panel="invoices" style="display:flex;flex-direction:column;gap:0.75rem;">
    <input id="sales-search" type="search" placeholder="Search invoice no or customer..." class="erp-input" style="max-width:22rem;">
    <div id="sales-list-box"></div>
</div>

<div data-tab-panel="returns" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Process Sale Return">
        <div class="erp-filter-bar" style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.75rem;">
            <input id="ret-invoice-no" type="text" placeholder="Enter Invoice No (e.g. INV-...)" class="erp-input" style="max-width:18rem;">
            <button type="button" id="ret-lookup-btn" class="erp-btn erp-btn-outline erp-btn-sm">Lookup Invoice</button>
        </div>
        <div id="ret-items-box"></div>
    </x-ui.card>
    <x-ui.card title="Sale Returns History"><div id="ret-history-box"></div></x-ui.card>
</div>

<div data-tab-panel="collections" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Record Customer Collection">
        <form id="collection-form" class="grid-4">
            <div class="erp-field-group"><label class="erp-label">Customer *</label><select name="party_id" id="col-customer" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Payment Account *</label><select name="payment_account_id" id="col-acc" class="erp-select" required></select></div>
            <div class="erp-field-group"><label class="erp-label">Date *</label><input name="date" type="date" id="col-date" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Amount *</label><input name="amount" type="number" min="0.01" step="0.01" class="erp-input" required></div>
            <div class="erp-field-group col-span-full"><label class="erp-label">Remarks</label><input name="remarks" class="erp-input" placeholder="Due settlement note"></div>
            <div class="col-span-full" style="display:flex;justify-content:flex-end;"><button type="submit" class="erp-btn erp-btn-primary">Save Collection</button></div>
        </form>
    </x-ui.card>
    <x-ui.card title="Collections Ledger"><div id="col-history-box"></div></x-ui.card>
</div>

<x-ui.modal id="sales-view-modal" title="Invoice Details">
    <div id="sales-view-body" style="font-size:0.78rem;"></div>
</x-ui.modal>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let activeSale = null, secondaryLoaded = false;
    document.getElementById('col-date').value = ERP.todayIso();

    const renderInvoices = (rows) => {
        const box = document.getElementById('sales-list-box');
        if (!rows.length) {
            box.innerHTML = ERP.emptyStateHtml('No sales invoices found', 'Complete a sale in POS Terminal to see invoices.');
            return;
        }
        box.innerHTML = `<div class="erp-table-wrap"><table class="erp-table">
            <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Due</th><th class="text-right">Action</th></tr></thead>
            <tbody>${rows.map(s => `<tr>
                <td style="font-family:monospace;font-weight:600;">${ERP.esc(s.invoice_no)}</td>
                <td>${ERP.esc(s.date)}</td>
                <td>${ERP.esc(s.customer_name)}</td>
                <td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(s.grand_total)}</td>
                <td class="text-right tabular-nums">${ERP.money(s.paid_amount)}</td>
                <td class="text-right"><span class="erp-badge ${s.due_amount > 0 ? 'tone-warning' : 'tone-success'}">${ERP.money(s.due_amount)}</span></td>
                <td class="text-right"><button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-view-inv="${ERP.esc(s.invoice_no)}">View</button></td>
            </tr>`).join('')}</tbody>
        </table></div>`;
        box.querySelectorAll('[data-view-inv]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const inv = btn.getAttribute('data-view-inv');
                const body = document.getElementById('sales-view-body');
                body.innerHTML = '<p>Loading invoice...</p>';
                ERP.openModal('sales-view-modal');
                try {
                    const r = await ERP.api(`/api/v1/sales/by-invoice/${encodeURIComponent(inv)}`);
                    const s = r.data;
                    const showDisc = !s.print_without_discount && Number(s.discount_amount || 0) > 0;
                    const vat = Number(s.total_vat || 0);
                    body.innerHTML = `
                        <p style="margin:0 0 0.5rem;"><strong>${ERP.esc(s.invoice_no)}</strong> · ${ERP.esc(s.date)} · ${ERP.esc(s.customer?.name)}${s.payment_account ? ` · ${ERP.esc(s.payment_account)}` : ''}</p>
                        <div class="erp-table-wrap"><table class="erp-table">
                            <thead><tr><th>Item</th><th class="text-center">Box</th><th class="text-center">Pcs</th><th class="text-right">Subtotal</th></tr></thead>
                            <tbody>${s.items.map(i => `<tr><td>${ERP.esc(i.product_name)}</td><td class="text-center">${i.big_qty}</td><td class="text-center">${i.small_qty}</td><td class="text-right tabular-nums">${ERP.money(i.subtotal)}</td></tr>`).join('')}</tbody>
                        </table></div>
                        <div style="margin-top:0.65rem;display:flex;flex-direction:column;gap:0.2rem;border-top:1px dashed var(--border-subtle);padding-top:0.5rem;">
                            <div style="display:flex;justify-content:space-between;"><span>Gross Amount</span><span class="tabular-nums">${ERP.money(s.gross_amount)}</span></div>
                            ${showDisc ? `<div style="display:flex;justify-content:space-between;"><span>Discount</span><span class="tabular-nums">- ${ERP.money(s.discount_amount)}</span></div>` : ''}
                            ${vat > 0 ? `<div style="display:flex;justify-content:space-between;"><span>VAT</span><span class="tabular-nums">+ ${ERP.money(vat)}</span></div>` : ''}
                            <div style="display:flex;justify-content:space-between;font-weight:700;font-size:0.86rem;"><span>Grand Total</span><span class="tabular-nums">${ERP.money(s.grand_total)}</span></div>
                            <div style="display:flex;justify-content:space-between;"><span>Paid</span><span class="tabular-nums">${ERP.money(s.paid_amount)}</span></div>
                            <div style="display:flex;justify-content:space-between;"><span>Due</span><span class="tabular-nums">${ERP.money(s.due_amount)}</span></div>
                        </div>
                        <div style="margin-top:0.75rem;display:flex;justify-content:flex-end;">
                            <button type="button" class="erp-btn erp-btn-outline erp-btn-sm" onclick="window.print()">Print Receipt</button>
                        </div>`;
                } catch (err) {
                    body.innerHTML = ERP.errorStateHtml('Unable to load invoice', ERP.firstError(err));
                }
            });
        });
    };

    const loadInvoices = async (search = '') => {
        const box = document.getElementById('sales-list-box');
        box.innerHTML = ERP.skeletonTable(5, 7);
        try {
            const res = await ERP.api(search ? `/api/v1/sales?search=${encodeURIComponent(search)}` : '/api/v1/sales');
            renderInvoices(res.data || []);
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load sales', ERP.firstError(err));
        }
    };

    const loadReturnsAndCollections = async () => {
        secondaryLoaded = true;
        document.getElementById('ret-history-box').innerHTML = ERP.skeletonTable(4, 5);
        document.getElementById('col-history-box').innerHTML = ERP.skeletonTable(4, 5);
        try {
            const [retRes, colRes, custRes, accRes] = await Promise.all([
                ERP.api('/api/v1/sale-returns'),
                ERP.api('/api/v1/party-payments?direction=collection'),
                ERP.api('/api/v1/parties?type=customer'),
                ERP.api('/api/v1/accounting/accounts?payment_only=1'),
            ]);
            const rets = retRes.data || [];
            document.getElementById('ret-history-box').innerHTML = !rets.length
                ? ERP.emptyStateHtml('No sale returns recorded', 'Look up an invoice above to process a return.')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Return No</th><th>Invoice</th><th>Date</th><th>Customer</th><th class="text-right">Amount</th></tr></thead><tbody>${rets.map(r => `<tr><td style="font-family:monospace;">${ERP.esc(r.return_no)}</td><td>${ERP.esc(r.invoice_no)}</td><td>${ERP.esc(r.date)}</td><td>${ERP.esc(r.customer_name)}</td><td class="text-right tabular-nums">${ERP.money(r.total_return_amount)}</td></tr>`).join('')}</tbody></table></div>`;

            const cols = colRes.data || [];
            document.getElementById('col-history-box').innerHTML = !cols.length
                ? ERP.emptyStateHtml('No collections recorded', 'Use the form above to record customer payments.')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Receipt No</th><th>Date</th><th>Customer</th><th>Account</th><th class="text-right">Amount</th></tr></thead><tbody>${cols.map(c => `<tr><td style="font-family:monospace;">${ERP.esc(c.invoice_no)}</td><td>${ERP.esc(c.date)}</td><td>${ERP.esc(c.party_name)}</td><td>${ERP.esc(c.payment_account)}</td><td class="text-right tabular-nums">${ERP.money(c.amount)}</td></tr>`).join('')}</tbody></table></div>`;

            document.getElementById('col-customer').innerHTML = (custRes.data || []).filter(c => !c.is_walk_in)
                .map(c => `<option value="${c.id}">${ERP.esc(c.name)} (Due: ${ERP.money(c.current_due)})</option>`).join('');
            document.getElementById('col-acc').innerHTML = (accRes.data || []).map(a => `<option value="${a.id}">${ERP.esc(a.name)}</option>`).join('');
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    ERP.initTabs('#sales-tabs', (tab) => {
        if ((tab === 'returns' || tab === 'collections') && !secondaryLoaded) {
            loadReturnsAndCollections();
        }
    });

    document.getElementById('sales-search').addEventListener('input', ERP.debounce((e) => loadInvoices(e.target.value), 250));

    document.getElementById('ret-lookup-btn').addEventListener('click', async (e) => {
        const inv = document.getElementById('ret-invoice-no').value.trim();
        if (!inv) return;
        await ERP.withLoading(e.currentTarget, async () => {
            try {
                const res = await ERP.api(`/api/v1/sales/by-invoice/${encodeURIComponent(inv)}`);
                activeSale = res.data;
                document.getElementById('ret-items-box').innerHTML = `
                    <form id="ret-submit-form" style="display:flex;flex-direction:column;gap:0.65rem;">
                        <div class="erp-table-wrap"><table class="erp-table">
                            <thead><tr><th>Medicine</th><th class="text-center">Sold (Box/Pcs)</th><th class="text-center">Return Box</th><th class="text-center">Return Pcs</th></tr></thead>
                            <tbody>${activeSale.items.map((it, idx) => `<tr>
                                <td>${ERP.esc(it.product_name)}</td>
                                <td class="text-center">${it.big_qty} / ${it.small_qty}</td>
                                <td class="text-center"><input type="number" min="0" max="${it.big_qty}" value="0" data-ret-big="${idx}" class="erp-input" style="width:4rem;text-align:center;"></td>
                                <td class="text-center"><input type="number" min="0" value="0" data-ret-small="${idx}" class="erp-input" style="width:4rem;text-align:center;"></td>
                            </tr>`).join('')}</tbody>
                        </table></div>
                        <div style="display:flex;gap:0.5rem;align-items:center;">
                            <input id="ret-reason" class="erp-input" placeholder="Return reason (optional)" style="flex:1;">
                            <button type="submit" class="erp-btn erp-btn-primary">Post Sale Return</button>
                        </div>
                    </form>`;
                document.getElementById('ret-submit-form').addEventListener('submit', async (ev) => {
                    ev.preventDefault();
                    const btn = ev.submitter || ev.target.querySelector('[type="submit"]');
                    const items = activeSale.items.map((it, idx) => ({
                        product_id: it.product_id,
                        big_qty: Number(document.querySelector(`[data-ret-big="${idx}"]`).value || 0),
                        small_qty: Number(document.querySelector(`[data-ret-small="${idx}"]`).value || 0),
                    })).filter(i => i.big_qty > 0 || i.small_qty > 0);
                    if (!items.length) {
                        ERP.toast('Enter at least one return quantity.', 'error');
                        return;
                    }
                    await ERP.withLoading(btn, async () => {
                        try {
                            const r = await ERP.api('/api/v1/sale-returns', {
                                method: 'POST',
                                body: { sale_id: activeSale.id, reason: document.getElementById('ret-reason').value || 'Return', items },
                            });
                            ERP.toast(r.message);
                            document.getElementById('ret-items-box').innerHTML = '';
                            loadReturnsAndCollections();
                            loadInvoices();
                        } catch (err) {
                            ERP.toast(ERP.firstError(err), 'error');
                        }
                    }, 'Posting...');
                });
            } catch (err) {
                ERP.toast(ERP.firstError(err, 'Invoice not found.'), 'error');
            }
        }, 'Looking up...');
    });

    document.getElementById('collection-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        await ERP.withLoading(btn, async () => {
            try {
                const res = await ERP.api('/api/v1/party-payments/collection', {
                    method: 'POST',
                    body: {
                        party_id: Number(fd.get('party_id')),
                        payment_account_id: Number(fd.get('payment_account_id')),
                        date: fd.get('date'),
                        amount: Number(fd.get('amount')),
                        remarks: fd.get('remarks') || undefined,
                    },
                });
                ERP.toast(res.message);
                e.target.reset();
                document.getElementById('col-date').value = ERP.todayIso();
                loadReturnsAndCollections();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Saving...');
    });

    if (PAGE_INIT?.sales) {
        renderInvoices(PAGE_INIT.sales);
    } else {
        loadInvoices();
    }
})();
</script>
@endpush
</x-layouts.erp>
