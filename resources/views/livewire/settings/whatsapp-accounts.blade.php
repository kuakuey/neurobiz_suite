<div class="space-y-6">
    <x-page-header title="WhatsApp" subtitle="Líneas conectadas a la API oficial, pruebas y datos para Meta.">
        <x-slot:actions>
            <button type="button" wire:click="newAccount" class="btn btn-primary btn-sm">Agregar línea</button>
        </x-slot:actions>
    </x-page-header>

    <section class="max-w-3xl space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-navy">Datos para Meta (iguales para todas las líneas)</h2>
        <p class="text-sm text-slate-600">Callback URL: <code class="rounded bg-slate-100 px-1">{{ $webhookUrl }}</code></p>
        <p class="text-sm text-slate-500">En cada app de Meta pega esta URL y el verify token de la línea. Suscribe <span class="font-medium">messages</span>. Si el número usa la app WhatsApp Business del celular, suscribe también <span class="font-medium">smb_message_echoes</span> e <span class="font-medium">history</span>. El CRM reparte cada mensaje a su línea por el Phone number ID.</p>
    </section>

    @if ($editing !== null)
        <form wire:submit="save" class="max-w-3xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-navy">{{ $editing ? 'Editar línea' : 'Nueva línea' }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Nombre de la línea</label>
                    <input type="text" wire:model="name" placeholder="Ventas, Soporte…" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Phone number ID</label>
                    <input type="text" wire:model="phone_number_id" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('phone_number_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">WhatsApp Business Account ID (opcional)</label>
                    <input type="text" wire:model="waba_id" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('waba_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Versión de la API</label>
                    <input type="text" wire:model="graph_version" placeholder="v22.0" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('graph_version') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Token de acceso{{ $editing ? ' (vacío = no cambiar)' : '' }}</label>
                    <input type="password" wire:model="access_token" autocomplete="off" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('access_token') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">App secret{{ $editing ? ' (vacío = no cambiar)' : '' }}</label>
                    <input type="password" wire:model="app_secret" autocomplete="off" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('app_secret') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-600">Verify token (lo pegas en Meta)</label>
                    <input type="text" wire:model="verify_token" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('verify_token') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded text-teal-600"> Activa</label>

            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm">Guardar línea</button>
                <button type="button" wire:click="cancel" class="btn btn-secondary btn-sm">Cancelar</button>
            </div>
        </form>
    @endif

    <div class="max-w-3xl space-y-4">
        @forelse ($accounts as $account)
            <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" wire:key="wa-account-{{ $account->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="truncate text-base font-semibold text-navy">{{ $account->name }}</h3>
                        <p class="text-xs text-slate-500">
                            {{ $account->display_phone ?: 'Número sin consultar' }} · ID {{ $account->phone_number_id }} · {{ $account->conversations_count }} chats
                        </p>
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $account->configured() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $account->statusLabel() }}</span>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="check({{ $account->id }})" class="btn btn-secondary btn-sm">Probar conexión</button>
                    <button type="button" wire:click="syncHistory({{ $account->id }})" class="btn btn-secondary btn-sm">Traer historial del celular</button>
                    <button type="button" wire:click="edit({{ $account->id }})" class="btn btn-secondary btn-sm">Editar</button>
                    <button type="button" wire:click="toggleActive({{ $account->id }})" class="btn btn-secondary btn-sm">{{ $account->is_active ? 'Pausar' : 'Activar' }}</button>
                    <button type="button" wire:click="delete({{ $account->id }})" wire:confirm="¿Eliminar esta línea? Sus chats se conservan." class="btn btn-secondary btn-sm text-red-600">Eliminar</button>
                </div>

                @if (isset($notices[$account->id]))
                    <p class="text-sm text-slate-600">{{ $notices[$account->id] }}</p>
                @endif

                @if (isset($checks[$account->id]))
                    @php($check = $checks[$account->id])
                    @if ($check['ok'])
                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-slate-500">Teléfono</dt><dd>{{ $check['phone'] }}</dd></div>
                            <div><dt class="text-slate-500">Nombre verificado</dt><dd>{{ $check['name'] }}</dd></div>
                            <div><dt class="text-slate-500">Calidad</dt><dd>{{ $check['quality'] }}</dd></div>
                            <div><dt class="text-slate-500">Mensajes en el CRM</dt><dd>{{ $check['messages'] }}</dd></div>
                        </dl>
                        @if ($check['messages'] === 0)
                            <p class="text-sm text-slate-600">La API responde. Aún no ha llegado ningún mensaje. Escribe a {{ $check['phone'] }} desde otro WhatsApp.</p>
                        @else
                            <p class="text-sm text-slate-600">Último mensaje{{ $check['last_at'] ? ' · '.$check['last_at'] : '' }}: {{ $check['last'] }}</p>
                        @endif
                    @else
                        <p class="text-sm text-red-600">{{ $check['error'] }}</p>
                    @endif
                @endif
            </section>
        @empty
            <section class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                Aún no hay líneas. Agrega la primera con el botón «Agregar línea».
            </section>
        @endforelse
    </div>
</div>
