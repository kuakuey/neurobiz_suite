@php
    $sourceLabels = ['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'referral' => 'Referido', 'reserva' => 'Reserva'];
@endphp

<div class="space-y-5" wire:poll.60s.visible x-on:livewire:navigated.window="$wire.$refresh()">
    <x-page-header title="Contactos" subtitle="Gestiona todos tus contactos en un solo lugar." />

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/70 bg-white px-4 py-3">
            <p class="text-2xl font-semibold text-navy">{{ $stats['total'] }}</p>
            <p class="text-xs text-slate-400">Total Contactos</p>
        </div>
        <div class="rounded-2xl border border-slate-200/70 bg-white px-4 py-3">
            <p class="text-2xl font-semibold text-navy">{{ $stats['clientes'] }}</p>
            <p class="text-xs text-slate-400">Clientes</p>
        </div>
        <div class="rounded-2xl border border-slate-200/70 bg-white px-4 py-3">
            <p class="text-2xl font-semibold text-navy">{{ $stats['seguimiento'] }}</p>
            <p class="text-xs text-slate-400">En seguimiento</p>
        </div>
        <div class="rounded-2xl border border-slate-200/70 bg-white px-4 py-3">
            <p class="text-2xl font-semibold text-navy">{{ $stats['leads'] }}</p>
            <p class="text-xs text-slate-400">Prospectos</p>
        </div>
    </div>

    <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
        <input
            type="search"
            wire:model.live.debounce.300ms="q"
            placeholder="Buscar por nombre, teléfono, email…"
            class="min-w-0 flex-1"
        >
        <select wire:model.live="filtro" aria-label="Estado" class="lg:w-44 !pr-8">
            <option value="">Todos los estados</option>
            <option value="clientes">Clientes</option>
            <option value="seguimiento">En seguimiento</option>
            <option value="leads">Prospectos</option>
            @if ($canViewUnassigned)
                <option value="sin-asignar">Leads sin asignar</option>
            @endif
        </select>
        <select wire:model.live="etiqueta" aria-label="Etiqueta" class="lg:w-44 !pr-8">
            <option value="">Todas las etiquetas</option>
            @foreach ($etiquetas as $label)
                <option value="{{ $label }}">{{ $label }}</option>
            @endforeach
        </select>
        <select wire:model.live="canal" aria-label="Canal" class="lg:w-44 !pr-8">
            <option value="">Todos los canales</option>
            @foreach ($canales as $channel)
                <option value="{{ $channel }}">{{ $sourceLabels[$channel] ?? $channel }}</option>
            @endforeach
        </select>
        <div class="flex shrink-0 gap-1">
            <button type="button" wire:click="setVista('grid')" class="btn-icon {{ $vista === 'grid' ? 'border-violet-300 text-violet-700' : '' }}" title="Cuadrícula" aria-label="Cuadrícula">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z"/></svg>
            </button>
            <button type="button" wire:click="setVista('list')" class="btn-icon {{ $vista === 'list' ? 'border-violet-300 text-violet-700' : '' }}" title="Lista" aria-label="Lista">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 7h12M8 12h12M8 17h12M4 7h.01M4 12h.01M4 17h.01"/></svg>
            </button>
        </div>
    </div>

    <div class="{{ $vista === 'grid' ? 'grid gap-3 sm:grid-cols-2 xl:grid-cols-4' : 'space-y-2' }}">
        @forelse ($people as $person)
            @php
                $status = $person->requiresResponse()
                    ? 'Pendiente'
                    : ($person->crmStatusLabel() === 'Cliente' ? 'Activo' : $person->crmStatusLabel());
                $statusClass = match ($status) {
                    'Activo' => 'text-emerald-600',
                    'Pendiente' => 'text-sky-600',
                    'Lead' => 'text-slate-400',
                    default => 'text-amber-600',
                };
                $dotClass = match ($status) {
                    'Activo' => 'bg-emerald-500',
                    'Pendiente' => 'bg-sky-500',
                    'Lead' => 'bg-slate-300',
                    default => 'bg-amber-500',
                };
                $conversation = $person->whatsappConversations->first();
            @endphp
            <article wire:key="contacto-{{ $person->id }}" class="rounded-2xl border border-slate-200/70 bg-white p-4 {{ $vista === 'list' ? 'sm:flex sm:items-center sm:gap-5' : '' }}">
                <div class="flex items-center gap-3 {{ $vista === 'list' ? 'min-w-0 flex-1' : '' }}">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-violet-600/90 text-sm font-medium text-white">{{ $person->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center {{ $vista === 'list' ? '' : 'justify-between gap-2' }}">
                            <h2 class="truncate text-sm font-semibold text-navy">{{ $person->name }}</h2>
                            @if ($vista !== 'list')
                                <p class="flex shrink-0 items-center gap-1.5 text-[11px] {{ $statusClass }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $dotClass }}"></span>{{ $status }}
                                </p>
                            @endif
                        </div>
                        @if ($vista === 'list')
                            <p class="mt-0.5 truncate text-xs text-slate-400">
                                {{ $person->phone_e164 ?: ($person->phone_raw ?: 'Sin teléfono') }}
                                ·
                                {{ $person->email ?: 'Sin email' }}
                            </p>
                        @endif
                    </div>
                </div>

                @if ($vista === 'list')
                    <p class="mt-2 flex items-center gap-1.5 text-[11px] sm:mt-0 sm:w-28 sm:shrink-0 sm:justify-center {{ $statusClass }}">
                        <span class="h-1.5 w-1.5 rounded-full {{ $dotClass }}"></span>{{ $status }}
                    </p>
                @else
                    <div class="mt-3 space-y-1 text-xs text-slate-400">
                        <p class="truncate">{{ $person->phone_e164 ?: ($person->phone_raw ?: 'Sin teléfono') }}</p>
                        <p class="truncate">{{ $person->email ?: 'Sin email' }}</p>
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-end gap-2 {{ $vista === 'list' ? 'sm:mt-0 sm:ml-auto' : '' }}">
                    <a href="{{ route('whatsapp.inbox', $conversation ? ['conversacion' => $conversation->id] : []) }}" class="inline-flex items-center rounded-lg bg-violet-600 px-3 py-1.5 text-[11px] font-medium text-white hover:bg-violet-700" wire:navigate>WhatsApp</a>
                    <a href="{{ route('contactos.show', $person) }}" class="inline-flex items-center rounded-lg border border-slate-200 px-3 py-1.5 text-[11px] font-medium text-slate-600 hover:border-violet-200 hover:text-violet-700" wire:navigate>Ver ficha</a>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border border-slate-200/70 bg-white px-4 py-10 text-center text-sm text-slate-400 sm:col-span-2 xl:col-span-4">No hay contactos en esta vista.</p>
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
