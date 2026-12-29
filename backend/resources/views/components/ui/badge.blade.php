@props(['tone' => 'neutral'])
<span {{ $attributes->merge(['class' => "erp-badge tone-{$tone}"]) }}>{{ $slot }}</span>
