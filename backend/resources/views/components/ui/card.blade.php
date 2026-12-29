@props(['title' => null, 'subtitle' => null, 'action' => null, 'bodyClass' => ''])
<div {{ $attributes->merge(['class' => 'erp-card']) }}>
    @if($title || $action)
        <div class="erp-card-head">
            <div>
                @if($title)<h2 class="erp-card-title">{{ $title }}</h2>@endif
                @if($subtitle)<p class="erp-card-sub">{{ $subtitle }}</p>@endif
            </div>
            @if($action)<div>{{ $action }}</div>@endif
        </div>
    @endif
    <div class="erp-card-body {{ $bodyClass }}">
        {{ $slot }}
    </div>
</div>
