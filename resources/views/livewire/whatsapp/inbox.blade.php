@php
    $tz = config('app.timezone');
    $avatarTones = [
        'from-violet-400 to-violet-600',
        'from-fuchsia-400 to-pink-600',
        'from-sky-400 to-indigo-600',
        'from-emerald-400 to-teal-600',
        'from-amber-400 to-orange-600',
        'from-rose-400 to-red-600',
    ];
    $tone = fn ($id) => $avatarTones[$id % count($avatarTones)];
    $dayLabel = function ($date) use ($tz) {
        $date = $date->copy()->timezone($tz);
        if ($date->isToday()) {
            return 'Hoy';
        }
        if ($date->isYesterday()) {
            return 'Ayer';
        }

        return $date->format('d/m/Y');
    };
    $listTime = function ($date) use ($tz) {
        if (! $date) {
            return '';
        }
        $date = $date->copy()->timezone($tz);

        return $date->isToday() ? $date->format('H:i') : ($date->isYesterday() ? 'Ayer' : $date->format('d/m'));
    };
    $typeStyles = [
        'lead' => 'bg-slate-100 text-slate-600',
        'seguimiento' => 'bg-amber-100/80 text-amber-700',
        'prospecto' => 'bg-violet-100/80 text-violet-700',
        'cliente' => 'bg-emerald-100/80 text-emerald-700',
    ];
@endphp

<div class="app-fill flex flex-col gap-4 overflow-hidden" wire:poll.15s.visible>
    <style>
        .wa-layout {
            display: grid;
            gap: 1rem;
            min-height: 0;
            flex: 1;
        }
        @media (min-width: 1024px) {
            .wa-layout {
                grid-template-columns: minmax(0, 23rem) minmax(0, 1fr);
            }
        }
        .wa-thread-bg {
            background-color: rgb(245 243 255 / 0.55);
            background-image:
                radial-gradient(rgb(167 139 250 / 0.16) 1px, transparent 1px);
            background-size: 18px 18px;
        }
        .wa-bubble-out {
            background-image: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%);
            box-shadow: 0 8px 18px -10px rgb(109 40 217 / 0.7);
        }
    </style>

    <x-page-header title="WhatsApp" subtitle="Chats de tus líneas de la API oficial.">
        <x-slot:actions>
            @if ($canToggleGlobalBot)
                <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white/80 px-2.5 py-1">
                    <span class="text-xs font-medium text-slate-600">{{ $botGlobal ? 'Desactivar bot global' : 'Activar bot global' }}</span>
                    <button
                        type="button"
                        wire:click="toggleGlobalBot"
                        role="switch"
                        aria-checked="{{ $botGlobal ? 'true' : 'false' }}"
                        aria-label="{{ $botGlobal ? 'Desactivar bot global' : 'Activar bot global' }}"
                        title="{{ $botGlobal ? 'Desactivar bot global' : 'Activar bot global' }}"
                        class="switch-bot {{ $botGlobal ? 'is-on' : 'is-off' }}"
                    >
                        <span class="switch-bot-knob"></span>
                    </button>
                </div>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (! $configured)
        <section class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 p-4 text-sm text-amber-950">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
            <div>
                <p class="font-medium">Todavía no hay ninguna línea de WhatsApp activa.</p>
                <p class="mt-0.5 text-amber-900/80">Mientras tanto ves un contacto de demostración con una conversación de ejemplo. Un administrador debe agregar el número, el token y el secreto en Configuración → Integraciones → Cuentas de WhatsApp.</p>
                @if (auth()->user()?->isAdmin())
                    <a href="{{ route('settings.whatsapp') }}" class="mt-2 inline-flex font-medium text-violet-700 hover:underline" wire:navigate>Abrir configuración de WhatsApp →</a>
                @endif
            </div>
        </section>
    @endif

    <div class="wa-layout">
        {{-- Lista de chats --}}
        <section class="glass-strong flex min-h-0 flex-col overflow-hidden rounded-2xl {{ $selectedConversation ? 'hidden lg:flex' : 'flex' }}">
            <div class="space-y-3 border-b border-violet-100/80 p-3">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 z-10 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar nombre, número o mensaje" class="w-full !rounded-full !pl-9" aria-label="Buscar chats">
                </div>
                @if ($accounts->count() > 1)
                    <div class="segmented no-scrollbar w-fit" role="group" aria-label="Cuenta de WhatsApp">
                        <button type="button" wire:click="filterAccount(null)" class="segmented-item !text-xs {{ $accountId === null ? 'is-active' : '' }}" aria-pressed="{{ $accountId === null ? 'true' : 'false' }}">Todas</button>
                        @foreach ($accounts as $account)
                            <button type="button" wire:key="wa-account-{{ $account->id }}" wire:click="filterAccount({{ $account->id }})" class="segmented-item !text-xs {{ $accountId === $account->id ? 'is-active' : '' }}" aria-pressed="{{ $accountId === $account->id ? 'true' : 'false' }}">{{ $account->name }}</button>
                        @endforeach
                    </div>
                @endif
            </div>

            <ul class="min-h-0 flex-1 divide-y divide-violet-100/60 overflow-y-auto pb-[env(safe-area-inset-bottom,0px)] lg:pb-0">
                @forelse ($conversations as $conversation)
                    @php($isOpen = $selectedConversation && $selectedConversation->id === $conversation->id)
                    <li wire:key="wa-chat-{{ $conversation->id }}">
                        <button
                            type="button"
                            wire:click="selectConversation({{ $conversation->id }})"
                            class="flex w-full items-center gap-3 px-3 py-3 text-left {{ $isOpen ? 'bg-violet-100/70' : 'hover:bg-violet-50/70' }}"
                        >
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-sm font-semibold text-white shadow-sm {{ $tone($conversation->id) }}">{{ $conversation->initials() }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span class="flex min-w-0 items-center gap-1.5">
                                        <span class="truncate text-sm font-semibold text-navy">{{ $conversation->displayName() }}</span>
                                        @if ($conversation->isDemo())
                                            <span class="shrink-0 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Demo</span>
                                        @endif
                                        @if ($conversation->bot_active)
                                            <span class="shrink-0 rounded-full bg-violet-100 px-1.5 py-0.5 text-[10px] font-medium text-violet-800">Bot</span>
                                        @endif
                                        @if ($conversation->needs_advisor)
                                            <span class="shrink-0 rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">Requiere asesor</span>
                                        @endif
                                    </span>
                                    <span class="shrink-0 text-[11px] {{ $conversation->unread_count > 0 ? 'font-semibold text-violet-700' : 'text-slate-400' }}">{{ $listTime($conversation->last_message_at) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-center justify-between gap-2">
                                    <span class="truncate text-xs {{ $conversation->unread_count > 0 ? 'font-medium text-slate-700' : 'text-slate-500' }}">{{ $conversation->last_message_preview ?: 'Sin mensajes' }}</span>
                                    @if ($conversation->unread_count > 0)
                                        <span class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-violet-600 px-1.5 text-[11px] font-semibold text-white">{{ $conversation->unread_count }}</span>
                                    @endif
                                </span>
                                @if ($conversation->person)
                                    <span class="mt-1 inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-medium {{ $typeStyles[$conversation->person->contactType()] }}">{{ $conversation->person->contactTypeLabel() }}</span>
                                @endif
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-violet-100 text-violet-600">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12Z"/></svg>
                        </span>
                        <p class="text-sm font-medium text-navy">{{ trim($search) !== '' ? 'Sin resultados' : 'Aún no hay chats' }}</p>
                        <p class="text-xs text-slate-500">{{ trim($search) !== '' ? 'Prueba con otro nombre o número.' : 'Cuando llegue un mensaje, el chat aparece aquí.' }}</p>
                    </li>
                @endforelse
            </ul>
        </section>

        {{-- Conversación --}}
        <section class="glass-strong flex min-h-[28rem] min-w-0 flex-col overflow-hidden rounded-2xl lg:min-h-0 {{ $selectedConversation ? 'flex' : 'hidden lg:flex' }}">
            @if ($selectedConversation)
                @php($remaining = $selectedConversation->windowRemaining())
                <header class="flex items-center gap-3 border-b border-violet-100/80 bg-white/60 px-4 py-3">
                    <button type="button" wire:click="closeConversation" class="btn-icon lg:hidden" aria-label="Volver a los chats">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15 6-6 6 6 6"/></svg>
                    </button>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-sm font-semibold text-white shadow-sm {{ $tone($selectedConversation->id) }}">{{ $selectedConversation->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="flex min-w-0 items-center gap-1.5 truncate text-sm font-semibold text-navy">
                            <span class="truncate">{{ $selectedConversation->displayName() }}</span>
                            @if ($selectedConversation->isDemo())
                                <span class="shrink-0 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Demo</span>
                            @endif
                            @if ($selectedConversation->person)
                                <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-medium {{ $typeStyles[$selectedConversation->person->contactType()] }}">{{ $selectedConversation->person->contactTypeLabel() }}</span>
                            @endif
                        </h2>
                        <div class="mt-0.5 flex flex-wrap items-center gap-1">
                            @if ($remaining)
                                <p class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800" title="Tiempo para responder con texto libre">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Ventana: {{ $remaining }}
                                </p>
                            @else
                                <p class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Ventana cerrada</p>
                            @endif
                            @if ($selectedConversation->needs_advisor)
                                <span class="inline-flex rounded-full bg-rose-600 px-2 py-0.5 text-[11px] font-semibold text-white">Requiere asesor</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        @if ($canUseCrmActions)
                            <button type="button" wire:click="openPlusModal" class="btn-icon hover:text-violet-700" title="Agregar" aria-label="Agregar">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
                                </svg>
                            </button>
                        @endif
                        @if ($selectedConversation->person)
                            <a href="{{ route('people.show', $selectedConversation->person) }}" class="btn-icon hover:text-violet-700" title="Contacto" aria-label="Contacto" wire:navigate>
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <circle cx="12" cy="8" r="3.2"/>
                                    <path stroke-linecap="round" d="M5.5 19c1.2-3.2 3.5-4.8 6.5-4.8s5.3 1.6 6.5 4.8"/>
                                </svg>
                            </a>
                        @elseif ($canSaveContact)
                            <button type="button" wire:click="openSaveContactModal" class="btn-icon hover:text-violet-700" title="Agregar a contactos" aria-label="Agregar a contactos">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <circle cx="10" cy="8" r="3.2"/>
                                    <path stroke-linecap="round" d="M3.8 19c1.1-3.2 3.2-4.8 6.2-4.8 1.2 0 2.3.3 3.2.8"/>
                                    <path stroke-linecap="round" d="M18 14v6M15 17h6"/>
                                </svg>
                            </button>
                        @endif
                        @if ($canReply)
                            <button
                                type="button"
                                wire:click="toggleBot"
                                role="switch"
                                aria-checked="{{ $selectedConversation->bot_active ? 'true' : 'false' }}"
                                aria-label="{{ $selectedConversation->bot_active ? 'Desactivar bot' : 'Activar bot' }}"
                                title="{{ $selectedConversation->bot_active ? 'Bot activo' : 'Activar bot' }}"
                                class="switch-bot {{ $selectedConversation->bot_active ? 'is-on' : 'is-off' }}"
                            >
                                <span class="switch-bot-knob"></span>
                            </button>
                        @endif
                    </div>
                </header>

                <div
                    wire:key="wa-thread-{{ $selectedConversation->id }}-{{ $messages->last()?->id }}"
                    x-data
                    x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
                    class="wa-thread-bg min-h-0 flex-1 space-y-1.5 overflow-y-auto px-3 py-4 sm:px-6"
                >
                    @php($lastDay = null)
                    @forelse ($messages as $message)
                        @php($outbound = $message->direction === 'outbound')
                        @php($day = $message->wa_timestamp ? $dayLabel($message->wa_timestamp) : null)
                        @if ($day && $day !== $lastDay)
                            <div class="flex justify-center py-2">
                                <span class="rounded-full bg-white/90 px-3 py-0.5 text-[11px] font-medium text-slate-500 shadow-sm">{{ $day }}</span>
                            </div>
                            @php($lastDay = $day)
                        @endif
                        <div class="flex {{ $outbound ? 'justify-end' : 'justify-start' }}" wire:key="wa-msg-{{ $message->id }}">
                            <div class="max-w-[82%] px-3.5 py-2 text-sm sm:max-w-[70%] {{ $outbound ? 'wa-bubble-out rounded-2xl rounded-br-md text-white' : 'rounded-2xl rounded-bl-md bg-white text-slate-800 shadow-sm' }}">
                                @if ($outbound && $message->sender)
                                    <p class="mb-0.5 text-[11px] font-medium text-violet-100">{{ $message->sender->name }}</p>
                                @endif
                                <p class="whitespace-pre-wrap break-words leading-relaxed">{{ $message->body }}</p>
                                <p class="mt-1 flex items-center justify-end gap-1 text-[10px] {{ $outbound ? 'text-violet-100/90' : 'text-slate-400' }}">
                                    {{ $message->wa_timestamp?->timezone($tz)->format('H:i') }}
                                    @if ($outbound)
                                        @if ($message->status === 'failed')
                                            <svg class="h-3.5 w-3.5 text-rose-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-label="Falló"><path stroke-linecap="round" d="M12 8v5m0 3.5h.01"/><circle cx="12" cy="12" r="9"/></svg>
                                        @elseif (in_array($message->status, ['delivered', 'read'], true))
                                            <svg class="h-3.5 w-3.5 {{ $message->status === 'read' ? 'text-sky-200' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-label="{{ $message->statusLabel() }}"><path stroke-linecap="round" stroke-linejoin="round" d="m2 13 4 4L14 8M10 15l2 2 8-9"/></svg>
                                        @else
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-label="Enviado"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        @endif
                                    @endif
                                </p>
                                @if ($message->error)
                                    <p class="mt-1 rounded-lg bg-rose-500/20 px-2 py-1 text-[11px] text-rose-50">{{ $message->error }}</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-slate-500">Esta conversación no tiene mensajes.</p>
                    @endforelse
                </div>

                <div class="border-t border-violet-100/80 bg-white/70 p-3 pb-[max(1.25rem,calc(0.75rem+env(safe-area-inset-bottom,0px)))]">
                    @if ($canReply && $selectedConversation->withinServiceWindow() && $selectedConversation->bot_active)
                        <p class="px-1 text-sm text-slate-500">El bot está atendiendo este chat. Apágalo para escribir.</p>
                    @elseif ($canReply && $selectedConversation->withinServiceWindow())
                        <form wire:submit="send" class="flex items-end gap-2">
                            <textarea
                                wire:model="draft"
                                rows="1"
                                placeholder="Escribe un mensaje"
                                aria-label="Mensaje"
                                x-data
                                x-on:input="$el.style.height='auto'; $el.style.height=Math.min($el.scrollHeight, 140)+'px'"
                                x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send().then(() => { $el.style.height='auto' }) }"
                                class="max-h-36 min-h-[2.5rem] flex-1 resize-none !rounded-2xl"
                            ></textarea>
                            <button type="submit" class="btn btn-primary h-10 w-10 shrink-0 !rounded-full !p-0" aria-label="Enviar">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </button>
                        </form>
                        @if ($selectedConversation->isDemo())
                            <p class="mt-1.5 px-1 text-[11px] text-slate-400">Demostración: el mensaje se queda en este chat y no sale a WhatsApp.</p>
                        @endif
                        @error('draft') <p class="field-error">{{ $message }}</p> @enderror
                    @elseif ($canReply)
                        <div class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                            <p>Pasaron más de 24 horas desde el último mensaje del cliente. La API oficial solo deja responder con una plantilla aprobada.</p>
                        </div>
                    @else
                        <p class="px-1 text-sm text-slate-500">No puedes responder este chat.</p>
                    @endif
                </div>
            @else
                <div class="wa-thread-bg flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
                    <span class="flex h-16 w-16 items-center justify-center rounded-full bg-white/90 text-violet-600 shadow-sm">
                        <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12Z"/></svg>
                    </span>
                    <p class="text-sm font-medium text-navy">Elige un chat</p>
                    <p class="max-w-xs text-xs text-slate-500">La respuesta libre vale 24 horas desde el último mensaje del cliente.</p>
                </div>
            @endif
        </section>
    </div>

    @if ($crmModal === 'contact')
        @teleport('body')
            <x-modal
                title="Guardar contacto"
                subtitle="Revisa los datos y cambia lo que haga falta antes de guardarlo en el CRM."
                kicker="WhatsApp"
                close="closeCrmModal"
                form="saveAsContact"
                size="xl"
                body-class="grid content-start gap-4 md:grid-cols-2"
            >
                @if ($contactExists)
                    <p class="rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 md:col-span-2">Este número ya está en Contactos. Al confirmar se actualiza esa ficha.</p>
                @endif
                <label class="block md:col-span-2">
                    <span class="field-label">Nombre</span>
                    <input type="text" wire:model="contactName" class="mt-1 w-full" autofocus>
                    @error('contactName') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Teléfono</span>
                    <input type="text" wire:model="contactPhone" placeholder="09xxxxxxxx o +593..." class="mt-1 w-full">
                    @error('contactPhone') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Correo <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="email" wire:model="contactEmail" class="mt-1 w-full">
                    @error('contactEmail') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Canal</span>
                    <input type="text" wire:model="contactChannel" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Bandeja</span>
                    <input type="text" wire:model="contactInbox" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Ciudad <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="text" wire:model="contactCity" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">País <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="text" wire:model="contactCountry" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Empresa que indica <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="text" wire:model="contactCompany" class="mt-1 w-full">
                </label>
                <label class="block">
                    <span class="field-label">Tipo</span>
                    <select wire:model="contactType" class="mt-1 w-full !pr-8">
                        @foreach (\App\Models\Person::CONTACT_TYPES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Etiqueta <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="text" wire:model="contactLabels" list="wa-contact-labels" placeholder="Cliente, VIP, interesado…" class="mt-1 w-full">
                    <datalist id="wa-contact-labels">
                        @foreach ($knownLabels as $knownLabel)
                            <option value="{{ $knownLabel }}"></option>
                        @endforeach
                    </datalist>
                </label>
                <label class="block md:col-span-2">
                    <span class="field-label">Notas <span class="font-normal text-slate-400">· opcional</span></span>
                    <textarea wire:model="contactNotes" rows="3" class="mt-1 w-full"></textarea>
                </label>
                <x-slot:footer>
                    <button type="button" wire:click="closeCrmModal" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar contacto</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif

    @if ($crmModal === 'plus')
        @teleport('body')
            <x-modal
                title="Agregar"
                subtitle="{{ $crmTab === 'pipeline' ? 'Abre una oportunidad vinculada a este contacto.' : 'Queda registrado en la ficha del contacto.' }}"
                kicker="WhatsApp"
                close="closeCrmModal"
                form="{{ $crmTab === 'pipeline' ? 'saveDeal' : 'saveActivity' }}"
                size="md"
            >
                <div class="segmented w-full" role="tablist" aria-label="Historial o pipeline">
                    <button
                        type="button"
                        wire:click="setCrmTab('historial')"
                        class="segmented-item flex-1 {{ $crmTab === 'historial' ? 'is-active' : '' }}"
                        role="tab"
                        aria-selected="{{ $crmTab === 'historial' ? 'true' : 'false' }}"
                    >Historial</button>
                    <button
                        type="button"
                        wire:click="setCrmTab('pipeline')"
                        class="segmented-item flex-1 {{ $crmTab === 'pipeline' ? 'is-active' : '' }}"
                        role="tab"
                        aria-selected="{{ $crmTab === 'pipeline' ? 'true' : 'false' }}"
                    >Pipeline</button>
                </div>

                @if ($crmTab === 'pipeline')
                    <label class="block">
                        <span class="field-label">Título</span>
                        <input type="text" wire:model="dealTitle" class="mt-1 w-full">
                        @error('dealTitle') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="field-label">Pipeline</span>
                            <select wire:model.live="dealPipelineId" class="mt-1 w-full !pr-8">
                                @foreach ($pipelines as $pipeline)
                                    <option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>
                                @endforeach
                            </select>
                            @error('dealPipelineId') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Etapa</span>
                            <select wire:model="dealStageId" class="mt-1 w-full !pr-8">
                                @foreach ($dealStages as $stage)
                                    <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                                @endforeach
                            </select>
                            @error('dealStageId') <span class="field-error block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <label class="block">
                        <span class="field-label">Producto <span class="font-normal text-slate-400">· opcional</span></span>
                        <select wire:model.live="dealOfferingId" class="mt-1 w-full !pr-8">
                            <option value="">Sin producto</option>
                            @foreach ($offerings as $offering)
                                <option value="{{ $offering->id }}">{{ $offering->name }}</option>
                            @endforeach
                        </select>
                        @error('dealOfferingId') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="field-label">Valor *</span>
                        <input type="number" step="0.01" wire:model="dealAmount" class="mt-1 w-full" placeholder="0.00">
                        @error('dealAmount') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                @else
                    <label class="block">
                        <span class="field-label">Tipo</span>
                        <select wire:model="activityType" class="mt-1 w-full !pr-8">
                            <option value="note">Nota</option>
                            <option value="task">Tarea</option>
                            <option value="call">Llamada</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="meeting">Reunión</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="field-label">Descripción</span>
                        <textarea wire:model="activityTitle" rows="3" class="mt-1 w-full" placeholder="Qué pasó o qué hay que hacer"></textarea>
                        @error('activityTitle') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="field-label">Fecha <span class="font-normal text-slate-400">· opcional</span></span>
                        <input type="datetime-local" wire:model="activityDue" class="mt-1 w-full">
                    </label>
                @endif
                <x-slot:footer>
                    <button type="button" wire:click="closeCrmModal" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">{{ $crmTab === 'pipeline' ? 'Crear oportunidad' : 'Guardar en historial' }}</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
