@props([
    'pageTitle' => 'Infinite Pharma',
    'companyName' => 'Infinite Pharma',
    'currency' => '৳',
    'currentUser',
    'navGroups' => [],
    'quickActions' => [],
    'currentPath' => '/',
])
@php
$parts = preg_split('/\s+/', trim($currentUser->name)) ?: ['U'];
$initials = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : mb_substr($parts[0], 1, 1)));
$todayLabel = now()->format('d M Y');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="erp-currency" content="{{ $currency }}">
    <title>{{ $pageTitle }} | {{ $companyName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>
    <script>
        if (localStorage.getItem('erp-theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
        try {
            if (sessionStorage.getItem('erp_logged_out') === '1') {
                document.documentElement.style.visibility = 'hidden';
            }
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="{{ asset('erp/erp.css') }}?v={{ @filemtime(public_path('erp/erp.css')) ?: 1 }}">
</head>
<body>
<div id="erp-nav-progress" class="erp-nav-progress" aria-hidden="true"></div>
<div class="erp-shell">
    <aside id="erp-desktop-sidebar" class="erp-sidebar desktop-sidebar">
        <div class="erp-sidebar-inner">
            <a href="/" class="erp-brand">
                <div class="erp-brand-mark"><x-ui.icon name="pill" :size="18" /></div>
                <div class="hide-on-collapse">
                    <div class="erp-brand-title">Infinite<span>Pharma</span></div>
                    <div class="erp-brand-sub">RxPMS Pharmacy ERP</div>
                </div>
            </a>

            <nav aria-label="Main navigation">
                @foreach($navGroups as $group)
                    <p class="erp-nav-section hide-on-collapse">{{ $group['section'] }}</p>
                    @foreach($group['items'] as $item)
                        @php $active = $currentPath === $item['href']; @endphp
                        <a
                            href="{{ $item['href'] }}"
                            class="erp-nav-link {{ $active ? 'active' : '' }}"
                            aria-current="{{ $active ? 'page' : 'false' }}"
                            title="{{ $item['label'] }}"
                        >
                            <x-ui.icon :name="$item['icon']" :size="16" />
                            <span class="hide-on-collapse">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                @endforeach
            </nav>

            <div class="erp-user-footer">
                <div class="erp-user-card">
                    <div class="erp-avatar">{{ $initials }}</div>
                    <div class="hide-on-collapse" style="min-width:0;flex:1;">
                        <p style="margin:0;font-size:0.75rem;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $currentUser->name }}</p>
                        <p style="margin:0;font-size:0.68rem;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $currentUser->designation ?: ucfirst($currentUser->role->value) }}</p>
                    </div>
                    <button type="button" data-erp-logout aria-label="Sign out" title="Sign out" class="erp-btn erp-btn-ghost erp-btn-xs">
                        <x-ui.icon name="log-out" :size="15" />
                    </button>
                </div>
            </div>
        </div>
    </aside>

    <div id="erp-mobile-drawer" class="erp-mobile-drawer">
        <div class="erp-mobile-backdrop"></div>
        <aside class="erp-sidebar">
            <div class="erp-sidebar-inner">
                <div style="display:flex;align-items:center;justify-content:space-between;padding-bottom:0.5rem;">
                    <a href="/" class="erp-brand" style="border:none;margin:0;padding:0;">
                        <div class="erp-brand-mark"><x-ui.icon name="pill" :size="18" /></div>
                        <div>
                            <div class="erp-brand-title">Infinite<span>Pharma</span></div>
                            <div class="erp-brand-sub">RxPMS Pharmacy ERP</div>
                        </div>
                    </a>
                    <button type="button" id="erp-mobile-close" class="erp-btn erp-btn-ghost erp-btn-xs" aria-label="Close mobile navigation">
                        <x-ui.icon name="x" :size="16" />
                    </button>
                </div>
                <nav aria-label="Mobile navigation">
                    @foreach($navGroups as $group)
                        <p class="erp-nav-section">{{ $group['section'] }}</p>
                        @foreach($group['items'] as $item)
                            @php $active = $currentPath === $item['href']; @endphp
                            <a href="{{ $item['href'] }}" class="erp-nav-link {{ $active ? 'active' : '' }}">
                                <x-ui.icon :name="$item['icon']" :size="16" />
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    @endforeach
                </nav>
                <div class="erp-user-footer">
                    <div class="erp-user-card">
                        <div class="erp-avatar">{{ $initials }}</div>
                        <div style="min-width:0;flex:1;">
                            <p style="margin:0;font-size:0.75rem;font-weight:700;">{{ $currentUser->name }}</p>
                            <p style="margin:0;font-size:0.68rem;color:var(--text-muted);">{{ $currentUser->designation ?: ucfirst($currentUser->role->value) }}</p>
                        </div>
                        <button type="button" data-erp-logout aria-label="Sign out mobile" class="erp-btn erp-btn-ghost erp-btn-xs">
                            <x-ui.icon name="log-out" :size="15" />
                        </button>
                    </div>
                </div>
            </div>
        </aside>
    </div>

    <div class="erp-content-wrap">
        <header class="erp-header" role="banner">
            <div class="erp-header-left">
                <button type="button" id="erp-mobile-open" class="erp-btn erp-btn-ghost erp-btn-xs erp-mobile-only" aria-label="Open mobile navigation" aria-expanded="false" aria-controls="erp-mobile-drawer">
                    <x-ui.icon name="menu" :size="18" />
                </button>
                <button type="button" id="erp-sidebar-toggle" class="erp-btn erp-btn-ghost erp-btn-xs erp-desktop-only" aria-label="Toggle sidebar">
                    <x-ui.icon name="menu" :size="16" />
                </button>
                <div class="erp-quick-actions" aria-label="Quick actions">
                    @foreach($quickActions as $action)
                        @php $isActive = $currentPath === $action['match']; @endphp
                        <a
                            href="{{ $action['href'] }}"
                            class="erp-quick-pill {{ $isActive ? 'active' : '' }}"
                            @if($isActive) aria-current="page" @endif
                        >
                            {{ $action['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:0.4rem;flex-shrink:0;">
                <span class="erp-quick-pill erp-desktop-only" style="cursor:default;">
                    <x-ui.icon name="calendar" :size="14" />
                    <span>{{ $todayLabel }}</span>
                </span>
                <button type="button" id="erp-theme-btn" class="erp-quick-pill" aria-label="Toggle color theme">
                    <x-ui.icon name="moon" :size="14" />
                    <span id="erp-theme-label">Dark</span>
                </button>
            </div>
        </header>

        <main class="erp-main" role="main">
            <div id="erp-page-content" class="erp-container">
                {{ $slot }}
            </div>
            <div id="erp-nav-skeleton" class="erp-container hidden" aria-hidden="true">
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;">
                    <div style="display:flex;align-items:center;gap:0.75rem;min-width:0;flex:1;">
                        <div class="erp-skel" style="width:2.15rem;height:2.15rem;border-radius:0.65rem;flex-shrink:0;"></div>
                        <div style="display:flex;flex-direction:column;gap:0.35rem;min-width:0;flex:1;">
                            <div class="erp-skel" style="width:min(12rem, 65%);height:1.1rem;"></div>
                            <div class="erp-skel" style="width:min(19rem, 90%);height:0.7rem;"></div>
                        </div>
                    </div>
                    <div class="erp-skel" style="width:7.5rem;height:2rem;border-radius:0.5rem;"></div>
                </div>

                <div class="grid-kpi">
                    @for($k = 0; $k < 4; $k++)
                        <div class="erp-skel-card" style="padding:1rem;">
                            <div class="erp-skel" style="width:45%;height:0.7rem;"></div>
                            <div class="erp-skel" style="width:68%;height:1.35rem;"></div>
                            <div class="erp-skel" style="width:55%;height:0.65rem;"></div>
                        </div>
                    @endfor
                </div>

                <div class="erp-card erp-card-body" style="display:flex;flex-direction:column;gap:0.75rem;">
                    <div style="display:flex;gap:1rem;border-bottom:1px solid var(--border-color);padding-bottom:0.6rem;">
                        <div class="erp-skel" style="width:6rem;height:0.85rem;"></div>
                        <div class="erp-skel" style="width:6rem;height:0.85rem;"></div>
                        <div class="erp-skel" style="width:6rem;height:0.85rem;"></div>
                    </div>
                    @for($r = 0; $r < 6; $r++)
                        <div style="display:grid;grid-template-columns:2fr 1.2fr 1fr 1fr;gap:0.75rem;padding:0.45rem 0;border-top:1px solid var(--border-color);">
                            <div class="erp-skel" style="height:0.8rem;width:82%;"></div>
                            <div class="erp-skel" style="height:0.8rem;width:65%;"></div>
                            <div class="erp-skel" style="height:0.8rem;width:55%;"></div>
                            <div class="erp-skel" style="height:0.8rem;width:70%;"></div>
                        </div>
                    @endfor
                </div>
            </div>
        </main>

        <footer class="erp-footer" role="contentinfo">
            <span>Copyright &copy; {{ date('Y') }} {{ $companyName }}.</span>
            <span>RxPMS Smart Pharmacy ERP (Laravel Blade)</span>
        </footer>
    </div>
</div>

<div id="erp-toast-root" class="erp-toast-root" aria-live="polite"></div>
<script src="{{ asset('erp/erp.js') }}?v={{ @filemtime(public_path('erp/erp.js')) ?: 1 }}"></script>
<div id="erp-page-scripts" style="display:none;">@stack('scripts')</div>
</body>
</html>
