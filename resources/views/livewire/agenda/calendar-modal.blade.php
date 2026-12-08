<div hidden>
    @if ($open)
        @teleport('body')
            <x-modal :title="$editingId ? 'Editar calendario' : 'Nuevo calendario'" close="cancel" form="save" size="xl">
                <x-slot:actions>
                    @if ($editingId)
                        <button type="button" wire:click="toggle({{ $editingId }})" class="btn btn-ghost btn-sm">{{ $is_active ? 'Desactivar' : 'Activar' }}</button>
                    @endif
                </x-slot:actions>

                <label class="block">
                    <span class="field-label">Nombre</span>
                    <input type="text" wire:model="name" class="mt-1 w-full" placeholder="Ej. Comercial, Coaching…">
                    @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Descripción</span>
                    <textarea wire:model="description" rows="2" class="mt-1 w-full"></textarea>
                </label>

                <div>
                    <div class="field-label">Color</div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($colors as $hex => $label)
                            <label class="cursor-pointer">
                                <input type="radio" wire:model="color" value="{{ $hex }}" class="peer sr-only">
                                <span class="block h-7 w-7 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-navy" style="background: {{ $hex }}" title="{{ $label }}"></span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="field-label">Zona horaria</span>
                        <select wire:model="timezone" class="mt-1 w-full">
                            @foreach ($timezones as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="field-label">Intervalo de reservas</span>
                        <select wire:model="slot_interval_minutes" class="mt-1 w-full">
                            @foreach ([15, 20, 30, 60] as $minutes)
                                <option value="{{ $minutes }}">{{ $minutes }} min</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="field-label">Anticipación mínima (min)</span>
                        <input type="number" wire:model="min_notice_minutes" min="0" class="mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="field-label">Máximo por día</span>
                        <input type="number" wire:model="maxMeetings" min="1" placeholder="Sin límite" class="mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="field-label">Descanso antes (min)</span>
                        <input type="number" wire:model="buffer_before_minutes" min="0" class="mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="field-label">Descanso después (min)</span>
                        <input type="number" wire:model="buffer_after_minutes" min="0" class="mt-1 w-full">
                    </label>
                </div>

                <div>
                    <div class="text-sm font-medium text-navy">Horario semanal</div>
                    <p class="mt-1 text-xs text-slate-500">Los días apagados no aceptan reservas públicas.</p>
                    @error('hours') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="mt-3 space-y-2">
                        @foreach ($weekdays as $number => $label)
                            <div class="grid grid-cols-[1fr_auto_auto] items-center gap-2 text-sm">
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" wire:model="hours.{{ $number }}.enabled">
                                    {{ $label }}
                                </label>
                                <input type="time" wire:model="hours.{{ $number }}.starts_at" class="w-[6.75rem] px-2 sm:w-auto sm:px-3">
                                <input type="time" wire:model="hours.{{ $number }}.ends_at" class="w-[6.75rem] px-2 sm:w-auto sm:px-3">
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($editingId)
                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="font-semibold text-navy">Fechas especiales</h3>
                        <p class="mt-1 text-sm text-slate-500">Bloquea un día o reemplaza el horario solo en esa fecha. Afecta a los enlaces públicos.</p>
                        <div class="mt-4 grid gap-3 md:grid-cols-5">
                            <input type="date" wire:model="overrideDate">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" wire:model="overrideBlocked">
                                Bloquear día
                            </label>
                            <input type="time" wire:model="overrideStart">
                            <input type="time" wire:model="overrideEnd">
                            <button type="button" wire:click="addOverride" class="btn btn-primary">Agregar</button>
                            <input type="text" wire:model="overrideReason" placeholder="Motivo" class="md:col-span-5">
                            @error('overrideDate') <span class="field-error md:col-span-5">{{ $message }}</span> @enderror
                            @error('overrideEnd') <span class="field-error md:col-span-5">{{ $message }}</span> @enderror
                        </div>
                        <ul class="mt-4 divide-y divide-slate-100 text-sm">
                            @forelse ($overrides as $override)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <span>
                                        {{ $override->date->format('d/m/Y') }}
                                        · {{ $override->is_blocked ? 'Bloqueado' : $override->startsLabel().'–'.$override->endsLabel() }}
                                        @if ($override->reason) · {{ $override->reason }} @endif
                                    </span>
                                    <button type="button" wire:click="removeOverride({{ $override->id }})" class="shrink-0 text-rose-700">Quitar</button>
                                </li>
                            @empty
                                <li class="py-3 text-slate-500">Sin excepciones.</li>
                            @endforelse
                        </ul>
                    </div>
                @endif

                <x-slot:footer>
                    @if ($editingId && $canDelete)
                        <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="¿Eliminar este calendario?" class="btn btn-danger sm:mr-auto">Eliminar</button>
                    @endif
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar calendario</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
