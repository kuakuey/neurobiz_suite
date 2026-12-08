<?php

namespace App\Livewire\Agenda;

use App\Models\SpecialEvent;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Eventos')]
class Events extends Component
{
    use WithPagination;

    public string $filter = 'upcoming';

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    #[On('special-event-saved')]
    public function refreshAfterSave(): void
    {
        // The list re-renders with the saved event.
    }

    public function render()
    {
        $query = SpecialEvent::query()->with('creator');

        $query = match ($this->filter) {
            'past' => $query->where('starts_at', '<', now())->orderByDesc('starts_at'),
            default => $query->where('starts_at', '>=', now())->orderBy('starts_at'),
        };

        return view('livewire.agenda.events', [
            'events' => $query->paginate(12),
        ]);
    }
}
