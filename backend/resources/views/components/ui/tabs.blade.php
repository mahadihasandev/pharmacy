@props(['id', 'options' => [], 'active' => null])
@php
$activeKey = $active ?? ($options[0]['key'] ?? null);
@endphp
<div id="{{ $id }}" class="erp-tabs" role="tablist">
    @foreach($options as $opt)
        @php $isActive = $opt['key'] === $activeKey; @endphp
        <button
            type="button"
            role="tab"
            data-tab="{{ $opt['key'] }}"
            aria-selected="{{ $isActive ? 'true' : 'false' }}"
            class="erp-tab {{ $isActive ? 'active' : '' }}"
        >
            {{ $opt['label'] }}
        </button>
    @endforeach
</div>
