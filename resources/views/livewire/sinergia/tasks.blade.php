<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header title="Tareas" subtitle="Tus proyectos y las tareas que te asignaron.">
        <x-slot:actions>
            <button type="button" wire:click="openProjectForm" class="btn btn-primary">Nuevo proyecto</button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2">
        @foreach (['proyectos' => 'Mis proyectos', 'hechas' => 'Hechas'] as $key => $label)
            <button type="button" wire:click="$set('filter', '{{ $key }}')" class="chip {{ $filter === $key ? 'is-active' : '' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($showProjectForm)
        @teleport('body')
            <x-modal :title="$editingProjectId ? 'Editar proyecto' : 'Nuevo proyecto'" close="closeProjectForm" form="saveProject">
                <div>
                    <label class="field-label mb-1">Nombre</label>
                    <input type="text" wire:model="projectName" class="w-full" placeholder="Ej. Banners Web" autofocus>
                    @error('projectName') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Descripción</label>
                    <textarea wire:model="projectDescription" rows="3" class="w-full" placeholder="Opcional"></textarea>
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="closeProjectForm" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">{{ $editingProjectId ? 'Guardar cambios' : 'Crear proyecto' }}</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif

    @if ($showTaskForm)
        @teleport('body')
            <x-modal :title="$editingTaskId ? 'Editar tarea' : 'Nueva tarea'" close="closeTaskForm" form="saveTask">
                <div>
                    <label class="field-label mb-1">Proyecto</label>
                    <select wire:model="taskProjectId" class="w-full" @disabled($editingTaskId)>
                        <option value="">Selecciona…</option>
                        @foreach ($memberProjects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                        @if ($editingTaskId && $taskProjectId && ! $memberProjects->contains('id', $taskProjectId))
                            @php $lockedProject = $projects->firstWhere('id', $taskProjectId); @endphp
                            @if ($lockedProject)
                                <option value="{{ $lockedProject->id }}">{{ $lockedProject->name }}</option>
                            @endif
                        @endif
                    </select>
                    @error('taskProjectId') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Título</label>
                    <input type="text" wire:model="taskTitle" class="w-full" placeholder="Ej. Banner para el inicio">
                    @error('taskTitle') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Descripción</label>
                    <textarea wire:model="taskDescription" rows="2" class="w-full"></textarea>
                </div>
                <div>
                    <label class="field-label mb-1">Vencimiento</label>
                    <input type="date" wire:model="taskDue" class="w-full">
                    <p class="field-hint">Opcional. Si lo dejas vacío, la tarea no tiene límite.</p>
                </div>
                <div>
                    <label class="field-label mb-1">Asignados</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($users as $user)
                            <label class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm">
                                <input type="checkbox" wire:model="taskAssigneeIds" value="{{ $user->id }}">
                                {{ $user->name }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="closeTaskForm" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">{{ $editingTaskId ? 'Guardar cambios' : 'Crear tarea' }}</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif

    @php
        $projectCards = $projects->values();
        $placeholderCount = 1;
    @endphp

    <div class="grid grid-cols-1 gap-5 md:grid-cols-3 md:items-stretch">
        @foreach ($projectCards as $project)
            @php
                $taskCount = (int) ($project->tasks_total_count ?? $project->tasks->count());
                $doneCount = (int) ($project->tasks_done_count ?? 0);
                $progress = $taskCount > 0 ? (int) round(($doneCount / $taskCount) * 100) : 0;
            @endphp
            <section class="sinergia-project-card flex w-full min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 bg-slate-50/80 px-4 py-3">
                    <div class="min-w-0">
                        <a href="{{ route('sinergia.projects.show', $project) }}" wire:navigate class="block truncate text-base font-semibold text-navy hover:text-teal-700">
                            {{ $project->name }}
                        </a>
                        <p class="mt-0.5 text-xs text-slate-500">Tareas: {{ $taskCount }}</p>
                        @if ($project->description)
                            <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ $project->description }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 text-sm font-semibold text-teal-700">{{ $progress }}%</span>
                </div>

                <ul class="min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                    @forelse ($project->tasks as $task)
                        @php
                            $isDone = $task->status->value === 'hecha';
                            $statusTone = match ($task->status->value) {
                                'en_progreso' => 'bg-sky-50 text-sky-700',
                                'hecha' => 'bg-emerald-50 text-emerald-700',
                                default => 'bg-slate-100 text-slate-600',
                            };
                        @endphp
                        <li class="px-4 py-3 {{ $isDone ? 'opacity-50' : '' }}">
                            <a href="{{ route('sinergia.tasks.show', $task) }}" wire:navigate class="block space-y-1.5 rounded-lg hover:bg-slate-50">
                                <div class="grid grid-cols-2 gap-x-3 gap-y-1">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-slate-800 {{ $isDone ? 'line-through' : '' }}">{{ $task->title }}</p>
                                    </div>
                                    <div class="min-w-0 text-right">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium {{ $statusTone }}">{{ $task->status->label() }}</span>
                                    </div>
                                    <div class="min-w-0 text-xs text-slate-500 {{ $isDone ? 'line-through' : '' }}">
                                        {{ $task->due_at ? $task->due_at->format('d/m/Y') : 'Sin límite' }}
                                    </div>
                                    <div class="min-w-0 truncate text-right text-xs text-slate-500 {{ $isDone ? 'line-through' : '' }}">
                                        {{ $task->assignees->isNotEmpty() ? $task->assignees->pluck('name')->join(', ') : 'Sin encargado' }}
                                    </div>
                                </div>
                            </a>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-slate-500">Sin tareas en este filtro.</li>
                    @endforelse
                </ul>

                @if ($filter !== 'hechas')
                    <div class="flex shrink-0 justify-center border-t border-slate-100 px-4 py-3">
                        <button type="button" wire:click="openTaskForm({{ $project->id }})" title="Nueva tarea" aria-label="Nueva tarea"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-dashed border-slate-300 text-slate-500 hover:border-teal-400 hover:text-teal-700">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                        </button>
                    </div>
                @endif
            </section>
        @endforeach

        @for ($i = 0; $i < $placeholderCount; $i++)
            <section class="sinergia-project-card flex w-full min-w-0 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-8 text-center">
                <p class="text-sm text-slate-500">Espacio para un proyecto</p>
                <button type="button" wire:click="openProjectForm" title="Nuevo proyecto" aria-label="Nuevo proyecto"
                        class="mt-3 inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:border-teal-300 hover:text-teal-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                </button>
            </section>
        @endfor
    </div>
</div>
