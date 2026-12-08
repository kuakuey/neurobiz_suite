<div hidden>
    @if ($open)
        @teleport('body')
            <x-modal title="Nueva reunión" close="cancel" form="save" size="xl" body-class="grid content-start gap-4 md:grid-cols-2">
                <label class="block md:col-span-2">
                    <span class="field-label">Título</span>
                    <input type="text" wire:model="title" class="mt-1 w-full">
                    @error('title') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Calendario</span>
                    <select wire:model="calendar_id" class="mt-1 w-full">
                        @foreach ($calendars as $calendar)
                            <option value="{{ $calendar->id }}">{{ $calendar->name }}</option>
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
                    <span class="field-label">Inicio</span>
                    <input type="datetime-local" wire:model="starts_at" class="mt-1 w-full">
                    @error('starts_at') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Duración (min)</span>
                    <input type="number" wire:model="duration" min="5" class="mt-1 w-full">
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Lugar o enlace</span>
                    <input type="text" wire:model="location" class="mt-1 w-full" placeholder="https:// o dirección">
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Descripción</span>
                    <textarea wire:model="description" rows="2" class="mt-1 w-full"></textarea>
                </label>
                <div class="md:col-span-2">
                    <div class="field-label">Contacto del CRM</div>
                    @if ($person_id)
                        <div class="mt-1 flex items-center gap-2 text-sm">
                            <span class="font-medium">{{ $personLabel }}</span>
                            <button type="button" wire:click="clearPerson" class="text-teal-700">Quitar</button>
                        </div>
                    @else
                        <input type="search" wire:model.live.debounce.300ms="personQuery" placeholder="Buscar por nombre o correo" class="mt-1 w-full">
                        @if ($people->isNotEmpty())
                            <ul class="mt-1 overflow-hidden rounded-lg border border-slate-200">
                                @foreach ($people as $person)
                                    <li>
                                        <button type="button" wire:click="pickPerson({{ $person->id }})" class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-50">
                                            {{ $person->name }} <span class="text-slate-500">{{ $person->email }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
                <label class="block">
                    <span class="field-label">Invitar a</span>
                    <input type="text" wire:model="invite_name" placeholder="Nombre" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Correo del invitado</span>
                    <input type="email" wire:model="invite_email" class="mt-1 w-full">
                    @error('invite_email') <span class="field-error block">{{ $message }}</span> @enderror
                </label>

                <x-slot:footer>
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear reunión</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
