<div class="space-y-6" wire:poll.60s.visible>
    <x-page-header title="Actividades" subtitle="Seguimientos y pendientes del CRM." />

    <x-segmented model="filter" :value="$filter" label="Estado" :options="['pending' => 'Pendientes', 'today' => 'Hoy', 'overdue' => 'Vencidas', 'done' => 'Hechas']" />
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($activities as $activity)
                <li class="flex items-center justify-between px-4 py-3">
                    <div>
                        <div class="font-medium">{{ $activity->title }}</div>
                        <div class="text-xs text-slate-500">{{ $activity->person?->name }} · {{ $activity->type }} · {{ optional($activity->due_at)->format('d/m H:i') }}</div>
                    </div>
                    @unless($activity->is_done)
                        <button wire:click="complete({{ $activity->id }})" class="text-sm text-teal-700">Completar</button>
                    @endunless
                </li>
            @empty
                <li class="px-4 py-8 text-center text-slate-500">No hay actividades en este filtro.</li>
            @endforelse
        </ul>
        <div class="px-4 py-3">{{ $activities->links() }}</div>
    </div>
</div>
