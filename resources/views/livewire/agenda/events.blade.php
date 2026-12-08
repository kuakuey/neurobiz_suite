<div class="space-y-6" wire:poll.60s.visible>
    <livewire:agenda.special-event-modal />

    <x-page-header title="Eventos" subtitle="Eventos especiales del equipo. No pertenecen a un calendario.">
        <x-slot:actions>
            <button type="button" wire:click="$dispatchTo('agenda.special-event-modal', 'open-special-event')" class="btn btn-primary">Nuevo evento</button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2">
        @foreach (['upcoming' => 'Próximos', 'past' => 'Pasados'] as $key => $label)
            <button type="button" wire:click="$set('filter', '{{ $key }}')" class="chip {{ $filter === $key ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    <ul class="space-y-3">
        @forelse ($events as $event)
            <li class="rounded-2xl border border-white/70 bg-white p-4 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background: {{ \App\Models\SpecialEvent::SWATCH }}"></span>
                            <h3 class="truncate font-semibold text-navy">{{ $event->title }}</h3>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">{{ $event->localStart()->locale('es')->isoFormat('dddd D [de] MMMM, HH:mm') }}</p>
                        @if ($event->location)
                            <p class="mt-1 text-sm text-slate-500">{{ $event->location }}</p>
                        @endif
                        @if ($event->description)
                            <p class="mt-2 text-sm text-slate-600">{{ $event->description }}</p>
                        @endif
                        <p class="mt-2 text-xs text-slate-400">{{ $event->creator?->name }}</p>
                    </div>
                    @if ((int) $event->user_id === (int) auth()->id())
                        <button type="button" wire:click="$dispatch('open-special-event', { id: {{ $event->id }} })" class="btn btn-secondary btn-sm shrink-0">Editar</button>
                    @endif
                </div>
            </li>
        @empty
            <li class="rounded-2xl border border-white/70 bg-white px-4 py-12 text-center shadow-sm">
                <div class="font-medium text-navy">No hay eventos en este filtro</div>
                <p class="mt-1 text-sm text-slate-500">Crea un evento especial para que lo vea todo el equipo.</p>
            </li>
        @endforelse
    </ul>
    @if ($events->hasPages())
        <div class="rounded-2xl border border-white/70 bg-white px-4 py-3 shadow-sm">{{ $events->links() }}</div>
    @endif
</div>
