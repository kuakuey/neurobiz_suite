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
        <form wire:submit="saveN8n" class="no-scrollbar min-h-0 w-full max-w-2xl flex-1 space-y-3 overflow-y-auto overscroll-contain">
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-slate-600">Aquí unes este CRM con <strong>n8n</strong> (otro programa, en otra pestaña). El CRM avisa a n8n cuando llega un WhatsApp o cambia un contacto. Si nunca lo has hecho, pulsa <strong>Cómo configurar</strong> arriba y sigue los recuadros en orden.</p>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" x-data="{ copied: false }">
                <p class="text-sm font-semibold text-navy">Paso 1 · Copia el recetario</p>
                <p class="mt-1 text-xs text-slate-500">No tienes que entender este texto. Pulsa Copiar, ve a n8n, menú <strong>⋮</strong> → <strong>Import from JSON</strong>, pega y confirma. Enciende el flujo. En el cuadro Webhook copia la URL de <strong>Production</strong> (no Test).</p>
                <div class="mt-3 flex items-start gap-2">
                    <pre class="no-scrollbar min-w-0 flex-1 overflow-auto rounded-lg bg-slate-950 px-3 py-2 text-[11px] leading-relaxed text-slate-400" style="height: 100px">{{ $n8nWorkflowJson }}</pre>
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm shrink-0"
                        x-on:click="navigator.clipboard.writeText(@js($n8nWorkflowJson)); copied = true; setTimeout(() => copied = false, 1800)"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path stroke-linecap="round" d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>
                        <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                    </button>
                </div>
            </section>

            <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm font-semibold text-navy">Paso 2 · Pega el enlace y guarda</p>
                <label class="block">
                    <span class="field-label">Enlace de n8n</span>
                    <input type="url" wire:model="n8n_webhook_url" placeholder="https://…/webhook/crm-neurobiz" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <span class="field-hint">El enlace largo de Producción del cuadro Webhook.</span>
                </label>
                <label class="block">
                    <span class="field-label">Clave secreta</span>
                    <input type="text" wire:model="n8n_hmac_secret" placeholder="Se crea sola si lo dejas vacío" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <span class="field-hint">Si no sabes qué poner, déjalo vacío. Al guardar se rellena. Después no la borres.</span>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="n8n_active" class="rounded text-teal-600">
                    Encender la conexión
                </label>
                <button class="rounded-lg bg-teal-600 px-4 py-2 text-sm text-white">Guardar</button>
            </section>

            <section class="space-y-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm font-semibold text-navy">Paso 3 · Contraseña para que n8n lea el CRM</p>
                <p class="text-xs text-slate-500">Solo si n8n también va a consultar contactos o productos. Pulsa el botón, copia la clave amarilla ya (después no la volvemos a mostrar) y pégala en n8n donde diga <code class="rounded bg-slate-100 px-1">TU_TOKEN_API</code>.</p>
                <button type="button" wire:click="generateApiToken" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">Generar contraseña del CRM</button>
                @if($apiToken)
                    <p class="break-all rounded bg-amber-50 p-2 text-xs">{{ $apiToken }}</p>
                @endif
            </section>

            <details class="rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-600 shadow-sm">
                <summary class="cursor-pointer font-semibold text-navy">No toques esto si no sabes qué es</summary>
                <div class="mt-3 space-y-3">
                    <p class="text-xs text-slate-500">Los dos recuadros de abajo son una llave extra. En casi todos los casos se dejan así.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <input type="text" wire:model="n8n_header_name" class="rounded-lg border-slate-300 text-sm" aria-label="Nombre del header extra">
                        <input type="text" wire:model="n8n_header_value" placeholder="Valor opcional" class="rounded-lg border-slate-300 text-sm" aria-label="Valor del header extra">
                    </div>
                    <p class="text-xs text-slate-500">Dirección de diagnóstico: <code class="break-all rounded bg-slate-100 px-1">{{ $diagnosticUrl }}</code></p>
                </div>
            </details>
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
            <x-modal title="Cómo conectar n8n" subtitle="Haz un recuadro, luego el siguiente. No hace falta saber programar." close="closeN8nHelp" size="xl" body-class="space-y-3">
                <p class="rounded-xl bg-violet-50 px-3 py-2 text-sm text-slate-700">Tienes dos programas: <strong>este CRM</strong> (contactos y WhatsApp) y <strong>n8n</strong> (las recetas automáticas). Esta pantalla solo los une con un cable.</p>
                <ol class="space-y-2 text-sm text-slate-600">
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">1</span>
                        <p>Abre <strong>n8n</strong> en otra pestaña. Es otra web, no esta.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">2</span>
                        <p>Vuelve aquí, en el recuadro <strong>Paso 1</strong> pulsa <strong>Copiar</strong>. No tienes que leer ni entender ese texto.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">3</span>
                        <p>En n8n pulsa los tres puntos <strong>⋮</strong> → <strong>Import from JSON</strong> (a veces dice Importar desde JSON) → pega → confirma. Te aparecerán unos cuadros ya unidos. Eso es el flujo.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">4</span>
                        <p>Enciende el flujo (el interruptor debe quedar <strong>on</strong> / activo).</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">5</span>
                        <p>Haz clic en el cuadro que se llama <strong>Webhook</strong>. Copia el enlace de <strong>Production</strong> (Producción). No copies el de Test. Es un https:// largo.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">6</span>
                        <p>Regresa a esta página, pega ese enlace en el recuadro <strong>Paso 2</strong>, marca <strong>Encender la conexión</strong> y pulsa <strong>Guardar</strong>. La clave secreta se rellena sola si estaba vacía: no la borres.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">7</span>
                        <p>Prueba: manda un WhatsApp a tu línea. Luego abre la pestaña <strong>Logs</strong> de aquí. Si el envío dice <strong>sent</strong>, ya está conectado. Si dice error, pulsa Reintentar.</p>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-800">8</span>
                        <div class="min-w-0">
                            <p>Opcional: si n8n también debe leer el CRM (contactos, productos), pulsa <strong>Generar contraseña del CRM</strong>, copia la clave amarilla ya, y en n8n pégala en el cuadro <strong>Listar productos</strong> donde veas <code class="rounded bg-slate-100 px-1">TU_TOKEN_API</code>.</p>
                            <p class="mt-2 text-xs text-slate-500">El recetario que importaste ya sabe responder un WhatsApp. Si no quieres que conteste solo, en n8n apaga o borra el cuadro <strong>Responder WhatsApp</strong>.</p>
                        </div>
                    </li>
                </ol>
                <x-slot:footer>
                    <button type="button" wire:click="closeN8nHelp" class="btn btn-primary">Entendido</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
