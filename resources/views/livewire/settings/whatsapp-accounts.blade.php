@php
    $copyIcon = '<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path stroke-linecap="round" d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>';
    $qualityTone = fn ($quality) => match (strtoupper((string) $quality)) {
        'GREEN' => 'bg-emerald-100 text-emerald-800',
        'YELLOW' => 'bg-amber-100 text-amber-800',
        'RED' => 'bg-rose-100 text-rose-800',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp

<div class="{{ $embedded ? 'no-scrollbar flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain' : 'space-y-6' }}">
    @unless ($embedded)
        <x-page-header title="WhatsApp" subtitle="Líneas conectadas a la API oficial, pruebas y datos para Meta.">
            <x-slot:actions>
                <a href="{{ route('whatsapp.inbox') }}" wire:navigate class="btn btn-secondary">Ver chats</a>
                <button type="button" wire:click="newAccount" class="btn btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    Agregar línea
                </button>
            </x-slot:actions>
        </x-page-header>
    @else
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('whatsapp.inbox') }}" wire:navigate class="btn btn-secondary">Ver chats</a>
            <button type="button" wire:click="newAccount" class="btn btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                Agregar línea
            </button>
        </div>
    @endunless

    {{-- Datos para Meta --}}
    <section class="glass-strong rounded-2xl p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold text-navy">Conexión con Meta</h2>
                <p class="mt-1 text-sm text-slate-500">Esta URL es la misma para todas las líneas. En cada app de Meta pégala junto con el verify token de la línea.</p>
            </div>
            <div
                x-data="{ copied: false }"
                class="flex w-full min-w-0 items-center gap-2 rounded-xl border border-violet-200/80 bg-white/80 py-1.5 pl-3 pr-1.5 sm:w-auto sm:max-w-full"
            >
                <code class="min-w-0 truncate text-xs text-slate-700">{{ $webhookUrl }}</code>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm shrink-0"
                    x-on:click="navigator.clipboard.writeText(@js($webhookUrl)); copied = true; setTimeout(() => copied = false, 1800)"
                >{!! $copyIcon !!}<span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span></button>
            </div>
        </div>
        <ul class="mt-4 grid gap-2 text-xs text-slate-600 sm:grid-cols-3">
            <li class="flex items-start gap-2 rounded-xl bg-violet-50/80 px-3 py-2"><span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-violet-600 text-[10px] font-semibold text-white">1</span><span>Suscribe el campo <strong>messages</strong>.</span></li>
            <li class="flex items-start gap-2 rounded-xl bg-violet-50/80 px-3 py-2"><span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-violet-600 text-[10px] font-semibold text-white">2</span><span>Con la app WhatsApp Business del celular, suma <strong>smb_message_echoes</strong> e <strong>history</strong>.</span></li>
            <li class="flex items-start gap-2 rounded-xl bg-violet-50/80 px-3 py-2"><span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-violet-600 text-[10px] font-semibold text-white">3</span><span>El CRM reparte cada mensaje a su línea por el Phone number ID.</span></li>
        </ul>
    </section>

    {{-- Líneas --}}
    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($accounts as $account)
            @php($check = $checks[$account->id] ?? null)
            @php($lastAt = $account->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($account->conversations_max_last_message_at)->timezone(config('app.timezone')) : null)
            <article class="glass-strong flex flex-col gap-4 rounded-2xl p-5" wire:key="wa-account-{{ $account->id }}">
                <div class="flex items-start gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-600 text-white shadow-sm">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12Z"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="truncate text-base font-semibold text-navy">{{ $account->name }}</h3>
                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium {{ $account->configured() ? 'bg-emerald-100 text-emerald-800' : ($account->isComplete() ? 'bg-slate-100 text-slate-600' : 'bg-amber-100 text-amber-800') }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $account->configured() ? 'bg-emerald-500' : ($account->isComplete() ? 'bg-slate-400' : 'bg-amber-500') }}"></span>{{ $account->statusLabel() }}
                            </span>
                        </div>
                        <p class="mt-0.5 truncate text-sm text-slate-500">{{ $account->display_phone ?: 'Número sin consultar' }}</p>
                        <p class="truncate text-[11px] text-slate-400">ID {{ $account->phone_number_id }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <button type="button" wire:click="edit({{ $account->id }})" class="btn-icon hover:text-violet-700" title="Editar" aria-label="Editar línea">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        </button>
                        <button type="button" wire:click="toggleActive({{ $account->id }})" class="btn-icon hover:text-violet-700" title="{{ $account->is_active ? 'Pausar' : 'Activar' }}" aria-label="{{ $account->is_active ? 'Pausar línea' : 'Activar línea' }}">
                            @if ($account->is_active)
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M9 6v12M15 6v12"/></svg>
                            @else
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linejoin="round" d="m8 5 11 7-11 7Z"/></svg>
                            @endif
                        </button>
                    </div>
                </div>

                <dl class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-violet-50/80 px-2 py-2">
                        <dd class="text-lg font-semibold text-navy">{{ $account->conversations_count }}</dd>
                        <dt class="text-[11px] text-slate-500">Chats</dt>
                    </div>
                    <div class="rounded-xl bg-violet-50/80 px-2 py-2">
                        <dd class="text-lg font-semibold {{ (int) $account->conversations_sum_unread_count > 0 ? 'text-violet-700' : 'text-navy' }}">{{ (int) $account->conversations_sum_unread_count }}</dd>
                        <dt class="text-[11px] text-slate-500">Sin leer</dt>
                    </div>
                    <div class="rounded-xl bg-violet-50/80 px-2 py-2">
                        <dd class="truncate text-sm font-semibold leading-7 text-navy">{{ $lastAt ? ($lastAt->isToday() ? $lastAt->format('H:i') : $lastAt->format('d/m')) : '—' }}</dd>
                        <dt class="text-[11px] text-slate-500">Último mensaje</dt>
                    </div>
                </dl>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="check({{ $account->id }})" wire:loading.attr="disabled" wire:target="check({{ $account->id }})" class="btn btn-primary btn-sm">
                        <span wire:loading.remove wire:target="check({{ $account->id }})">Probar conexión</span>
                        <span wire:loading wire:target="check({{ $account->id }})">Probando…</span>
                    </button>
                    <button type="button" wire:click="syncHistory({{ $account->id }})" wire:loading.attr="disabled" wire:target="syncHistory({{ $account->id }})" class="btn btn-secondary btn-sm">Traer historial del celular</button>
                    <div x-data="{ copied: false }" class="ml-auto">
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            title="Copiar el verify token de esta línea"
                            x-on:click="navigator.clipboard.writeText(@js($account->verifyToken())); copied = true; setTimeout(() => copied = false, 1800)"
                        >{!! $copyIcon !!}<span x-text="copied ? 'Copiado' : 'Verify token'">Verify token</span></button>
                    </div>
                </div>

                @if (isset($notices[$account->id]))
                    <p class="rounded-xl bg-violet-50/80 px-3 py-2 text-sm text-slate-600">{{ $notices[$account->id] }}</p>
                @endif

                @if ($check)
                    @if ($check['ok'])
                        <div class="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4">
                            <p class="flex items-center gap-2 text-sm font-medium text-emerald-900">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                La API responde correctamente
                            </p>
                            <dl class="grid grid-cols-2 gap-3 text-sm">
                                <div><dt class="text-xs text-slate-500">Teléfono</dt><dd class="font-medium text-navy">{{ $check['phone'] }}</dd></div>
                                <div><dt class="text-xs text-slate-500">Nombre verificado</dt><dd class="font-medium text-navy">{{ $check['name'] }}</dd></div>
                                <div><dt class="text-xs text-slate-500">Calidad</dt><dd><span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $qualityTone($check['quality']) }}">{{ $check['quality'] }}</span></dd></div>
                                <div><dt class="text-xs text-slate-500">Mensajes en el CRM</dt><dd class="font-medium text-navy">{{ $check['messages'] }}</dd></div>
                            </dl>
                            @if ($check['messages'] === 0)
                                <p class="text-xs text-slate-600">Aún no ha llegado ningún mensaje. Escribe a {{ $check['phone'] }} desde otro WhatsApp para probar la recepción.</p>
                            @else
                                <p class="text-xs text-slate-600">Último mensaje{{ $check['last_at'] ? ' · '.$check['last_at'] : '' }}: {{ \Illuminate\Support\Str::limit((string) $check['last'], 90) }}</p>
                            @endif
                        </div>
                    @else
                        <div class="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50/80 p-3 text-sm text-rose-800">
                            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v5m0 3.5h.01"/></svg>
                            <p>{{ $check['error'] }}</p>
                        </div>
                    @endif
                @endif
            </article>
        @empty
            <section class="glass-strong flex flex-col items-center gap-3 rounded-2xl px-6 py-14 text-center lg:col-span-2">
                <span class="flex h-14 w-14 items-center justify-center rounded-full bg-violet-100 text-violet-600">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12Z"/></svg>
                </span>
                <p class="text-base font-semibold text-navy">Conecta tu primera línea</p>
                <p class="max-w-sm text-sm text-slate-500">Cada línea es un número de WhatsApp de la API oficial. Puedes conectar todos los que necesites.</p>
                <button type="button" wire:click="newAccount" class="btn btn-primary">Agregar línea</button>
            </section>
        @endforelse
    </div>

    {{-- Modal: nueva línea / editar línea --}}
    @if ($editing !== null)
        @teleport('body')
            <x-modal
                :title="$editing ? 'Editar línea' : 'Nueva línea'"
                :subtitle="$editing ? 'Cambia los datos de la línea. Los secretos solo se reemplazan si escribes uno nuevo.' : 'Conecta un número de WhatsApp de la API oficial.'"
                kicker="WhatsApp"
                close="cancel"
                form="save"
                size="xl"
                body-class="space-y-6"
            >
                <section class="space-y-4">
                    <h3 class="text-sm font-semibold text-navy">Identificación</h3>
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="block">
                            <span class="field-label">Nombre de la línea</span>
                            <input type="text" wire:model="name" placeholder="Ventas, Soporte…" class="mt-1 w-full" autocomplete="off">
                            @error('name') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Phone number ID</span>
                            <input type="text" wire:model="phone_number_id" inputmode="numeric" class="mt-1 w-full" autocomplete="off">
                            @error('phone_number_id') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">ID de la cuenta (WABA) <span class="font-normal text-slate-400">· opcional</span></span>
                            <input type="text" wire:model="waba_id" inputmode="numeric" class="mt-1 w-full" autocomplete="off">
                            @error('waba_id') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Versión de la API</span>
                            <input type="text" wire:model="graph_version" placeholder="v22.0" class="mt-1 w-full" autocomplete="off">
                            @error('graph_version') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </section>

                <section class="space-y-4 border-t border-violet-100 pt-5">
                    <div>
                        <h3 class="text-sm font-semibold text-navy">Credenciales</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Se guardan cifradas. Los encuentras en tu app de Meta for Developers.</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="block">
                            <span class="field-label">Token de acceso{{ $editing ? ' · vacío = no cambiar' : '' }}</span>
                            <input type="password" wire:model="access_token" class="mt-1 w-full" autocomplete="new-password">
                            @error('access_token') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">App secret{{ $editing ? ' · vacío = no cambiar' : '' }}</span>
                            <input type="password" wire:model="app_secret" class="mt-1 w-full" autocomplete="new-password">
                            @error('app_secret') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <div class="md:col-span-2">
                            <span class="field-label">Verify token <span class="font-normal text-slate-400">(lo pegas en Meta)</span></span>
                            <div class="mt-1 flex gap-2">
                                <input type="text" wire:model="verify_token" class="w-full min-w-0 font-mono" autocomplete="off">
                                <button type="button" wire:click="generateVerifyToken" class="btn btn-secondary shrink-0">Generar</button>
                            </div>
                            @error('verify_token') <span class="field-error block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </section>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-violet-100 bg-violet-50/60 px-4 py-3">
                    <input type="checkbox" wire:model="is_active" class="mt-0.5 rounded">
                    <span>
                        <span class="block text-sm font-medium text-navy">Línea activa</span>
                        <span class="block text-xs text-slate-500">Si la pausas, deja de recibir y enviar mensajes, pero conserva sus chats.</span>
                    </span>
                </label>

                <x-slot:footer>
                    @if ($editing)
                        <button type="button" wire:click="delete({{ $editing }})" wire:confirm="¿Eliminar esta línea? Sus chats se conservan." class="btn btn-danger sm:mr-auto">Eliminar línea</button>
                    @endif
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar línea</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
