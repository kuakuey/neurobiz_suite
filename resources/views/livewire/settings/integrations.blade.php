<div class="app-fill-md flex flex-col gap-3 overflow-hidden" wire:poll.60s.visible>
    <x-page-header title="Integraciones" subtitle="WhatsApp, webhook y pruebas de API.">
        @if ($tab === 'n8n')
            <x-slot:actions>
                <button type="button" wire:click="openN8nHelp" class="btn btn-secondary" title="Cómo configurar el webhook" aria-label="Cómo configurar el webhook">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 11v5M12 8h.01"/></svg>
                    Cómo configurar
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-segmented model="tab" :value="$tab" label="Integración" :options="['n8n' => 'Webhook', 'whatsapp' => 'WhatsApp', 'apis' => 'Probar APIs', 'logs' => 'Logs']" />

    <div class="flex min-h-0 flex-1 flex-col overflow-hidden">
    @if($tab === 'n8n')
        <form wire:submit="saveN8n" class="no-scrollbar min-h-0 w-full max-w-2xl flex-1 space-y-4 overflow-y-auto overscroll-contain rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-sm text-slate-600">API CRM: <code class="rounded bg-slate-100 px-1">{{ $apiBase }}</code> (Bearer Sanctum)</p>
            <button type="button" wire:click="generateApiToken" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">Generar token API</button>
            @if($apiToken)
                <p class="break-all rounded bg-amber-50 p-2 text-xs">{{ $apiToken }}</p>
            @endif
            <p class="text-sm text-slate-600">Diagnóstico gratuito: <code class="rounded bg-slate-100 px-1">{{ $diagnosticUrl }}</code></p>
            <p class="text-sm text-slate-600">Con el webhook activo, cada mensaje nuevo de WhatsApp llega a la URL de arriba como <code class="rounded bg-slate-100 px-1">whatsapp.message.received</code>.</p>
            <p class="text-sm text-slate-600">Para responder un chat: <code class="rounded bg-slate-100 px-1">POST {{ $whatsappReplyUrl }}</code> con el header <code class="rounded bg-slate-100 px-1">X-CRM-Token</code> igual al HMAC secret y el JSON <code class="rounded bg-slate-100 px-1">{"conversation_id": 1, "text": "Hola"}</code>.</p>
            <input type="url" wire:model="n8n_webhook_url" placeholder="https://tu-servidor/webhook/crm-neurobiz" class="w-full rounded-lg border-slate-300 text-sm">
            <input type="text" wire:model="n8n_hmac_secret" placeholder="HMAC secret" class="w-full rounded-lg border-slate-300 text-sm">
            <div class="grid gap-3 sm:grid-cols-2">
                <input type="text" wire:model="n8n_header_name" class="rounded-lg border-slate-300 text-sm">
                <input type="text" wire:model="n8n_header_value" placeholder="Header auth opcional" class="rounded-lg border-slate-300 text-sm">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="n8n_active" class="rounded text-teal-600"> Activo</label>
            <button class="rounded-lg bg-teal-600 px-4 py-2 text-sm text-white">Guardar webhook</button>

            <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4" x-data="{ copied: false }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-medium text-navy">JSON para n8n</p>
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm"
                        x-on:click="navigator.clipboard.writeText(@js($n8nWorkflowJson)); copied = true; setTimeout(() => copied = false, 1800)"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path stroke-linecap="round" d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>
                        <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                    </button>
                </div>
                <p class="text-xs text-slate-500">En n8n: menú ⋮ → Import from JSON. Pégalo, activa el flujo y copia la URL de producción del Webhook aquí arriba.</p>
                <pre class="no-scrollbar max-h-48 overflow-auto rounded-lg bg-slate-950 p-3 text-[11px] leading-relaxed text-slate-100">{{ $n8nWorkflowJson }}</pre>
            </div>
        </form>
    @endif

    @if($tab === 'whatsapp')
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden">
            <livewire:settings.whatsapp-accounts :embedded="true" wire:key="integrations-whatsapp" />
        </div>
    @endif

    @if($tab === 'apis')
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden">
            <livewire:settings.api-tester :embedded="true" wire:key="integrations-apis" />
        </div>
    @endif

    @if($tab === 'logs')
        <div class="grid h-full min-h-0 flex-1 gap-4 lg:grid-cols-2">
            <section class="flex min-h-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 shrink-0 font-semibold">Inbound</h3>
                <ul class="no-scrollbar min-h-0 flex-1 space-y-2 overflow-y-auto text-xs">
                    @foreach ($inbound as $log)
                        <li class="rounded-lg bg-slate-50 p-2">
                            {{ $log->provider }} · {{ $log->event_type }} · {{ $log->processed ? 'ok' : 'pendiente' }}
                            @if($log->skip_reason) · {{ $log->skip_reason }} @endif
                        </li>
                    @endforeach
                </ul>
            </section>
            <section class="flex min-h-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 shrink-0 font-semibold">Outbound</h3>
                <ul class="no-scrollbar min-h-0 flex-1 space-y-2 overflow-y-auto text-xs">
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

    @if ($showN8nHelp)
        @teleport('body')
            <x-modal title="Cómo configurar el webhook" subtitle="Paso a paso para conectar el CRM con tu webhook." close="closeN8nHelp" size="xl" body-class="space-y-4">
                <ol class="space-y-4 text-sm text-slate-600">
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">1</span>
                        <p>Copia el <strong>JSON para n8n</strong> de esta página. En n8n: menú ⋮ → <strong>Import from JSON</strong>, pégalo, activa el flujo y copia la <strong>URL de producción</strong> del nodo Webhook.</p>
                    </li>
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">2</span>
                        <p>Pégala aquí, deja o genera el HMAC secret, marca <strong>Activo</strong> y pulsa <strong>Guardar webhook</strong>. El header extra es opcional.</p>
                    </li>
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">3</span>
                        <div class="min-w-0">
                            <p>Pulsa <strong>Generar token API</strong> y cópialo ya: no se vuelve a mostrar. Úsalo en tu flujo para llamar al CRM:</p>
                            <code class="mt-1 block break-all rounded-lg bg-slate-100 px-2 py-1.5 text-xs">Authorization: Bearer TOKEN</code>
                            <code class="mt-1 block break-all rounded-lg bg-slate-100 px-2 py-1.5 text-xs">{{ $apiBase }}</code>
                        </div>
                    </li>
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">4</span>
                        <div class="min-w-0">
                            <p>Cada aviso llega a tu webhook como JSON <code class="rounded bg-slate-100 px-1">{"event_id":"…","type":"…","data":{…}}</code>, con los headers <code class="rounded bg-slate-100 px-1">X-CRM-Event</code>, <code class="rounded bg-slate-100 px-1">X-CRM-Event-Id</code> y <code class="rounded bg-slate-100 px-1">X-CRM-Signature</code> (HMAC SHA-256 del cuerpo con tu secret).</p>
                            <p class="mt-2">Tipos: <code class="rounded bg-slate-100 px-1">whatsapp.message.received</code>, <code class="rounded bg-slate-100 px-1">person.created</code>, <code class="rounded bg-slate-100 px-1">person.updated</code>, <code class="rounded bg-slate-100 px-1">deal.created</code>, <code class="rounded bg-slate-100 px-1">deal.stage_changed</code>, <code class="rounded bg-slate-100 px-1">deal.won</code>, <code class="rounded bg-slate-100 px-1">deal.lost</code>, <code class="rounded bg-slate-100 px-1">activity.overdue</code>.</p>
                        </div>
                    </li>
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">5</span>
                        <div class="min-w-0">
                            <p>Para responder un WhatsApp, un nodo HTTP Request:</p>
                            <code class="mt-1 block break-all rounded-lg bg-slate-100 px-2 py-1.5 text-xs">POST {{ $whatsappReplyUrl }}</code>
                            <code class="mt-1 block break-all rounded-lg bg-slate-100 px-2 py-1.5 text-xs">X-CRM-Token: el HMAC secret</code>
                            <code class="mt-1 block break-all rounded-lg bg-slate-100 px-2 py-1.5 text-xs">{"conversation_id": 1, "text": "Hola"}</code>
                            <p class="mt-1">También vale <code class="rounded bg-slate-100 px-1">phone_number_id</code> y <code class="rounded bg-slate-100 px-1">to</code>.</p>
                        </div>
                    </li>
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">6</span>
                        <p>Revisa la pestaña <strong>Logs</strong>. Si un envío falló, pulsa Reintentar. El diagnóstico gratuito es <code class="break-all rounded bg-slate-100 px-1">{{ $diagnosticUrl }}</code> con la misma firma <code class="rounded bg-slate-100 px-1">X-CRM-Signature</code>.</p>
                    </li>
                </ol>
                <x-slot:footer>
                    <button type="button" wire:click="closeN8nHelp" class="btn btn-primary">Entendido</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
