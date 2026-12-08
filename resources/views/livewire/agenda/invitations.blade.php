<div class="space-y-6" wire:poll.60s.visible>
    @error('tab') <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $message }}</div> @enderror

    <x-page-header title="Invitaciones" subtitle="Reuniones a las que te invitaron y las que enviaste." />

    <div class="flex flex-wrap gap-2">
        @foreach (['received' => 'Recibidas', 'sent' => 'Enviadas'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" class="chip {{ $tab === $key ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @if ($tab === 'received')
                @forelse ($received as $guest)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <div class="font-medium">{{ $guest->meeting->title }}</div>
                            <div class="text-xs text-slate-500">{{ $guest->meeting->organizer?->name }} · {{ $guest->meeting->whenLabel() }} · {{ $guest->status->label() }}</div>
                        </div>
                        @if ($guest->status->value === 'pending' && $guest->meeting->status->value === 'scheduled')
                            <div class="flex gap-2">
                                <button type="button" wire:click="confirm({{ $guest->id }})" class="text-sm text-teal-700">Confirmar</button>
                                <button type="button" wire:click="decline({{ $guest->id }})" class="text-sm text-rose-700">Rechazar</button>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-slate-500">No tienes invitaciones.</li>
                @endforelse
            @else
                @forelse ($sent as $guest)
                    <li class="px-4 py-3">
                        <div class="font-medium">{{ $guest->name }} · {{ $guest->meeting->title }}</div>
                        <div class="text-xs text-slate-500">{{ $guest->email }} · {{ $guest->status->label() }} · {{ $guest->meeting->whenLabel() }}</div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-slate-500">Todavía no envías invitaciones.</li>
                @endforelse
            @endif
        </ul>
    </div>
</div>
