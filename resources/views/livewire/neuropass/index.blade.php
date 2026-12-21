@php
    use App\Support\NeuroPassCatalog;
@endphp

<div
    class="app-fill-md flex flex-col gap-3 overflow-hidden"
    x-data
    @copy-to-clipboard.window="navigator.clipboard.writeText(($event.detail && $event.detail.value) ? $event.detail.value : '')"
>
    <x-page-header title="NeuroPass" subtitle="Accesos del equipo a herramientas compartidas.">
        @if ($canEdit)
            <x-slot:actions>
                <button type="button" wire:click="createNew" class="btn btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    Agregar nueva
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-hidden xl:flex-row xl:items-stretch">
        <div class="min-h-0 min-w-0 flex-1 space-y-4 overflow-y-auto">
            <x-segmented
                model="estado"
                :value="$estado"
                label="Estado"
                :options="['' => 'Todas', 'activo' => 'Activas', 'inactivo' => 'Inactivas']"
                :counts="$statusCounts"
            />

            <div class="filter-bar bg-white">
                <x-filter-pill class="w-full pr-3 sm:w-auto sm:flex-1" icon='<circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/>' :active="$q !== ''">
                    <input type="search" wire:model.live.debounce.300ms="q" placeholder="Buscar por herramienta…" aria-label="Buscar por herramienta">
                </x-filter-pill>
                <x-filter-pill class="w-full sm:w-56" icon='<path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/>' :active="$categoria !== ''">
                    <select wire:model.live="categoria" aria-label="Categoría">
                        <option value="">Todas las categorías</option>
                        @foreach ($categories as $label)
                            <option value="{{ $label }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </x-filter-pill>
                <x-filter-pill class="w-full sm:w-52" icon='<circle cx="12" cy="8" r="3"/><path stroke-linecap="round" d="M5 19c.9-3 3.2-4.5 7-4.5s6.1 1.5 7 4.5"/>' :active="$usuario !== ''">
                    <select wire:model.live="usuario" aria-label="Usuario">
                        <option value="">Todos los usuarios</option>
                        @foreach ($creators as $creator)
                            <option value="{{ $creator->id }}">{{ $creator->name }}</option>
                        @endforeach
                    </select>
                </x-filter-pill>
                @if ($hasFilters)
                    <button type="button" wire:click="clearFilters" class="filter-clear">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                        Limpiar
                    </button>
                @endif
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($entries as $entry)
                    @php
                        $open = in_array($entry->id, $revealed);
                        $meta = NeuroPassCatalog::resolve($entry->tool, $entry->name);
                    @endphp
                    <article wire:key="neuropass-{{ $entry->id }}" class="flex flex-col rounded-2xl border border-white/80 bg-white p-4 shadow-sm">
                        <div class="flex items-start gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-base font-semibold {{ $meta['bg'] }} {{ $meta['fg'] }} ring-1 ring-black/5">{{ $meta['mark'] }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h2 class="truncate text-sm font-semibold text-navy">{{ $entry->name }}</h2>
                                        <p class="truncate text-xs text-violet-600">{{ $entry->category ?: $meta['category'] ?: 'Sin categoría' }}</p>
                                    </div>
                                    <span class="flex shrink-0 items-center gap-1 text-[11px] font-medium {{ $entry->isActive() ? 'text-emerald-600' : 'text-slate-400' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $entry->isActive() ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                        {{ $entry->isActive() ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </div>
                                <p class="mt-2 flex items-center gap-1.5 truncate text-xs text-slate-500">
                                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path stroke-linecap="round" d="M5 19c.9-3 3.2-4.5 7-4.5s6.1 1.5 7 4.5"/></svg>
                                    {{ $entry->username ?: 'Sin usuario' }}
                                </p>
                                <p class="mt-1 flex items-center gap-1.5 truncate text-xs tracking-wide text-slate-500">
                                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 11V8a4 4 0 1 1 8 0v3M7 11h10v9H7v-9Z"/></svg>
                                    {{ $open ? ($entry->password ?: '—') : '••••••••' }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-auto flex items-center gap-1.5 pt-3">
                            <button type="button" wire:click="toggleReveal({{ $entry->id }})" class="mr-auto inline-flex h-8 items-center gap-1.5 rounded-xl bg-violet-600 px-3 text-xs font-medium text-white hover:bg-violet-700">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                {{ $open ? 'Ocultar' : 'Ver' }}
                            </button>
                            @if ($entry->url)
                                <a href="{{ $entry->url }}" target="_blank" rel="noopener noreferrer" class="btn-icon !rounded-full" title="Abrir" aria-label="Abrir">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-9 9M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/></svg>
                                </a>
                            @endif
                            @if ($canEdit)
                                <button type="button" wire:click="edit({{ $entry->id }})" class="btn-icon !rounded-full" title="Editar" aria-label="Editar">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                </button>
                                <button type="button" wire:click="delete({{ $entry->id }})" wire:confirm="¿Eliminar esta herramienta?" class="btn-icon btn-icon-danger !rounded-full" title="Eliminar" aria-label="Eliminar">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" d="M4 7h16"/>
                                        <path stroke-linecap="round" d="M10 11v6M14 11v6"/>
                                        <path stroke-linecap="round" d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/>
                                        <path stroke-linecap="round" d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                    </svg>
                                </button>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-white/80 bg-white px-4 py-10 text-center text-sm text-slate-400 shadow-sm sm:col-span-2 xl:col-span-3">
                        @if ($hasFilters)
                            <p>No hay herramientas con estos filtros.</p>
                            <button type="button" wire:click="clearFilters" class="filter-clear mt-2">Limpiar filtros</button>
                        @else
                            <p>No hay herramientas guardadas.</p>
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($entries->hasPages())
                <div class="text-xs text-slate-400">{{ $entries->links() }}</div>
            @endif
        </div>

        <aside class="flex h-full min-h-[16rem] w-full shrink-0 xl:w-80">
            <section class="flex min-h-0 w-full flex-1 flex-col overflow-hidden rounded-2xl border border-white/80 bg-white p-4 shadow-sm">
                <h2 class="mb-3 shrink-0 text-sm font-semibold text-navy">Actividad reciente</h2>
                <ul class="min-h-0 flex-1 space-y-3 overflow-y-auto pr-1">
                    @forelse ($activities as $activity)
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-700">{{ mb_strtoupper(mb_substr($activity->user?->name ?? '?', 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-slate-700">{{ $activity->message() }}</p>
                                <p class="text-[11px] text-slate-400">{{ $activity->created_at?->locale('es')->diffForHumans() }}@if ($activity->user) · por {{ $activity->user->name }}@endif</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-xs text-slate-400">Todavía no hay actividad.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>

    @if ($showForm)
        @teleport('body')
            <x-modal :title="$editingId ? 'Editar herramienta' : 'Agregar nueva herramienta'" subtitle="Queda disponible para todo el equipo." close="cancelEdit" form="save" size="md">
                <label class="block">
                    <span class="field-label">Selecciona una herramienta *</span>
                    <span class="relative mt-1 block">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg>
                        <select wire:model.live="tool" class="w-full !pl-9 !pr-8">
                            <option value="">Elegir</option>
                            @foreach ($tools as $slug => $item)
                                <option value="{{ $slug }}">{{ $item['label'] }}</option>
                            @endforeach
                        </select>
                    </span>
                    @error('tool') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                @if ($tool === 'other')
                    <label class="block">
                        <span class="field-label">Nombre *</span>
                        <input type="text" wire:model="name" class="mt-1 w-full">
                        @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="field-label">URL <span class="font-normal text-slate-400">· opcional</span></span>
                        <input type="url" wire:model="url" class="mt-1 w-full" placeholder="https://">
                    </label>
                @endif
                <label class="block">
                    <span class="field-label">Usuario o correo *</span>
                    <span class="relative mt-1 block">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path stroke-linecap="round" d="M5 19c.9-3 3.2-4.5 7-4.5s6.1 1.5 7 4.5"/></svg>
                        <input type="text" wire:model="username" class="w-full !pl-9" autocomplete="off">
                    </span>
                    @error('username') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block" x-data="{ show: false }">
                    <span class="field-label">Contraseña *</span>
                    <span class="relative mt-1 block">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 11V8a4 4 0 1 1 8 0v3M7 11h10v9H7v-9Z"/></svg>
                        <input :type="show ? 'text' : 'password'" wire:model="password" class="w-full !pl-9 pr-10" autocomplete="new-password">
                        <button type="button" class="absolute inset-y-0 right-2 text-slate-400" @click="show = !show" :aria-label="show ? 'Ocultar contraseña' : 'Ver contraseña'">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </span>
                    @error('password') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Categoría</span>
                    <span class="relative mt-1 block">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/></svg>
                        <select wire:model="category" class="w-full !pl-9 !pr-8">
                            <option value="">Sin categoría</option>
                            @foreach ($presetCategories as $label)
                                <option value="{{ $label }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </span>
                </label>
                <label class="block">
                    <span class="field-label">Notas <span class="font-normal text-slate-400">· opcional</span></span>
                    <span class="relative mt-1 block">
                        <svg class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 4h8a2 2 0 0 1 2 2v14l-3-2-3 2-3-2-3 2V6a2 2 0 0 1 2-2Z"/></svg>
                        <textarea wire:model="notes" rows="3" class="w-full !pl-9"></textarea>
                    </span>
                </label>
                <x-slot:footer>
                    <button type="button" wire:click="cancelEdit" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
