@props(['title' => 'Failed to load data', 'description' => 'The server did not respond as expected. Check your connection and try again.', 'retryId' => null])
<div class="erp-error" role="alert">
    <p style="margin:0;font-weight:600;color:#be123c;font-size:0.875rem;">{{ $title }}</p>
    <p class="font-small" style="margin:0;color:#e11d48;font-size:0.76rem;max-width:28rem;">{{ $description }}</p>
    @if($retryId)
        <button type="button" id="{{ $retryId }}" class="erp-btn erp-btn-secondary erp-btn-sm" style="margin-top:0.5rem;">Retry</button>
    @endif
</div>
