<div class="app-fill flex flex-col gap-3" wire:poll.1s.visible="refreshChat">
    <x-page-header title="Hey!" subtitle="Conversaciones internas del equipo." class="hidden md:flex" />

    <div class="sinergia-hey-shell flex min-h-0 flex-1 gap-4">
        @include('livewire.sinergia.partials.hey-chat-list', ['listExtraClass' => 'hidden md:flex'])
        @include('livewire.sinergia.partials.hey-new-modal')

        <section class="sinergia-hey-chat flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="shrink-0 border-b border-slate-100 px-4 py-3">
                <div class="flex min-w-0 items-center gap-2">
                    <a
                        href="{{ route('sinergia.hey') }}"
                        wire:navigate
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 md:hidden"
                        title="Volver a chats"
                        aria-label="Volver a chats"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                        </svg>
                    </a>
                    <div class="min-w-0 flex-1">
                        <h3 class="truncate font-semibold text-navy">{{ $conversation->title }}</h3>
                        <div class="mt-0.5 flex flex-wrap gap-2 text-xs text-slate-500">
                            <span>Por {{ $conversation->creator->name }}</span>
                            @if ($task)
                                <span>Tarea · {{ $task->title }}</span>
                                @if ($conversation->project)
                                    <a href="{{ route('sinergia.projects.show', $conversation->project) }}" wire:navigate class="text-teal-700 hover:underline">
                                        Proyecto · {{ $conversation->project->name }}
                                    </a>
                                @endif
                            @elseif ($conversation->project)
                                <a href="{{ route('sinergia.projects.show', $conversation->project) }}" wire:navigate class="text-teal-700 hover:underline">
                                    Proyecto · {{ $conversation->project->name }}
                                </a>
                            @endif
                        </div>
                    </div>
                    @if ($task)
                        @php $isDone = $task->status->value === 'hecha'; @endphp
                        <button
                            type="button"
                            wire:click="toggleTaskComplete"
                            class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-medium {{ $isDone ? 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' : 'sinergia-btn-complete' }}"
                        >
                            {{ $isDone ? 'Reabrir' : 'Completado' }}
                        </button>
                        <button
                            type="button"
                            wire:click="openTaskSettings"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
                            title="Configuración"
                            aria-label="Configuración de la tarea"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317a1.724 1.724 0 0 1 3.35 0l.164.656a1.724 1.724 0 0 0 2.3 1.152l.62-.31a1.724 1.724 0 0 1 2.37.63l.326.565a1.724 1.724 0 0 1-.63 2.37l-.62.31a1.724 1.724 0 0 0 0 2.304l.62.31a1.724 1.724 0 0 1 .63 2.37l-.326.565a1.724 1.724 0 0 1-2.37.63l-.62-.31a1.724 1.724 0 0 0-2.3 1.152l-.164.656a1.724 1.724 0 0 1-3.35 0l-.164-.656a1.724 1.724 0 0 0-2.3-1.152l-.62.31a1.724 1.724 0 0 1-2.37-.63l-.326-.565a1.724 1.724 0 0 1 .63-2.37l.62-.31a1.724 1.724 0 0 0 0-2.304l-.62-.31a1.724 1.724 0 0 1-.63-2.37l.326-.565a1.724 1.724 0 0 1 2.37-.63l.62.31a1.724 1.724 0 0 0 2.3-1.152l.164-.656Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <div
                id="hey-chat-scroll"
                class="min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain bg-[#efeae2] px-4 py-4"
                wire:key="hey-scroll-{{ $conversation->id }}"
                x-data
                x-init="
                    const toBottom = () => { $el.scrollTop = $el.scrollHeight }
                    toBottom()
                    $nextTick(toBottom)
                    Livewire.hook('morph.updated', () => {
                        requestAnimationFrame(toBottom)
                    })
                "
            >
                @forelse ($messages as $item)
                    @if ($item->is_system)
                        <div wire:key="msg-{{ $item->id }}" class="flex justify-center py-1">
                            <p class="max-w-[90%] rounded-full bg-white/80 px-3 py-1 text-center text-xs text-slate-600 shadow-sm">
                                {{ $item->body }}
                            </p>
                        </div>
                    @else
                        @php $mine = (int) $item->user_id === (int) $currentUserId; @endphp
                        <div wire:key="msg-{{ $item->id }}" class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[85%] rounded-2xl px-3 py-2 shadow-sm {{ $mine ? 'rounded-br-md bg-[#d9fdd3]' : 'rounded-bl-md bg-white' }}">
                                @unless ($mine)
                                    <div class="text-[11px] font-semibold text-teal-700">{{ $item->user?->name }}</div>
                                @endunless
                                @if ($item->hasAttachment())
                                    @if ($item->isImageAttachment())
                                        <button
                                            type="button"
                                            wire:click="openImage(@js($item->attachmentUrl()))"
                                            class="mt-1 block w-full overflow-hidden rounded-xl text-left"
                                        >
                                            <img src="{{ $item->attachmentUrl() }}" alt="Imagen adjunta" class="max-h-72 w-full rounded-xl object-contain bg-black/5">
                                        </button>
                                    @else
                                        <a
                                            href="{{ $item->attachmentUrl() }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="mt-1 flex items-center gap-2 rounded-xl border border-slate-200 bg-white/70 px-3 py-2 text-sm text-slate-700 hover:bg-white"
                                        >
                                            <svg class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m15.5 7.5-7.07 7.07a2.5 2.5 0 1 0 3.54 3.54L18.5 11.5a4 4 0 0 0-5.66-5.66L6.2 12.5a5.5 5.5 0 0 0 7.78 7.78l6.72-6.72"/>
                                            </svg>
                                            <span class="min-w-0 truncate font-medium">{{ $item->attachmentLabel() }}</span>
                                        </a>
                                    @endif
                                @endif
                                @if (filled($item->body))
                                    <p class="mt-1 whitespace-pre-wrap text-sm text-slate-800">{!! \App\Support\TextFormatter::linkify($item->body) !!}</p>
                                @endif
                                <div class="mt-1 text-right text-[10px] text-slate-500">{{ $item->created_at->format('d/m H:i') }}</div>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="flex h-full items-center justify-center">
                        <p class="rounded-xl bg-white/80 px-4 py-3 text-sm text-slate-500 shadow-sm">Sé el primero en escribir.</p>
                    </div>
                @endforelse
            </div>

            <div class="shrink-0 border-t border-slate-100 bg-white p-3 pb-[max(1.25rem,calc(0.75rem+env(safe-area-inset-bottom,0px)))]">
                @if ($conversation->isClosed())
                    <p class="rounded-xl bg-slate-50 px-3 py-2 text-center text-sm text-slate-500">Conversación cerrada</p>
                @elseif ($taskCompleted)
                    <p class="rounded-xl bg-emerald-50 px-3 py-2 text-center text-sm text-emerald-800">Tarea completada. Reábrela para escribir o adjuntar archivos.</p>
                @else
                    <div
                        class="space-y-2"
                        x-data="{
                            uploading: false,
                            pasteImage(event) {
                                const items = event.clipboardData?.items;
                                if (!items) return;
                                for (const item of items) {
                                    if (!item.type.startsWith('image/')) continue;
                                    event.preventDefault();
                                    const file = item.getAsFile();
                                    if (!file) return;
                                    this.uploading = true;
                                    $wire.upload(
                                        'attachment',
                                        file,
                                        () => { this.uploading = false },
                                        () => { this.uploading = false },
                                        () => {}
                                    );
                                    break;
                                }
                            }
                        }"
                        @paste="pasteImage($event)"
                    >
                        @if ($attachment)
                            <div class="flex items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2">
                                @if (str_starts_with((string) $attachment->getMimeType(), 'image/'))
                                    <img src="{{ $attachment->temporaryUrl() }}" alt="Vista previa" class="h-16 w-16 rounded-lg object-cover">
                                @else
                                    <div class="flex h-16 w-16 items-center justify-center rounded-lg bg-white text-slate-500">
                                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m15.5 7.5-7.07 7.07a2.5 2.5 0 1 0 3.54 3.54L18.5 11.5a4 4 0 0 0-5.66-5.66L6.2 12.5a5.5 5.5 0 0 0 7.78 7.78l6.72-6.72"/>
                                        </svg>
                                    </div>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-medium text-slate-700">{{ $attachment->getClientOriginalName() }}</p>
                                    <p class="text-[11px] text-slate-500">Listo para enviar · también puedes pegar capturas con Ctrl/⌘ + V</p>
                                </div>
                                <button type="button" wire:click="clearAttachment" class="rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-white hover:text-rose-600">Quitar</button>
                            </div>
                        @endif

                        <form wire:submit="sendMessage" class="flex items-end gap-2">
                            <label class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-50" title="Adjuntar archivo" aria-label="Adjuntar archivo">
                                <input type="file" wire:model="attachment" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv" class="sr-only">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m15.5 7.5-7.07 7.07a2.5 2.5 0 1 0 3.54 3.54L18.5 11.5a4 4 0 0 0-5.66-5.66L6.2 12.5a5.5 5.5 0 0 0 7.78 7.78l6.72-6.72"/>
                                </svg>
                            </label>
                            <textarea
                                wire:model="body"
                                rows="1"
                                class="max-h-28 min-h-[2.5rem] flex-1 resize-none rounded-2xl border-slate-300 px-3 py-2 text-sm"
                                placeholder="Escribe un mensaje…"
                                @keydown.enter.prevent="if (!$event.shiftKey) $wire.sendMessage()"
                            ></textarea>
                            <button type="submit" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-teal-600 text-white hover:bg-teal-700" aria-label="Enviar">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 14-7-4 14-3-5-7-2Z"/>
                                </svg>
                            </button>
                        </form>
                        <div wire:loading wire:target="attachment" class="text-xs text-slate-500">Subiendo archivo…</div>
                        @error('body') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('attachment') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>
        </section>
    </div>

    @if ($viewingImage)
        @teleport('body')
        <div
            class="lightbox"
            wire:keydown.escape.window="closeImage"
            wire:click="closeImage"
            role="dialog"
            aria-modal="true"
            aria-label="Vista de imagen"
        >
            <button
                type="button"
                wire:click="closeImage"
                class="absolute right-4 top-4 inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/80 text-slate-700 hover:bg-white"
                aria-label="Cerrar"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
            <img
                src="{{ $viewingImage }}"
                alt="Imagen ampliada"
                class="max-h-[90dvh] max-w-[min(96vw,56rem)] rounded-xl object-contain shadow-2xl"
                wire:click.stop
            >
        </div>
        @endteleport
    @endif

    @if ($showTaskSettings && $task)
        @teleport('body')
            <x-modal title="Configuración de la tarea" close="closeTaskSettings" form="saveTaskSettings">
                <div>
                    <label class="field-label mb-1">Vencimiento</label>
                    <input type="date" wire:model="dueAt" class="w-full">
                    <p class="field-hint">Opcional. Si lo dejas vacío, la tarea no tiene límite.</p>
                    @error('dueAt') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Asignados</label>
                    <div class="max-h-56 space-y-1.5 overflow-y-auto rounded-lg border border-slate-200 p-2">
                        @foreach ($users as $user)
                            <label class="flex items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-slate-50">
                                <input type="checkbox" wire:model="assigneeIds" value="{{ $user->id }}">
                                <span class="truncate {{ in_array($user->id, $assigneeIds, false) ? 'font-medium text-slate-800' : 'text-slate-500' }}">{{ $user->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('assigneeIds') <p class="field-error">{{ $message }}</p> @enderror
                    @error('assigneeIds.*') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="closeTaskSettings" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
