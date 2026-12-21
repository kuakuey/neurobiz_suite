@props([
    'active' => false,
    // Trazos SVG (viewBox 24) del icono que va a la izquierda.
    'icon' => null,
])

<label {{ $attributes->class(['filter-pill', 'is-active' => $active]) }}>
    @if ($icon)
        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
    @endif
    {{ $slot }}
</label>
