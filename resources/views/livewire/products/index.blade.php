<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header title="Productos" subtitle="Catálogo de offerings disponibles para deals y APIs.">
        <x-slot:actions>
            <input
                type="search"
                wire:model.live.debounce.300ms="q"
                placeholder="Buscar producto"
                class="min-w-[10rem] flex-1 sm:w-64 sm:flex-none"
            >
            @if ($canEdit)
                <button type="button" wire:click="createNew" class="btn btn-primary">Nuevo producto</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-800">{{ session('status') }}</div>
    @endif

    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($products as $product)
            <li class="rounded-2xl border border-white/70 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold text-navy">{{ $product->name }}</div>
                        <div class="mt-1 break-all text-xs uppercase tracking-wide text-slate-400">{{ $product->type }} · {{ $product->slug }}</div>
                    </div>
                    @if ($canEdit)
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button type="button" wire:click="edit({{ $product->id }})" title="Editar producto" aria-label="Editar producto" class="btn-icon hover:border-teal-300 hover:text-teal-700">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </button>
                            <button type="button" wire:click="delete({{ $product->id }})" wire:confirm="¿Eliminar este producto?" title="Eliminar producto" aria-label="Eliminar producto" class="btn-icon btn-icon-danger">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                </svg>
                            </button>
                        </div>
                    @endif
                </div>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600">
                    <span>{{ $product->default_amount !== null ? '$'.number_format((float) $product->default_amount, 2) : 'Sin monto' }}</span>
                    <span>{{ $product->duration_days ? $product->duration_days.' días' : 'Sin duración' }}</span>
                </div>
                @if ($product->pipeline)
                    <p class="mt-2 text-xs text-slate-400">Pipeline: {{ $product->pipeline->name }}</p>
                @endif
                @if (filled($product->short_description))
                    <p class="mt-3 text-sm text-slate-600">{{ $product->short_description }}</p>
                @elseif (filled($product->description))
                    <p class="mt-3 line-clamp-3 text-sm text-slate-600">{{ $product->description }}</p>
                @endif
                @if (filled($product->link) || filled($product->brochure_link))
                    <div class="mt-3 flex flex-wrap gap-3 text-xs">
                        @if (filled($product->link))
                            <a href="{{ $product->link }}" target="_blank" rel="noopener noreferrer" class="text-teal-700 hover:underline">Link</a>
                        @endif
                        @if (filled($product->brochure_link))
                            <a href="{{ $product->brochure_link }}" target="_blank" rel="noopener noreferrer" class="text-teal-700 hover:underline">Brochure</a>
                        @endif
                    </div>
                @endif
            </li>
        @empty
            <li class="col-span-full rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-12 text-center text-sm text-slate-500">
                No hay productos en el catálogo.
            </li>
        @endforelse
    </ul>

    @if ($products->hasPages())
        <div class="rounded-2xl border border-white/70 bg-white px-4 py-3 shadow-sm">{{ $products->links() }}</div>
    @endif

    @if ($showForm)
        @teleport('body')
            <x-modal :title="$editingId ? 'Editar producto' : 'Nuevo producto'" close="cancelEdit" form="save">
                <div>
                    <label class="field-label mb-1">Nombre</label>
                    <input type="text" wire:model="name" class="w-full" autofocus>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="field-label mb-1">Monto</label>
                        <input type="number" step="0.01" min="0" wire:model="default_amount" class="w-full">
                        @error('default_amount') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label mb-1">Días</label>
                        <input type="number" min="0" wire:model="duration_days" class="w-full">
                        @error('duration_days') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="field-label mb-1">Descripción corta</label>
                    <textarea wire:model="short_description" rows="2" class="w-full" placeholder="Resumen para el webhook y fichas"></textarea>
                    @error('short_description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Descripción larga</label>
                    <textarea wire:model="description" rows="5" class="w-full" placeholder="Detalle comercial del producto"></textarea>
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Link</label>
                    <input type="url" wire:model="link" class="w-full" placeholder="https://">
                    @error('link') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Link de brochure</label>
                    <input type="url" wire:model="brochure_link" class="w-full" placeholder="https://">
                    @error('brochure_link') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="cancelEdit" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">{{ $editingId ? 'Guardar' : 'Crear' }}</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
