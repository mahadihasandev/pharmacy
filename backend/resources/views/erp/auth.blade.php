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
    <div class="erp-auth-bg" aria-hidden="true">
        {{-- Top-left: Molecular hexagons & pharmacy cross --}}
        <svg class="erp-auth-motif erp-auth-motif--tl" viewBox="0 0 280 240" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <polygon points="76,40 103.7,56 103.7,88 76,104 48.3,88 48.3,56" />
            <circle cx="76" cy="72" r="17" stroke-dasharray="4 4" stroke-opacity="0.7" />
            <polygon points="131.4,40 159.1,56 159.1,88 131.4,104 103.7,88 103.7,56" />
            <polygon points="103.7,88 131.4,104 131.4,136 103.7,152 76,136 76,104" />
            <path d="M159.1 56 L184 42 M48.3 88 L24 102 M103.7 152 V178" />
            <circle cx="187" cy="40" r="3.2" fill="currentColor" fill-opacity="0.35" />
            <circle cx="21" cy="104" r="3.2" fill="currentColor" fill-opacity="0.35" />
            <circle cx="103.7" cy="181.5" r="3.2" fill="currentColor" fill-opacity="0.35" />
            <rect x="186" y="84" width="44" height="44" rx="11" fill="currentColor" fill-opacity="0.08" />
            <path d="M208 96 V116 M198 106 H218" stroke-width="2.2" />
        </svg>

        {{-- Top-right: Angled capsule, scored tablet & clinical pulse --}}
        <svg class="erp-auth-motif erp-auth-motif--tr" viewBox="0 0 280 230" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <g transform="rotate(-35 175 84)">
                <path d="M151 68 H175 V100 H151 A16 16 0 0 1 151 68 Z" fill="currentColor" fill-opacity="0.16" stroke="none" />
                <rect x="135" y="68" width="80" height="32" rx="16" />
                <line x1="175" y1="68" x2="175" y2="100" />
                <path d="M148 77 H164" stroke-opacity="0.65" />
            </g>
            <circle cx="96" cy="126" r="18" />
            <circle cx="96" cy="126" r="13.5" stroke-opacity="0.45" />
            <line x1="85" y1="115" x2="107" y2="137" />
            <path d="M28 184 H104 L115 184 L124 162 L135 200 L146 170 L155 184 H256" stroke-opacity="0.7" />
            <circle cx="124" cy="162" r="2.6" fill="currentColor" fill-opacity="0.45" />
        </svg>

        {{-- Mid-left (desktop): Pharmacy plus & mini capsule --}}
        <svg class="erp-auth-motif erp-auth-motif--ml" viewBox="0 0 110 150" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <path d="M46 18 H64 V36 H82 V54 H64 V72 H46 V54 H28 V36 H46 Z" fill="currentColor" fill-opacity="0.08" />
            <g transform="rotate(30 55 114)">
                <rect x="31" y="104" width="48" height="20" rx="10" />
                <line x1="55" y1="104" x2="55" y2="124" />
            </g>
        </svg>

        {{-- Mid-right (desktop): Tablet blister strip --}}
        <svg class="erp-auth-motif erp-auth-motif--mr" viewBox="0 0 110 150" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <rect x="20" y="18" width="70" height="106" rx="12" fill="currentColor" fill-opacity="0.05" />
            <circle cx="41" cy="42" r="9.5" />
            <circle cx="69" cy="42" r="9.5" />
            <circle cx="41" cy="71" r="9.5" fill="currentColor" fill-opacity="0.14" />
            <circle cx="69" cy="71" r="9.5" />
            <circle cx="41" cy="100" r="9.5" />
            <circle cx="69" cy="100" r="9.5" fill="currentColor" fill-opacity="0.14" />
            <line x1="35" y1="42" x2="47" y2="42" stroke-opacity="0.55" />
            <line x1="63" y1="71" x2="75" y2="71" stroke-opacity="0.55" />
            <line x1="35" y1="100" x2="47" y2="100" stroke-opacity="0.55" />
        </svg>

        {{-- Bottom-left: Medicine bottle & Rx symbol --}}
        <svg class="erp-auth-motif erp-auth-motif--bl" viewBox="0 0 270 230" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <rect x="55" y="68" width="40" height="14" rx="4" />
            <path d="M64 68 V82 M75 68 V82 M86 68 V82" stroke-opacity="0.45" />
            <path d="M61 82 V92 M89 82 V92" />
            <rect x="44" y="92" width="62" height="92" rx="12" />
            <rect x="52" y="112" width="46" height="46" rx="5" fill="currentColor" fill-opacity="0.08" />
            <path d="M75 123 V139 M67 131 H83" stroke-width="1.9" />
            <line x1="61" y1="149" x2="89" y2="149" stroke-opacity="0.55" />
            <path d="M142 162 V108 H164 C177 108 184 115 184 125 C184 135 177 142 164 142 H142" stroke-width="2" />
            <path d="M159 142 L198 184 M198 152 L169 184" stroke-width="2" />
            <circle cx="222" cy="116" r="10.5" />
            <line x1="215" y1="116" x2="229" y2="116" stroke-opacity="0.6" />
        </svg>

        {{-- Bottom-right: Apothecary mortar & pestle + molecular nodes --}}
        <svg class="erp-auth-motif erp-auth-motif--br" viewBox="0 0 280 230" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
            <path d="M161 122 L188 78 A9 9 0 0 1 203 87 L180 122" fill="currentColor" fill-opacity="0.1" />
            <rect x="96" y="122" width="98" height="12" rx="6" />
            <path d="M104 134 C104 169 121 185 145 185 C169 185 186 169 186 134" />
            <path d="M124 185 L118 197 H172 L166 185" />
            <path d="M145 149 V167 M136 158 H154" stroke-width="1.8" stroke-opacity="0.75" />
            <g transform="rotate(28 54 152)">
                <rect x="33" y="143" width="42" height="18" rx="9" />
                <line x1="54" y1="143" x2="54" y2="161" />
            </g>
            <path d="M214 148 L236 136 L252 152 M236 136 V114" stroke-opacity="0.65" />
            <circle cx="212" cy="149" r="3" fill="currentColor" fill-opacity="0.35" />
            <circle cx="236" cy="111" r="3" fill="currentColor" fill-opacity="0.35" />
            <circle cx="254" cy="154" r="3" fill="currentColor" fill-opacity="0.35" />
        </svg>
    </div>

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
                try { sessionStorage.removeItem('erp_logged_out'); } catch {}
                ERP.startNavProgress();
                window.location.replace(window.location.pathname + window.location.search);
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
