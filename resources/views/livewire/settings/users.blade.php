<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header title="Usuarios" :subtitle="$users->count().' '.($users->count() === 1 ? 'usuario' : 'usuarios')">
        <x-slot:actions>
            <button type="button" wire:click="openCreate" class="btn btn-primary">Nuevo usuario</button>
        </x-slot:actions>
    </x-page-header>

    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Nombre</th>
                    <th class="hidden px-4 py-3 sm:table-cell">Correo</th>
                    <th class="px-4 py-3">Rol</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($users as $user)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $user->name }}</div>
                            <div class="break-all text-xs text-slate-500 sm:hidden">{{ $user->email }}</div>
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">{{ $user->email }}</td>
                        <td class="px-4 py-3">{{ $user->role?->label() }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-1.5">
                                <button
                                    type="button"
                                    wire:click="edit({{ $user->id }})"
                                    class="btn-icon hover:text-teal-700"
                                    title="Editar"
                                    aria-label="Editar usuario"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    wire:click="delete({{ $user->id }})"
                                    wire:confirm="¿Eliminar a {{ $user->name }}? Esta acción no se puede deshacer."
                                    class="btn-icon btn-icon-danger"
                                    title="Eliminar"
                                    aria-label="Eliminar usuario"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 6V4h8v2"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14H6L5 6"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No hay usuarios.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @if ($showModal)
        @teleport('body')
            <x-modal :title="$userId ? 'Editar usuario' : 'Nuevo usuario'" close="cancel" form="save">
                <div>
                    <label class="field-label mb-1">Nombre</label>
                    <input type="text" wire:model="name" class="w-full" autocomplete="name">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Correo</label>
                    <input type="email" wire:model="email" class="w-full" autocomplete="off">
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Rol</label>
                    <select wire:model="role" class="w-full">
                        @foreach ($roles as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    @error('role') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Contraseña</label>
                    <input type="password" wire:model="password" class="w-full" autocomplete="new-password">
                    @if ($userId)
                        <p class="field-hint">Déjala en blanco si no quieres cambiarla.</p>
                    @endif
                    @error('password') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label mb-1">Confirmar contraseña</label>
                    <input type="password" wire:model="password_confirmation" class="w-full" autocomplete="new-password">
                </div>

                <x-slot:footer>
                    <button type="button" wire:click="cancel" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </x-slot:footer>
            </x-modal>
        @endteleport
    @endif
</div>
