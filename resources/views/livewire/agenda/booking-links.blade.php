<div class="space-y-6" wire:poll.60s.visible>
    <livewire:agenda.calendar-modal />

    <x-page-header title="Enlaces públicos" subtitle="Comparte tu disponibilidad para que otras personas reserven en tu agenda.">
        <x-slot:actions>
            <button type="button" wire:click="createNew" class="btn btn-primary">Nuevo enlace</button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-3 sm:grid-cols-2">
        @forelse ($links as $link)
            <button type="button" wire:click="edit({{ $link->id }})" class="block w-full rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:border-teal-300 {{ $showForm && $editingId === $link->id ? 'border-teal-500' : 'border-slate-200' }}">
                <div class="font-medium">{{ $link->name }}</div>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-700">
                        <span class="h-2 w-2 rounded-full" style="background: {{ $link->calendar?->swatch() ?? '#7c3aed' }}"></span>
                        {{ $link->calendar?->name ?? 'Sin calendario' }}
                    </span>
                    <span>{{ $link->duration_minutes }} min</span>
                    <span>{{ $link->is_active ? 'Activo' : 'Inactivo' }}</span>
                </div>
            </button>
        @empty
            <p class="text-sm text-slate-500 sm:col-span-2">Crea un enlace para que otras personas reserven en tu agenda.</p>
        @endforelse
    </div>

    @if ($showForm)
        @teleport('body')
            <x-modal :title="$editingId ? 'Editar enlace' : 'Nuevo enlace'" close="cancel" form="save" size="xl">
                <label class="block">
                    <span class="field-label">Nombre</span>
                    <input type="text" wire:model="name" class="mt-1 w-full">
                    @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Dirección pública</span>
                    <input type="text" wire:model="slug" placeholder="se genera sola si la dejas vacía" class="mt-1 w-full">
                    @error('slug') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Descripción para el invitado</span>
                    <textarea wire:model="description" rows="2" class="mt-1 w-full"></textarea>
                </label>
                <div>
                    <span class="field-label">Persona / calendario</span>
                    <p class="mt-0.5 text-xs text-slate-500">El enlace usa el horario y la disponibilidad de este calendario.</p>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @forelse ($calendars->where('is_active', true) as $calendar)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 text-sm {{ (string) $calendar_id === (string) $calendar->id ? 'border-teal-500 bg-teal-50' : 'border-slate-200 bg-white' }}">
                                <input type="radio" wire:model.live="calendar_id" value="{{ $calendar->id }}" class="sr-only">
                                <span class="h-3 w-3 shrink-0 rounded-full" style="background: {{ $calendar->swatch() }}"></span>
                                <span class="min-w-0">
                                    <span class="block font-medium text-navy">{{ $calendar->name }}</span>
                                    <span class="block text-xs text-slate-500">{{ $calendar->timezone }}</span>
                                </span>
                            </label>
                        @empty
                            <p class="text-sm text-rose-600">No hay calendarios activos. Crea uno antes de publicar un enlace.</p>
                        @endforelse
                    </div>
                    @error('calendar_id') <span class="field-error block">{{ $message }}</span> @enderror
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="field-label">Duración</span>
                        <select wire:model="duration_minutes" class="mt-1 w-full">
                            @foreach ([15, 30, 45, 60, 90] as $minutes)
                                <option value="{{ $minutes }}">{{ $minutes }} min</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="field-label">Tipo</span>
                        <select wire:model="kind" class="mt-1 w-full">
                            @foreach ($kinds as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="field-label">Modalidad</span>
                        <select wire:model="location_type" class="mt-1 w-full">
                            @foreach ($locationTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="block">
                    <span class="field-label">Enlace o dirección</span>
                    <input type="text" wire:model="location" class="mt-1 w-full" placeholder="https://meet.google.com/...">
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="is_active">
                    Enlace activo
                </label>
                @if ($editingId && $slug)
                    <div class="rounded-xl bg-slate-50 p-3 text-sm" x-data="{ copied: false }">
                        <div class="text-slate-500">Comparte este enlace. Solo muestra horarios libres, nunca el detalle de otras reuniones.</div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <code class="break-all text-navy">{{ route('agenda.book', $slug) }}</code>
                            <button type="button" class="text-teal-700" @click="navigator.clipboard.writeText(@js(route('agenda.book', $slug))); copied = true">
                                <span x-show="!copied">Copiar</span>
                                <span x-show="copied" x-cloak>Copiado</span>
                            </button>
                        </div>
                    </div>
                @endif

                <x-slot:footer>
                    @if ($editingId)
                        <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="¿Eliminar este enlace?" class="btn btn-danger sm:mr-auto">Eliminar</button>
                        <button type="button" wire:click="toggle({{ $editingId }})" class="btn btn-secondary">{{ $is_active ? 'Desactivar' : 'Activar' }}</button>
                    @endif
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar enlace</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
