<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Business Analytics & Reports" subtitle="Invoice-wise profitability, reorder alerts, and customer receivables" icon="bar-chart-3" />

<x-ui.tabs id="rep-tabs" :options="[
    ['key' => 'sales_profit', 'label' => 'Sales & Profit'],
    ['key' => 'purchase_summary', 'label' => 'Purchase Summary'],
    ['key' => 'stock_alert', 'label' => 'Stock Alerts'],
    ['key' => 'due_customers', 'label' => 'Due Customers'],
]" />

<div data-tab-panel="sales_profit" style="display:flex;flex-direction:column;gap:0.75rem;">
    <div class="erp-filter-bar" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:flex-end;">
        <div class="erp-field-group" style="min-width:9.5rem;"><label class="erp-label">From Date</label><input id="rep-sp-from" type="date" class="erp-input"></div>
        <div class="erp-field-group" style="min-width:9.5rem;"><label class="erp-label">To Date</label><input id="rep-sp-to" type="date" class="erp-input"></div>
        <div class="erp-field-group" style="min-width:8.5rem;"><label class="erp-label">Payment Status</label><select id="rep-sp-status" class="erp-select"><option value="">All Invoices</option><option value="paid">Paid Only</option><option value="due">Due Only</option></select></div>
        <button type="button" id="rep-sp-apply" class="erp-btn erp-btn-primary erp-btn-sm">Apply</button>
        <button type="button" id="rep-sp-reset" class="erp-btn erp-btn-outline erp-btn-sm">Reset</button>
    </div>
    <div id="rep-sp-summary" style="font-size:0.82rem;font-weight:600;"></div>
    <div id="rep-sp-box"></div>
</div>
<div data-tab-panel="purchase_summary" class="hidden" style="display:flex;flex-direction:column;gap:0.75rem;">
    <div class="erp-filter-bar" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:flex-end;">
        <div class="erp-field-group" style="min-width:9.5rem;"><label class="erp-label">From Date</label><input id="rep-pur-from" type="date" class="erp-input"></div>
        <div class="erp-field-group" style="min-width:9.5rem;"><label class="erp-label">To Date</label><input id="rep-pur-to" type="date" class="erp-input"></div>
        <button type="button" id="rep-pur-apply" class="erp-btn erp-btn-primary erp-btn-sm">Apply</button>
        <button type="button" id="rep-pur-reset" class="erp-btn erp-btn-outline erp-btn-sm">Reset</button>
    </div>
    <div id="rep-pur-summary" style="font-size:0.82rem;font-weight:600;"></div>
    <div id="rep-pur-box"></div>
</div>
<div data-tab-panel="stock_alert" class="hidden" id="rep-sa-box"></div>
<div data-tab-panel="due_customers" class="hidden" id="rep-due-box"></div>

@push('scripts')
<script>
(() => {
    let purchaseLoaded = false, stockAlertLoaded = false, dueLoaded = false;

    const loadSalesProfit = async () => {
        const box = document.getElementById('rep-sp-box');
        box.innerHTML = ERP.skeletonTable(5, 7);
        const q = new URLSearchParams();
        const f = document.getElementById('rep-sp-from').value;
        const t = document.getElementById('rep-sp-to').value;
        const st = document.getElementById('rep-sp-status').value;
        if (f) q.set('from_date', f);
        if (t) q.set('to_date', t);
        if (st) q.set('status', st);
        const url = q.toString() ? `/api/v1/reports/sales-profit?${q.toString()}` : '/api/v1/reports/sales-profit';
        try {
            const res = await ERP.api(url);
            const rows = res.data || [];
            const netTotal = rows.reduce((s, r) => s + Number(r.net_sale || 0), 0);
            const profTotal = rows.reduce((s, r) => s + Number(r.estimated_profit || 0), 0);
            const dueTotal = rows.reduce((s, r) => s + Number(r.due_amount || 0), 0);
            document.getElementById('rep-sp-summary').innerHTML = `Filtered Net Sales: <strong style="color:var(--accent);">${ERP.money(netTotal)}</strong> · Est. Profit: <strong style="color:#047857;">${ERP.money(profTotal)}</strong> · Due: <strong style="color:var(--tone-warning-text);">${ERP.money(dueTotal)}</strong> (${rows.length} invoices)`;
            box.innerHTML = !rows.length
                ? ERP.emptyStateHtml('No sales report rows', 'Try adjusting the date or payment status filters.')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th class="text-right">Net Sale</th><th class="text-right">Cost</th><th class="text-right">Profit</th><th class="text-right">Due</th></tr></thead><tbody>${rows.map(r => `<tr><td>${ERP.esc(r.date)}</td><td style="font-family:monospace;">${ERP.esc(r.invoice_no)}</td><td>${ERP.esc(r.customer_name)}</td><td class="text-right tabular-nums">${ERP.money(r.net_sale)}</td><td class="text-right tabular-nums">${ERP.money(r.cost)}</td><td class="text-right tabular-nums"><strong>${ERP.money(r.estimated_profit)}</strong></td><td class="text-right"><span class="erp-badge ${r.due_amount > 0 ? 'tone-warning' : 'tone-success'}">${ERP.money(r.due_amount)}</span></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load data', ERP.firstError(err), 'rep-sp-retry');
            document.getElementById('rep-sp-retry')?.addEventListener('click', loadSalesProfit);
        }
    };

    const loadPurchaseSummary = async () => {
        purchaseLoaded = true;
        const box = document.getElementById('rep-pur-box');
        box.innerHTML = ERP.skeletonTable(5, 6);
        const q = new URLSearchParams();
        const f = document.getElementById('rep-pur-from').value;
        const t = document.getElementById('rep-pur-to').value;
        if (f) q.set('from_date', f);
        if (t) q.set('to_date', t);
        const url = q.toString() ? `/api/v1/reports/purchases?${q.toString()}` : '/api/v1/reports/purchases';
        try {
            const rows = (await ERP.api(url)).data || [];
            const grandTotal = rows.reduce((s, r) => s + Number(r.grand_total || 0), 0);
            const paidTotal = rows.reduce((s, r) => s + Number(r.paid_amount || 0), 0);
            const dueTotal = rows.reduce((s, r) => s + Number(r.due_amount || 0), 0);
            document.getElementById('rep-pur-summary').innerHTML = `Total Purchases: <strong style="color:var(--accent);">${ERP.money(grandTotal)}</strong> · Paid: <strong style="color:#047857;">${ERP.money(paidTotal)}</strong> · Payable Due: <strong style="color:var(--tone-warning-text);">${ERP.money(dueTotal)}</strong> (${rows.length} bills)`;
            box.innerHTML = !rows.length
                ? ERP.emptyStateHtml('No purchase records found', 'Record a purchase or adjust date filters.')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Date</th><th>Invoice</th><th>Supplier</th><th class="text-right">Grand Total</th><th class="text-right">Paid</th><th class="text-right">Due</th></tr></thead><tbody>${rows.map(r => `<tr><td>${ERP.esc(r.date)}</td><td style="font-family:monospace;">${ERP.esc(r.invoice_no)}</td><td>${ERP.esc(r.supplier_name)}</td><td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(r.grand_total)}</td><td class="text-right tabular-nums">${ERP.money(r.paid_amount)}</td><td class="text-right"><span class="erp-badge ${r.due_amount > 0 ? 'tone-warning' : 'tone-success'}">${ERP.money(r.due_amount)}</span></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load purchase summary', ERP.firstError(err));
        }
    };

    const loadStockAlerts = async () => {
        stockAlertLoaded = true;
        const box = document.getElementById('rep-sa-box');
        box.innerHTML = ERP.skeletonTable(5, 5);
        try {
            const sa = (await ERP.api('/api/v1/reports/stock-alert')).data || [];
            box.innerHTML = !sa.length
                ? ERP.emptyStateHtml('No low-stock alerts')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Code</th><th>Medicine</th><th>Supplier</th><th class="text-center">Available</th><th class="text-center">Alert At</th></tr></thead><tbody>${sa.map(s => `<tr><td style="font-family:monospace;">${ERP.esc(s.code)}</td><td><strong>${ERP.esc(s.name)}</strong></td><td>${ERP.esc(s.supplier_name)}</td><td class="text-center"><span class="erp-badge tone-danger">${s.available_quantity} ${ERP.esc(s.unit)}</span></td><td class="text-center">${s.alert_quantity}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load stock alerts', ERP.firstError(err));
        }
    };

    const loadDueCustomers = async () => {
        dueLoaded = true;
        const box = document.getElementById('rep-due-box');
        box.innerHTML = ERP.skeletonTable(5, 3);
        try {
            const dues = (await ERP.api('/api/v1/reports/due-customers')).data || [];
            box.innerHTML = !dues.length
                ? ERP.emptyStateHtml('No customer dues')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Customer</th><th>Mobile</th><th class="text-right">Due Balance</th></tr></thead><tbody>${dues.map(d => `<tr><td><strong>${ERP.esc(d.name)}</strong></td><td>${ERP.esc(d.mobile || '-')}</td><td class="text-right"><span class="erp-badge tone-warning">${ERP.money(d.due_amount)}</span></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load due customers', ERP.firstError(err));
        }
    };

    document.getElementById('rep-sp-apply').addEventListener('click', loadSalesProfit);
    document.getElementById('rep-sp-reset').addEventListener('click', () => {
        document.getElementById('rep-sp-from').value = '';
        document.getElementById('rep-sp-to').value = '';
        document.getElementById('rep-sp-status').value = '';
        loadSalesProfit();
    });
    document.getElementById('rep-pur-apply').addEventListener('click', loadPurchaseSummary);
    document.getElementById('rep-pur-reset').addEventListener('click', () => {
        document.getElementById('rep-pur-from').value = '';
        document.getElementById('rep-pur-to').value = '';
        loadPurchaseSummary();
    });

    ERP.initTabs('#rep-tabs', (tab) => {
        if (tab === 'purchase_summary' && !purchaseLoaded) loadPurchaseSummary();
        if (tab === 'stock_alert' && !stockAlertLoaded) loadStockAlerts();
        if (tab === 'due_customers' && !dueLoaded) loadDueCustomers();
    });

    loadSalesProfit();
})();
</script>
@endpush
</x-layouts.erp>
