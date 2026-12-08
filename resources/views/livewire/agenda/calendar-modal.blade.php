<div hidden>
    @if ($open)
        @teleport('body')
            <x-modal
                :title="$editingId ? 'Editar calendario' : 'Nuevo calendario'"
                :subtitle="$editingId ? 'Cambia los datos, los horarios y las reglas de reserva.' : 'Nombre, horarios y reglas para recibir reuniones.'"
                close="cancel"
                form="save"
                size="3xl"
                body-class=""
            >
                <x-slot:actions>
                    @if ($editingId)
                        <button type="button" wire:click="toggle({{ $editingId }})" class="btn btn-ghost btn-sm">{{ $is_active ? 'Desactivar' : 'Activar' }}</button>
                    @endif
                </x-slot:actions>

                {{-- Dos páginas, como un libro: izquierda datos y reglas; derecha horarios y fechas especiales. --}}
                <div class="grid gap-6 lg:grid-cols-2 lg:gap-0">
                <div class="space-y-6 lg:pr-6">

                {{-- Datos --}}
                <section class="space-y-4">
                    <h3 class="text-sm font-semibold text-navy">Datos del calendario</h3>
                    <label class="block">
                        <span class="field-label">Nombre</span>
                        <input type="text" wire:model="name" class="mt-1 w-full" placeholder="Ej. Comercial, Coaching…">
                        @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="field-label">Descripción <span class="font-normal text-slate-400">(opcional)</span></span>
                        <textarea wire:model="description" rows="2" class="mt-1 w-full"></textarea>
                    </label>
                    <div>
                        <div class="field-label">Color</div>
                        <div class="mt-2 flex flex-wrap gap-2.5">
                            @foreach ($colors as $hex => $label)
                                <label class="cursor-pointer">
                                    <input type="radio" wire:model="color" value="{{ $hex }}" class="peer sr-only">
                                    <span class="block h-7 w-7 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-navy peer-focus-visible:ring-2" style="background: {{ $hex }}" title="{{ $label }}"></span>
                                </label>
                            @endforeach
                        </div>
                        @error('color') <span class="field-error block">{{ $message }}</span> @enderror
                    </div>
                    <label class="block sm:max-w-sm">
                        <span class="field-label">Zona horaria</span>
                        <select wire:model="timezone" class="mt-1 w-full">
                            @foreach ($timezones as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('timezone') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                </section>

                {{-- Reglas de reserva --}}
                <section class="space-y-3 border-t border-slate-100 pt-5">
                    <div>
                        <h3 class="text-sm font-semibold text-navy">Reglas de reserva</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Se aplican a los enlaces públicos de este calendario.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <span class="field-label">Anticipación mínima</span>
                            <div class="mt-1 flex gap-2">
                                <input type="number" wire:model="min_notice_amount" min="0" class="w-full min-w-0">
                                <select wire:model="min_notice_unit" class="w-28 shrink-0">
                                    <option value="hours">Horas</option>
                                    <option value="days">Días</option>
                                </select>
                            </div>
                            @error('min_notice_amount') <span class="field-error block">{{ $message }}</span> @enderror
                        </div>
                        <label class="block">
                            <span class="field-label">Intervalo entre horarios</span>
                            <select wire:model="slot_interval_minutes" class="mt-1 w-full">
                                @foreach ([15, 20, 30, 60] as $minutes)
                                    <option value="{{ $minutes }}">{{ $minutes }} min</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="field-label">Máximo de reuniones por día</span>
                            <input type="number" wire:model="maxMeetings" min="1" placeholder="Sin límite" class="mt-1 w-full">
                            @error('maxMeetings') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Descanso antes (min)</span>
                            <input type="number" wire:model="buffer_before_minutes" min="0" class="mt-1 w-full">
                            @error('buffer_before_minutes') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Descanso después (min)</span>
                            <input type="number" wire:model="buffer_after_minutes" min="0" class="mt-1 w-full">
                            @error('buffer_after_minutes') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </section>

                </div>
                <div class="space-y-6 border-t border-slate-100 pt-6 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">

                {{-- Horario semanal --}}
                <section class="space-y-3">
                    <div>
                        <h3 class="text-sm font-semibold text-navy">Horario semanal</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Marca los días en que atiendes. Un día puede tener dos horarios, por ejemplo de 09:00 a 12:00 y de 14:00 a 16:00.</p>
                    </div>
                    @error('hours') <p class="field-error">{{ $message }}</p> @enderror

                    <div class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200">
                        @foreach ($weekdays as $number => $label)
                            @php
                                $enabled = (bool) ($hours[$number]['enabled'] ?? false);
                                $second = (bool) ($hours[$number]['second_enabled'] ?? false);
                            @endphp
                            <div wire:key="hours-{{ $number }}" class="flex flex-wrap items-start gap-x-4 gap-y-2 px-3 py-3 sm:px-4 {{ $enabled ? 'bg-white' : 'bg-slate-50/70' }}">
                                <label class="flex w-28 shrink-0 cursor-pointer items-center gap-2 pt-1.5 text-sm font-medium {{ $enabled ? 'text-navy' : 'text-slate-400' }}">
                                    <input type="checkbox" wire:model.live="hours.{{ $number }}.enabled" class="rounded">
                                    {{ $label }}
                                </label>

                                @if ($enabled)
                                    <div class="min-w-0 flex-1 space-y-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <input type="time" wire:model="hours.{{ $number }}.starts_at" class="w-[7rem] px-2" aria-label="{{ $label }} inicio">
                                            <span class="text-sm text-slate-400">a</span>
                                            <input type="time" wire:model="hours.{{ $number }}.ends_at" class="w-[7rem] px-2" aria-label="{{ $label }} fin">
                                            @unless ($second)
                                                <button type="button" wire:click="addSecondRange('{{ $number }}')" class="rounded-lg px-2 py-1.5 text-xs font-medium text-teal-700 hover:bg-teal-50">+ Otro horario</button>
                                            @endunless
                                        </div>
                                        @if ($second)
                                            <div class="flex flex-wrap items-center gap-2">
                                                <input type="time" wire:model="hours.{{ $number }}.second_starts_at" class="w-[7rem] px-2" aria-label="{{ $label }} segundo inicio">
                                                <span class="text-sm text-slate-400">a</span>
                                                <input type="time" wire:model="hours.{{ $number }}.second_ends_at" class="w-[7rem] px-2" aria-label="{{ $label }} segundo fin">
                                                <button type="button" wire:click="removeSecondRange('{{ $number }}')" class="rounded-lg px-2 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">Quitar</button>
                                            </div>
                                        @endif
                                    </div>
                                    <button type="button" wire:click="copyDayToOthers('{{ $number }}')" class="shrink-0 rounded-lg px-2 py-1.5 text-xs font-medium text-slate-500 hover:bg-slate-100" title="Copiar este horario a los demás días activos">Copiar a los demás</button>
                                @else
                                    <span class="pt-1.5 text-sm text-slate-400">No disponible</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- Fechas especiales --}}
                @if ($editingId)
                    <section class="space-y-4 border-t border-slate-100 pt-5">
                        <div>
                            <h3 class="text-sm font-semibold text-navy">Fechas especiales</h3>
                            <p class="mt-0.5 text-xs text-slate-500">Bloquea un día o cambia el horario solo en esa fecha. Afecta a los enlaces públicos.</p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block">
                                <span class="field-label">Fecha</span>
                                <input type="date" wire:model="overrideDate" class="mt-1 w-full">
                                @error('overrideDate') <span class="field-error block">{{ $message }}</span> @enderror
                            </label>
                            <label class="block">
                                <span class="field-label">Motivo <span class="font-normal text-slate-400">(opcional)</span></span>
                                <input type="text" wire:model="overrideReason" placeholder="Feriado, vacaciones…" class="mt-1 w-full">
                            </label>
                        </div>
                        <label class="flex cursor-pointer items-center gap-2 text-sm">
                            <input type="checkbox" wire:model.live="overrideBlocked" class="rounded">
                            Bloquear todo el día
                        </label>
                        @unless ($overrideBlocked)
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="time" wire:model="overrideStart" class="w-[7rem] px-2" aria-label="Inicio de la fecha especial">
                                <span class="text-sm text-slate-400">a</span>
                                <input type="time" wire:model="overrideEnd" class="w-[7rem] px-2" aria-label="Fin de la fecha especial">
                            </div>
                            @error('overrideEnd') <span class="field-error block">{{ $message }}</span> @enderror
                        @endunless
                        <div>
                            <button type="button" wire:click="addOverride" class="btn btn-secondary btn-sm">Agregar fecha especial</button>
                        </div>

                        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm">
                            @forelse ($overrides as $override)
                                <li wire:key="override-{{ $override->id }}" class="flex items-center justify-between gap-3 px-3 py-2.5">
                                    <span class="min-w-0">
                                        <span class="font-medium text-navy">{{ $override->date->format('d/m/Y') }}</span>
                                        <span class="text-slate-500">· {{ $override->is_blocked ? 'Bloqueado' : $override->startsLabel().' a '.$override->endsLabel() }}</span>
                                        @if ($override->reason)
                                            <span class="text-slate-400">· {{ $override->reason }}</span>
                                        @endif
                                    </span>
                                    <button type="button" wire:click="removeOverride({{ $override->id }})" class="shrink-0 text-xs font-medium text-rose-700">Quitar</button>
                                </li>
                            @empty
                                <li class="px-3 py-3 text-slate-500">Sin fechas especiales.</li>
                            @endforelse
                        </ul>
                    </section>
                @endif

                </div>
                </div>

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
