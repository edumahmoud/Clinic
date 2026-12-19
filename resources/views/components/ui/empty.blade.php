@props(['title', 'text' => null, 'icon' => '+'])
<div {{ $attributes->class(['empty']) }}>
    <span class="icon">{{ $icon }}</span>
    <h3>{{ $title }}</h3>
    @if ($text !== null)<p>{{ $text }}</p>@endif
    @isset($action){{ $action }}@endisset
</div>
