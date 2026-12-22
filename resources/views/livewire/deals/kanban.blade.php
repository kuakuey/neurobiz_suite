@php
    $stageTone = function ($stage): array {
        if ($stage->is_won) {
            return ['box' => 'border-emerald-100 bg-emerald-50/80', 'title' => 'text-emerald-800', 'dot' => 'bg-emerald-500', 'tag' => 'bg-emerald-50 text-emerald-700'];
        }
        if ($stage->is_lost) {
            return ['box' => 'border-rose-100 bg-rose-50/80', 'title' => 'text-rose-800', 'dot' => 'bg-rose-500', 'tag' => 'bg-rose-50 text-rose-700'];
        }
        if ($stage->isEntry()) {
            return ['box' => 'border-violet-100 bg-violet-50/80', 'title' => 'text-violet-800', 'dot' => 'bg-violet-500', 'tag' => 'bg-violet-50 text-violet-700'];
        }

        return ['box' => 'border-sky-100 bg-sky-50/70', 'title' => 'text-sky-800', 'dot' => 'bg-sky-500', 'tag' => 'bg-sky-50 text-sky-700'];
    };
@endphp

<div
    class="app-fill-md no-scrollbar flex flex-col gap-3 overflow-y-auto max-md:pb-[calc(var(--nav-h)+var(--safe-b))]"
    wire:poll.60s.visible
    x-data="window.neurobizPipelineBoard()"
    x-on:livewire:navigated.window="$wire.$refresh()"
    x-on:pointermove.document="onMove($event)"
    x-on:pointerup.document="onUp($event)"
    x-on:pointercancel.document="onUp($event)"
    x-on:click.capture="blockClick($event)"
    x-bind:class="dealId && 'select-none'"
>
    <x-page-header title="Pipeline de Ventas" subtitle="Gestiona y da seguimiento a tus oportunidades comerciales.">
        <x-slot:actions>
            <div class="segmented" role="group" aria-label="Vista">
                <button type="button" wire:click="setVista('kanban')" class="segmented-item {{ $vista === 'kanban' ? 'is-active' : '' }}" aria-pressed="{{ $vista === 'kanban' ? 'true' : 'false' }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h5v16H4V4zm7 0h5v10h-5V4zm7 0h2v7h-2V4z"/></svg>
                    Kanban
                </button>
                <button type="button" wire:click="setVista('lista')" class="segmented-item {{ $vista === 'lista' ? 'is-active' : '' }}" aria-pressed="{{ $vista === 'lista' ? 'true' : 'false' }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 7h12M8 12h12M8 17h12M4 7h.01M4 12h.01M4 17h.01"/></svg>
                    Lista
                </button>
            </div>
        </x-slot:actions>
    </x-page-header>

    @php
        $summary = [
            ['label' => 'Oportunidades', 'value' => $stats['total'], 'tone' => 'bg-violet-100 text-violet-700', 'icon' => '<path d="M4 5.5h4.5V18H4zm7.75 4h4.75V18h-4.75zm7.75-3H21V18h-1.5z"/>'],
            ['label' => 'En proceso', 'value' => $stats['proceso'], 'tone' => 'bg-sky-100 text-sky-700', 'icon' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>'],
            ['label' => 'Ganadas', 'value' => $stats['ganadas'], 'tone' => 'bg-emerald-100 text-emerald-700', 'icon' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>'],
            ['label' => 'Perdidas', 'value' => $stats['perdidas'], 'tone' => 'bg-rose-100 text-rose-700', 'icon' => '<path d="m7 7 10 10M17 7 7 17"/>'],
            ['label' => 'Valor total', 'value' => '$'.number_format($stats['valor'], 0), 'tone' => 'bg-violet-100 text-violet-700', 'icon' => '<path d="M12 4v16M16 7.5c-.8-1-2.2-1.5-4-1.5-2.3 0-4 1.1-4 2.8 0 4 8.2 2.2 8.2 6.3 0 1.8-1.8 2.9-4.2 2.9-1.9 0-3.5-.6-4.4-1.8"/>'],
        ];
    @endphp
    <div class="grid shrink-0 grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($summary as $card)
            <div class="flex items-center gap-3 rounded-2xl border border-white bg-white px-3 py-2.5 {{ $loop->last ? 'col-span-2 lg:col-span-1' : '' }}">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $card['tone'] }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $card['icon'] !!}</svg>
                </span>
                <div class="min-w-0">
                    <p class="truncate text-lg font-semibold leading-tight text-navy">{{ $card['value'] }}</p>
                    <p class="truncate text-xs text-slate-400">{{ $card['label'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="filter-bar border-white bg-white">
        <div class="segmented no-scrollbar" role="group" aria-label="Pipeline">
            @foreach ($pipelines as $item)
                <button type="button" wire:key="pipeline-tab-{{ $item->id }}" wire:click="$set('pipelineId', {{ $item->id }})" class="segmented-item {{ $pipeline?->id === $item->id ? 'is-active' : '' }}" aria-pressed="{{ $pipeline?->id === $item->id ? 'true' : 'false' }}">{{ $item->name }}</button>
            @endforeach
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto">
            <x-filter-pill :active="$responsable !== ''" icon='<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>' class="w-full sm:w-60">
                <select wire:model.live="responsable" aria-label="Responsable">
                    <option value="">Todos los responsables</option>
                    @foreach ($owners as $owner)
                        <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                    @endforeach
                </select>
            </x-filter-pill>

            <div class="filter-pill h-auto w-full flex-col items-stretch pr-2 sm:h-10 sm:w-auto sm:flex-row sm:items-center {{ $desde !== '' || $hasta !== '' ? 'is-active' : '' }}">
                <label class="flex h-10 min-w-0 items-center gap-1.5 sm:h-full">
                    <span class="w-10 shrink-0 text-xs sm:w-auto">Desde</span>
                    <input type="date" wire:model.live="desde" class="sm:!w-32 !pr-0">
                </label>
                <span class="h-px bg-slate-200 sm:h-4 sm:w-px sm:shrink-0" aria-hidden="true"></span>
                <label class="flex h-10 min-w-0 items-center gap-1.5 sm:h-full">
                    <span class="w-10 shrink-0 text-xs sm:w-auto">Hasta</span>
                    <input type="date" wire:model.live="hasta" class="sm:!w-32 !pr-0">
                </label>
            </div>

            @if ($responsable !== '' || $desde !== '' || $hasta !== '')
                <button type="button" wire:click="clearFilters" class="filter-clear">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    Limpiar
                </button>
            @endif
        </div>
    </div>

    @if ($pipeline && $vista === 'lista')
        <div class="no-scrollbar min-h-0 flex-1 overflow-y-auto rounded-2xl md:min-h-[22rem]">
            <div class="overflow-hidden rounded-2xl border border-white/80 bg-white shadow-sm">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-400">
                        <tr>
                            <th class="px-4 py-2 font-medium">Oportunidad</th>
                            <th class="px-4 py-2 font-medium">Contacto</th>
                            <th class="px-4 py-2 font-medium">Etapa</th>
                            <th class="px-4 py-2 font-medium">Monto</th>
                            <th class="px-4 py-2 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pipeline->stages as $stage)
                            @foreach ($deals[$stage->id] ?? [] as $deal)
                                @php
                                    $fichaPipeline = $deal->crmUrl();
                                @endphp
                                <tr wire:key="deal-row-{{ $deal->id }}">
                                    <td class="px-4 py-3">
                                        <a href="{{ $fichaPipeline }}" class="font-medium text-navy hover:text-violet-700" wire:navigate>{{ $deal->title }}</a>
                                        <p class="text-xs text-slate-400">{{ $deal->offering?->name }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">
                                        @if ($deal->person)
                                            <a href="{{ $fichaPipeline }}" class="hover:text-violet-700" wire:navigate>{{ $deal->person->name }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-slate-500">{{ $stage->name }}</td>
                                    <td class="px-4 py-3 font-medium text-navy">{{ $deal->amount ? '$'.number_format((float) $deal->amount, 0) : '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <a href="{{ $fichaPipeline }}" class="text-xs font-medium text-violet-700 hover:underline" wire:navigate>Ver</a>
                                            @if ($canDelete)
                                                <button type="button" wire:click="delete({{ $deal->id }})" wire:confirm="¿Eliminar esta oportunidad del pipeline?" class="text-xs font-medium text-rose-600 hover:underline">Eliminar</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                        @endforelse
                    </tbody>
                </table>
                @if ($stats['total'] === 0)
                    <p class="px-4 py-10 text-center text-sm text-slate-400">No hay oportunidades en esta vista.</p>
                @endif
            </div>
        </div>
    @elseif ($pipeline)
        <div
            class="no-scrollbar flex h-[70dvh] shrink-0 snap-x snap-mandatory gap-3 overflow-x-auto rounded-2xl md:h-auto md:min-h-[22rem] md:flex-1 lg:snap-none"
            x-ref="board"
        >
            @foreach ($pipeline->stages as $stage)
                @php
                    $tone = $stageTone($stage);
                    $column = collect($deals[$stage->id] ?? []);
                @endphp
                <div
                    data-stage="{{ $stage->id }}"
                    class="flex min-h-0 w-[82vw] max-w-72 shrink-0 snap-start flex-col overflow-hidden rounded-2xl border p-3 sm:w-72 {{ $tone['box'] }}"
                    x-bind:class="overStage === {{ (int) $stage->id }} ? 'ring-2 ring-violet-400 ring-inset' : ''"
                >
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-1.5">
                            <span class="h-2 w-2 shrink-0 rounded-full {{ $tone['dot'] }}"></span>
                            <h3 class="truncate text-sm font-semibold {{ $tone['title'] }}" title="{{ $stage->name }}">{{ $stage->name }}</h3>
                            <span class="shrink-0 rounded-full bg-white px-2 text-[11px] font-semibold leading-5 text-slate-500">{{ $column->count() }}</span>
                        </div>
                        @if ($column->sum('amount'))
                            <p class="shrink-0 text-xs font-medium text-slate-500">${{ number_format((float) $column->sum('amount'), 0) }}</p>
                        @endif
                    </div>
                    {{-- El margen negativo con relleno deja sitio a la sombra de las tarjetas dentro del área con scroll. --}}
                    <div data-stage-list class="no-scrollbar -mx-3 -mb-3 -mt-2 min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain px-3 pb-3 pt-2">
                        @foreach ($column as $deal)
                            @php
                                $company = $deal->person?->organizations?->first()?->name
                                    ?: $deal->person?->name;
                                $fichaPipeline = $deal->crmUrl();
                            @endphp
                            <article
                                wire:key="deal-card-{{ $deal->id }}"
                                data-deal="{{ $deal->id }}"
                                class="cursor-grab rounded-xl border border-white/80 bg-white p-3 shadow-sm active:cursor-grabbing"
                                x-on:pointerdown="onDown($event, {{ $deal->id }}, {{ $stage->id }})"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <a href="{{ $fichaPipeline }}" wire:navigate class="block truncate text-sm font-semibold text-navy hover:text-violet-700">{{ $deal->title }}</a>
                                        @if ($company && $company !== $deal->title)
                                            <p class="truncate text-[11px] text-slate-400">{{ $company }}</p>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <span class="text-[10px] text-slate-400">{{ $deal->updated_at?->locale('es')->diffForHumans(short: true) }}</span>
                                        @if ($canDelete)
                                            <button type="button" wire:click="delete({{ $deal->id }})" wire:confirm="¿Eliminar esta oportunidad del pipeline?"
                                                    x-on:pointerdown.stop
                                                    class="-mr-1 flex h-6 w-6 items-center justify-center rounded-md text-slate-300 hover:bg-rose-50 hover:text-rose-600"
                                                    title="Eliminar" aria-label="Eliminar oportunidad">
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" d="M4 7h16"/>
                                                    <path stroke-linecap="round" d="M10 11v6M14 11v6"/>
                                                    <path stroke-linecap="round" d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/>
                                                    <path stroke-linecap="round" d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                                </svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                                <div class="mt-2 flex items-center gap-2">
                                    @if ($deal->person)
                                        <a href="{{ $fichaPipeline }}" wire:navigate class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-violet-600 text-[10px] font-medium text-white" title="{{ $deal->person->name }}">{{ $deal->person->initials() }}</a>
                                    @else
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-200 text-[10px] text-slate-500">?</span>
                                    @endif
                                    <p class="text-sm font-semibold text-navy">{{ $deal->amount ? '$'.number_format((float) $deal->amount, 0) : '—' }}</p>
                                    @if ($deal->offering)
                                        <span class="ml-auto truncate rounded-full px-2 py-0.5 text-[10px] font-medium {{ $tone['tag'] }}">{{ $deal->offering->name }}</span>
                                    @endif
                                </div>
                                <select class="mt-2 w-full lg:hidden" aria-label="Mover a otra etapa"
                                        x-on:change="$wire.move({{ $deal->id }}, $event.target.value)">
                                    @foreach ($pipeline->stages as $option)
                                        <option value="{{ $option->id }}" @selected($option->id === $stage->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                            </article>
                        @endforeach
                        <p data-empty class="px-1 py-6 text-center text-xs text-slate-400 {{ $column->isNotEmpty() ? 'hidden' : '' }}">Sin oportunidades.</p>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="text-[11px] text-slate-400">Última actualización: {{ now()->locale('es')->isoFormat('D MMM, HH:mm') }}</p>
    @endif
</div>
