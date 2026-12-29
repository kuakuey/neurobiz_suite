<div class="{{ $embedded ? 'no-scrollbar flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain' : 'space-y-6' }}">
    @unless ($embedded)
        <x-page-header title="Probar APIs">
            <p class="page-subtitle">
                Playground admin para crear y editar contactos, calendarios, productos y agendas. Base:
                <code class="break-all rounded bg-slate-100 px-1 text-xs">{{ $apiBase }}</code>
            </p>
        </x-page-header>
    @else
        <p class="text-sm text-slate-500">
            Playground admin para crear y editar contactos, calendarios, productos y agendas. Base:
            <code class="break-all rounded bg-slate-100 px-1 text-xs">{{ $apiBase }}</code>
        </p>
    @endunless

    @if (session('status'))
        <div class="rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-800">{{ session('status') }}</div>
    @endif

    <div class="rounded-2xl border border-white/70 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="generateApiToken" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:border-teal-300 hover:text-teal-700">
                Generar / rotar token
            </button>
            @if ($apiToken)
                <p class="break-all rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ $apiToken }}</p>
            @else
                <p class="text-sm text-slate-500">Genera un token Sanctum para autenticar las llamadas.</p>
            @endif
        </div>
    </div>

    <form wire:submit="run" class="space-y-4 rounded-2xl border border-white/70 bg-white p-5 shadow-sm">
        <div>
            <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Endpoint</label>
            <select wire:model.live="endpoint" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                @foreach ($endpoints as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        @if (in_array($endpoint, ['events.show', 'calendars.show', 'products.show', 'people.show', 'people.update', 'whatsapp.bot.deactivate'], true))
            <div>
                <label class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $endpoint === 'whatsapp.bot.deactivate' ? 'ID del chat' : 'ID' }}</label>
                <input type="text" wire:model="resourceId" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="{{ $endpoint === 'whatsapp.bot.deactivate' ? 'conversation_id' : 'ID del recurso' }}">
            </div>
        @endif

        @if (in_array($endpoint, ['people.store', 'people.update'], true))
            <div>
                <label class="text-xs font-medium uppercase tracking-wide text-slate-500">JSON del contacto</label>
                <textarea wire:model="requestBody" rows="16" class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs"></textarea>
                <p class="mt-1 text-xs text-slate-500">Puedes pegar el JSON del webhook. Ciudad y país van en <code>additional_attributes</code>, o como <code>city</code> y <code>country</code> si el cuerpo es plano. Un teléfono +593 sin país queda como Ecuador.</p>
            </div>
        @endif

        @if ($endpoint === 'calendars.store')
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Nombre</label>
                    <input type="text" wire:model="calendarName" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Ej. Comercial">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Descripción</label>
                    <input type="text" wire:model="calendarDescription" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Opcional">
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Zona horaria</label>
                    <select wire:model="calendarTimezone" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($timezones as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Color</label>
                    <select wire:model="calendarColor" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($colors as $hex => $label)
                            <option value="{{ $hex }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="text-xs text-slate-500">Si no envías horario, queda de lunes a viernes, 09:00 a 17:00.</p>
        @endif

        @if (in_array($endpoint, ['events.index', 'agendas.index'], true))
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">From</label>
                    <input type="datetime-local" wire:model="from" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">To</label>
                    <input type="datetime-local" wire:model="to" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Calendar ID</label>
                    <input type="number" wire:model="calendarId" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</label>
                    <select wire:model="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="">{{ $endpoint === 'agendas.index' ? 'Programadas (por defecto)' : 'Cualquiera' }}</option>
                        <option value="scheduled">scheduled</option>
                        <option value="completed">completed</option>
                        <option value="cancelled">cancelled</option>
                    </select>
                </div>
            </div>
            @if ($endpoint === 'agendas.index')
                <p class="text-xs text-slate-500">Sin fechas, devuelve las reuniones programadas desde este momento.</p>
            @endif
        @endif

        @if ($endpoint === 'products.index')
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Buscar</label>
                    <input type="text" wire:model="productQuery" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="q">
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500">Tipo</label>
                    <input type="text" wire:model="productType" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="b2b, b2c, workshop…">
                </div>
            </div>
        @endif

        <button type="submit" class="rounded-lg bg-teal-600 px-4 py-2 text-sm font-medium text-white hover:bg-teal-700">
            Ejecutar
        </button>
    </form>

    @if ($error)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $error }}</div>
    @endif

    @if ($responseStatus !== null)
        <div class="rounded-2xl border border-white/70 bg-white p-5 shadow-sm">
            <div class="mb-3 flex items-center gap-3">
                <span class="text-sm font-medium text-slate-500">HTTP</span>
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $responseStatus >= 200 && $responseStatus < 300 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' }}">
                    {{ $responseStatus }}
                </span>
            </div>
            <pre class="max-h-[28rem] overflow-auto rounded-xl bg-slate-950 p-4 text-xs leading-relaxed text-slate-100">{{ $responseBody }}</pre>
        </div>
    @endif
</div>
