@props(['title' => 'No records found', 'description' => 'There are no matching items to display right now.'])
<div class="erp-empty">
    <div class="erp-empty-icon">
        <x-ui.icon name="boxes" :size="18" />
    </div>
    <p style="margin:0;font-weight:600;color:var(--text-main);font-size:0.85rem;">{{ $title }}</p>
    <p class="font-small" style="margin:0;color:var(--text-muted);font-size:0.75rem;max-width:26rem;">{{ $description }}</p>
    @isset($action)<div style="margin-top:0.5rem;">{{ $action }}</div>@endisset
</div>
