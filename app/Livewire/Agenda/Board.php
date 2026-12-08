<?php

namespace App\Livewire\Agenda;

use App\Enums\GuestStatus;
use App\Enums\MeetingStatus;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Models\MeetingGuest;
use App\Models\SpecialEvent;
use App\Services\Agenda\AgendaProvisioner;
use App\Support\AgendaLabels;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Agenda')]
class Board extends Component
{
    public string $month = '';

    public string $selectedDate = '';

    public string $calendarId = 'all';

    public function mount(): void
    {
        $timezone = auth()->user()->calendars()->oldest('id')->value('timezone')
            ?: Calendar::query()->oldest('id')->value('timezone')
            ?: AgendaProvisioner::DEFAULT_TIMEZONE;
        $today = now($timezone);
        $this->month = $today->format('Y-m');
        $this->selectedDate = $today->toDateString();
    }

    public function previousMonth(): void
    {
        $this->month = Carbon::parse($this->month.'-01')->subMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = Carbon::parse($this->month.'-01')->addMonth()->format('Y-m');
    }

    public function selectDay(string $date): void
    {
        $this->selectedDate = Carbon::parse($date)->toDateString();
        $this->month = Carbon::parse($this->selectedDate)->format('Y-m');
    }

    #[On('calendar-saved')]
    #[On('meeting-saved')]
    #[On('special-event-saved')]
    public function refreshAfterCalendarChange(): void
    {
        // Re-render board filters after creating/editing a calendar.
    }

    public function render()
    {
        $user = auth()->user();
        $calendars = Calendar::query()->orderBy('name')->get();
        $ownCalendars = $calendars->where('user_id', $user->id)->values();
        $calendarId = $this->resolvedCalendarId($calendars);
        $timezone = $calendars->firstWhere('id', $calendarId)?->timezone
            ?: $ownCalendars->first()?->timezone
            ?: $calendars->first()?->timezone
            ?: AgendaProvisioner::DEFAULT_TIMEZONE;
        $cursor = Carbon::parse($this->month.'-01', $timezone);
        $gridStart = $cursor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $gridStart->copy()->addDays(42);

        $meetingsQuery = Meeting::query()
            ->with(['calendar', 'organizer'])
            ->where('status', '!=', MeetingStatus::Cancelled->value)
            ->when($calendarId, fn ($query) => $query->where('calendar_id', $calendarId))
            ->where('starts_at', '<', $gridEnd->copy()->utc())
            ->where('ends_at', '>', $gridStart->copy()->utc())
            ->orderBy('starts_at');

        $meetings = $meetingsQuery->get();

        $byDay = [];
        foreach ($meetings as $meeting) {
            $byDay[$meeting->starts_at->copy()->timezone($timezone)->toDateString()][] = $meeting;
        }

        $specials = SpecialEvent::query()
            ->where('starts_at', '<', $gridEnd->copy()->utc())
            ->where('starts_at', '>=', $gridStart->copy()->utc())
            ->orderBy('starts_at')
            ->get();
        $specialsByDay = [];
        foreach ($specials as $event) {
            $specialsByDay[$event->localStart($timezone)->toDateString()][] = $event;
        }

        $days = [];
        for ($i = 0; $i < 42; $i++) {
            $day = $gridStart->copy()->addDays($i);
            $key = $day->toDateString();
            $events = collect($byDay[$key] ?? []);
            $dots = $events
                ->map(fn (Meeting $meeting) => $meeting->calendar?->swatch() ?? '#0f766e')
                ->unique()
                ->values();
            if (! empty($specialsByDay[$key])) {
                $dots->push(SpecialEvent::SWATCH);
            }
            $days[] = [
                'date' => $key,
                'label' => $day->day,
                'inMonth' => $day->month === $cursor->month,
                'isToday' => $key === now($timezone)->toDateString(),
                'dots' => $dots->all(),
            ];
        }

        return view('livewire.agenda.board', [
            'days' => $days,
            'weekdayLabels' => array_values(AgendaLabels::shortWeekdays()),
            'monthLabel' => ucfirst(AgendaLabels::monthName((int) $cursor->month)).' '.$cursor->year,
            'selectedMeetings' => $byDay[$this->selectedDate] ?? [],
            'selectedSpecialEvents' => $specialsByDay[$this->selectedDate] ?? [],
            'selectedLabel' => Carbon::parse($this->selectedDate, $timezone)->locale('es')->isoFormat('dddd D [de] MMMM'),
            'calendars' => $calendars,
            'hasCalendars' => $calendars->isNotEmpty(),
            'hasOwnCalendar' => $ownCalendars->isNotEmpty(),
            'pendingInvites' => MeetingGuest::query()
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id)->orWhere('email', strtolower($user->email));
                })
                ->where('status', GuestStatus::Pending)
                ->whereHas('meeting', fn ($query) => $query->where('status', MeetingStatus::Scheduled))
                ->count(),
            'timezone' => $timezone,
            'canCreate' => $ownCalendars->isNotEmpty(),
        ]);
    }

    private function resolvedCalendarId(Collection $calendars): ?int
    {
        if ($this->calendarId === 'all') {
            return null;
        }

        $id = $calendars->firstWhere('id', (int) $this->calendarId)?->id;
        if (! $id) {
            $this->calendarId = 'all';

            return null;
        }

        return (int) $id;
    }
}
