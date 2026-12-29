@props(['title', 'subtitle' => null, 'icon' => 'circle'])
<div class="erp-page-header">
    <div style="display:flex;align-items:center;gap:0.75rem;min-width:0;flex:1 1 14rem;">
        <div class="erp-page-icon">
            <x-ui.icon :name="$icon" :size="18" />
        </div>
        <div style="min-width:0;">
            <h1 class="erp-page-title">{{ $title }}</h1>
            @if($subtitle)<p class="erp-page-sub">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @isset($actions)
        <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
            {{ $actions }}
        </div>
    @endisset
</div>
