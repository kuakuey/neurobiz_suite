<div hidden>
    @if ($open)
        @teleport('body')
            <x-modal :title="$editing ? 'Editar evento' : 'Nuevo evento'" close="cancel" form="save" subtitle="Lo ve todo el equipo. Horario de Ecuador.">
                <label class="block">
                    <span class="field-label">Título</span>
                    <input type="text" wire:model="title" class="mt-1 w-full">
                    @error('title') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Fecha y hora</span>
                    <input type="datetime-local" wire:model="starts_at" class="mt-1 w-full">
                    @error('starts_at') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Lugar</span>
                    <input type="text" wire:model="location" class="mt-1 w-full" placeholder="Salón, enlace o ciudad">
                    @error('location') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Descripción</span>
                    <textarea wire:model="description" rows="3" class="mt-1 w-full"></textarea>
                    @error('description') <span class="field-error block">{{ $message }}</span> @enderror
                </label>

                <x-slot:footer>
                    @if ($editing)
                        <button type="button" wire:click="delete" wire:confirm="¿Eliminar este evento?" class="btn btn-danger mr-auto">Eliminar</button>
                    @endif
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">{{ $editing ? 'Guardar' : 'Crear evento' }}</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
