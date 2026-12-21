<aside class="sinergia-hey-list flex min-h-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm {{ $listExtraClass ?? '' }}">
    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
        <div>
            <h2 class="font-semibold text-navy">Chats</h2>
            <p class="text-xs text-slate-500">Conversaciones del equipo</p>
        </div>
        <button type="button" wire:click="openForm" title="Nueva conversación" aria-label="Nueva conversación"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-dashed border-slate-300 text-slate-500 hover:border-teal-400 hover:text-teal-700">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
        </button>
    </div>

    <div class="shrink-0 border-b border-slate-100 px-3 py-2">
        <div class="segmented no-scrollbar" role="group" aria-label="Chats">
            @foreach (['todos' => 'Todos', 'abiertos' => 'Abiertos', 'completados' => 'Completados'] as $key => $label)
                @php $current = ($filter ?? 'abiertos') === $key; @endphp
                <button
                    type="button"
                    wire:click="setFilter('{{ $key }}')"
                    class="segmented-item flex-1 !px-2 !text-xs {{ $current ? 'is-active' : '' }}"
                    aria-pressed="{{ $current ? 'true' : 'false' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <ul class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
        @forelse ($conversations as $item)
            @php
                $isActive = (int) ($activeId ?? 0) === (int) $item->id;
                $isDone = $item->task?->status?->value === 'hecha';
                $unread = (int) ($item->unread_count ?? 0);
                if ($isActive) {
                    $unread = 0;
                }
                $latest = $item->latestMessage;
                if (! $latest) {
                    $preview = 'Sin mensajes aún';
                } elseif ($latest->is_system) {
                    $preview = $latest->body;
                } elseif ($latest->hasAttachment() && blank($latest->body)) {
                    $preview = $latest->user->name.': '.($latest->isImageAttachment() ? 'Foto' : 'Archivo');
                } else {
                    $preview = $latest->user->name.': '.$latest->body;
                }
            @endphp
            <li>
                <a href="{{ route('sinergia.hey.show', $item) }}" wire:navigate
                   class="flex gap-3 border-b border-slate-100 px-4 py-3 transition {{ $isActive ? 'bg-slate-50' : 'hover:bg-slate-50/70' }} {{ $isDone && $unread === 0 ? 'opacity-70' : '' }}">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-teal-50 text-sm font-semibold text-teal-700">
                        {{ strtoupper(mb_substr($item->title, 0, 1)) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <p class="min-w-0 truncate text-sm {{ $unread > 0 ? 'font-semibold text-slate-900' : 'font-medium text-slate-800' }} {{ $isDone ? 'line-through' : '' }}">{{ $item->title }}</p>
                            <span class="shrink-0 text-[11px] text-slate-400">{{ $item->updated_at->format('d/m H:i') }}</span>
                        </div>
                        <div class="mt-0.5 flex items-start justify-between gap-2">
                            <p class="min-w-0 truncate text-xs {{ $unread > 0 ? 'font-medium text-slate-700' : 'text-slate-500' }}">{{ $preview }}</p>
                            @if ($unread > 0)
                                <span class="inline-flex shrink-0 items-center justify-center rounded-full bg-emerald-500 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white" style="background-color:#10b981">
                                    {{ $unread > 99 ? '99+' : $unread }}
                                </span>
                            @endif
                        </div>
                    </div>
                </a>
            </li>
        @empty
            <li class="px-4 py-10 text-center text-sm text-slate-500">
                @if (($filter ?? 'abiertos') === 'completados')
                    No hay chats de tareas completadas.
                @elseif (($filter ?? 'abiertos') === 'abiertos')
                    No hay chats abiertos.
                @else
                    Aún no hay conversaciones.
                @endif
            </li>
        @endforelse
    </ul>
</aside>
