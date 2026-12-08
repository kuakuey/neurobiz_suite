<div class="space-y-6" x-data wire:poll.60s.visible>
    <x-page-header title="Pipeline" subtitle="Arrastra los deals entre etapas (en el teléfono, usa el selector de la tarjeta).">
        <x-slot:actions>
            <select wire:model.live="pipelineId" class="min-w-[10rem] flex-1 sm:flex-none">
                @foreach ($pipelines as $item)
                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                @endforeach
            </select>
            <a href="{{ route('deals.create') }}" wire:navigate class="btn btn-primary">Nuevo deal</a>
        </x-slot:actions>
    </x-page-header>
    @if($pipeline)
        <div class="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-4 lg:mx-0 lg:snap-none lg:px-0">
            @foreach ($pipeline->stages as $stage)
                <div class="w-[82vw] max-w-72 shrink-0 snap-start rounded-2xl border border-slate-200 bg-slate-100/70 p-3 sm:w-72"
                     ondragover="event.preventDefault()"
                     ondrop="event.preventDefault(); $wire.move(event.dataTransfer.getData('deal'), {{ $stage->id }})">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-navy">{{ $stage->name }}</h3>
                        <span class="text-xs text-slate-500">{{ ($deals[$stage->id] ?? collect())->count() }}</span>
                    </div>
                    <div class="space-y-2">
                        @foreach ($deals[$stage->id] ?? [] as $deal)
                            <article draggable="true"
                                     ondragstart="event.dataTransfer.setData('deal', '{{ $deal->id }}')"
                                     class="cursor-grab rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                <a href="{{ route('deals.show', $deal) }}" wire:navigate class="font-medium text-slate-800 hover:text-teal-700">{{ $deal->title }}</a>
                                <div class="mt-1 text-xs text-slate-500">{{ $deal->person?->name }}</div>
                                <div class="mt-2 text-sm font-semibold text-navy">{{ $deal->amount ? '$'.number_format($deal->amount, 0) : '—' }}</div>
                                <div class="mt-1 text-[11px] uppercase tracking-wide text-slate-400">{{ $deal->offering?->name }}</div>
                                <select class="mt-2 w-full lg:hidden" aria-label="Mover a otra etapa"
                                        x-on:change="$wire.move({{ $deal->id }}, $event.target.value)">
                                    @foreach ($pipeline->stages as $option)
                                        <option value="{{ $option->id }}" @selected($option->id === $stage->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
