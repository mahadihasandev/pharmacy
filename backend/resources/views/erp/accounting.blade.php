<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Double-Entry Accounting & Statements" subtitle="4-tier Chart of Accounts, balanced vouchers, Trial Balance, Income Statement, and Balance Sheet" icon="book-open" />

<x-ui.tabs id="acc-tabs" :options="[
    ['key' => 'coa', 'label' => 'Chart of Accounts'],
    ['key' => 'vouchers', 'label' => 'Vouchers'],
    ['key' => 'trial', 'label' => 'Trial Balance'],
    ['key' => 'income', 'label' => 'Income Statement'],
    ['key' => 'balance', 'label' => 'Balance Sheet'],
    ['key' => 'ledger', 'label' => 'Account Ledger'],
]" />

<div data-tab-panel="coa" id="acc-coa-box"></div>

<div data-tab-panel="vouchers" class="hidden" style="display:flex;flex-direction:column;gap:0.9rem;">
    <x-ui.card title="Post Double-Entry Voucher">
        <x-slot:action><button type="button" id="v-add-line" class="erp-btn erp-btn-outline erp-btn-xs">+ Add Entry</button></x-slot:action>
        <form id="v-form" style="display:flex;flex-direction:column;gap:0.75rem;">
            <div class="grid-3">
                <div class="erp-field-group"><label class="erp-label">Voucher Type</label><select id="v-type" class="erp-select"><option value="other_payment">Expense / Payment</option><option value="receipt">Other Receipt</option><option value="journal">Journal Voucher</option></select></div>
                <div class="erp-field-group"><label class="erp-label">Date</label><input id="v-date" type="date" class="erp-input" required></div>
                <div class="erp-field-group"><label class="erp-label">Reference</label><input id="v-ref" class="erp-input" placeholder="REF-001"></div>
            </div>
            <div class="erp-field-group"><label class="erp-label">Narration *</label><input id="v-narration" class="erp-input" required placeholder="Voucher description..."></div>
            <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Account</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th></th></tr></thead><tbody id="v-lines-body"></tbody></table></div>
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <span id="v-balance-status" class="font-small" style="font-size:0.76rem;font-weight:600;">DR ৳ 0.00 / CR ৳ 0.00</span>
                <button type="submit" id="v-submit-btn" class="erp-btn erp-btn-primary">Post Voucher</button>
            </div>
        </form>
    </x-ui.card>
    <x-ui.card title="Posted Vouchers"><div id="v-list-box"></div></x-ui.card>
</div>

<div data-tab-panel="trial" class="hidden" id="acc-trial-box"></div>
<div data-tab-panel="income" class="hidden" id="acc-income-box"></div>
<div data-tab-panel="balance" class="hidden" id="acc-balance-box"></div>

<div data-tab-panel="ledger" class="hidden" style="display:flex;flex-direction:column;gap:0.75rem;">
    <select id="acc-led-sel" class="erp-select" style="max-width:22rem;"></select>
    <div id="acc-led-box"></div>
</div>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    let accounts = [], vLines = [];
    const loaded = { vouchers: false, trial: false, income: false, balance: false, ledger: false };
    document.getElementById('v-date').value = ERP.todayIso();

    const renderVoucherLines = () => {
        const accOpts = (sel) => accounts.map(a => `<option value="${a.id}" ${a.id === sel ? 'selected' : ''}>${ERP.esc(a.code)} · ${ERP.esc(a.name)}</option>`).join('');
        document.getElementById('v-lines-body').innerHTML = vLines.map((l, idx) => `<tr>
            <td><select data-vl="${idx}" data-k="account_id" class="erp-select">${accOpts(l.account_id)}</select></td>
            <td class="text-right"><input type="number" min="0" step="0.01" data-vl="${idx}" data-k="debit" value="${l.debit}" class="erp-input" style="width:7rem;text-align:right;"></td>
            <td class="text-right"><input type="number" min="0" step="0.01" data-vl="${idx}" data-k="credit" value="${l.credit}" class="erp-input" style="width:7rem;text-align:right;"></td>
            <td class="text-right"><button type="button" data-vl-del="${idx}" class="erp-btn erp-btn-ghost erp-btn-xs" style="color:#e11d48;">✕</button></td>
        </tr>`).join('');

        const recalc = () => {
            const dr = vLines.reduce((s, x) => s + Number(x.debit || 0), 0);
            const cr = vLines.reduce((s, x) => s + Number(x.credit || 0), 0);
            const bal = dr > 0 && Math.abs(dr - cr) < 0.01;
            const st = document.getElementById('v-balance-status');
            st.textContent = `DR ${ERP.money(dr)} / CR ${ERP.money(cr)} ${bal ? '(Balanced)' : '(Unbalanced)'}`;
            st.style.color = bal ? '#047857' : '#e11d48';
            document.getElementById('v-submit-btn').disabled = !bal;
        };

        document.querySelectorAll('[data-vl]').forEach(el => {
            el.addEventListener('input', () => {
                const idx = Number(el.getAttribute('data-vl'));
                const k = el.getAttribute('data-k');
                vLines[idx][k] = Number(el.value || 0);
                recalc();
            });
        });
        document.querySelectorAll('[data-vl-del]').forEach(btn => {
            btn.addEventListener('click', () => {
                if (vLines.length <= 2) return;
                vLines.splice(Number(btn.getAttribute('data-vl-del')), 1);
                renderVoucherLines();
            });
        });
        recalc();
    };

    const hydrateBase = (coaData, accData) => {
        accounts = accData || [];
        if (!vLines.length && accounts.length) {
            vLines = [{ account_id: accounts[0].id, debit: 0, credit: 0 }, { account_id: accounts[0].id, debit: 0, credit: 0 }];
        }
        renderVoucherLines();
        document.getElementById('acc-led-sel').innerHTML = accounts.map(a => `<option value="${a.id}">${ERP.esc(a.code)} · ${ERP.esc(a.name)}</option>`).join('');
        document.getElementById('acc-coa-box').innerHTML = `<div class="grid-2">${(coaData || []).map(g => `
            <div class="erp-card">
                <div class="erp-card-head"><h3 class="erp-card-title">${ERP.esc(g.name)}</h3><span class="erp-badge tone-info">${ERP.esc(g.balance_type)}</span></div>
                <div class="erp-card-body">${g.controls.map(c => `<p class="font-small" style="margin:0.4rem 0 0.2rem;font-size:0.75rem;font-weight:700;">${ERP.esc(c.name)}</p>${c.subsidiaries.map(s => `<ul class="font-small" style="margin:0 0 0.35rem 1rem;padding:0;font-size:0.74rem;">${s.accounts.map(a => `<li><span style="font-family:monospace;">${ERP.esc(a.code)}</span> ${ERP.esc(a.name)} — <strong>${ERP.money(a.balance)}</strong></li>`).join('')}</ul>`).join('')}`).join('')}</div>
            </div>`).join('')}</div>`;
    };

    const loadVouchers = async () => {
        loaded.vouchers = true;
        const box = document.getElementById('v-list-box');
        box.innerHTML = ERP.skeletonTable(4, 5);
        try {
            const vRes = await ERP.api('/api/v1/accounting/vouchers');
            const vRows = vRes.data || [];
            box.innerHTML = !vRows.length ? ERP.emptyStateHtml('No vouchers') : `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Voucher No</th><th>Type</th><th>Date</th><th>Narration</th><th class="text-right">Amount</th></tr></thead><tbody>${vRows.map(v => `<tr><td style="font-family:monospace;font-weight:600;">${ERP.esc(v.invoice_no)}</td><td><span class="erp-badge tone-info">${ERP.esc(v.voucher_type)}</span></td><td>${ERP.esc(v.date)}</td><td>${ERP.esc(v.narration || '-')}</td><td class="text-right tabular-nums">${ERP.money(v.total_amount)}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load vouchers', ERP.firstError(err));
        }
    };

    const loadTrial = async () => {
        loaded.trial = true;
        const box = document.getElementById('acc-trial-box');
        box.innerHTML = ERP.skeletonTable(5, 5);
        try {
            const tb = (await ERP.api('/api/v1/accounting/trial-balance')).data;
            const balanced = Math.abs(Number(tb.total_debit) - Number(tb.total_credit)) < 0.01;
            box.innerHTML = `<div class="erp-card"><div class="erp-card-head"><h3 class="erp-card-title">Trial Balance Total: DR ${ERP.money(tb.total_debit)} | CR ${ERP.money(tb.total_credit)}</h3><span class="erp-badge ${balanced ? 'tone-success' : 'tone-danger'}">${balanced ? 'Balanced' : 'Mismatch'}</span></div><div class="erp-card-body"><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Code</th><th>Account</th><th>Group</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead><tbody>${tb.rows.map(r => `<tr><td style="font-family:monospace;">${ERP.esc(r.code)}</td><td>${ERP.esc(r.name)}</td><td>${ERP.esc(r.group)}</td><td class="text-right tabular-nums">${ERP.money(r.debit)}</td><td class="text-right tabular-nums">${ERP.money(r.credit)}</td></tr>`).join('')}</tbody></table></div></div></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load trial balance', ERP.firstError(err));
        }
    };

    const loadIncome = async () => {
        loaded.income = true;
        const box = document.getElementById('acc-income-box');
        box.innerHTML = ERP.skeletonTable(5, 2);
        try {
            const inc = (await ERP.api('/api/v1/accounting/income-statement')).data;
            box.innerHTML = `<div class="erp-card"><div class="erp-card-head"><h3 class="erp-card-title">Income Statement</h3></div><div class="erp-card-body"><div class="erp-table-wrap"><table class="erp-table"><tbody>${inc.lines.map(l => `<tr><td style="font-weight:${l.type === 'total' || l.type === 'subtotal' ? 700 : 500};">${ERP.esc(l.label)}</td><td class="text-right tabular-nums" style="font-weight:700;">${ERP.money(l.amount)}</td></tr>`).join('')}<tr><td><strong>Net Profit / (Loss)</strong></td><td class="text-right tabular-nums"><strong>${ERP.money(inc.net_profit)}</strong></td></tr></tbody></table></div></div></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load income statement', ERP.firstError(err));
        }
    };

    const loadBalance = async () => {
        loaded.balance = true;
        const box = document.getElementById('acc-balance-box');
        box.innerHTML = ERP.skeletonTable(5, 2);
        try {
            const bs = (await ERP.api('/api/v1/accounting/balance-sheet')).data;
            box.innerHTML = `<div class="grid-2">
                <div class="erp-card"><div class="erp-card-head"><h3 class="erp-card-title">Assets (${ERP.money(bs.total_assets)})</h3></div><div class="erp-card-body"><div class="erp-table-wrap"><table class="erp-table"><tbody>${bs.assets.map(a => `<tr><td>${ERP.esc(a.name)}</td><td class="text-right tabular-nums">${ERP.money(a.balance)}</td></tr>`).join('')}</tbody></table></div></div></div>
                <div class="erp-card"><div class="erp-card-head"><h3 class="erp-card-title">Liabilities &amp; Owners Equity (${ERP.money(bs.total_liabilities_and_equity)})</h3></div><div class="erp-card-body"><div class="erp-table-wrap"><table class="erp-table"><tbody>${[...bs.liabilities, ...bs.equity].map(l => `<tr><td>${ERP.esc(l.name)}</td><td class="text-right tabular-nums">${ERP.money(l.balance)}</td></tr>`).join('')}</tbody></table></div></div></div>
            </div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load balance sheet', ERP.firstError(err));
        }
    };

    const loadLedger = async (id) => {
        loaded.ledger = true;
        const box = document.getElementById('acc-led-box');
        box.innerHTML = ERP.skeletonTable(5, 6);
        try {
            const res = await ERP.api(`/api/v1/accounting/account-ledger?account_id=${id}`);
            const d = res.data;
            if (!d || !d.rows.length) {
                box.innerHTML = ERP.emptyStateHtml('No entries for this ledger');
                return;
            }
            box.innerHTML = `<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Date</th><th>Voucher</th><th>Narration</th><th class="text-right">Dr.</th><th class="text-right">Cr.</th><th class="text-right">Balance</th></tr></thead><tbody>${d.rows.map(r => `<tr><td>${ERP.esc(r.date)}</td><td style="font-family:monospace;">${ERP.esc(r.voucher_no)}</td><td>${ERP.esc(r.narration || '-')}</td><td class="text-right tabular-nums">${ERP.money(r.debit)}</td><td class="text-right tabular-nums">${ERP.money(r.credit)}</td><td class="text-right tabular-nums"><strong>${ERP.money(r.balance)}</strong></td></tr>`).join('')}</tbody></table></div>`;
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load account ledger', ERP.firstError(err));
        }
    };

    const loadAll = async () => {
        Object.keys(loaded).forEach(k => { loaded[k] = false; });
        document.getElementById('acc-coa-box').innerHTML = ERP.skeletonTable(5, 3);
        try {
            const [coaRes, accRes] = await Promise.all([
                ERP.api('/api/v1/accounting/coa'),
                ERP.api('/api/v1/accounting/accounts'),
            ]);
            hydrateBase(coaRes.data, accRes.data);
            loadVouchers();
        } catch (err) {
            ERP.toast(ERP.firstError(err), 'error');
        }
    };

    document.getElementById('acc-led-sel').addEventListener('change', (e) => loadLedger(e.target.value));
    document.getElementById('v-add-line').addEventListener('click', () => {
        vLines.push({ account_id: accounts[0]?.id || 1, debit: 0, credit: 0 });
        renderVoucherLines();
    });

    document.getElementById('v-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('v-submit-btn');
        await ERP.withLoading(btn, async () => {
            try {
                const res = await ERP.api('/api/v1/accounting/vouchers', {
                    method: 'POST',
                    body: {
                        voucher_type: document.getElementById('v-type').value,
                        date: document.getElementById('v-date').value,
                        reference: document.getElementById('v-ref').value || undefined,
                        narration: document.getElementById('v-narration').value,
                        entries: vLines,
                    },
                });
                ERP.toast(res.message);
                document.getElementById('v-narration').value = '';
                document.getElementById('v-ref').value = '';
                vLines = accounts.length ? [{ account_id: accounts[0].id, debit: 0, credit: 0 }, { account_id: accounts[0].id, debit: 0, credit: 0 }] : [];
                loadAll();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Posting...');
    });

    if (PAGE_INIT) {
        hydrateBase(PAGE_INIT.coa, PAGE_INIT.accounts);
    } else {
        loadAll();
    }

    ERP.initTabs('#acc-tabs', (tab) => {
        if (tab === 'vouchers' && !loaded.vouchers) loadVouchers();
        if (tab === 'trial' && !loaded.trial) loadTrial();
        if (tab === 'income' && !loaded.income) loadIncome();
        if (tab === 'balance' && !loaded.balance) loadBalance();
        if (tab === 'ledger' && !loaded.ledger && accounts[0]) loadLedger(accounts[0].id);
    });
})();
</script>
@endpush
</x-layouts.erp>
