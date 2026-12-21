@php
    $sourceLabels = ['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'referral' => 'Referido', 'reserva' => 'Reserva'];
    $statusTabs = [
        '' => ['Todos', $stats['total']],
        'leads' => ['Leads', $stats['leads']],
        'seguimiento' => ['En seguimiento', $stats['seguimiento']],
        'prospectos' => ['Prospectos', $stats['prospectos']],
        'clientes' => ['Clientes', $stats['clientes']],
    ];
    $typeStyles = [
        'lead' => 'bg-slate-100 text-slate-600',
        'seguimiento' => 'bg-amber-100/80 text-amber-700',
        'prospecto' => 'bg-violet-100/80 text-violet-700',
        'cliente' => 'bg-emerald-100/80 text-emerald-700',
    ];
    $hasFilters = $q !== '' || $filtro !== '' || $etiqueta !== '' || $canal !== '';
    $isList = $vista === 'list';
@endphp

<div class="space-y-4" wire:poll.60s.visible x-on:livewire:navigated.window="$wire.$refresh()">
    <x-page-header title="Contactos" subtitle="Gestiona todos tus contactos en un solo lugar.">
        <x-slot:actions>
            <div class="segmented" role="group" aria-label="Vista">
                <button type="button" wire:click="setVista('grid')" class="segmented-item {{ $isList ? '' : 'is-active' }}" aria-pressed="{{ $isList ? 'false' : 'true' }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z"/></svg>
                    Cuadrícula
                </button>
                <button type="button" wire:click="setVista('list')" class="segmented-item {{ $isList ? 'is-active' : '' }}" aria-pressed="{{ $isList ? 'true' : 'false' }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 7h12M8 12h12M8 17h12M4 7h.01M4 12h.01M4 17h.01"/></svg>
                    Lista
                </button>
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="space-y-2">
        <div class="segmented no-scrollbar w-fit" role="group" aria-label="Estado">
            @foreach ($statusTabs as $value => [$label, $count])
                <button type="button" wire:key="estado-{{ $value ?: 'todos' }}" wire:click="$set('filtro', '{{ $value }}')" class="segmented-item {{ $filtro === $value ? 'is-active' : '' }}" aria-pressed="{{ $filtro === $value ? 'true' : 'false' }}">
                    {{ $label }}
                    <span class="segmented-count">{{ $count }}</span>
                </button>
            @endforeach
        </div>

        <div class="filter-bar border-white bg-white">
            <x-filter-pill :active="$q !== ''" icon='<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>' class="w-full pr-2 lg:w-auto lg:flex-1">
                <input type="search" wire:model.live.debounce.300ms="q" placeholder="Buscar por nombre, teléfono, email…" aria-label="Buscar contactos">
            </x-filter-pill>
            <x-filter-pill :active="$etiqueta !== ''" icon='<path d="M4 4h7l9 9-7 7-9-9z"/><path d="M8 8h.01"/>' class="w-full sm:w-auto sm:flex-1 lg:w-56 lg:flex-none">
                <select wire:model.live="etiqueta" aria-label="Etiqueta">
                    <option value="">Todas las etiquetas</option>
                    @foreach ($etiquetas as $label)
                        <option value="{{ $label }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-filter-pill>
            <x-filter-pill :active="$canal !== ''" icon='<path d="M5 5.5h14v10H9l-4 3.5z"/>' class="w-full sm:w-auto sm:flex-1 lg:w-56 lg:flex-none">
                <select wire:model.live="canal" aria-label="Canal">
                    <option value="">Todos los canales</option>
                    @foreach ($canales as $channel)
                        <option value="{{ $channel }}">{{ $sourceLabels[$channel] ?? $channel }}</option>
                    @endforeach
                </select>
            </x-filter-pill>
            @if ($hasFilters)
                <button type="button" wire:click="clearFilters" class="filter-clear">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    Limpiar
                </button>
            @endif
        </div>
    </div>

    <div class="{{ $isList ? 'space-y-2' : 'grid gap-3 sm:grid-cols-2 xl:grid-cols-4' }}">
        @forelse ($people as $person)
            @php
                $labels = $person->labels();
                $pending = $person->requiresResponse();
                $conversation = $person->whatsappConversations->first();
                $phone = $person->phone_e164 ?: ($person->phone_raw ?: 'Sin teléfono');
                $email = $person->email ?: 'Sin email';
            @endphp
            <article wire:key="contacto-{{ $person->id }}" class="flex flex-col rounded-2xl border border-slate-200/70 bg-white p-4 transition-shadow hover:shadow-glass {{ $isList ? 'gap-3 sm:flex-row sm:items-center sm:gap-5' : '' }}">
                <div class="flex min-w-0 items-center gap-3 {{ $isList ? 'sm:flex-1' : '' }}">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-violet-600/90 text-sm font-medium text-white">{{ $person->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="truncate text-sm font-semibold text-navy" title="{{ $person->name }}">
                            <a href="{{ route('contactos.show', $person) }}" class="hover:text-violet-700" wire:navigate>{{ $person->name }}</a>
                        </h2>
                        @if ($isList)
                            <p class="mt-0.5 truncate text-xs text-slate-400">{{ $phone }} · {{ $email }}</p>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-1 {{ $isList ? 'sm:w-48 sm:shrink-0 sm:justify-center' : 'mt-3 min-h-[1.25rem]' }}">
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $typeStyles[$person->contactType()] }}">{{ $person->contactTypeLabel() }}</span>
                    @foreach ($labels as $label)
                        <span class="max-w-full truncate rounded-full bg-violet-100/80 px-2 py-0.5 text-[11px] font-medium text-violet-700">{{ $label }}</span>
                    @endforeach
                    @if ($pending)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-100/80 px-2 py-0.5 text-[11px] font-medium text-sky-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>Pendiente
                        </span>
                    @endif
                </div>

                @unless ($isList)
                    <div class="mb-4 mt-2 space-y-1.5 text-xs text-slate-500">
                        <p class="flex items-center gap-2">
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M7 4h3l2 4-2 1a12 12 0 0 0 5 5l1-2 4 2v3a2 2 0 0 1-2 2A16 16 0 0 1 5 6a2 2 0 0 1 2-2Z"/></svg>
                            <span class="truncate">{{ $phone }}</span>
                        </p>
                        <p class="flex items-center gap-2">
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16v12H4zm0 1 8 6 8-6"/></svg>
                            <span class="truncate">{{ $email }}</span>
                        </p>
                    </div>
                @endunless

                <div class="{{ $isList ? 'flex shrink-0 gap-2' : 'mt-auto grid grid-cols-2 gap-2' }}">
                    <a href="{{ route('whatsapp.inbox', $conversation ? ['conversacion' => $conversation->id] : []) }}" class="inline-flex items-center justify-center rounded-lg bg-violet-600 px-3 py-2 text-xs font-medium text-white hover:bg-violet-700" wire:navigate>WhatsApp</a>
                    <a href="{{ route('contactos.show', $person) }}" class="inline-flex items-center justify-center rounded-lg border border-violet-200 px-3 py-2 text-xs font-medium text-violet-700 hover:bg-violet-50" wire:navigate>Ver ficha</a>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200/70 bg-white px-4 py-10 text-center text-sm text-slate-400 sm:col-span-2 xl:col-span-4">
                <p>No hay contactos en esta vista.</p>
                @if ($hasFilters)
                    <button type="button" wire:click="clearFilters" class="filter-clear mt-2">Limpiar filtros</button>
                @endif
            </div>
        @endforelse
    </div>

    @if ($people->total() > 0)
        <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-400">
            <p>Mostrando {{ $people->firstItem() }} - {{ $people->lastItem() }} de {{ $people->total() }} contactos</p>
            @if ($people->hasPages())
                <div>{{ $people->links() }}</div>
            @endif
        </div>
    @endif
</div>
