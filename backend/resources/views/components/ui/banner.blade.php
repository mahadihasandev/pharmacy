@props(['tone' => 'info'])
<div {{ $attributes->merge(['class' => "erp-banner erp-banner-{$tone}"]) }}>{{ $slot }}</div>
