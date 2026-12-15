<div hidden>
    @if ($open)
        @teleport('body')
            <x-modal title="Nueva persona" subtitle="Registra un contacto en el CRM." close="cancel" form="save" size="xl" body-class="grid content-start gap-4 md:grid-cols-2">
                <label class="block md:col-span-2">
                    <span class="field-label">Nombre</span>
                    <input type="text" wire:model="name" class="mt-1 w-full" autofocus>
                    @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Teléfono</span>
                    <input type="text" wire:model="phone_raw" placeholder="09xxxxxxxx o +593..." class="mt-1 w-full">
                    @error('phone_raw') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Correo</span>
                    <input type="email" wire:model="email" class="mt-1 w-full">
                    @error('email') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">ID Chatwoot</span>
                    <input type="text" wire:model="chatwoot_contact_id" placeholder="Opcional. Ej. 1134883351" class="mt-1 w-full">
                    @error('chatwoot_contact_id') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Canal</span>
                    <input type="text" wire:model="channel" placeholder="WhatsApp, Instagram, Web…" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Bandeja</span>
                    <input type="text" wire:model="inbox_name" placeholder="Neurito WhatsApp" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Ciudad</span>
                    <input type="text" wire:model="city" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">País</span>
                    <input type="text" wire:model="country" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Empresa que indica</span>
                    <input type="text" wire:model="company_name" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Tipo</span>
                    <select wire:model="contact_type" class="mt-1 w-full">
                        <option value="">Sin indicar</option>
                        <option value="lead">Lead</option>
                        <option value="customer">Cliente</option>
                    </select>
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Etiquetas</span>
                    <input type="text" wire:model="labels" placeholder="bot_activado, interesado" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Origen</span>
                    <select wire:model="source" class="mt-1 w-full">
                        @foreach (['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'chatwoot' => 'Chatwoot', 'referral' => 'Referido', 'reserva' => 'Reserva'] as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="field-label">Gestor</span>
                    <select wire:model="owner_id" class="mt-1 w-full">
                        <option value="">Sin gestor</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="field-label">Empresa</span>
                    <select wire:model="organization_id" class="mt-1 w-full">
                        <option value="">Sin empresa</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="field-label">Rol en la empresa</span>
                    <select wire:model="org_role" class="mt-1 w-full">
                        <option value="decisor">Decisor</option>
                        <option value="rrhh">RRHH</option>
                        <option value="sponsor">Sponsor</option>
                        <option value="otro">Otro</option>
                    </select>
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Notas</span>
                    <textarea wire:model="notes" rows="3" class="mt-1 w-full"></textarea>
                </label>

                <x-slot:footer>
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar persona</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
