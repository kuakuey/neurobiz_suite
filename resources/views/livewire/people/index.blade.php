<div class="space-y-4" wire:poll.60s.visible>
    <style>
        .contacts-layout {
            display: grid;
            gap: 1rem;
            align-items: start;
        }
        @media (min-width: 1024px) {
            .contacts-layout {
                grid-template-columns: minmax(0, 22rem) minmax(0, 1fr);
            }
        }
        @media (min-width: 1280px) {
            .contacts-layout {
                grid-template-columns: minmax(0, 24rem) minmax(0, 1fr);
            }
        }
    </style>

    <livewire:people.person-modal wire:key="person-modal" />

    <x-page-header title="Contactos" subtitle="Elige un contacto para ver su ficha e historial.">
        <x-slot:actions>
            <input
                type="search"
                wire:model.live.debounce.300ms="q"
                placeholder="Buscar…"
                class="min-w-[10rem] flex-1 sm:w-56 sm:flex-none"
            >
            <button type="button" wire:click="$dispatchTo('people.person-modal', 'open-person')" class="btn btn-primary">
                Nueva persona
            </button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="$set('filtro', '')" class="chip {{ $filtro === '' ? 'is-active' : '' }}">Todos</button>
        <button type="button" wire:click="$set('filtro', 'clientes')" class="chip {{ $filtro === 'clientes' ? 'is-active' : '' }}">Clientes</button>
        <button type="button" wire:click="$set('filtro', 'seguimiento')" class="chip {{ $filtro === 'seguimiento' ? 'is-active' : '' }}">En seguimiento</button>
        @if ($canViewUnassigned)
            <button type="button" wire:click="$set('filtro', 'sin-asignar')" class="chip {{ $filtro === 'sin-asignar' ? 'is-active' : '' }}">Leads sin asignar</button>
        @endif
    </div>

    @if ($assignError)
        <p class="text-sm text-red-600">{{ $assignError }}</p>
    @endif

    <div class="contacts-layout">
        {{-- Lista --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <ul class="max-h-[70vh] space-y-2 overflow-y-auto p-3">
                @forelse ($people as $person)
                    @php
                        $isSelected = $selectedPerson && $selectedPerson->id === $person->id;
                        $orgName = $person->primaryOrganization()?->name;
                        $status = $person->crmStatusLabel();
                    @endphp
                    <li>
                        <button
                            type="button"
                            wire:click="selectPerson({{ $person->id }})"
                            class="flex w-full items-center justify-between gap-3 rounded-xl px-3.5 py-3 text-left transition
                                {{ $isSelected
                                    ? 'bg-teal-50 ring-2 ring-teal-500/50'
                                    : 'bg-slate-50/80 hover:bg-slate-100' }}"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-navy">{{ $person->name }}</span>
                                <span class="mt-0.5 block truncate text-xs text-slate-500">{{ $orgName ?: 'Sin empresa' }}</span>
                                @if ($person->requiresResponse())
                                    <span class="mt-1.5 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Por responder</span>
                                @endif
                            </span>
                            <span class="shrink-0 text-xs text-slate-500">{{ $status }}</span>
                        </button>
                    </li>
                @empty
                    <li class="px-3 py-10 text-center text-sm text-slate-500">No hay contactos en esta vista.</li>
                @endforelse
            </ul>
            @if ($people->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $people->links() }}</div>
            @endif
        </section>

        {{-- Ficha --}}
        <section class="min-h-[28rem] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @if ($selectedPerson)
                @php
                    $org = $selectedPerson->primaryOrganization();
                    $role = $selectedPerson->primaryRole();
                    $subtitle = collect([$role, $org?->name ?: $selectedPerson->profileText('company_name')])->filter()->implode(' · ') ?: 'Sin empresa asociada';
                    $status = $selectedPerson->crmStatusLabel();
                    $lastDeal = $selectedPerson->latestDeal();
                    $lastDealLabel = $lastDeal
                        ? collect([
                            $lastDeal->amount !== null ? '$'.number_format((float) $lastDeal->amount, 0, ',', '.') : null,
                            $lastDeal->owner?->name,
                        ])->filter()->implode(' · ')
                        : '—';
                    $isClientBadge = $status === 'Cliente';
                    $whatsappConversation = $selectedPerson->whatsappConversations()->latest('last_message_at')->first();
                @endphp

                <div class="flex h-full flex-col p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-teal-100 text-sm font-semibold text-teal-800">
                                {{ $selectedPerson->initials() }}
                            </div>
                            <div class="min-w-0 flex-1 pt-0.5">
                                @if ($this->isEditingPerson($selectedPerson))
                                    <input type="text" wire:model="editName" aria-label="Nombre" class="w-full rounded-lg border-slate-300 text-sm font-semibold text-navy">
                                    @error('editName') <p class="field-error">{{ $message }}</p> @enderror
                                @else
                                    <h2 class="truncate text-xl font-semibold text-navy">{{ $selectedPerson->name }}</h2>
                                @endif
                                <p class="mt-1 truncate text-sm text-slate-500">{{ $subtitle }}</p>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $isClientBadge ? 'bg-teal-100 text-teal-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $status }}
                            </span>
                            @if (auth()->user()?->canEditPerson($selectedPerson) && ! $this->isEditingPerson($selectedPerson))
                                <button type="button" wire:click="startPersonEdit({{ $selectedPerson->id }})" class="btn-icon hover:border-teal-300 hover:text-teal-700" title="Editar" aria-label="Editar">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </button>
                            @endif
                        </div>
                    </div>

                    @php
                        $editingCard = $this->isEditingPerson($selectedPerson);
                        $sources = ['manual' => 'Manual', 'whatsapp' => 'WhatsApp', 'web' => 'Web', 'diagnostico_gratuito' => 'Diagnóstico gratuito', 'chatwoot' => 'Chatwoot', 'referral' => 'Referido', 'reserva' => 'Reserva'];
                        if ($editingCard && $editSource !== '' && ! array_key_exists($editSource, $sources)) {
                            $sources[$editSource] = $editSource;
                        }
                    @endphp
                    <dl class="mt-6 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-slate-500">Correo</dt>
                            @if ($editingCard)
                                <dd class="mt-1"><input type="email" wire:model="editEmail" aria-label="Correo" class="w-full rounded-lg border-slate-300 text-sm">@error('editEmail') <p class="field-error">{{ $message }}</p> @enderror</dd>
                            @else
                                <dd class="mt-1 break-all text-sm text-slate-800">{{ $selectedPerson->email ?: '—' }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Teléfono</dt>
                            @if ($editingCard)
                                <dd class="mt-1"><input type="text" wire:model="editPhone" aria-label="Teléfono" placeholder="09xxxxxxxx o +593..." class="w-full rounded-lg border-slate-300 text-sm">@error('editPhone') <p class="field-error">{{ $message }}</p> @enderror</dd>
                            @else
                                <dd class="mt-1 text-sm text-slate-800">{{ $selectedPerson->phone_e164 ?: ($selectedPerson->phone_raw ?: '—') }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Ciudad</dt>
                            @if ($editingCard)
                                <dd class="mt-1"><input type="text" wire:model="editCity" aria-label="Ciudad" class="w-full rounded-lg border-slate-300 text-sm">@error('editCity') <p class="field-error">{{ $message }}</p> @enderror</dd>
                            @else
                                <dd class="mt-1 text-sm text-slate-800">{{ $selectedPerson->city ?: ($org?->city ?: '—') }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">País</dt>
                            @if ($editingCard)
                                <dd class="mt-1"><input type="text" wire:model="editCountry" aria-label="País" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                            @else
                                <dd class="mt-1 text-sm text-slate-800">{{ $selectedPerson->country ?: '—' }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Último negocio</dt>
                            <dd class="mt-1 text-sm text-slate-800">{{ $lastDealLabel }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Fuente</dt>
                            @if ($editingCard)
                                <dd class="mt-1">
                                    <select wire:model="editSource" aria-label="Fuente" class="w-full rounded-lg border-slate-300 text-sm">
                                        @foreach ($sources as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </dd>
                            @else
                                <dd class="mt-1 text-sm text-slate-800">{{ $selectedPerson->sourceLabel() }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Gestor</dt>
                            @if ($editingCard && $editors->isNotEmpty())
                                <dd class="mt-1">
                                    <select wire:model="editOwnerId" aria-label="Gestor" class="w-full rounded-lg border-slate-300 text-sm">
                                        <option value="">Sin gestor</option>
                                        @foreach ($editors as $editor)
                                            <option value="{{ $editor->id }}">{{ $editor->name }}</option>
                                        @endforeach
                                    </select>
                                </dd>
                            @else
                                <dd class="mt-1 text-sm text-slate-800">{{ $selectedPerson->owner?->name ?: 'Sin gestor' }}</dd>
                            @endif
                        </div>
                        @foreach ($selectedPerson->originFacts() as $label => $value)
                            @continue(in_array($label, ['Ciudad', 'País', 'Etiquetas', 'Empresa que indica'], true))
                            @continue($editingCard && in_array($label, ['Canal', 'Bandeja', 'Tipo'], true))
                            <div class="{{ mb_strlen($value) > 48 ? 'sm:col-span-2' : '' }}">
                                <dt class="text-xs text-slate-500">{{ $label }}</dt>
                                <dd class="mt-1 break-words text-sm text-slate-800">{{ $value }}</dd>
                            </div>
                        @endforeach
                        @if ($editingCard)
                            <div>
                                <dt class="text-xs text-slate-500">Canal</dt>
                                <dd class="mt-1"><input type="text" wire:model="editChannel" aria-label="Canal" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Bandeja</dt>
                                <dd class="mt-1"><input type="text" wire:model="editInbox" aria-label="Bandeja" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Tipo</dt>
                                <dd class="mt-1">
                                    <select wire:model="editContactType" aria-label="Tipo" class="w-full rounded-lg border-slate-300 text-sm">
                                        <option value="">Sin indicar</option>
                                        <option value="lead">Lead</option>
                                        <option value="customer">Cliente</option>
                                    </select>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Empresa que indica</dt>
                                <dd class="mt-1"><input type="text" wire:model="editCompany" aria-label="Empresa que indica" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">Etiquetas</dt>
                                <dd class="mt-1"><input type="text" wire:model="editLabels" aria-label="Etiquetas" placeholder="bot_activado, interesado" class="w-full rounded-lg border-slate-300 text-sm"></dd>
                            </div>
                        @elseif ($selectedPerson->labels())
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">Etiquetas</dt>
                                <dd class="mt-1 flex flex-wrap gap-2">
                                    @foreach ($selectedPerson->labels() as $label)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700">{{ $label }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-slate-500">Próxima acción</dt>
                            <dd class="mt-1 text-sm text-slate-800">
                                {{ $selectedPerson->next_action ?: '—' }}
                                @if ($selectedPerson->next_action_at)
                                    <span class="text-slate-500"> · {{ $selectedPerson->next_action_at->format('d/m/Y H:i') }}</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                    @if ($editingCard)
                        <div class="mt-5 flex flex-wrap gap-2">
                            <button type="button" wire:click="savePersonEdit" class="btn btn-primary btn-sm">Guardar</button>
                            <button type="button" wire:click="cancelPersonEdit" class="btn btn-secondary btn-sm">Cancelar</button>
                        </div>
                    @endif

                    @if ($filtro === 'sin-asignar' && $canViewUnassigned && ! $selectedPerson->owner_id)
                        <form wire:submit="assignOwner({{ $selectedPerson->id }})" class="mt-5 flex flex-wrap items-center gap-2">
                            <select wire:model="assignee.{{ $selectedPerson->id }}" class="rounded-lg border-slate-300 text-xs">
                                <option value="">Elegir gestor</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-lg bg-navy px-2 py-1 text-xs text-white">Asignar</button>
                        </form>
                    @endif

                    <div class="mt-6 flex-1 border-t border-slate-100 pt-5">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h3 class="text-sm font-semibold text-navy">Historial</h3>
                            <span class="flex items-center gap-3">
                                @if ($whatsappConversation)
                                    <a href="{{ route('whatsapp.inbox', ['conversacion' => $whatsappConversation->id]) }}" wire:navigate class="text-xs font-medium text-teal-700 hover:underline">WhatsApp</a>
                                @endif
                                <a href="{{ route('people.show', $selectedPerson) }}" wire:navigate class="text-xs font-medium text-teal-700 hover:underline">
                                    Ver ficha completa
                                </a>
                            </span>
                        </div>

                        <ol class="relative space-y-4 border-l border-slate-200 pl-4">
                            @forelse ($selectedPerson->activities as $activity)
                                <li class="relative">
                                    <span class="absolute -left-[1.34rem] top-1.5 h-2.5 w-2.5 rounded-full bg-teal-500 ring-4 ring-white"></span>
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="text-sm text-slate-800">{{ $activity->title }}</p>
                                        <time class="shrink-0 text-xs text-slate-500">
                                            {{ $this->formatHistoryAt($activity->created_at) }}
                                        </time>
                                    </div>
                                    @if ($activity->body)
                                        <p class="mt-1 line-clamp-2 text-xs text-slate-500">{{ $activity->body }}</p>
                                    @endif
                                </li>
                            @empty
                                <li class="text-sm text-slate-500">Sin actividades registradas.</li>
                            @endforelse
                        </ol>
                    </div>
                </div>
            @else
                <div class="flex h-full min-h-[28rem] items-center justify-center p-8 text-sm text-slate-500">
                    Elige un contacto para ver su ficha e historial.
                </div>
            @endif
        </section>
    </div>
</div>
