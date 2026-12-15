<div class="space-y-4" wire:poll.15s.visible>
    <style>
        .whatsapp-layout {
            display: grid;
            gap: 1rem;
            align-items: stretch;
            min-height: 32rem;
        }
        @media (min-width: 1024px) {
            .whatsapp-layout {
                grid-template-columns: minmax(0, 22rem) minmax(0, 1fr);
                height: calc(100vh - 8rem);
            }
        }
    </style>

    <x-page-header title="WhatsApp" subtitle="El mismo número en el celular (WhatsApp Business) y en esta bandeja. Lo que escribas en el teléfono aparece aquí. La respuesta libre vale 24 horas desde el último mensaje del cliente.">
        <x-slot:actions>
            @if ($configured && auth()->user()?->isAdmin())
                <button type="button" wire:click="syncPhoneHistory" class="btn btn-secondary btn-sm">Traer historial del celular</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($syncError)
        <p class="text-sm text-red-600">{{ $syncError }}</p>
    @endif

    @if (! $configured)
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-950">
            <p class="font-medium">WhatsApp todavía no está conectado.</p>
            <p class="mt-1">Un administrador debe guardar el número, el token y el secreto en Integraciones.</p>
            @if (auth()->user()?->isAdmin())
                <a href="{{ route('settings.integrations') }}" class="mt-3 inline-flex text-sm font-medium text-teal-800 hover:underline" wire:navigate>Abrir integraciones</a>
            @endif
        </section>
    @endif

    <div class="whatsapp-layout">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm {{ $selectedConversation ? 'hidden lg:block' : '' }}">
            <ul class="max-h-[70vh] divide-y divide-slate-100 overflow-y-auto lg:max-h-none lg:h-full">
                @forelse ($conversations as $conversation)
                    <li>
                        <button
                            type="button"
                            wire:click="selectConversation({{ $conversation->id }})"
                            class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left {{ $selectedConversation && $selectedConversation->id === $conversation->id ? 'bg-teal-50' : 'hover:bg-slate-50' }}"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-navy">{{ $conversation->displayName() }}</span>
                                <span class="mt-0.5 block truncate text-xs text-slate-500">{{ $conversation->last_message_preview ?: 'Sin mensajes' }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                @if ($conversation->last_message_at)
                                    <span class="block text-[11px] text-slate-400">{{ $conversation->last_message_at->format('d/m H:i') }}</span>
                                @endif
                                @if ($conversation->unread_count > 0)
                                    <span class="mt-1 inline-flex min-w-5 justify-center rounded-full bg-teal-600 px-1.5 text-[11px] font-medium text-white">{{ $conversation->unread_count }}</span>
                                @endif
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-12 text-center text-sm text-slate-500">Cuando llegue un mensaje, el chat aparece aquí.</li>
                @endforelse
            </ul>
        </section>

        <section class="flex min-h-[28rem] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm {{ $selectedConversation ? '' : 'hidden lg:flex' }}">
            @if ($selectedConversation)
                <header class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
                    <div class="min-w-0">
                        <button type="button" wire:click="closeConversation" class="mb-1 text-xs font-medium text-teal-700 lg:hidden">← Chats</button>
                        <h2 class="truncate text-base font-semibold text-navy">{{ $selectedConversation->displayName() }}</h2>
                        <p class="truncate text-xs text-slate-500">{{ $selectedConversation->phone_e164 ?: '+'.$selectedConversation->wa_id }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-2">
                        @if ($selectedConversation->person)
                            <a href="{{ route('people.show', $selectedConversation->person) }}" class="text-sm font-medium text-teal-700 hover:underline" wire:navigate>Ver contacto</a>
                        @elseif ($canSaveContact)
                            <button type="button" wire:click="saveAsContact" class="btn btn-secondary btn-sm">Guardar contacto</button>
                        @endif
                        @unless ($selectedConversation->withinServiceWindow())
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Ventana cerrada</span>
                        @endunless
                    </div>
                </header>

                <ol class="flex-1 space-y-3 overflow-y-auto bg-slate-50/70 px-4 py-4">
                    @forelse ($messages as $message)
                        <li class="flex {{ $message->direction === 'outbound' ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[80%] rounded-2xl px-3 py-2 text-sm {{ $message->direction === 'outbound' ? 'bg-teal-600 text-white' : 'bg-white text-slate-800 shadow-sm' }}">
                                <p class="whitespace-pre-wrap break-words">{{ $message->body }}</p>
                                <p class="mt-1 text-[11px] {{ $message->direction === 'outbound' ? 'text-teal-100' : 'text-slate-400' }}">
                                    {{ $message->wa_timestamp?->format('d/m H:i') }}
                                    @if ($message->direction === 'outbound' && $message->statusLabel())
                                        · {{ $message->statusLabel() }}
                                    @endif
                                    @if ($message->error)
                                        · {{ $message->error }}
                                    @endif
                                </p>
                            </div>
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-slate-500">Esta conversación no tiene mensajes.</li>
                    @endforelse
                </ol>

                <form wire:submit="send" class="border-t border-slate-100 p-3">
                    @if ($canReply && $selectedConversation->withinServiceWindow())
                        <div class="flex items-end gap-2">
                            <textarea wire:model="draft" rows="2" placeholder="Escribe un mensaje" class="min-h-[2.75rem] flex-1 rounded-lg border-slate-300 text-sm"></textarea>
                            <button class="btn btn-primary btn-sm">Enviar</button>
                        </div>
                        @error('draft') <p class="field-error">{{ $message }}</p> @enderror
                    @elseif ($canReply)
                        <p class="text-sm text-slate-600">Pasaron más de 24 horas desde el último mensaje del cliente. La API oficial solo deja responder con una plantilla aprobada.</p>
                    @else
                        <p class="text-sm text-slate-500">No puedes responder este chat.</p>
                    @endif
                </form>
            @else
                <div class="flex flex-1 items-center justify-center p-8 text-sm text-slate-500">
                    Elige un chat para leerlo y responder.
                </div>
            @endif
        </section>
    </div>
</div>
