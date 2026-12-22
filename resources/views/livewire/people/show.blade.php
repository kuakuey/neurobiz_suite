@php
    $editingCard = $this->isEditingPerson($person);
    $canEdit = (bool) auth()->user()?->canEditPerson($person);
    $status = $person->crmStatusLabel();
    $sources = ['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'referral' => 'Referido', 'reserva' => 'Reserva'];
    if ($editingCard && $editSource !== '' && ! array_key_exists($editSource, $sources)) {
        $sources[$editSource] = $editSource;
    }
    $tz = config('app.timezone');
    $whenLabel = function ($date) use ($tz) {
        $date = $date->copy()->timezone($tz);
        if ($date->isToday()) {
            return 'Hoy, '.$date->format('H:i');
        }
        if ($date->isYesterday()) {
            return 'Ayer, '.$date->format('H:i');
        }

        return $date->format('d/m/Y, H:i');
    };
    $dealStatus = fn ($deal) => match ($deal->status) {
        'open' => 'En proceso',
        'won' => 'Ganada',
        'lost' => 'Perdida',
        default => $deal->status,
    };
    $tabs = [
        'historial' => 'Historial',
        'pipeline' => 'Pipeline',
        'notas' => 'Notas',
        'documentos' => 'Documentos',
        'informacion' => 'Información',
    ];
    $dots = [
        'whatsapp' => 'bg-emerald-500',
        'call' => 'bg-violet-500',
        'meeting' => 'bg-sky-500',
        'note' => 'bg-amber-500',
        'system' => 'bg-teal-500',
        'pipeline' => 'bg-violet-500',
        'task' => 'bg-slate-400',
    ];
    $facts = [
        'Fuente' => $sources[$person->source] ?? $person->sourceLabel(),
        'Gestor' => $person->owner?->name ?: 'Sin gestor',
        'Fecha de registro' => $person->created_at?->timezone($tz)->format('d/m/Y') ?: '—',
        'Empresa' => $person->primaryOrganization()?->name ?: ($person->profileText('company_name') ?: '—'),
        'País' => $person->country ?: '—',
        'Ciudad' => $person->city ?: '—',
    ];
    $contactType = $person->profileText('contact_type');
    $contactFields = [
        'Nombre' => $person->name ?: '—',
        'Teléfono' => $person->phone_e164 ?: ($person->phone_raw ?: '—'),
        'Correo' => $person->email ?: '—',
        'Fuente' => $sources[$person->source] ?? $person->sourceLabel(),
        'Gestor' => $person->owner?->name ?: 'Sin gestor',
        'Tipo' => $person->contactTypeLabel(),
        'Empresa' => $person->profileText('company_name') ?: ($person->primaryOrganization()?->name ?: '—'),
        'Ciudad' => $person->city ?: '—',
        'País' => $person->country ?: '—',
        'Canal' => $person->profileText('channel') ?: '—',
        'Bandeja' => $person->profileText('inbox_name') ?: '—',
        'Etiqueta' => $person->labels() ? implode(', ', $person->labels()) : '—',
    ];
@endphp

<div class="app-fill flex flex-col gap-3 overflow-y-auto overscroll-contain lg:overflow-hidden" wire:poll.60s.visible>
    <nav class="flex shrink-0 items-center gap-1.5 text-xs text-slate-400" aria-label="Miga de pan">
        <a href="{{ route('deals.index') }}" class="hover:text-violet-700" wire:navigate>CRM</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('contactos.index') }}" class="hover:text-violet-700" wire:navigate>Contactos</a>
        <span aria-hidden="true">/</span>
        <span class="truncate text-slate-600">{{ $tabs[$tab] ?? 'Historial' }}</span>
    </nav>

    @if ($person->requiresResponse())
        <p class="shrink-0 rounded-xl border border-amber-200/80 bg-amber-50 px-3 py-2 text-sm text-amber-900">
            Hay una próxima acción pendiente con un WhatsApp sin responder.
        </p>
    @endif

    {{-- Cabecera --}}
    <section class="shrink-0 rounded-2xl border border-violet-100/80 bg-white">
        <div class="flex items-start gap-3 p-4">
            <div class="relative shrink-0">
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-violet-600 text-sm font-semibold text-white">{{ $person->initials() }}</span>
                @if ($canEdit && ! $editingCard)
                    <button type="button" wire:click="startPersonEdit({{ $person->id }})" class="absolute -bottom-0.5 -right-0.5 flex h-6 w-6 items-center justify-center rounded-full border border-white bg-white text-slate-500 shadow-sm hover:text-violet-700" title="Editar" aria-label="Editar">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                    </button>
                @endif
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="truncate text-lg font-semibold text-navy" title="{{ $person->name }}">{{ $person->name }}</h1>
                    @foreach ($person->labels() as $label)
                        <span class="rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700">{{ $label }}</span>
                    @endforeach
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ ['Lead' => 'bg-slate-100 text-slate-600', 'En seguimiento' => 'bg-amber-100 text-amber-800', 'Prospecto' => 'bg-violet-100 text-violet-800', 'Cliente' => 'bg-emerald-100 text-emerald-800'][$status] ?? 'bg-violet-100 text-violet-800' }}">{{ $status }}</span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M7 4h3l2 4-2 1a12 12 0 0 0 5 5l1-2 4 2v3a2 2 0 0 1-2 2A16 16 0 0 1 5 6a2 2 0 0 1 2-2Z"/></svg>
                        {{ $person->phone_e164 ?: 'Sin teléfono' }}
                    </span>
                    <span class="inline-flex min-w-0 items-center gap-1.5">
                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16v12H4z"/><path stroke-linecap="round" d="m4 7 8 6 8-6"/></svg>
                        <span class="truncate">{{ $person->email ?: 'Sin email' }}</span>
                    </span>
                </div>
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 border-t border-violet-50 px-4 py-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($facts as $label => $value)
                <div class="min-w-0">
                    <dt class="text-[11px] text-slate-400">{{ $label }}</dt>
                    <dd class="mt-0.5 truncate font-medium text-slate-700" title="{{ $value }}">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($canAssign && ! $person->owner_id)
            <form wire:submit="assignOwner" class="flex flex-wrap items-center gap-2 border-t border-violet-50 px-4 py-3">
                <select wire:model="assigneeId" aria-label="Elegir gestor" class="!pr-8 text-sm">
                    <option value="">Elegir gestor</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm">Asignar</button>
                @if ($assignError)
                    <p class="text-xs text-red-600">{{ $assignError }}</p>
                @endif
            </form>
        @endif
    </section>

    <div class="flex min-h-0 flex-1 flex-col gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_17.5rem] lg:grid-rows-[minmax(0,1fr)] lg:overflow-hidden">
            {{-- Historial / pestañas --}}
            <section class="flex min-h-[18rem] min-w-0 flex-col overflow-hidden rounded-2xl border border-violet-100/80 bg-white lg:min-h-0">
                <div class="flex shrink-0 items-center justify-between gap-2 border-b border-violet-50 p-2">
                    <div class="min-w-0">
                        <x-segmented model="tab" :value="$tab" :options="$tabs" label="Sección de la ficha" />
                    </div>
                    @if ($tab === 'historial')
                        <select wire:model.live="historyRange" aria-label="Periodo del historial" class="my-1.5 mr-1 shrink-0 !w-auto !py-1 !pr-7 !text-xs">
                            <option value="30d">30 días</option>
                            <option value="6m">6 meses</option>
                            <option value="all">Todo</option>
                        </select>
                    @elseif ($tab === 'pipeline' && $canEdit)
                        <button type="button" wire:click="openDealModal" class="my-1.5 mr-1 shrink-0 text-xs font-medium text-violet-700 hover:underline">Crear</button>
                    @endif
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4">
                    @if ($tab === 'historial')
                        <div class="mb-4">
                            <h2 class="text-sm font-semibold text-navy">Historial de actividades</h2>
                            <p class="text-xs text-slate-400">Interacciones con este contacto.</p>
                        </div>
                        <ol>
                            @forelse ($timeline as $item)
                                <li class="relative border-l border-violet-100 pb-5 pl-5 last:pb-0">
                                    <span class="absolute -left-[4px] top-1.5 h-2 w-2 rounded-full {{ $dots[$item['tone']] ?? $dots['task'] }}" aria-hidden="true"></span>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            @if ($item['href'])
                                                <a href="{{ $item['href'] }}" class="text-sm font-medium text-navy hover:text-violet-700" wire:navigate>{{ $item['title'] }}</a>
                                            @else
                                                <p class="text-sm font-medium text-navy">{{ $item['title'] }}</p>
                                            @endif
                                            @if ($item['body'])
                                                <p class="mt-0.5 whitespace-pre-line text-sm text-slate-500">{{ $item['body'] }}</p>
                                            @endif
                                            <p class="mt-1 text-[11px] text-slate-400">{{ $item['badge'] }}</p>
                                        </div>
                                        <time class="shrink-0 text-xs text-slate-400">{{ $whenLabel($item['at']) }}</time>
                                    </div>
                                </li>
                            @empty
                                <li class="text-sm text-slate-400">Sin actividades en este periodo.</li>
                            @endforelse
                        </ol>
                    @elseif ($tab === 'pipeline')
                        <div class="mb-4">
                            <h2 class="text-sm font-semibold text-navy">Pipeline</h2>
                            <p class="text-xs text-slate-400">Oportunidades de este contacto.</p>
                        </div>
                        <ol>
                            @forelse ($person->deals->sortByDesc('updated_at') as $deal)
                                @php
                                    $dealTone = match ($deal->status) {
                                        'won' => 'bg-emerald-500',
                                        'lost' => 'bg-rose-500',
                                        default => 'bg-violet-500',
                                    };
                                    $dealBody = collect([
                                        $deal->offering?->name,
                                        $deal->amount ? '$'.number_format((float) $deal->amount, 0) : null,
                                    ])->filter()->implode(' · ');
                                @endphp
                                <li class="relative border-l border-violet-100 pb-5 pl-5 last:pb-0">
                                    <span class="absolute -left-[4px] top-1.5 h-2 w-2 rounded-full {{ $dealTone }}" aria-hidden="true"></span>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <a href="{{ $deal->crmUrl() }}" class="text-sm font-medium text-navy hover:text-violet-700" wire:navigate>{{ $deal->title }}</a>
                                            @if ($dealBody)
                                                <p class="mt-0.5 text-sm text-slate-500">{{ $dealBody }}</p>
                                            @endif
                                            <p class="mt-1 text-[11px] text-slate-400">{{ $deal->stage?->name ?: 'Sin etapa' }} · {{ $dealStatus($deal) }}</p>
                                        </div>
                                        <time class="shrink-0 text-xs text-slate-400">{{ $whenLabel($deal->updated_at) }}</time>
                                    </div>
                                </li>
                            @empty
                                <li class="text-sm text-slate-400">Sin oportunidades en este contacto.</li>
                            @endforelse
                        </ol>
                        @php
                            $stageHistory = $person->activities
                                ->where('type', 'pipeline')
                                ->sortByDesc('created_at');
                        @endphp
                        <div class="mt-8">
                            <h2 class="text-sm font-semibold text-navy">Historial de etapas</h2>
                            <p class="mb-4 text-xs text-slate-400">Cada movimiento queda registrado aquí.</p>
                            <ol>
                                @forelse ($stageHistory as $item)
                                    <li class="relative border-l border-violet-100 pb-5 pl-5 last:pb-0">
                                        <span class="absolute -left-[4px] top-1.5 h-2 w-2 rounded-full bg-violet-500" aria-hidden="true"></span>
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                @if ($item->deal_id)
                                                    <a href="{{ route('contactos.show', ['person' => $person, 'tab' => 'pipeline']) }}" class="text-sm font-medium text-navy hover:text-violet-700" wire:navigate>{{ $item->title }}</a>
                                                @else
                                                    <p class="text-sm font-medium text-navy">{{ $item->title }}</p>
                                                @endif
                                                @if ($item->body)
                                                    <p class="mt-0.5 text-sm text-slate-500">{{ $item->body }}</p>
                                                @endif
                                                <p class="mt-1 text-[11px] text-slate-400">{{ $item->user?->name ?: 'Sistema' }}</p>
                                            </div>
                                            <time class="shrink-0 text-xs text-slate-400">{{ $whenLabel($item->created_at) }}</time>
                                        </div>
                                    </li>
                                @empty
                                    <li class="text-sm text-slate-400">Aún no hay cambios de etapa.</li>
                                @endforelse
                            </ol>
                        </div>
                    @elseif ($tab === 'notas')
                        @if ($person->notes)
                            <p class="whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $person->notes }}</p>
                        @else
                            <p class="text-sm text-slate-400">Sin notas.</p>
                        @endif
                        @if ($person->labels())
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach ($person->labels() as $label)
                                    <span class="rounded-full bg-violet-50 px-2 py-0.5 text-[11px] text-violet-700">{{ $label }}</span>
                                @endforeach
                            </div>
                        @endif
                    @elseif ($tab === 'documentos')
                        <p class="text-sm text-slate-400">Sin documentos.</p>
                    @elseif ($editingCard)
                        <form wire:submit="savePersonEdit" class="space-y-4">
                            <div class="grid gap-4 text-sm sm:grid-cols-2">
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Nombre</span>
                                    <input type="text" wire:model="editName" class="w-full">
                                    @error('editName') <span class="field-error block">{{ $message }}</span> @enderror
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Teléfono</span>
                                    <input type="text" wire:model="editPhone" class="w-full">
                                    @error('editPhone') <span class="field-error block">{{ $message }}</span> @enderror
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Correo</span>
                                    <input type="email" wire:model="editEmail" class="w-full">
                                    @error('editEmail') <span class="field-error block">{{ $message }}</span> @enderror
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Fuente</span>
                                    <select wire:model="editSource" class="w-full !pr-8">
                                        @foreach ($sources as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                @if ($editors->isNotEmpty())
                                    <label class="min-w-0 space-y-1">
                                        <span class="block text-[11px] text-slate-400">Gestor</span>
                                        <select wire:model="editOwnerId" class="w-full !pr-8">
                                            <option value="">Sin gestor</option>
                                            @foreach ($editors as $editor)
                                                <option value="{{ $editor->id }}">{{ $editor->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @else
                                    <div class="min-w-0">
                                        <p class="text-[11px] text-slate-400">Gestor</p>
                                        <p class="mt-0.5 text-slate-700">{{ $person->owner?->name ?: 'Sin gestor' }}</p>
                                    </div>
                                @endif
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Tipo</span>
                                    <select wire:model="editContactType" class="w-full !pr-8">
                                        @foreach (\App\Models\Person::CONTACT_TYPES as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Empresa</span>
                                    <input type="text" wire:model="editCompany" class="w-full">
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Ciudad</span>
                                    <input type="text" wire:model="editCity" class="w-full">
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">País</span>
                                    <input type="text" wire:model="editCountry" class="w-full">
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Canal</span>
                                    <input type="text" wire:model="editChannel" class="w-full">
                                </label>
                                <label class="min-w-0 space-y-1">
                                    <span class="block text-[11px] text-slate-400">Bandeja</span>
                                    <input type="text" wire:model="editInbox" class="w-full">
                                </label>
                                <label class="min-w-0 space-y-1 sm:col-span-2">
                                    <span class="block text-[11px] text-slate-400">Etiqueta <span class="font-normal">· opcional</span></span>
                                    <input type="text" wire:model="editLabels" list="contact-labels" class="w-full" placeholder="Cliente, VIP, interesado…">
                                    <datalist id="contact-labels">
                                        @foreach ($knownLabels as $knownLabel)
                                            <option value="{{ $knownLabel }}"></option>
                                        @endforeach
                                    </datalist>
                                </label>
                                <label class="min-w-0 space-y-1 sm:col-span-2">
                                    <span class="block text-[11px] text-slate-400">Notas</span>
                                    <textarea wire:model="editNotes" rows="3" class="w-full"></textarea>
                                </label>
                            </div>
                            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-[11px] text-slate-400">Próxima acción</dt>
                                    <dd class="mt-0.5 text-slate-700">{{ $person->next_action ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[11px] text-slate-400">Fecha de la acción</dt>
                                    <dd class="mt-0.5 text-slate-700">{{ $person->next_action_at?->timezone($tz)->format('d/m/Y H:i') ?: '—' }}</dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-[11px] text-slate-400">Empresas</dt>
                                    <dd class="mt-0.5 text-slate-700">{{ $person->organizations->pluck('name')->join(', ') ?: '—' }}</dd>
                                </div>
                                @foreach ($person->originFacts() as $label => $value)
                                    @continue(in_array($label, ['Canal', 'Bandeja', 'Tipo', 'Ciudad', 'País', 'Empresa que indica', 'Etiquetas'], true))
                                    <div class="min-w-0 {{ mb_strlen($value) > 48 ? 'sm:col-span-2' : '' }}">
                                        <dt class="text-[11px] text-slate-400">{{ $label }}</dt>
                                        <dd class="mt-0.5 break-words text-slate-700">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="cancelPersonEdit" class="btn btn-secondary btn-sm">Cancelar</button>
                                <button type="submit" class="btn btn-primary btn-sm">Guardar</button>
                            </div>
                        </form>
                    @else
                        <dl class="grid gap-4 text-sm sm:grid-cols-2">
                            @foreach ($contactFields as $label => $value)
                                <div class="min-w-0">
                                    <dt class="text-[11px] text-slate-400">{{ $label }}</dt>
                                    <dd class="mt-0.5 break-words text-slate-700">{{ $value }}</dd>
                                </div>
                            @endforeach
                            <div class="sm:col-span-2">
                                <dt class="text-[11px] text-slate-400">Notas</dt>
                                <dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ $person->notes ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-slate-400">Próxima acción</dt>
                                <dd class="mt-0.5 text-slate-700">{{ $person->next_action ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-slate-400">Fecha de la acción</dt>
                                <dd class="mt-0.5 text-slate-700">{{ $person->next_action_at?->timezone($tz)->format('d/m/Y H:i') ?: '—' }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-[11px] text-slate-400">Empresas</dt>
                                <dd class="mt-0.5 text-slate-700">{{ $person->organizations->pluck('name')->join(', ') ?: '—' }}</dd>
                            </div>
                            @foreach ($person->originFacts() as $label => $value)
                                @continue(in_array($label, ['Canal', 'Bandeja', 'Tipo', 'Ciudad', 'País', 'Empresa que indica', 'Etiquetas'], true))
                                <div class="min-w-0 {{ mb_strlen($value) > 48 ? 'sm:col-span-2' : '' }}">
                                    <dt class="text-[11px] text-slate-400">{{ $label }}</dt>
                                    <dd class="mt-0.5 break-words text-slate-700">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </section>

            {{-- Panel derecho --}}
            <aside class="flex shrink-0 flex-col gap-3 lg:min-h-0 lg:overflow-y-auto lg:overscroll-contain">
                <section class="shrink-0 rounded-2xl border border-violet-100/80 bg-white p-4">
                    <h2 class="text-sm font-semibold text-navy">Resumen</h2>
                    <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-slate-50 px-1 py-2.5">
                            <p class="text-base font-semibold text-navy">{{ $activityCount }}</p>
                            <p class="text-[10px] leading-tight text-slate-400">Actividades</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-1 py-2.5">
                            <p class="text-base font-semibold text-navy">{{ $dealCount }}</p>
                            <p class="text-[10px] leading-tight text-slate-400">Oportunidades</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-1 py-2.5">
                            <p class="text-base font-semibold text-navy">{{ $openDealCount }}</p>
                            <p class="text-[10px] leading-tight text-slate-400">En proceso</p>
                        </div>
                    </div>
                    @if ($featuredDeal)
                        <a href="{{ $featuredDeal->crmUrl() }}" class="mt-3 flex items-center justify-between gap-2 border-t border-violet-50 pt-3" wire:navigate>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-navy">{{ $featuredDeal->title }}</span>
                                <span class="text-xs text-slate-400">{{ $featuredDeal->amount ? '$'.number_format((float) $featuredDeal->amount, 2) : 'Sin monto' }} · {{ $dealStatus($featuredDeal) }}</span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                        </a>
                    @endif
                </section>

                <section class="shrink-0 rounded-2xl border border-violet-100/80 bg-white p-4">
                    <h2 class="mb-2 text-sm font-semibold text-navy">Acciones rápidas</h2>
                    <div class="grid grid-cols-2 gap-2">
                        <a href="{{ route('whatsapp.inbox', $whatsappConversation ? ['conversacion' => $whatsappConversation->id] : []) }}" class="flex flex-col items-center justify-center gap-1.5 rounded-xl bg-emerald-50 px-2 py-3 text-center text-xs font-medium text-emerald-800 hover:bg-emerald-100" wire:navigate>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3.2A8.3 8.3 0 0 0 4.8 15.4L4 20l4.7-.8A8.3 8.3 0 1 0 12 3.2Zm4.7 11.7c-.2.5-1.1.9-1.5 1-.4 0-.8.2-2.6-.5-2.2-.9-3.6-3.1-3.7-3.3-.1-.2-.9-1.2-.9-2.3s.6-1.6.8-1.8c.2-.2.4-.2.6-.2h.4c.1 0 .3 0 .5.4l.7 1.7c.1.2 0 .4-.1.5l-.3.4c-.1.1-.3.3-.1.5.1.2.6 1 1.3 1.6 1 .9 1.8 1.1 2 1.2.2.1.4.1.5-.1l.7-.8c.2-.2.3-.2.5-.1l1.6.8c.2.1.4.2.4.3 0 .1 0 .6-.2 1.1Z"/></svg>
                            WhatsApp
                        </a>
                        @if ($canEdit)
                            <button type="button" wire:click="openActivityModal" class="flex flex-col items-center justify-center gap-1.5 rounded-xl bg-amber-50 px-2 py-3 text-xs font-medium text-amber-800 hover:bg-amber-100">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 7h8M8 12h8M8 17h5"/><path stroke-linecap="round" d="M5 4h14v16H5z"/></svg>
                                Agregar al historial
                            </button>
                            <button type="button" wire:click="openDealModal" class="flex flex-col items-center justify-center gap-1.5 rounded-xl bg-violet-50 px-2 py-3 text-xs font-medium text-violet-800 hover:bg-violet-100">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 6h5v12H4zM10 6h5v8h-5zM16 6h4v5h-4z"/></svg>
                                Pipeline
                            </button>
                        @endif
                        <a href="{{ route('agenda.meetings') }}" class="flex flex-col items-center justify-center gap-1.5 rounded-xl bg-sky-50 px-2 py-3 text-center text-xs font-medium text-sky-800 hover:bg-sky-100" wire:navigate>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2"/><path stroke-linecap="round" d="M8 3.5v3M16 3.5v3M4 10h16"/></svg>
                            Reunión
                        </a>
                    </div>
                    @if ($canEdit)
                        <button
                            type="button"
                            wire:click="deletePerson"
                            wire:confirm="¿Eliminar este contacto? Se borran sus chats, su historial y sus oportunidades. No se puede deshacer."
                            class="mt-3 flex w-full items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-3 py-3 text-xs font-medium text-white hover:bg-rose-700"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                            </svg>
                            Eliminar contacto
                        </button>
                    @endif
                </section>
            </aside>
        </div>

    @if ($canEdit && $crmModal === 'activity')
        @teleport('body')
            <x-modal
                title="Agregar al historial"
                subtitle="Queda registrado en la ficha del contacto."
                close="closeCrmModal"
                form="saveActivity"
                size="md"
            >
                <label class="block">
                    <span class="field-label">Tipo</span>
                    <select wire:model="activityType" class="mt-1 w-full !pr-8">
                        <option value="note">Nota</option>
                        <option value="task">Tarea</option>
                        <option value="call">Llamada</option>
                        <option value="whatsapp">WhatsApp</option>
                        <option value="meeting">Reunión</option>
                    </select>
                </label>
                <label class="block">
                    <span class="field-label">Descripción</span>
                    <textarea wire:model="activityTitle" rows="3" class="mt-1 w-full" placeholder="Qué pasó o qué hay que hacer"></textarea>
                    @error('activityTitle') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Fecha <span class="font-normal text-slate-400">· opcional</span></span>
                    <input type="datetime-local" wire:model="activityDue" class="mt-1 w-full">
                </label>
                <x-slot:footer>
                    <button type="button" wire:click="closeCrmModal" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar en historial</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif

    @if ($canEdit && $crmModal === 'deal')
        @teleport('body')
            <x-modal
                title="Crear en pipeline"
                subtitle="Abre una oportunidad vinculada a este contacto."
                close="closeCrmModal"
                form="saveDeal"
                size="md"
            >
                <label class="block">
                    <span class="field-label">Título</span>
                    <input type="text" wire:model="dealTitle" class="mt-1 w-full">
                    @error('dealTitle') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="field-label">Pipeline</span>
                        <select wire:model.live="dealPipelineId" class="mt-1 w-full !pr-8">
                            @foreach ($pipelines as $pipeline)
                                <option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>
                            @endforeach
                        </select>
                        @error('dealPipelineId') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="field-label">Etapa</span>
                        <select wire:model="dealStageId" class="mt-1 w-full !pr-8">
                            @foreach ($dealStages as $stage)
                                <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                            @endforeach
                        </select>
                        @error('dealStageId') <span class="field-error block">{{ $message }}</span> @enderror
                    </label>
                </div>
                <label class="block">
                    <span class="field-label">Producto <span class="font-normal text-slate-400">· opcional</span></span>
                    <select wire:model.live="dealOfferingId" class="mt-1 w-full !pr-8">
                        <option value="">Sin producto</option>
                        @foreach ($offerings as $offering)
                            <option value="{{ $offering->id }}">{{ $offering->name }}</option>
                        @endforeach
                    </select>
                    @error('dealOfferingId') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="field-label">Valor *</span>
                    <input type="number" step="0.01" wire:model="dealAmount" class="mt-1 w-full" placeholder="0.00">
                    @error('dealAmount') <span class="field-error block">{{ $message }}</span> @enderror
                </label>
                <x-slot:footer>
                    <button type="button" wire:click="closeCrmModal" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear oportunidad</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
