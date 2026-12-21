@props(['model', 'options', 'value' => '', 'label' => null, 'counts' => []])

<div {{ $attributes->class(['segmented no-scrollbar w-fit']) }} role="group" @if ($label) aria-label="{{ $label }}" @endif>
    @foreach ($options as $key => $text)
        @php $active = (string) $value === (string) $key; @endphp
        <button
            type="button"
            wire:key="{{ $model }}-{{ $key === '' ? 'todos' : $key }}"
            wire:click="$set('{{ $model }}', '{{ $key }}')"
            class="segmented-item {{ $active ? 'is-active' : '' }}"
            aria-pressed="{{ $active ? 'true' : 'false' }}"
        >
            {{ $text }}
            @isset($counts[$key])
                <span class="segmented-count">{{ $counts[$key] }}</span>
            @endisset
        </button>
    @endforeach
</div>
