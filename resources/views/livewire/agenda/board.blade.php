<div class="app-fill-md flex flex-col gap-3" wire:poll.60s.visible>
    <livewire:agenda.meeting-modal />
    <livewire:agenda.meeting-detail-modal />
    <livewire:agenda.calendar-modal />

    @php
        $selectedCalendar = $calendars->first(fn ($calendar) => (string) $calendar->id === (string) $calendarId);
        $canEditSelected = $selectedCalendar && auth()->user()?->canEditCalendar($selectedCalendar);
    @endphp
    <x-page-header title="Agenda" :subtitle="'Puedes ver todos los calendarios; solo editas los que creaste. Horarios en '.$timezone.'.'">
        <x-slot:actions>
            @if ($canEditSelected)
                <button type="button" wire:click="$dispatch('open-calendar', { id: {{ $selectedCalendar->id }} })" class="btn btn-secondary">Editar</button>
            @endif
            <a href="{{ route('agenda.export', ['month' => $month, 'calendar' => $calendarId]) }}" target="_blank" class="btn btn-secondary">Exportar</a>
            @unless ($canCreate)
                <button type="button" wire:click="$dispatch('open-calendar')" class="btn btn-primary">Nuevo calendario</button>
            @endunless
        </x-slot:actions>
    </x-page-header>

    @if (! $hasCalendars)
        <div class="shrink-0 rounded-xl border border-dashed border-slate-300 bg-white px-4 py-6 text-center">
            <p class="text-sm text-slate-600">Todavía no hay calendarios. Crea el primero con el nombre que quieras.</p>
            <button type="button" wire:click="$dispatch('open-calendar')" class="btn btn-primary mt-3">Nuevo calendario</button>
        </div>
    @else
        <div class="shrink-0">
            @include('livewire.agenda.partials.calendar-filter')
        </div>
        @unless ($hasOwnCalendar)
            <div class="shrink-0 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Puedes ver estos calendarios, pero para crear reuniones necesitas
                <button type="button" wire:click="$dispatch('open-calendar')" class="font-medium underline">crear el tuyo</button>.
            </div>
        @endunless
    @endif

    @if ($pendingInvites > 0)
        <a href="{{ route('agenda.invitations') }}" wire:navigate class="block shrink-0 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Tienes {{ $pendingInvites }} {{ $pendingInvites === 1 ? 'invitación pendiente' : 'invitaciones pendientes' }}.
        </a>
    @endif

    <div class="app-calendar-shell flex min-h-0 flex-1 gap-4">
        <section class="app-calendar-month flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex shrink-0 items-center justify-between gap-2">
                <button type="button" wire:click="previousMonth" class="rounded-lg px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" aria-label="Mes anterior">‹</button>
                <h3 class="truncate font-semibold capitalize text-navy">{{ $monthLabel }}</h3>
                <button type="button" wire:click="nextMonth" class="rounded-lg px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" aria-label="Mes siguiente">›</button>
            </div>
            <div class="grid shrink-0 grid-cols-7 gap-1 text-center text-xs text-slate-500">
                @foreach ($weekdayLabels as $weekday)
                    <div class="py-1">{{ $weekday }}</div>
                @endforeach
            </div>
            <div class="mt-1 grid min-h-0 flex-1 grid-cols-7 gap-1 content-stretch">
                @foreach ($days as $day)
                    <button type="button" wire:click="selectDay('{{ $day['date'] }}')"
                            class="flex min-h-0 w-full min-w-0 flex-col items-center justify-center gap-1 overflow-hidden rounded-lg text-sm {{ $selectedDate === $day['date'] ? 'bg-navy text-white' : ($day['isToday'] ?? false ? 'bg-slate-100' : 'hover:bg-slate-50') }} {{ $day['inMonth'] ? '' : 'opacity-40' }}">
                        <span class="leading-none">{{ $day['label'] }}</span>
                        <span class="flex h-2.5 max-w-full items-center justify-center gap-0.5 overflow-hidden px-0.5">
                            @foreach ($day['dots'] as $color)
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $selectedDate === $day['date'] ? 'ring-1 ring-white/80' : '' }}" style="background-color: {{ $color }}"></span>
                            @endforeach
                        </span>
                    </button>
                @endforeach
            </div>
        </section>

        <aside class="app-calendar-side flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <div class="min-w-0">
                    <h3 class="font-semibold text-navy first-letter:uppercase">{{ $selectedLabel }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Reuniones del día</p>
                </div>
                @if ($canCreate)
                    <button type="button" wire:click="$dispatchTo('agenda.meeting-modal', 'open-meeting', { date: '{{ $selectedDate }}' })" class="btn btn-primary btn-sm shrink-0">Nueva reunión</button>
                @endif
            </div>
            <ul class="min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain px-4 py-4">
                @foreach ($selectedSpecialEvents as $event)
                    <li class="rounded-2xl border border-amber-200 bg-amber-50 p-3">
                        <div class="flex items-center gap-2">
                            <span class="h-2 w-2 shrink-0 rounded-full" style="background: {{ \App\Models\SpecialEvent::SWATCH }}"></span>
                            <span class="text-xs font-medium uppercase tracking-wide text-amber-800">Evento especial</span>
                        </div>
                        <p class="mt-1 font-semibold text-navy">{{ $event->title }}</p>
                        <p class="mt-0.5 text-xs text-slate-600">{{ $event->localStart($timezone)->format('H:i') }}@if ($event->location) · {{ $event->location }}@endif</p>
                    </li>
                @endforeach
                @forelse ($selectedMeetings as $meeting)
                    @include('livewire.agenda.partials.meeting-card', ['meeting' => $meeting, 'compact' => true])
                @empty
                    @if (count($selectedSpecialEvents) === 0)
                        <li class="rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-sm text-slate-500">Sin reuniones este día.</li>
                    @endif
                @endforelse
            </ul>
        </aside>
    </div>
</div>
