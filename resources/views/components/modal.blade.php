@props([
    'title',
    // Método de Livewire que cierra el modal (backdrop, X y Escape).
    'close' => 'cancel',
    // sm | md | lg | xl | 2xl | 3xl
    'size' => 'lg',
    // Si se indica, el contenido va dentro de <form wire:submit="...">.
    'form' => null,
    'kicker' => null,
    'subtitle' => null,
    // Clases del cuerpo (por defecto, campos apilados).
    'bodyClass' => 'space-y-4',
])
@php
    $titleId = 'modal-title-'.substr(md5($close.'|'.($form ?? '').'|'.$size), 0, 8);
@endphp
{{--
    Modal unificado. Úsalo dentro de @teleport('body'):
      <x-modal title="..." close="cancel" form="save">
          ...campos...
          <x-slot:footer> botones </x-slot:footer>
      </x-modal>
    Slots opcionales: `actions` (botones junto a la X) y `footer`.
    En móvil se muestra como hoja inferior; en sm+ como diálogo centrado.
--}}
<div class="modal-root" wire:keydown.escape.window="{{ $close }}">
    <button type="button" class="modal-backdrop" wire:click="{{ $close }}" aria-label="Cerrar" tabindex="-1"></button>
    <div class="modal-panel modal-panel--{{ $size }}" role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
        @if ($form)
            <form wire:submit="{{ $form }}" class="modal-form">
        @else
            <div class="modal-form">
        @endif
            <div class="modal-header">
                <div class="min-w-0">
                    @if ($kicker)
                        <p class="modal-kicker">{{ $kicker }}</p>
                    @endif
                    <h2 id="{{ $titleId }}" class="modal-title">{{ $title }}</h2>
                    @if ($subtitle)
                        <p class="modal-subtitle">{{ $subtitle }}</p>
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    {{ $actions ?? '' }}
                    <button type="button" wire:click="{{ $close }}" class="modal-close" aria-label="Cerrar">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
            </div>
            <div {{ $attributes->class(['modal-body', $bodyClass]) }}>
                {{ $slot }}
            </div>
            @isset($footer)
                <div class="modal-footer">
                    {{ $footer }}
                </div>
            @endisset
        @if ($form)
            </form>
        @else
            </div>
        @endif
    </div>
</div>
