<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header :title="$project->name" :subtitle="$project->description" :back="route('sinergia.tasks')" back-label="← Tareas">
        @if ($project->isClosed())
            <p class="mt-1 text-xs font-medium text-rose-600">Proyecto cerrado</p>
        @endif
        <x-slot:actions>
            @if ($conversation && ! $conversation->isClosed())
                <a href="{{ route('sinergia.hey.show', $conversation) }}" wire:navigate class="btn btn-primary">Abrir Hey!</a>
            @elseif (! $project->isClosed())
                <button type="button" wire:click="openHey" class="btn btn-primary">Abrir Hey!</button>
            @endif
            @if ($canManage && ! $project->isClosed())
                <button type="button" wire:click="openProjectForm" class="btn btn-secondary">Editar</button>
            @endif
            @if ($canCreateTasks && ! $project->isClosed())
                <button type="button" wire:click="openTaskForm" class="btn btn-secondary">Nueva tarea</button>
            @endif
            @if ($canManage && ! $project->isClosed())
                <button type="button" wire:click="closeProject" wire:confirm="¿Cerrar este proyecto? También se cerrará su Hey!" class="btn btn-danger">Cerrar proyecto</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($showProjectForm)
        @teleport('body')
            <x-modal title="Editar proyecto" close="closeProjectForm" form="saveProject">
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
                    <button type="submit" class="btn btn-primary">Guardar cambios</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif

    @if ($showTaskForm)
        @teleport('body')
            <x-modal :title="$editingTaskId ? 'Editar tarea' : 'Nueva tarea'" close="closeTaskForm" form="saveTask">
                <div>
                    <label class="field-label mb-1">Título</label>
                    <input type="text" wire:model="taskTitle" class="w-full" placeholder="Título de la tarea">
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

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h3 class="font-semibold text-navy">Tareas</h3>
        </div>
        <ul class="divide-y divide-slate-100">
            @forelse ($tasks as $task)
                @php
                    $task->setRelation('project', $project);
                    $canEditTask = $task->canBeEditedBy(auth()->user());
                @endphp
                <li class="flex items-center justify-between gap-3 px-5 py-3">
                    <div>
                        <a href="{{ route('sinergia.tasks.show', $task) }}" wire:navigate class="font-medium hover:text-teal-700">{{ $task->title }}</a>
                        <div class="text-xs text-slate-500">
                            {{ $task->status->label() }}
                            · {{ $task->due_at ? $task->due_at->format('d/m/Y') : 'Sin límite' }}
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('sinergia.tasks.show', $task) }}" wire:navigate title="Ver tarea" aria-label="Ver tarea"
                           class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:border-teal-300 hover:text-teal-700">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </a>
                        @if ($canEditTask && ! $project->isClosed())
                            <button type="button" wire:click="editTask({{ $task->id }})" title="Editar tarea" aria-label="Editar tarea"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:border-teal-300 hover:text-teal-700">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </button>
                        @endif
                        @if ($task->canBeDeletedBy(auth()->user()))
                            <button type="button" wire:click="deleteTask({{ $task->id }})" wire:confirm="¿Eliminar esta tarea?" title="Eliminar tarea" aria-label="Eliminar tarea"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 hover:border-rose-300 hover:bg-rose-50">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                </svg>
                            </button>
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-sm text-slate-500">Este proyecto aún no tiene tareas.</li>
            @endforelse
        </ul>
    </section>
</div>
