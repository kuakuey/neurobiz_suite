<div hidden>
    @if ($open && $meeting)
        @teleport('body')
            @php
                $locked = ! $canEdit || $meeting->status->value !== 'scheduled';
                $isScheduled = $meeting->status->value === 'scheduled';
            @endphp
            <x-modal
                :title="$meeting->title"
                :subtitle="$meeting->whenLabel().' · '.$meeting->status->label()"
                close="close"
                size="2xl"
                body-class="grid content-start gap-6 lg:grid-cols-5"
            >
                <x-slot:actions>
                    @unless ($canEdit)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Solo lectura</span>
                    @endunless
                </x-slot:actions>

                <form id="meeting-detail-form" wire:submit="save" class="space-y-3 lg:col-span-3">
                    <label class="block">
                        <span class="field-label">Título</span>
                        <input type="text" wire:model="title" class="mt-1 w-full" @disabled($locked)>
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block">
                            <span class="field-label">Calendario</span>
                            <select wire:model="calendar_id" class="mt-1 w-full" @disabled($locked)>
                                @foreach ($calendars as $calendar)
                                    <option value="{{ $calendar->id }}">{{ $calendar->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="field-label">Tipo</span>
                            <select wire:model="kind" class="mt-1 w-full" @disabled($locked)>
                                @foreach ($kinds as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="field-label">Inicio</span>
                            <input type="datetime-local" wire:model="starts_at" class="mt-1 w-full" @disabled($locked)>
                            @error('starts_at') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Duración (min)</span>
                            <input type="number" wire:model="duration" class="mt-1 w-full" @disabled($locked)>
                        </label>
                    </div>
                    <label class="block">
                        <span class="field-label">Lugar o enlace</span>
                        <input type="text" wire:model="location" class="mt-1 w-full" @disabled($locked)>
                    </label>
                    <label class="block">
                        <span class="field-label">Descripción</span>
                        <textarea wire:model="description" rows="3" class="mt-1 w-full" @disabled($locked)></textarea>
                    </label>
                    @if ($meeting->guest_note)
                        <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">Nota del invitado: {{ $meeting->guest_note }}</p>
                    @endif
                    @if ($meeting->person)
                        <p class="text-sm">Contacto: <a href="{{ route('people.show', $meeting->person) }}" wire:navigate class="text-teal-700">{{ $meeting->person->name }}</a></p>
                    @endif
                </form>

                <section class="lg:col-span-2">
                    <h3 class="font-semibold text-navy">Participantes</h3>
                    <ul class="mt-3 divide-y divide-slate-100 text-sm">
                        @forelse ($meeting->guests as $guest)
                            <li class="py-3">
                                <div class="font-medium">{{ $guest->name }}</div>
                                <div class="break-all text-xs text-slate-500">{{ $guest->email }} · {{ $guest->status->label() }}</div>
                                @if ($canEdit && $isScheduled)
                                    <button type="button" wire:click="resend({{ $guest->id }})" class="mt-1 text-xs text-teal-700">Reenviar</button>
                                @endif
                            </li>
                        @empty
                            <li class="py-3 text-slate-500">Todavía no hay invitados.</li>
                        @endforelse
                    </ul>
                    @if ($canEdit && $isScheduled)
                        <form wire:submit="invite" class="mt-4 space-y-2">
                            <input type="text" wire:model="invite_name" placeholder="Nombre" class="w-full">
                            <input type="email" wire:model="invite_email" placeholder="Correo" class="w-full">
                            @error('invite_email') <span class="field-error block">{{ $message }}</span> @enderror
                            <button type="submit" class="btn btn-secondary w-full">Invitar</button>
                        </form>
                    @endif
                </section>

                @if ($canEdit && $isScheduled)
                    <x-slot:footer>
                        <button type="button" wire:click="cancel" wire:confirm="¿Cancelar esta reunión?" class="btn btn-danger sm:mr-auto">Cancelar reunión</button>
                        <button type="button" wire:click="complete" class="btn btn-secondary">Realizada</button>
                        <button type="submit" form="meeting-detail-form" class="btn btn-primary">Guardar cambios</button>
                    </x-slot:footer>
                @endif
            </x-modal>
        @endteleport
    @endif
</div>
