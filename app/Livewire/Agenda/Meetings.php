<?php

namespace App\Livewire\Agenda;

use App\Enums\MeetingStatus;
use App\Models\Calendar;
use App\Models\Meeting;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Reuniones')]
class Meetings extends Component
{
    use WithPagination;

    public string $filter = 'upcoming';

    public string $calendarId = 'all';

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCalendarId(): void
    {
        $this->resetPage();
    }

    #[On('calendar-saved')]
    #[On('meeting-saved')]
    public function refreshAfterCalendarChange(): void
    {
        // Re-render calendar filters after create/edit.
    }

    public function render()
    {
        $calendars = Calendar::query()->orderBy('name')->get();

        $calendarId = $calendars->firstWhere('id', (int) $this->calendarId)?->id;
        if ($this->calendarId !== 'all' && ! $calendarId) {
            $this->calendarId = 'all';
            $calendarId = null;
        }

        $query = Meeting::query()
            ->with(['person', 'calendar', 'guests', 'organizer'])
            ->when($calendarId, fn ($query) => $query->where('calendar_id', $calendarId));

        $query = match ($this->filter) {
            'past' => $query->where('status', '!=', MeetingStatus::Cancelled->value)->where('ends_at', '<', now())->orderByDesc('starts_at'),
            'cancelled' => $query->where('status', MeetingStatus::Cancelled)->orderByDesc('starts_at'),
            default => $query->where('status', MeetingStatus::Scheduled)->where('ends_at', '>=', now())->orderBy('starts_at'),
        };

        return view('livewire.agenda.meetings', [
            'meetings' => $query->paginate(12),
            'calendars' => $calendars,
        ]);
    }
}
