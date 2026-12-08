<div class="app-fill-md flex flex-col gap-3" wire:poll.60s.visible>
    <x-page-header title="Inicio" :subtitle="$todayLabel" subtitle-class="capitalize" />

    <div class="grid shrink-0 gap-3 sm:grid-cols-3">
        <a href="{{ route('sinergia.tasks') }}" wire:navigate class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-teal-200">
            <div class="text-xs uppercase tracking-wide text-slate-500">Tareas hoy</div>
            <div class="mt-1 text-2xl font-semibold text-navy">{{ $tasksTodayCount }}</div>
            <p class="mt-0.5 text-xs text-slate-500">Con vencimiento hoy</p>
        </a>
        <a href="{{ route('agenda.board') }}" wire:navigate class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-teal-200">
            <div class="text-xs uppercase tracking-wide text-slate-500">Eventos hoy</div>
            <div class="mt-1 text-2xl font-semibold text-navy">{{ $eventsTodayCount }}</div>
            <p class="mt-0.5 text-xs text-slate-500">Reuniones agendadas</p>
        </a>
        <a href="{{ route('sinergia.hey') }}" wire:navigate class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-teal-200">
            <div class="text-xs uppercase tracking-wide text-slate-500">Notificaciones Hey!</div>
            <div class="mt-1 text-2xl font-semibold text-navy">{{ $notificationsCount }}</div>
            <p class="mt-0.5 text-xs text-slate-500">Mensajes sin leer</p>
        </a>
    </div>

    @if ($notifications->isNotEmpty())
        <section class="shrink-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-2.5">
                <h3 class="text-sm font-semibold text-navy">Notificaciones nuevas</h3>
                <a href="{{ route('sinergia.hey') }}" wire:navigate class="text-xs text-teal-700">Hey!</a>
            </div>
            <ul class="flex gap-2 overflow-x-auto px-3 py-3">
                @foreach ($notifications as $conversation)
                    @php $unread = (int) ($conversation->unread_count ?? 0); @endphp
                    <li class="min-w-[14rem] max-w-[16rem] shrink-0">
                        <a href="{{ route('sinergia.hey.show', $conversation) }}" wire:navigate class="flex items-center gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 hover:bg-slate-100">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-50 text-xs font-semibold text-teal-700">
                                {{ strtoupper(mb_substr($conversation->title, 0, 1)) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-800">{{ $conversation->title }}</span>
                                <span class="block text-[11px] text-emerald-700">{{ $unread }} sin leer</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="app-calendar-shell flex min-h-0 flex-1 gap-4">
        <section class="app-calendar-month flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex shrink-0 items-center justify-between">
                <button type="button" wire:click="previousMonth" class="rounded-lg px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" aria-label="Mes anterior">‹</button>
                <h3 class="font-semibold capitalize text-navy">{{ $monthLabel }}</h3>
                <button type="button" wire:click="nextMonth" class="rounded-lg px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" aria-label="Mes siguiente">›</button>
            </div>
            <div class="grid shrink-0 grid-cols-7 gap-1 text-center text-xs text-slate-500">
                @foreach ($weekdayLabels as $weekday)
                    <div class="py-1">{{ $weekday }}</div>
                @endforeach
            </div>
            <div class="mt-1 grid min-h-0 flex-1 grid-cols-7 gap-1 content-stretch">
                @foreach ($days as $day)
                    <button type="button" wire:click="selectDay('{{ $day['date'] }}')"
                            class="flex min-h-0 w-full min-w-0 flex-col items-center justify-center gap-1 overflow-hidden rounded-lg text-sm {{ $selectedDate === $day['date'] ? 'bg-navy text-white' : ($day['isToday'] ? 'bg-slate-100' : 'hover:bg-slate-50') }} {{ $day['inMonth'] ? '' : 'opacity-40' }}">
                        <span class="leading-none">{{ $day['label'] }}</span>
                        @if ($day['count'] > 0)
                            <span class="flex items-center gap-0.5">
                                @if ($day['taskCount'] > 0)
                                    <span class="h-1.5 w-1.5 rounded-full {{ $selectedDate === $day['date'] ? 'bg-white' : 'bg-teal-600' }}" title="Tareas"></span>
                                @endif
                                @if ($day['meetingCount'] > 0)
                                    <span class="h-1.5 w-1.5 rounded-full {{ $selectedDate === $day['date'] ? 'bg-white/80' : 'bg-violet-500' }}" title="Reuniones"></span>
                                @endif
                                @if (($day['specialCount'] ?? 0) > 0)
                                    <span class="h-1.5 w-1.5 rounded-full {{ $selectedDate === $day['date'] ? 'bg-amber-200' : 'bg-amber-500' }}" title="Eventos especiales"></span>
                                @endif
                            </span>
                        @endif
                    </button>
                @endforeach
            </div>
        </section>

        <aside class="app-calendar-side flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="shrink-0 border-b border-slate-100 px-4 py-3">
                <h3 class="font-semibold text-navy first-letter:uppercase">{{ $selectedLabel }}</h3>
                <p class="mt-0.5 text-xs text-slate-500">Tareas y eventos</p>
            </div>
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-4 py-4">
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tareas</h4>
                        <a href="{{ route('sinergia.tasks') }}" wire:navigate class="text-[11px] text-teal-700">Ver todas</a>
                    </div>
                    <ul class="space-y-2">
                        @forelse ($selectedTasks as $task)
                            <li>
                                <button
                                    type="button"
                                    wire:click="openTaskPreview({{ $task->id }})"
                                    class="w-full rounded-xl border border-slate-100 bg-slate-50 px-3 py-2.5 text-left transition hover:border-teal-200 hover:bg-white"
                                >
                                    <span class="block font-medium text-slate-800">{{ $task->title }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">
                                        {{ $task->project?->name ?? 'Sin proyecto' }} · {{ $task->status->label() }}
                                    </span>
                                </button>
                            </li>
                        @empty
                            <li class="rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-sm text-slate-500">Sin tareas este día.</li>
                        @endforelse
                    </ul>
                </div>

                @if ($selectedSpecialEvents->isNotEmpty())
                    <div>
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Eventos especiales</h4>
                            <a href="{{ route('agenda.events') }}" wire:navigate class="text-[11px] text-teal-700">Eventos</a>
                        </div>
                        <ul class="space-y-2">
                            @foreach ($selectedSpecialEvents as $event)
                                <li class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5">
                                    <span class="block font-medium text-slate-800">{{ $event->title }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">{{ $event->localStart($timezone)->format('H:i') }}@if ($event->location) · {{ $event->location }}@endif</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reuniones</h4>
                        <a href="{{ route('agenda.board') }}" wire:navigate class="text-[11px] text-teal-700">Agenda</a>
                    </div>
                    <ul class="space-y-2">
                        @forelse ($selectedMeetings as $meeting)
                            <li>
                                <button
                                    type="button"
                                    wire:click="openMeetingPreview({{ $meeting->id }})"
                                    class="w-full rounded-xl border border-slate-100 bg-slate-50 px-3 py-2.5 text-left transition hover:border-teal-200 hover:bg-white"
                                >
                                    <span class="inline-flex items-center gap-2 font-medium text-slate-800">
                                        <span class="h-2 w-2 shrink-0 rounded-full" style="background: {{ $meeting->calendar?->swatch() ?? '#7c3aed' }}"></span>
                                        <span class="min-w-0 truncate">{{ $meeting->title }}</span>
                                    </span>
                                    <span class="mt-0.5 block text-xs text-slate-500">
                                        {{ $meeting->localStart()->format('H:i') }} – {{ $meeting->localEnd()->format('H:i') }}
                                    </span>
                                </button>
                            </li>
                        @empty
                            <li class="rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-sm text-slate-500">Sin reuniones este día.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </aside>
    </div>

    @if ($previewTask)
        @teleport('body')
            @php
                $statusTone = match ($previewTask->status->value) {
                    'en_progreso' => 'bg-sky-50 text-sky-700',
                    'hecha' => 'bg-emerald-50 text-emerald-700',
                    default => 'bg-slate-100 text-slate-600',
                };
            @endphp
            <x-modal kicker="Tarea" :title="$previewTask->title" close="closePreview" size="md" body-class="space-y-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusTone }}">{{ $previewTask->status->label() }}</span>
                    @if ($previewTask->due_at)
                        <span class="text-xs text-slate-500">Vence {{ $previewTask->due_at->format('d/m/Y H:i') }}</span>
                    @endif
                </div>
                <div>
                    <p class="field-label uppercase tracking-wide">Proyecto</p>
                    <p class="mt-0.5 text-slate-800">{{ $previewTask->project?->name ?? 'Sin proyecto' }}</p>
                </div>
                @if (filled($previewTask->description))
                    <div>
                        <p class="field-label uppercase tracking-wide">Descripción</p>
                        <p class="mt-0.5 whitespace-pre-wrap text-slate-700">{{ $previewTask->description }}</p>
                    </div>
                @endif
                <div>
                    <p class="field-label uppercase tracking-wide">Asignados</p>
                    <p class="mt-0.5 text-slate-700">
                        {{ $previewTask->assignees->isNotEmpty() ? $previewTask->assignees->pluck('name')->join(', ') : 'Sin asignar' }}
                    </p>
                </div>
                <div>
                    <p class="field-label uppercase tracking-wide">Creada por</p>
                    <p class="mt-0.5 text-slate-700">{{ $previewTask->creator?->name ?? '—' }}</p>
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="closePreview" class="btn btn-secondary">Cerrar</button>
                    <a href="{{ route('sinergia.tasks.show', $previewTask) }}" wire:navigate class="btn btn-primary">Abrir tarea</a>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @elseif ($previewMeeting)
        @teleport('body')
            <x-modal kicker="Evento" :title="$previewMeeting->title" close="closePreview" size="md" body-class="space-y-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-medium text-teal-800">{{ $previewMeeting->status->label() }}</span>
                    <span class="text-xs text-slate-500">{{ $previewMeeting->whenLabel() }}</span>
                </div>
                @if ($previewMeeting->calendar)
                    <div>
                        <p class="field-label uppercase tracking-wide">Calendario</p>
                        <p class="mt-0.5 inline-flex items-center gap-2 text-slate-800">
                            <span class="h-2 w-2 rounded-full" style="background: {{ $previewMeeting->calendar->swatch() }}"></span>
                            {{ $previewMeeting->calendar->name }}
                        </p>
                    </div>
                @endif
                @if (filled($previewMeeting->location))
                    <div>
                        <p class="field-label uppercase tracking-wide">Lugar</p>
                        <p class="mt-0.5 break-words text-slate-700">{{ $previewMeeting->location }}</p>
                    </div>
                @endif
                @if (filled($previewMeeting->description))
                    <div>
                        <p class="field-label uppercase tracking-wide">Descripción</p>
                        <p class="mt-0.5 whitespace-pre-wrap text-slate-700">{{ $previewMeeting->description }}</p>
                    </div>
                @endif
                @if ($previewMeeting->person)
                    <div>
                        <p class="field-label uppercase tracking-wide">Contacto</p>
                        <p class="mt-0.5 text-slate-700">{{ $previewMeeting->person->name }}</p>
                    </div>
                @endif
                <div>
                    <p class="field-label uppercase tracking-wide">Invitados</p>
                    <p class="mt-0.5 text-slate-700">
                        @if ($previewMeeting->guests->isNotEmpty())
                            {{ $previewMeeting->guests->map(fn ($g) => $g->name ?: $g->email)->filter()->join(', ') }}
                        @else
                            Sin invitados
                        @endif
                    </p>
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="closePreview" class="btn btn-secondary">Cerrar</button>
                    <a href="{{ route('agenda.meetings.show', $previewMeeting) }}" wire:navigate class="btn btn-primary">Abrir evento</a>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
