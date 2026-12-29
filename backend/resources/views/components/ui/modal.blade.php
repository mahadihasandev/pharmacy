@props(['id', 'title', 'subtitle' => null, 'maxWidth' => '42rem'])
<div id="{{ $id }}" class="erp-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
    <div class="erp-modal" style="max-width: {{ $maxWidth }};">
        <div class="erp-modal-head">
            <div>
                <h2 id="{{ $id }}-title" style="margin:0;font-size:0.95rem;font-weight:700;color:var(--text-main);">{{ $title }}</h2>
                @if($subtitle)<p style="margin:0.15rem 0 0;font-size:0.74rem;color:var(--text-muted);">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" class="erp-btn erp-btn-ghost erp-btn-xs" data-modal-close="{{ $id }}" aria-label="Close modal">
                <x-ui.icon name="x" :size="16" />
            </button>
        </div>
        <div class="erp-modal-body">
            {{ $slot }}
        </div>
    </div>
</div>
