<div class="flex flex-wrap items-center gap-2">
    <div class="segmented no-scrollbar" role="group" aria-label="Calendario">
        <button type="button" wire:click="$set('calendarId', 'all')"
                class="segmented-item {{ $calendarId === 'all' ? 'is-active' : '' }}" aria-pressed="{{ $calendarId === 'all' ? 'true' : 'false' }}">
            Todos los calendarios
        </button>
        @foreach ($calendars as $calendar)
            @php $selected = (string) $calendarId === (string) $calendar->id; @endphp
            <button type="button" wire:key="calendar-tab-{{ $calendar->id }}" wire:click="$set('calendarId', '{{ $calendar->id }}')"
                    class="segmented-item {{ $selected ? 'is-active' : '' }}" aria-pressed="{{ $selected ? 'true' : 'false' }}">
                <span class="h-2.5 w-2.5 rounded-full" style="background: {{ $calendar->swatch() }}"></span>
                {{ $calendar->name }}
            </button>
        @endforeach
    </div>
    <button type="button" wire:click="$dispatch('open-calendar')" class="filter-clear">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
        Nuevo calendario
    </button>
</div>
