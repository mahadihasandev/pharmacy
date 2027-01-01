<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
<x-ui.page-header title="Employee Accounts & Permissions" subtitle="Create staff accounts, assign designations, and control exact module visibility" icon="shield-check">
    <x-slot:actions>
        <button type="button" id="emp-new-btn" class="erp-btn erp-btn-primary erp-btn-sm">+ New Employee Account</button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.banner tone="info">
    Only <strong>Admin</strong> accounts can access this section and view all modules. Non-admin employees only see the sidebar sections and API endpoints explicitly granted below.
</x-ui.banner>

<div id="emp-table-box"></div>

<x-ui.modal id="emp-modal" title="Create Employee Account" subtitle="Assign role, designation, and granular module access.">
    <form id="emp-form" novalidate style="display:flex;flex-direction:column;gap:0.8rem;">
        <input type="hidden" id="em-id">
        <div class="grid-2">
            <div class="erp-field-group"><label for="emp-name" class="erp-label">Full Name *</label><input id="emp-name" class="erp-input" placeholder="Tariq Hasan" required></div>
            <div class="erp-field-group"><label for="emp-email" class="erp-label">Work Email *</label><input id="emp-email" type="email" class="erp-input" placeholder="tariq@pharmacy.local" required></div>
            <div class="erp-field-group"><label for="emp-password" class="erp-label">Password *</label><input id="emp-password" type="password" class="erp-input" placeholder="Min 8 chars, letters & numbers"></div>
            <div class="erp-field-group">
                <label for="emp-role" class="erp-label">System Role *</label>
                <select id="emp-role" class="erp-select">
                    <option value="cashier">Cashier</option>
                    <option value="pharmacist">Pharmacist</option>
                    <option value="accountant">Accountant</option>
                    <option value="admin">Admin (Full Access)</option>
                </select>
            </div>
            <div class="erp-field-group"><label for="emp-designation" class="erp-label">Designation *</label><select id="emp-designation" class="erp-select"></select></div>
            <div style="display:flex;align-items:flex-end;padding-bottom:0.3rem;">
                <label class="font-small" style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.76rem;cursor:pointer;">
                    <input type="checkbox" id="emp-active" checked> Account Active (allow sign in)
                </label>
            </div>
        </div>

        <div style="border:1px solid var(--border-color);border-radius:0.75rem;padding:0.75rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.55rem;">
                <strong class="font-small" style="font-size:0.76rem;">Module Permissions</strong>
                <div style="display:flex;gap:0.35rem;">
                    <button type="button" id="perm-select-all" class="erp-btn erp-btn-secondary erp-btn-xs">Select All</button>
                    <button type="button" id="perm-clear-all" class="erp-btn erp-btn-ghost erp-btn-xs">Clear</button>
                </div>
            </div>
            <div id="emp-perms-grid" class="grid-2" style="gap:0.45rem;"></div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:0.45rem;">
            <button type="button" class="erp-btn erp-btn-secondary" data-modal-close="emp-modal">Cancel</button>
            <button type="submit" id="emp-save-btn" class="erp-btn erp-btn-primary">Create Employee</button>
        </div>
    </form>
</x-ui.modal>

@push('scripts')
<script>
(() => {
    const ROLE_DEFAULTS = {
        admin: { desig: 'Owner / Managing Director', perms: null },
        pharmacist: { desig: 'Staff Pharmacist', perms: ['dashboard.view', 'pos.access', 'sales.manage', 'products.manage', 'inventory.manage'] },
        cashier: { desig: 'POS Cashier', perms: ['dashboard.view', 'pos.access'] },
        accountant: { desig: 'Accounts Officer', perms: ['dashboard.view', 'accounting.manage', 'parties.manage', 'reports.view'] },
    };

    const PAGE_INIT = @json($pageInit ?? null);
    let users = [], catalog = [], designations = [], selectedPerms = [];
    const currentUserId = {{ (int) $currentUser->id }};

    const renderPermsGrid = () => {
        const role = document.getElementById('emp-role').value;
        document.getElementById('emp-perms-grid').innerHTML = catalog.map(p => {
            const checked = role === 'admin' || selectedPerms.includes(p.key);
            return `<label class="font-small" style="display:flex;align-items:flex-start;gap:0.45rem;border:1px solid ${checked ? 'rgba(99,102,241,0.35)' : 'var(--border-color)'};background:${checked ? 'var(--bg-soft-blue)' : 'transparent'};border-radius:0.8rem;padding:0.5rem 0.6rem;font-size:0.74rem;cursor:${role === 'admin' ? 'default' : 'pointer'};">
                <input type="checkbox" data-perm-key="${ERP.esc(p.key)}" ${checked ? 'checked' : ''} ${role === 'admin' ? 'disabled' : ''} style="margin-top:0.15rem;">
                <div><strong>${ERP.esc(p.label)}</strong> <span class="font-small" style="font-size:0.65rem;color:var(--text-muted);">(${ERP.esc(p.group)})</span><br><span class="font-small" style="font-size:0.7rem;color:var(--text-muted);">${ERP.esc(p.description)}</span></div>
            </label>`;
        }).join('');

        document.querySelectorAll('[data-perm-key]').forEach(cb => {
            cb.addEventListener('change', () => {
                const k = cb.getAttribute('data-perm-key');
                selectedPerms = cb.checked ? [...new Set([...selectedPerms, k])] : selectedPerms.filter(x => x !== k);
                renderPermsGrid();
            });
        });
    };

    const renderDirectory = (data) => {
        const box = document.getElementById('emp-table-box');
        users = data?.users || [];
        catalog = data?.permissions_catalog || [];
        designations = data?.designations || [];
        document.getElementById('emp-designation').innerHTML = designations.map(d => `<option value="${ERP.esc(d)}">${ERP.esc(d)}</option>`).join('');

        box.innerHTML = `<div class="erp-table-wrap"><table class="erp-table">
            <thead><tr><th>Employee</th><th>Designation</th><th>Role</th><th>Module Permissions</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>${users.map(u => `<tr>
                <td><strong>${ERP.esc(u.name)}</strong><br><span class="font-small" style="font-size:0.72rem;color:var(--text-muted);">${ERP.esc(u.email)}</span></td>
                <td>${ERP.esc(u.designation)}</td>
                <td><span class="erp-badge ${u.role === 'admin' ? 'tone-accent' : 'tone-info'}">${ERP.esc(u.role)}</span></td>
                <td>${u.role === 'admin' ? '<span class="erp-badge tone-success">Full Access (All Modules)</span>' : (u.permissions || []).slice(0, 3).map(k => `<span class="erp-badge tone-neutral">${ERP.esc(catalog.find(c => c.key === k)?.label || k)}</span>`).join(' ') + ((u.permissions || []).length > 3 ? ` <span class="erp-badge tone-info">+${u.permissions.length - 3} more</span>` : '')}</td>
                <td><span class="erp-badge ${u.is_active ? 'tone-success' : 'tone-danger'}">${u.is_active ? 'Active' : 'Inactive'}</span></td>
                <td class="text-right">
                    <button type="button" class="erp-btn erp-btn-secondary erp-btn-xs" data-emp-edit="${u.id}">Edit</button>
                    ${u.id !== currentUserId ? `<button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-emp-del="${u.id}" style="color:#e11d48;">Delete</button>` : ''}
                </td>
            </tr>`).join('')}</tbody>
        </table></div>`;

        box.querySelectorAll('[data-emp-edit]').forEach(btn => {
            btn.addEventListener('click', () => openModal(users.find(x => x.id === Number(btn.getAttribute('data-emp-edit')))));
        });
        box.querySelectorAll('[data-emp-del]').forEach(btn => {
            btn.addEventListener('click', async () => {
                try {
                    const r = await ERP.api(`/api/v1/settings/users/${btn.getAttribute('data-emp-del')}`, { method: 'DELETE' });
                    ERP.toast(r.message);
                    loadDirectory();
                } catch (err) {
                    ERP.toast(ERP.firstError(err), 'error');
                }
            });
        });
    };

    const loadDirectory = async () => {
        const box = document.getElementById('emp-table-box');
        box.innerHTML = ERP.skeletonTable(5, 6);
        try {
            const res = await ERP.api('/api/v1/settings/users');
            renderDirectory(res.data || {});
        } catch (err) {
            box.innerHTML = ERP.errorStateHtml('Failed to load employee directory', ERP.firstError(err));
        }
    };

    const openModal = (u = null) => {
        document.getElementById('em-id').value = u ? u.id : '';
        document.getElementById('emp-modal-title').textContent = u ? `Edit Employee: ${u.name}` : 'Create Employee Account';
        document.getElementById('emp-save-btn').textContent = u ? 'Save Employee' : 'Create Employee';
        document.getElementById('emp-name').value = u ? u.name : '';
        document.getElementById('emp-email').value = u ? u.email : '';
        document.getElementById('emp-password').value = '';
        document.getElementById('emp-role').value = u ? u.role : 'cashier';
        document.getElementById('emp-designation').value = u ? u.designation : ROLE_DEFAULTS.cashier.desig;
        document.getElementById('emp-active').checked = u ? !!u.is_active : true;
        selectedPerms = u ? [...(u.permissions || [])] : [...ROLE_DEFAULTS.cashier.perms];
        renderPermsGrid();
        ERP.openModal('emp-modal');
    };

    document.getElementById('emp-new-btn').addEventListener('click', () => openModal(null));
    document.getElementById('emp-role').addEventListener('change', (e) => {
        const isEdit = !!document.getElementById('em-id').value;
        const role = e.target.value;
        if (!isEdit) {
            document.getElementById('emp-designation').value = ROLE_DEFAULTS[role].desig;
            selectedPerms = role === 'admin' ? catalog.map(c => c.key) : [...ROLE_DEFAULTS[role].perms];
        } else if (role === 'admin') {
            selectedPerms = catalog.map(c => c.key);
        }
        renderPermsGrid();
    });
    document.getElementById('perm-select-all').addEventListener('click', () => { selectedPerms = catalog.map(c => c.key); renderPermsGrid(); });
    document.getElementById('perm-clear-all').addEventListener('click', () => { selectedPerms = []; renderPermsGrid(); });

    document.getElementById('emp-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('emp-save-btn');
        const id = document.getElementById('em-id').value;
        const pw = document.getElementById('emp-password').value;
        const body = {
            name: document.getElementById('emp-name').value,
            email: document.getElementById('emp-email').value,
            role: document.getElementById('emp-role').value,
            designation: document.getElementById('emp-designation').value,
            is_active: document.getElementById('emp-active').checked,
            permissions: selectedPerms,
            ...(pw ? { password: pw } : {}),
        };
        await ERP.withLoading(btn, async () => {
            try {
                const res = id
                    ? await ERP.api(`/api/v1/settings/users/${id}`, { method: 'PUT', body })
                    : await ERP.api('/api/v1/settings/users', { method: 'POST', body });
                ERP.toast(res.message);
                ERP.closeModal('emp-modal');
                loadDirectory();
            } catch (err) {
                ERP.toast(ERP.firstError(err), 'error');
            }
        }, 'Saving...');
    });

    if (PAGE_INIT) {
        renderDirectory(PAGE_INIT);
    } else {
        loadDirectory();
    }
})();
</script>
@endpush
</x-layouts.erp>
