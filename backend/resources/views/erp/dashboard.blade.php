<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
@php
$fmt = fn ($val) => $currency . ' ' . number_format((float) $val, 2);

// 1. Bar chart data (7-day Debit vs Credit)
$dcSeries = $overview['charts']['debit_credit'] ?? [];
$barMax = max(100, ...array_map(fn ($d) => max((float) $d['debit'], (float) $d['credit']), $dcSeries ?: [['debit' => 0, 'credit' => 0]]));

// 2. Smooth Line/Area chart data (ONE beautiful line chart: 7-day Net Sales)
$salesSeries = $overview['charts']['daily_sales'] ?? [];
$lineMax = max(100, ...array_map(fn ($d) => (float) $d['amount'], $salesSeries ?: [['amount' => 0]]));
$lineCoords = [];
$countSales = max(1, count($salesSeries));
foreach ($salesSeries as $idx => $pt) {
    $x = $countSales > 1 ? 26 + ($idx / ($countSales - 1)) * 398 : 225;
    $y = 148 - ((float) $pt['amount'] / $lineMax) * 116;
    $lineCoords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'label' => $pt['label'], 'amount' => (float) $pt['amount']];
}
$smoothLinePath = '';
if (count($lineCoords) >= 2) {
    $smoothLinePath = 'M ' . $lineCoords[0]['x'] . ',' . $lineCoords[0]['y'];
    for ($i = 0; $i < count($lineCoords) - 1; $i++) {
        $p0 = $lineCoords[$i];
        $p1 = $lineCoords[$i + 1];
        $cx = round(($p0['x'] + $p1['x']) / 2, 1);
        $smoothLinePath .= " C {$cx},{$p0['y']} {$cx},{$p1['y']} {$p1['x']},{$p1['y']}";
    }
}
$areaPath = $smoothLinePath !== ''
    ? $smoothLinePath . ' L ' . end($lineCoords)['x'] . ',152 L ' . $lineCoords[0]['x'] . ',152 Z'
    : '';

// 3. Donut chart segments
$segments = [
    ['label' => 'Month Sale', 'value' => (float) $overview['monthly']['sale_net'], 'color' => '#1D4ED8'],
    ['label' => 'Month Purchase', 'value' => (float) $overview['monthly']['purchase'], 'color' => '#3B82F6'],
    ['label' => 'Due Receivable', 'value' => (float) $overview['alerts']['due_customers_total'], 'color' => '#93C5FD'],
];
$donutSum = max(1, array_sum(array_map(fn ($s) => max(0, $s['value']), $segments)));
$radius = 38;
$circ = 2 * M_PI * $radius;
$offset = 0.0;
@endphp

<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">
    <div>
        <h1 class="erp-page-title">{{ $overview['company_name'] }}</h1>
        <p class="erp-page-sub">Real-time pharmacy sales, batch alerts, and double-entry financial overview</p>
    </div>
    <div style="display:flex;gap:0.4rem;">
        @if($canAccessPos)
            <a href="/pos" class="erp-btn erp-btn-primary erp-btn-sm">+ Open POS</a>
        @endif
        @if($canViewReports)
            <a href="/reports" class="erp-btn erp-btn-secondary erp-btn-sm">Analytics</a>
        @endif
    </div>
</div>

{{-- Row 1: 4 Clean KPI Cards (Sparklines replaced by clean indicators) --}}
<section aria-label="Today KPIs" class="grid-kpi">
    <a href="/sales" class="erp-card erp-card-body" style="padding:0.9rem 1rem;border-top:3px solid #2563eb;">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:0.74rem;color:var(--text-muted);font-weight:600;">
            <span>Daily Sales</span>
            <x-ui.badge tone="info">Today</x-ui.badge>
        </div>
        <p class="font-display tabular-nums" style="margin:0.45rem 0 0.25rem;font-size:1.35rem;font-weight:700;">{{ $fmt($overview['today']['sale_net']) }}</p>
        <p style="margin:0;font-size:0.72rem;color:var(--text-muted);">{{ $overview['today']['invoices_count'] }} invoices today</p>
    </a>

    <a href="/reports" class="erp-card erp-card-body" style="padding:0.9rem 1rem;border-top:3px solid #10b981;">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:0.74rem;color:var(--text-muted);font-weight:600;">
            <span>Profit Made</span>
            <x-ui.badge :tone="$overview['today']['sale_profit'] >= 0 ? 'success' : 'danger'">
                {{ $overview['today']['sale_profit'] >= 0 ? 'Rise' : 'Loss' }}
            </x-ui.badge>
        </div>
        <p class="font-display tabular-nums" style="margin:0.45rem 0 0.25rem;font-size:1.35rem;font-weight:700;">{{ $fmt($overview['today']['sale_profit']) }}</p>
        <p style="margin:0;font-size:0.72rem;color:var(--text-muted);">Discounts {{ $fmt($overview['today']['sale_discount']) }}</p>
    </a>

    <a href="/accounting" class="erp-card erp-card-body" style="padding:0.9rem 1rem;border-top:3px solid #f59e0b;">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:0.74rem;color:var(--text-muted);font-weight:600;">
            <span>Month Expense</span>
            <x-ui.badge tone="warning">Posted</x-ui.badge>
        </div>
        <p class="font-display tabular-nums" style="margin:0.45rem 0 0.25rem;font-size:1.35rem;font-weight:700;">{{ $fmt($overview['today']['month_expense']) }}</p>
        <p style="margin:0;font-size:0.72rem;color:var(--text-muted);">Purchases {{ $fmt($overview['monthly']['purchase']) }}</p>
    </a>

    <a href="/inventory" class="erp-card erp-card-body" style="padding:0.9rem 1rem;border-top:3px solid #3b82f6;">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:0.74rem;color:var(--text-muted);font-weight:600;">
            <span>Items In Stock</span>
            <x-ui.badge tone="info">{{ $overview['alerts']['low_stock_count'] }} low</x-ui.badge>
        </div>
        <p class="font-display tabular-nums" style="margin:0.45rem 0 0.25rem;font-size:1.35rem;font-weight:700;">{{ $overview['monthly']['total_products'] }} items</p>
        <p style="margin:0;font-size:0.72rem;color:var(--text-muted);">{{ $overview['alerts']['expiring_soon_count'] }} expiring soon</p>
    </a>
</section>

{{-- Row 2: Bar Chart | ONE Beautiful Smooth Line Chart | Donut Chart --}}
<section aria-label="Dashboard Analytics Charts" class="grid-charts">
    {{-- Bar Chart: 7-Day Cashflow --}}
    <x-ui.card class="col-5" title="7-Day Cashflow (Bar Chart)" subtitle="Daily Debit vs Credit ledger volume">
        <x-slot:action>
            <div style="display:flex;gap:0.75rem;font-size:0.7rem;color:var(--text-muted);">
                <span style="display:inline-flex;align-items:center;gap:0.3rem;"><span style="width:8px;height:8px;border-radius:2px;background:#2563eb;display:inline-block;"></span>Debit</span>
                <span style="display:inline-flex;align-items:center;gap:0.3rem;"><span style="width:8px;height:8px;border-radius:2px;background:#38bdf8;display:inline-block;"></span>Credit</span>
            </div>
        </x-slot:action>
        <svg viewBox="0 0 440 175" style="width:100%;height:175px;overflow:visible;" role="img" aria-label="7-Day Cashflow Bar Chart">
            @foreach([0, 0.33, 0.66, 1] as $tick)
                @php $gy = round(148 - $tick * 118, 1); @endphp
                <line x1="18" y1="{{ $gy }}" x2="430" y2="{{ $gy }}" stroke="currentColor" stroke-opacity="0.09" stroke-dasharray="3 3" />
            @endforeach
            @foreach($dcSeries as $idx => $day)
                @php
                    $gx = 28 + $idx * 58;
                    $dh = max(3, round(($day['debit'] / $barMax) * 118, 1));
                    $ch = max(3, round(($day['credit'] / $barMax) * 118, 1));
                    $dy = 148 - $dh;
                    $cy = 148 - $ch;
                @endphp
                <rect x="{{ $gx }}" y="{{ $dy }}" width="15" height="{{ $dh }}" rx="4" fill="#2563eb"
                      data-tip="{{ $day['label'] }} Debit: {{ $fmt($day['debit']) }}" />
                <rect x="{{ $gx + 19 }}" y="{{ $cy }}" width="15" height="{{ $ch }}" rx="4" fill="#38bdf8"
                      data-tip="{{ $day['label'] }} Credit: {{ $fmt($day['credit']) }}" />
                <text x="{{ $gx + 17 }}" y="166" text-anchor="middle" font-size="10" fill="currentColor" opacity="0.65">{{ $day['label'] }}</text>
            @endforeach
        </svg>
    </x-ui.card>

    {{-- ONE Beautiful Smooth Line/Area Chart: 7-Day Net Sales Trend --}}
    <x-ui.card class="col-4" title="Sales Revenue Curve (7 Days)" subtitle="Smooth daily net sales trajectory">
        <svg viewBox="0 0 440 175" style="width:100%;height:175px;overflow:visible;" role="img" aria-label="7-Day Sales Line Chart">
            <defs>
                <linearGradient id="salesAreaGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#2563eb" stop-opacity="0.28" />
                    <stop offset="100%" stop-color="#2563eb" stop-opacity="0.01" />
                </linearGradient>
            </defs>
            @foreach([0, 0.5, 1] as $tick)
                @php $gy = round(148 - $tick * 116, 1); @endphp
                <line x1="20" y1="{{ $gy }}" x2="430" y2="{{ $gy }}" stroke="currentColor" stroke-opacity="0.09" stroke-dasharray="3 3" />
            @endforeach
            @if($areaPath !== '')
                <path d="{{ $areaPath }}" fill="url(#salesAreaGrad)" />
                <path d="{{ $smoothLinePath }}" fill="none" stroke="#2563eb" stroke-width="2.8" stroke-linecap="round" />
            @endif
            @foreach($lineCoords as $pt)
                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#fff" stroke="#2563eb" stroke-width="2.4"
                        data-tip="{{ $pt['label'] }} Sales: {{ $fmt($pt['amount']) }}" />
                <text x="{{ $pt['x'] }}" y="166" text-anchor="middle" font-size="9.5" fill="currentColor" opacity="0.65">{{ $pt['label'] }}</text>
            @endforeach
        </svg>
    </x-ui.card>

    {{-- Donut Chart: Financial Breakdown --}}
    <x-ui.card class="col-3" title="Financial Breakdown" subtitle="Monthly share (Donut)">
        <div style="position:relative;width:132px;height:132px;margin:0 auto 0.75rem;">
            <svg viewBox="0 0 100 100" style="width:100%;height:100%;transform:rotate(-90deg);" role="img" aria-label="Financial Breakdown Donut Chart">
                <circle cx="50" cy="50" r="{{ $radius }}" fill="none" stroke="currentColor" stroke-opacity="0.09" stroke-width="12" />
                @foreach($segments as $seg)
                    @php
                        $ratio = max(0, $seg['value']) / $donutSum;
                        $dash = round($ratio * $circ, 2);
                    @endphp
                    <circle
                        cx="50" cy="50" r="{{ $radius }}"
                        fill="none"
                        stroke="{{ $seg['color'] }}"
                        stroke-width="12"
                        stroke-dasharray="{{ $dash }} {{ round($circ, 2) }}"
                        stroke-dashoffset="{{ round(-$offset, 2) }}"
                    />
                    @php $offset += $dash; @endphp
                @endforeach
            </svg>
            <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;">
                <span style="font-size:0.65rem;color:var(--text-muted);">Month Sale</span>
                <span class="font-display tabular-nums" style="font-size:0.78rem;font-weight:700;">{{ $fmt($overview['monthly']['sale_net']) }}</span>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;gap:0.35rem;font-size:0.73rem;">
            @foreach($segments as $seg)
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="display:inline-flex;align-items:center;gap:0.4rem;color:var(--text-body);">
                        <span style="width:8px;height:8px;border-radius:9999px;background:{{ $seg['color'] }};display:inline-block;"></span>
                        {{ $seg['label'] }}
                    </span>
                    <strong class="tabular-nums">{{ $fmt($seg['value']) }}</strong>
                </div>
            @endforeach
        </div>
    </x-ui.card>
</section>

{{-- Row 3: Expiry List | Low Stock Alert --}}
<section class="grid-charts">
    <x-ui.card class="col-6" title="Expiry List" bodyClass="">
        <x-slot:action>
            <a href="/inventory" style="display:inline-flex;align-items:center;gap:0.25rem;font-size:0.75rem;font-weight:600;color:var(--accent);">
                Open <x-ui.icon name="external" :size="13" />
            </a>
        </x-slot:action>
        @if(empty($overview['alert_lists']['expiry']))
            <x-ui.empty-state title="No expiry alerts" description="No batches expire within the next 90 days." />
        @else
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                    <tr><th>Product Name</th><th class="text-center">Qty</th><th class="text-right">Expiry Date</th></tr>
                    </thead>
                    <tbody>
                    @foreach($overview['alert_lists']['expiry'] as $b)
                        <tr>
                            <td style="font-weight:600;">{{ $b['product_name'] }}</td>
                            <td class="text-center tabular-nums">{{ $b['remaining_big_qty'] }}</td>
                            <td class="text-right"><x-ui.badge :tone="$b['status'] === 'expired' ? 'danger' : 'warning'">{{ $b['expiry_date'] }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    <x-ui.card class="col-6" title="Low Stock Alert" bodyClass="">
        <x-slot:action>
            <a href="/reports" style="display:inline-flex;align-items:center;gap:0.25rem;font-size:0.75rem;font-weight:600;color:var(--accent);">
                Open <x-ui.icon name="external" :size="13" />
            </a>
        </x-slot:action>
        @if(empty($overview['alert_lists']['low_stock']))
            <x-ui.empty-state title="All stocks sufficient" description="No products are currently below alert threshold." />
        @else
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                    <tr><th>Product Name</th><th class="text-center">Stock</th><th class="text-right">Supplier</th></tr>
                    </thead>
                    <tbody>
                    @foreach($overview['alert_lists']['low_stock'] as $item)
                        <tr>
                            <td style="font-weight:600;">{{ $item['name'] }}</td>
                            <td class="text-center"><x-ui.badge tone="danger">{{ $item['stock_big'] }} {{ $item['unit'] }}</x-ui.badge></td>
                            <td class="text-right">{{ $item['supplier'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</section>

{{-- Row 4: Recent Transactions --}}
<x-ui.card title="Recent Transactions">
    <x-slot:action>
        <a href="/sales" style="display:inline-flex;align-items:center;gap:0.25rem;font-size:0.75rem;font-weight:600;color:var(--accent);">
            View All <x-ui.icon name="external" :size="13" />
        </a>
    </x-slot:action>
    @if(empty($recentSales))
        <x-ui.empty-state title="No transactions yet" description="Completed sales will appear here." />
    @else
        <div class="erp-table-wrap">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Invoice No</th><th>Date</th><th>Customer</th><th class="text-center">Items</th>
                    <th class="text-right">Amount</th><th class="text-center">Channel</th><th class="text-right">Action</th>
                </tr>
                </thead>
                <tbody>
                @foreach($recentSales as $sale)
                    <tr>
                        <td style="font-family:monospace;font-weight:600;">{{ $sale['invoice_no'] }}</td>
                        <td>{{ $sale['date'] }}</td>
                        <td>{{ $sale['customer_name'] }}</td>
                        <td class="text-center tabular-nums">{{ $sale['items_count'] }}</td>
                        <td class="text-right tabular-nums" style="font-weight:700;">{{ $fmt($sale['grand_total']) }}</td>
                        <td class="text-center"><x-ui.badge :tone="$sale['sale_channel'] === 'pos' ? 'success' : 'info'">{{ strtoupper($sale['sale_channel']) }}</x-ui.badge></td>
                        <td class="text-right">
                            <button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-view-sale="{{ $sale['invoice_no'] }}">View</button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-ui.card>

<x-ui.modal id="dash-receipt-modal" title="Transaction Details" subtitle="Invoice summary">
    <div id="dash-receipt-body" style="font-size:0.78rem;"></div>
</x-ui.modal>

<div id="dash-chart-tooltip" class="chart-tooltip"></div>

@push('scripts')
<script>
(() => {
    const tip = document.getElementById('dash-chart-tooltip');
    document.querySelectorAll('[data-tip]').forEach((el) => {
        el.addEventListener('mouseenter', (e) => {
            if (!tip) return;
            tip.textContent = el.getAttribute('data-tip');
            tip.style.display = 'block';
        });
        el.addEventListener('mousemove', (e) => {
            if (!tip) return;
            tip.style.left = `${e.clientX + 10}px`;
            tip.style.top = `${e.clientY - 28}px`;
        });
        el.addEventListener('mouseleave', () => {
            if (tip) tip.style.display = 'none';
        });
    });

    document.querySelectorAll('[data-view-sale]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const inv = btn.getAttribute('data-view-sale');
            const body = document.getElementById('dash-receipt-body');
            body.innerHTML = '<p>Loading receipt...</p>';
            ERP.openModal('dash-receipt-modal');
            try {
                const res = await ERP.api(`/api/v1/sales/by-invoice/${encodeURIComponent(inv)}`);
                const s = res.data;
                body.innerHTML = `
                    <p style="margin:0 0 0.5rem;"><strong>${ERP.esc(s.invoice_no)}</strong> · ${ERP.esc(s.date)} · Customer: ${ERP.esc(s.customer?.name)}</p>
                    <div class="erp-table-wrap"><table class="erp-table">
                        <thead><tr><th>Medicine</th><th class="text-center">Box</th><th class="text-center">Pcs</th><th class="text-right">Subtotal</th></tr></thead>
                        <tbody>${s.items.map(i => `<tr><td>${ERP.esc(i.product_name)}</td><td class="text-center">${i.big_qty}</td><td class="text-center">${i.small_qty}</td><td class="text-right tabular-nums">${ERP.money(i.subtotal)}</td></tr>`).join('')}</tbody>
                    </table></div>
                    <p style="margin:0.65rem 0 0;text-align:right;font-weight:700;">Total: ${ERP.money(s.grand_total)}</p>
                `;
            } catch (err) {
                body.innerHTML = ERP.errorStateHtml('Unable to load receipt', ERP.firstError(err));
            }
        });
    });
})();
</script>
@endpush
</x-layouts.erp>
