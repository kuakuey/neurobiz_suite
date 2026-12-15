<div class="grid gap-6 lg:grid-cols-3" wire:poll.60s.visible>
    <div class="space-y-4 lg:col-span-2">
        @if ($person->requiresResponse())
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Próxima acción vencida o de hoy, con un mensaje de WhatsApp sin completar.
            </div>
        @endif
        @php
            $editingCard = $this->isEditingPerson($person);
            $status = $person->crmStatusLabel();
            $isClientBadge = $status === 'Cliente';
            $sources = ['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'chatwoot' => 'Chatwoot', 'referral' => 'Referido', 'reserva' => 'Reserva'];
            if ($editingCard && $editSource !== '' && ! array_key_exists($editSource, $sources)) {
                $sources[$editSource] = $editSource;
            }
        @endphp
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    @if ($editingCard)
                        <input type="text" wire:model="editName" aria-label="Nombre" class="w-full rounded-lg border-slate-300 text-sm font-semibold text-navy">
                        @error('editName') <p class="field-error">{{ $message }}</p> @enderror
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <input type="text" wire:model="editPhone" aria-label="Teléfono" placeholder="Teléfono" class="w-full rounded-lg border-slate-300 text-sm">
                            <input type="email" wire:model="editEmail" aria-label="Correo" placeholder="Correo" class="w-full rounded-lg border-slate-300 text-sm">
                        </div>
                        @error('editPhone') <p class="field-error">{{ $message }}</p> @enderror
                        @error('editEmail') <p class="field-error">{{ $message }}</p> @enderror
                    @else
                        <h2 class="text-xl font-semibold text-navy">{{ $person->name }}</h2>
                        <p class="text-sm text-slate-500">{{ $person->phone_e164 ?: 'Sin teléfono' }} · {{ $person->email ?: 'Sin email' }}</p>
                        @if ($whatsappConversation)
                            <a href="{{ route('whatsapp.inbox', ['conversacion' => $whatsappConversation->id]) }}" class="mt-2 inline-block text-sm font-medium text-teal-700 hover:underline" wire:navigate>Ver chat de WhatsApp</a>
                        @endif
                    @endif
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $isClientBadge ? 'bg-teal-100 text-teal-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $status }}
                    </span>
                    @if (auth()->user()?->canEditPerson($person) && ! $editingCard)
                        <button type="button" wire:click="startPersonEdit({{ $person->id }})" class="btn-icon hover:border-teal-300 hover:text-teal-700" title="Editar" aria-label="Editar">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                            </svg>
                        </button>
                    @endif
                </div>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div>
                    <dt class="text-slate-500">Fuente</dt>
                    @if ($editingCard)
                        <dd class="mt-1">
                            <select wire:model="editSource" aria-label="Fuente" class="w-full rounded-lg border-slate-300 text-sm">
                                @foreach ($sources as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </dd>
                    @else
                        <dd>{{ $person->sourceLabel() }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-slate-500">Chatwoot</dt>
                    @if ($editingCard)
                        <dd class="mt-1"><input type="text" wire:model="editChatwoot" aria-label="Chatwoot" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    @else
                        <dd>{{ $person->chatwoot_contact_id ?: '—' }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-slate-500">Gestor</dt>
                    <dd>
                        @if ($editingCard && $editors->isNotEmpty())
                            <select wire:model="editOwnerId" aria-label="Gestor" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Sin gestor</option>
                                @foreach ($editors as $editor)
                                    <option value="{{ $editor->id }}">{{ $editor->name }}</option>
                                @endforeach
                            </select>
                        @else
                            {{ $person->owner?->name ?: 'Sin gestor' }}
                            @if ($canAssign && ! $person->owner_id && ! $editingCard)
                                <form wire:submit="assignOwner" class="mt-2 flex flex-wrap items-center gap-2">
                                    <select wire:model="assigneeId" class="rounded-lg border-slate-300 text-xs">
                                        <option value="">Elegir gestor</option>
                                        @foreach ($users as $user)
                                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="rounded-lg bg-navy px-2 py-1 text-xs text-white">Asignar</button>
                                </form>
                                @if ($assignError)
                                    <p class="mt-1 text-xs text-red-600">{{ $assignError }}</p>
                                @endif
                            @endif
                        @endif
                    </dd>
                </div>
                <div><dt class="text-slate-500">Próxima acción</dt><dd>{{ $person->next_action ?: '—' }}</dd></div>
                <div><dt class="text-slate-500">Fecha</dt><dd>{{ $person->next_action_at?->format('d/m/Y H:i') ?: '—' }}</dd></div>
                <div class="col-span-2"><dt class="text-slate-500">Empresas</dt><dd>{{ $person->organizations->pluck('name')->join(', ') ?: '—' }}</dd></div>
                <div>
                    <dt class="text-slate-500">Ciudad</dt>
                    @if ($editingCard)
                        <dd class="mt-1"><input type="text" wire:model="editCity" aria-label="Ciudad" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    @else
                        <dd>{{ $person->city ?: '—' }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-slate-500">País</dt>
                    @if ($editingCard)
                        <dd class="mt-1"><input type="text" wire:model="editCountry" aria-label="País" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    @else
                        <dd>{{ $person->country ?: '—' }}</dd>
                    @endif
                </div>
                @foreach ($person->originFacts() as $label => $value)
                    @continue(in_array($label, ['Etiquetas', 'Ciudad', 'País'], true))
                    @continue($editingCard && in_array($label, ['Canal', 'Bandeja', 'Tipo', 'Empresa que indica'], true))
                    <div class="{{ mb_strlen($value) > 48 ? 'col-span-2' : '' }}">
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd>{{ $value }}</dd>
                    </div>
                @endforeach
                @if ($editingCard)
                    <div>
                        <dt class="text-slate-500">Canal</dt>
                        <dd class="mt-1"><input type="text" wire:model="editChannel" aria-label="Canal" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Bandeja</dt>
                        <dd class="mt-1"><input type="text" wire:model="editInbox" aria-label="Bandeja" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Tipo</dt>
                        <dd class="mt-1">
                            <select wire:model="editContactType" aria-label="Tipo" class="w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Sin indicar</option>
                                <option value="lead">Lead</option>
                                <option value="customer">Cliente</option>
                            </select>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Empresa que indica</dt>
                        <dd class="mt-1"><input type="text" wire:model="editCompany" aria-label="Empresa que indica" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-slate-500">Etiquetas</dt>
                        <dd class="mt-1"><input type="text" wire:model="editLabels" aria-label="Etiquetas" placeholder="bot_activado, interesado" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-slate-500">Notas</dt>
                        <dd class="mt-1"><textarea wire:model="editNotes" aria-label="Notas" rows="3" class="w-full rounded-lg border-slate-300 text-sm"></textarea></dd>
                    </div>
                @endif
            </dl>
            @if (! $editingCard && $person->labels())
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($person->labels() as $label)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700">{{ $label }}</span>
                    @endforeach
                </div>
            @endif
            @if (! $editingCard && $person->notes)
                <p class="mt-4 whitespace-pre-line text-sm text-slate-700">{{ $person->notes }}</p>
            @endif
            @if ($editingCard)
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" wire:click="savePersonEdit" class="btn btn-primary btn-sm">Guardar</button>
                    <button type="button" wire:click="cancelPersonEdit" class="btn btn-secondary btn-sm">Cancelar</button>
                </div>
            @endif
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="font-semibold">Reuniones</h3>
                <a href="{{ route('agenda.meetings') }}" class="text-sm text-teal-700" wire:navigate>Agenda</a>
            </div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($person->meetings->take(6) as $meeting)
                    <li class="flex justify-between gap-3 py-2">
                        @if ($meeting->user_id === auth()->id())
                            <a href="{{ route('agenda.meetings.show', $meeting) }}" wire:navigate class="font-medium hover:text-teal-700">{{ $meeting->title }}</a>
                        @else
                            <span class="font-medium">{{ $meeting->title }}</span>
                        @endif
                        <span class="text-slate-500">{{ $meeting->localStart()->format('d/m H:i') }} · {{ $meeting->status->label() }}</span>
                    </li>
                @empty
                    <li class="py-4 text-slate-500">Sin reuniones registradas.</li>
                @endforelse
            </ul>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="font-semibold">Oportunidades</h3>
                <a href="{{ route('deals.create', ['person_id' => $person->id]) }}" class="rounded-lg bg-teal-600 px-3 py-2 text-sm font-medium text-white hover:bg-teal-700" wire:navigate>Crear oportunidad</a>
            </div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($person->deals as $deal)
                    <li class="flex justify-between py-2">
                        <a href="{{ route('deals.show', $deal) }}" wire:navigate class="font-medium hover:text-teal-700">{{ $deal->title }}</a>
                        <span>{{ $deal->stage?->name }} · {{ $deal->status }}</span>
                    </li>
                @empty
                    <li class="py-4 text-slate-500">Sin oportunidades. Puedes crear una manualmente.</li>
                @endforelse
            </ul>
        </section>
    </div>
    <aside class="space-y-4">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="mb-3 font-semibold">Nueva actividad</h3>
            <form wire:submit="addActivity" class="space-y-3">
                <select wire:model="taskType" class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="task">Tarea</option>
                    <option value="call">Llamada</option>
                    <option value="whatsapp">WhatsApp</option>
                    <option value="meeting">Reunión</option>
                    <option value="note">Nota</option>
                </select>
                <input type="text" wire:model="taskTitle" placeholder="Título" class="w-full rounded-lg border-slate-300 text-sm">
                <input type="datetime-local" wire:model="taskDue" class="w-full rounded-lg border-slate-300 text-sm">
                <button class="w-full rounded-lg bg-navy py-2 text-sm text-white">Guardar</button>
            </form>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="mb-3 font-semibold">Historial</h3>
            <ul class="space-y-3 text-sm">
                @forelse ($person->activities->sortByDesc('created_at') as $activity)
                    <li class="border-l-2 border-slate-200 pl-3">
                        <div class="font-medium">{{ $activity->title }}</div>
                        <div class="text-xs text-slate-500">
                            {{ $activity->channel?->name ?? $activity->type }}
                            · {{ $activity->created_at?->format('d/m/Y H:i') }}
                            · {{ $activity->user?->name ?: 'Sin gestor' }}
                        </div>
                        @if ($activity->body)
                            <p class="mt-1 whitespace-pre-line text-slate-700">{{ $activity->body }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-slate-500">Sin actividades.</li>
                @endforelse
            </ul>
        </section>
    </aside>
</div>
