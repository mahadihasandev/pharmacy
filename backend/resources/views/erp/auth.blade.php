<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In | Infinite Pharma ERP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>
    <script>
        if (localStorage.getItem('erp-theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="stylesheet" href="{{ asset('erp/erp.css') }}?v={{ @filemtime(public_path('erp/erp.css')) ?: 1 }}">
</head>
<body>
<div id="erp-nav-progress" class="erp-nav-progress" aria-hidden="true"></div>
<div class="erp-auth-shell">
    <div class="erp-auth-card" style="display:flex;flex-direction:column;gap:0.75rem;">
        <div style="display:flex;justify-content:flex-end;">
            <button type="button" id="erp-theme-btn" class="erp-quick-pill" aria-label="Toggle color theme">
                <x-ui.icon name="moon" :size="14" />
                <span id="erp-theme-label">Dark</span>
            </button>
        </div>

        <x-ui.card>
            <div style="display:flex;align-items:center;gap:0.65rem;margin-bottom:1.15rem;">
                <div class="erp-brand-mark" style="width:2.3rem;height:2.3rem;">
                    <x-ui.icon name="pill" :size="20" />
                </div>
                <div>
                    <h1 style="margin:0;font-size:1rem;font-weight:700;">Infinite Pharma</h1>
                    <p class="font-small" style="margin:0;font-size:0.75rem;color:var(--text-muted);">Pharmacy Inventory, POS &amp; Double-Entry Accounting</p>
                </div>
            </div>

            <div class="erp-segmented" style="margin-bottom:1rem;">
                <button type="button" class="erp-seg-btn active" data-auth-mode="login">Sign In</button>
                <button type="button" class="erp-seg-btn" data-auth-mode="register">Create Account</button>
            </div>

            <form id="erp-auth-form" novalidate style="display:flex;flex-direction:column;gap:0.75rem;">
                <div id="auth-name-wrap" class="erp-field-group hidden">
                    <label for="auth-name" class="erp-label">Full Name</label>
                    <input id="auth-name" type="text" class="erp-input" placeholder="Dr. Alex Rivera">
                </div>

                <div class="erp-field-group">
                    <label for="auth-email" class="erp-label">Work Email</label>
                    <input id="auth-email" type="email" class="erp-input" placeholder="pharmacist@pharmacy.local" required>
                </div>

                <div class="erp-field-group">
                    <label for="auth-password" class="erp-label">Password</label>
                    <input id="auth-password" type="password" class="erp-input" placeholder="Minimum 8 characters" required>
                </div>

                <div id="auth-confirm-wrap" class="erp-field-group hidden">
                    <label for="auth-confirm" class="erp-label">Confirm Password</label>
                    <input id="auth-confirm" type="password" class="erp-input" placeholder="Repeat password">
                </div>

                <p id="auth-error-msg" class="erp-field-error hidden" role="alert"></p>

                <button type="submit" id="auth-submit-btn" class="erp-btn erp-btn-primary" style="width:100%;padding:0.55rem 1rem;">
                    Sign In to ERP
                </button>
            </form>

            <div id="auth-demo-box" style="margin-top:1rem;padding:0.65rem;border-radius:0.65rem;background:var(--bg-subtle);border:1px solid var(--border-color);">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;">
                    <span class="font-small" style="font-size:0.75rem;font-weight:700;">Demo Admin</span>
                    <button type="button" id="auth-fill-demo" class="erp-btn erp-btn-outline erp-btn-xs">Fill credentials</button>
                </div>
                <p style="margin:0.25rem 0 0;font-family:monospace;font-size:0.72rem;color:var(--text-muted);">
                    pharmacist@pharmacy.local / Password123!
                </p>
            </div>
        </x-ui.card>
    </div>
</div>

<div id="erp-toast-root" class="erp-toast-root" aria-live="polite"></div>
<script src="{{ asset('erp/erp.js') }}?v={{ @filemtime(public_path('erp/erp.js')) ?: 1 }}"></script>
<script>
(() => {
    let mode = 'login';
    const form = document.getElementById('erp-auth-form');
    const errEl = document.getElementById('auth-error-msg');
    const submitBtn = document.getElementById('auth-submit-btn');

    document.querySelectorAll('[data-auth-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            mode = btn.getAttribute('data-auth-mode');
            document.querySelectorAll('[data-auth-mode]').forEach((b) =>
                b.classList.toggle('active', b === btn)
            );
            document.getElementById('auth-name-wrap').classList.toggle('hidden', mode !== 'register');
            document.getElementById('auth-confirm-wrap').classList.toggle('hidden', mode !== 'register');
            document.getElementById('auth-demo-box').classList.toggle('hidden', mode !== 'login');
            submitBtn.textContent = mode === 'login' ? 'Sign In to ERP' : 'Register Pharmacist';
            errEl.classList.add('hidden');
        });
    });

    document.getElementById('auth-fill-demo')?.addEventListener('click', () => {
        document.getElementById('auth-email').value = 'pharmacist@pharmacy.local';
        document.getElementById('auth-password').value = 'Password123!';
        ERP.toast('Demo credentials filled.', 'info');
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        errEl.classList.add('hidden');
        await ERP.withLoading(submitBtn, async () => {
            try {
                const payload = mode === 'login'
                    ? {
                        email: document.getElementById('auth-email').value,
                        password: document.getElementById('auth-password').value,
                      }
                    : {
                        name: document.getElementById('auth-name').value,
                        email: document.getElementById('auth-email').value,
                        password: document.getElementById('auth-password').value,
                        password_confirmation: document.getElementById('auth-confirm').value,
                      };

                await ERP.api(mode === 'login' ? '/session/login' : '/session/register', {
                    method: 'POST',
                    body: payload,
                });
                ERP.startNavProgress();
                window.location.reload();
            } catch (err) {
                const msg = ERP.firstError(err, 'Authentication failed.');
                errEl.textContent = msg;
                errEl.classList.remove('hidden');
                ERP.toast(msg, 'error');
            }
        }, mode === 'login' ? 'Signing in...' : 'Creating account...');
    });
})();
</script>
</body>
</html>
