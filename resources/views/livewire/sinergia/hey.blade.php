<div class="app-fill flex flex-col gap-3" wire:poll.60s.visible>
    <x-page-header title="Hey!" subtitle="Conversaciones internas del equipo." />

    <div class="sinergia-hey-shell flex min-h-0 flex-1 gap-4">
        @include('livewire.sinergia.partials.hey-chat-list')
        @include('livewire.sinergia.partials.hey-new-modal')

        <section class="sinergia-hey-chat hidden min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:flex">
            <div class="shrink-0 border-b border-slate-100 px-4 py-3">
                <h3 class="font-semibold text-navy">Conversación</h3>
                <p class="text-xs text-slate-500">Selecciona un chat para ver los mensajes</p>
            </div>
            <div class="flex min-h-0 flex-1 items-center justify-center bg-[#efeae2] px-6 text-center">
                <div class="max-w-sm rounded-2xl bg-white/80 px-6 py-8 shadow-sm">
                    <p class="text-sm text-slate-500">Elige una conversación a la izquierda o crea una nueva.</p>
                    <button type="button" wire:click="openForm" class="mt-4 rounded-lg bg-teal-600 px-3 py-2 text-sm font-medium text-white hover:bg-teal-700">
                        Nueva conversación
                    </button>
                </div>
            </div>
        </section>
    </div>
</div>
