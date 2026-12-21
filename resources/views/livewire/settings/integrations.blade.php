<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header title="Integraciones" subtitle="n8n, chatbot y registros de eventos." />

    <div class="flex flex-wrap gap-2">
        @foreach (['n8n'=>'n8n','chatbot'=>'Chatbot','logs'=>'Logs'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" class="chip {{ $tab === $key ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if($tab === 'n8n')
        <form wire:submit="saveN8n" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-sm text-slate-600">API CRM: <code class="rounded bg-slate-100 px-1">{{ $apiBase }}</code> (Bearer Sanctum)</p>
            <button type="button" wire:click="generateApiToken" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">Generar token API para n8n</button>
            @if($apiToken)
                <p class="break-all rounded bg-amber-50 p-2 text-xs">{{ $apiToken }}</p>
            @endif
            <p class="text-sm text-slate-600">Diagnóstico gratuito: <code class="rounded bg-slate-100 px-1">{{ $diagnosticUrl }}</code></p>
            <p class="text-sm text-slate-600">Con n8n activo, cada mensaje nuevo de WhatsApp llega a la URL de arriba como <code class="rounded bg-slate-100 px-1">whatsapp.message.received</code>.</p>
            <p class="text-sm text-slate-600">Para responder un chat: <code class="rounded bg-slate-100 px-1">POST {{ $whatsappReplyUrl }}</code> con el header <code class="rounded bg-slate-100 px-1">X-CRM-Token</code> igual al HMAC secret y el JSON <code class="rounded bg-slate-100 px-1">{"conversation_id": 1, "text": "Hola"}</code>.</p>
            <input type="url" wire:model="n8n_webhook_url" placeholder="https://n8n.../webhook/crm-neurobiz" class="w-full rounded-lg border-slate-300 text-sm">
            <input type="text" wire:model="n8n_hmac_secret" placeholder="HMAC secret" class="w-full rounded-lg border-slate-300 text-sm">
            <div class="grid gap-3 sm:grid-cols-2">
                <input type="text" wire:model="n8n_header_name" class="rounded-lg border-slate-300 text-sm">
                <input type="text" wire:model="n8n_header_value" placeholder="Header auth opcional" class="rounded-lg border-slate-300 text-sm">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="n8n_active" class="rounded text-teal-600"> Activo</label>
            <button class="rounded-lg bg-teal-600 px-4 py-2 text-sm text-white">Guardar n8n</button>
        </form>
    @endif

    @if($tab === 'chatbot')
        <form wire:submit="saveChatbot" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-sm text-slate-600">Cada mensaje nuevo de WhatsApp se envía a la URL del chatbot. Para responder, el chatbot hace POST a <code class="rounded bg-slate-100 px-1">{{ $whatsappReplyUrl }}</code> con el header <code class="rounded bg-slate-100 px-1">X-CRM-Token</code> y el JSON <code class="rounded bg-slate-100 px-1">{"conversation_id": 1, "text": "Hola"}</code>. También vale <code class="rounded bg-slate-100 px-1">phone_number_id</code> y <code class="rounded bg-slate-100 px-1">to</code>.</p>
            <div>
                <p class="mb-1 text-xs font-medium text-slate-500">Token</p>
                <div class="flex flex-wrap items-center gap-2">
                    <code class="min-w-0 flex-1 break-all rounded bg-slate-100 px-2 py-1.5 text-xs">{{ $bot_token !== '' ? $bot_token : 'Se genera al guardar' }}</code>
                    <button type="button" wire:click="generateBotToken" class="btn btn-secondary btn-sm">Generar otro</button>
                </div>
            </div>
            <input type="url" wire:model="chatbot_webhook_url" placeholder="https://tu-bot.ejemplo.com/whatsapp" class="w-full rounded-lg border-slate-300 text-sm">
            @error('chatbot_webhook_url') <p class="field-error">{{ $message }}</p> @enderror
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" wire:model="chatbot_active" class="mt-0.5 rounded text-teal-600">
                <span>Enviar los mensajes al chatbot. La firma va en <code class="rounded bg-slate-100 px-1">X-CRM-Signature</code> y usa este token.</span>
            </label>
            <button class="rounded-lg bg-teal-600 px-4 py-2 text-sm text-white">Guardar chatbot</button>
        </form>
    @endif

    @if($tab === 'logs')
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold">Inbound</h3>
                <ul class="space-y-2 text-xs">
                    @foreach ($inbound as $log)
                        <li class="rounded-lg bg-slate-50 p-2">
                            {{ $log->provider }} · {{ $log->event_type }} · {{ $log->processed ? 'ok' : 'pendiente' }}
                            @if($log->skip_reason) · {{ $log->skip_reason }} @endif
                        </li>
                    @endforeach
                </ul>
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold">Outbound n8n</h3>
                <ul class="space-y-2 text-xs">
                    @foreach ($outbound as $event)
                        <li class="flex items-center justify-between rounded-lg bg-slate-50 p-2">
                            <span>{{ $event->type }} · {{ $event->status }}</span>
                            @if($event->status !== 'sent')
                                <button wire:click="retry({{ $event->id }})" class="text-teal-700">Reintentar</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @endif
</div>
