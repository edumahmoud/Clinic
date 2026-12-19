@props(['label', 'value', 'foot' => null])
<div {{ $attributes->class(['stat']) }}>
    <p class="label">{{ $label }}</p>
    <p class="value">{{ $value }}</p>
    @if ($foot !== null)<p class="foot">{{ $foot }}</p>@endif
</div>
