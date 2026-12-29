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
    ['key' => 'stock_alert', 'label' => 'Stock Alerts'],
    ['key' => 'due_customers', 'label' => 'Due Customers'],
]" />

<div data-tab-panel="sales_profit" style="display:flex;flex-direction:column;gap:0.75rem;">
    <div id="rep-sp-summary" style="font-size:0.82rem;font-weight:600;"></div>
    <div id="rep-sp-box"></div>
</div>
<div data-tab-panel="stock_alert" class="hidden" id="rep-sa-box"></div>
<div data-tab-panel="due_customers" class="hidden" id="rep-due-box"></div>

@push('scripts')
<script>
(() => {
    let stockAlertLoaded = false, dueLoaded = false;

    const loadSalesProfit = async () => {
        const box = document.getElementById('rep-sp-box');
        box.innerHTML = ERP.skeletonTable(5, 6);
        try {
            const res = await ERP.api('/api/v1/reports/sales-profit');
            const rows = res.data || [];
            const netTotal = rows.reduce((s, r) => s + Number(r.net_sale || 0), 0);
            const profTotal = rows.reduce((s, r) => s + Number(r.estimated_profit || 0), 0);
            document.getElementById('rep-sp-summary').innerHTML = `Filtered Net Sales: <strong style="color:var(--accent);">${ERP.money(netTotal)}</strong> · Est. Profit: <strong style="color:#047857;">${ERP.money(profTotal)}</strong>`;
            box.innerHTML = !rows.length
                ? ERP.emptyStateHtml('No sales report rows')
                : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th class="text-right">Net Sale</th><th class="text-right">Cost</th><th class="text-right">Profit</th></tr></thead><tbody>${rows.map(r => `<tr><td>${ERP.esc(r.date)}</td><td style="font-family:monospace;">${ERP.esc(r.invoice_no)}</td><td>${ERP.esc(r.customer_name)}</td><td class="text-right tabular-nums">${ERP.money(r.net_sale)}</td><td class="text-right tabular-nums">${ERP.money(r.cost)}</td><td class="text-right tabular-nums"><strong>${ERP.money(r.estimated_profit)}</strong></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load data', ERP.firstError(err), 'rep-sp-retry');
            document.getElementById('rep-sp-retry')?.addEventListener('click', loadSalesProfit);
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

    ERP.initTabs('#rep-tabs', (tab) => {
        if (tab === 'stock_alert' && !stockAlertLoaded) loadStockAlerts();
        if (tab === 'due_customers' && !dueLoaded) loadDueCustomers();
    });

    loadSalesProfit();
})();
</script>
@endpush
</x-layouts.erp>
