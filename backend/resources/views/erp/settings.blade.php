<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Settings & Profile" subtitle="Company details, tax identifiers, invoice notes, and password management" icon="settings">
    <x-slot:actions>
        @if($isAdmin)
            <a href="/accounts" class="erp-btn erp-btn-outline erp-btn-sm">Manage Employee Accounts</a>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@php
$tabs = $canManageSettings
    ? [['key' => 'company', 'label' => 'Company Profile'], ['key' => 'password', 'label' => 'Change Password']]
    : [['key' => 'password', 'label' => 'Change Password']];
@endphp

<x-ui.tabs id="set-tabs" :options="$tabs" />

@if($canManageSettings)
<div data-tab-panel="company">
    <x-ui.card title="Company Profile">
        <form id="comp-form" class="grid-2">
            <div class="erp-field-group"><label class="erp-label">Company Name *</label><input id="co-name" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Business Type</label><input id="co-type" class="erp-input"></div>
            <div class="erp-field-group"><label class="erp-label">Phone</label><input id="co-phone" class="erp-input"></div>
            <div class="erp-field-group"><label class="erp-label">Email</label><input id="co-email" class="erp-input"></div>
            <div class="erp-field-group"><label class="erp-label">Currency Symbol</label><input id="co-cur" class="erp-input"></div>
            <div class="erp-field-group"><label class="erp-label">VAT / BIN / TIN</label><input id="co-vat" class="erp-input"></div>
            <div class="erp-field-group" style="grid-column:span 2;"><label class="erp-label">Address</label><input id="co-addr" class="erp-input"></div>
            <div class="erp-field-group" style="grid-column:span 2;"><label class="erp-label">Receipt Note</label><input id="co-note" class="erp-input"></div>
            <div style="grid-column:span 2;display:flex;justify-content:flex-end;"><button type="submit" class="erp-btn erp-btn-primary">Save Settings</button></div>
        </form>
    </x-ui.card>
</div>
@endif

<div data-tab-panel="password" class="{{ $canManageSettings ? 'hidden' : '' }}">
    <x-ui.card title="Change Password" subtitle="Signed in as {{ $currentUser->name }} ({{ $currentUser->designation }})">
        <form id="pw-form" style="max-width:24rem;display:flex;flex-direction:column;gap:0.75rem;">
            <div class="erp-field-group"><label class="erp-label">Current Password *</label><input id="pw-cur" type="password" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">New Password *</label><input id="pw-new" type="password" class="erp-input" required></div>
            <div class="erp-field-group"><label class="erp-label">Confirm Password *</label><input id="pw-conf" type="password" class="erp-input" required></div>
            <div><button type="submit" class="erp-btn erp-btn-primary">Update Password</button></div>
        </form>
    </x-ui.card>
</div>

@push('scripts')
<script>
(() => {
    const PAGE_INIT = @json($pageInit ?? null);
    ERP.initTabs('#set-tabs');
    const canManage = {{ $canManageSettings ? 'true' : 'false' }};

    const hydrateCompany = (c) => {
        document.getElementById('co-name').value = c.name || '';
        document.getElementById('co-type').value = c.business_type || '';
        document.getElementById('co-phone').value = c.phone || '';
        document.getElementById('co-email').value = c.email || '';
        document.getElementById('co-cur').value = c.currency_symbol || '৳';
        document.getElementById('co-vat').value = c.vat_no || '';
        document.getElementById('co-addr').value = c.address || '';
        document.getElementById('co-note').value = c.sale_note || '';
    };

    if (canManage) {
        if (PAGE_INIT?.company) {
            hydrateCompany(PAGE_INIT.company);
        } else {
            ERP.api('/api/v1/settings/company').then(res => hydrateCompany(res.data || {})).catch(() => {});
        }

        document.getElementById('comp-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = e.submitter || e.target.querySelector('[type="submit"]');
            await ERP.withLoading(btn, async () => {
                try {
                    const res = await ERP.api('/api/v1/settings/company', {
                        method: 'PUT',
                        body: {
                            name: document.getElementById('co-name').value,
                            business_type: document.getElementById('co-type').value,
                            phone: document.getElementById('co-phone').value,
                            email: document.getElementById('co-email').value,
                            currency_symbol: document.getElementById('co-cur').value,
                            vat_no: document.getElementById('co-vat').value,
                            address: document.getElementById('co-addr').value,
                            sale_note: document.getElementById('co-note').value,
                        },
                    });
                    ERP.toast(res.message);
                } catch (err) {
                    ERP.toast(ERP.firstError(err), 'error');
                }
            }, 'Saving...');
        });
    }

    document.getElementById('pw-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        await ERP.withLoading(btn, async () => {
            try {
                const res = await ERP.api('/api/v1/auth/change-password', {
                    method: 'POST',
                    body: {
                        current_password: document.getElementById('pw-cur').value,
                        password: document.getElementById('pw-new').value,
                        password_confirmation: document.getElementById('pw-conf').value,
                    },
                });
                ERP.toast(res.message);
                e.target.reset();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Updating...');
    });
})();
</script>
@endpush
</x-layouts.erp>
