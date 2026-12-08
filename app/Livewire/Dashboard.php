<?php

namespace App\Livewire;

use App\Enums\MeetingStatus;
use App\Livewire\Sinergia\Concerns\LoadsHeyConversations;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Models\SpecialEvent;
use App\Models\Sinergia\Task;
use App\Support\AgendaLabels;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Inicio')]
class Dashboard extends Component
{
    use LoadsHeyConversations;

    public string $month = '';

    public string $selectedDate = '';

    public ?string $previewType = null;

    public ?int $previewId = null;

    public function mount(): void
    {
        $today = now();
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

    public function openTaskPreview(int $taskId): void
    {
        $task = Task::query()->forUser(auth()->user())->findOrFail($taskId);
        $this->previewType = 'task';
        $this->previewId = $task->id;
    }

    public function openMeetingPreview(int $meetingId): void
    {
        $meeting = Meeting::query()
            ->where('user_id', auth()->id())
            ->findOrFail($meetingId);
        $this->previewType = 'meeting';
        $this->previewId = $meeting->id;
    }

    public function closePreview(): void
    {
        $this->previewType = null;
        $this->previewId = null;
    }

    public function render()
    {
        $user = auth()->user();
        $timezone = Calendar::query()->where('user_id', $user->id)->value('timezone')
            ?: config('app.timezone', 'America/Guayaquil');

        $cursor = Carbon::parse($this->month.'-01');
        $gridStart = $cursor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $gridStart->copy()->addDays(41);

        $notifications = $this->heyConversationsFor($user, 'abiertos')
            ->filter(fn ($conversation) => (int) ($conversation->unread_count ?? 0) > 0)
            ->take(6)
            ->values();

        $tasks = Task::query()
            ->forUser($user)
            ->pending()
            ->with(['project', 'assignees'])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [
                $gridStart->copy()->startOfDay(),
                $gridEnd->copy()->endOfDay(),
            ])
            ->orderBy('due_at')
            ->get();

        $meetings = Meeting::query()
            ->with(['calendar', 'person'])
            ->where('user_id', $user->id)
            ->where('status', MeetingStatus::Scheduled)
            ->whereBetween('starts_at', [
                $gridStart->copy()->startOfDay()->utc(),
                $gridEnd->copy()->endOfDay()->utc(),
            ])
            ->orderBy('starts_at')
            ->get();

        $tasksByDay = [];
        foreach ($tasks as $task) {
            $tasksByDay[$task->due_at->toDateString()][] = $task;
        }

        $meetingsByDay = [];
        foreach ($meetings as $meeting) {
            $key = $meeting->starts_at->copy()->timezone($meeting->timezone ?: $timezone)->toDateString();
            $meetingsByDay[$key][] = $meeting;
        }

        $specialsByDay = [];
        $specials = SpecialEvent::query()
            ->whereBetween('starts_at', [
                $gridStart->copy()->startOfDay()->utc(),
                $gridEnd->copy()->endOfDay()->utc(),
            ])
            ->orderBy('starts_at')
            ->get();
        foreach ($specials as $event) {
            $specialsByDay[$event->localStart($timezone)->toDateString()][] = $event;
        }

        $days = [];
        for ($i = 0; $i < 42; $i++) {
            $day = $gridStart->copy()->addDays($i);
            $key = $day->toDateString();
            $dayTasks = collect($tasksByDay[$key] ?? []);
            $dayMeetings = collect($meetingsByDay[$key] ?? []);
            $daySpecials = collect($specialsByDay[$key] ?? []);
            $days[] = [
                'date' => $key,
                'label' => $day->day,
                'inMonth' => $day->month === $cursor->month,
                'isToday' => $key === now($timezone)->toDateString(),
                'taskCount' => $dayTasks->count(),
                'meetingCount' => $dayMeetings->count(),
                'specialCount' => $daySpecials->count(),
                'count' => $dayTasks->count() + $dayMeetings->count() + $daySpecials->count(),
            ];
        }

        $selectedTasks = collect($tasksByDay[$this->selectedDate] ?? []);
        $selectedMeetings = collect($meetingsByDay[$this->selectedDate] ?? []);
        $todayKey = now($timezone)->toDateString();
        $notificationsCount = $notifications->sum(fn ($c) => (int) ($c->unread_count ?? 0));

        $previewTask = null;
        $previewMeeting = null;
        if ($this->previewType === 'task' && $this->previewId) {
            $previewTask = Task::query()
                ->forUser($user)
                ->with(['project', 'assignees', 'creator'])
                ->find($this->previewId);
            if (! $previewTask) {
                $this->closePreview();
            }
        } elseif ($this->previewType === 'meeting' && $this->previewId) {
            $previewMeeting = Meeting::query()
                ->with(['calendar', 'person', 'organizer', 'guests'])
                ->where('user_id', $user->id)
                ->find($this->previewId);
            if (! $previewMeeting) {
                $this->closePreview();
            }
        }

        return view('livewire.dashboard', [
            'notifications' => $notifications,
            'notificationsCount' => $notificationsCount,
            'tasksTodayCount' => count($tasksByDay[$todayKey] ?? []),
            'eventsTodayCount' => count($meetingsByDay[$todayKey] ?? []) + count($specialsByDay[$todayKey] ?? []),
            'days' => $days,
            'weekdayLabels' => array_values(AgendaLabels::shortWeekdays()),
            'monthLabel' => ucfirst(AgendaLabels::monthName((int) $cursor->month)).' '.$cursor->year,
            'selectedTasks' => $selectedTasks,
            'selectedMeetings' => $selectedMeetings,
            'selectedSpecialEvents' => collect($specialsByDay[$this->selectedDate] ?? []),
            'selectedLabel' => Carbon::parse($this->selectedDate)->locale('es')->isoFormat('dddd D [de] MMMM'),
            'todayLabel' => now($timezone)->locale('es')->isoFormat('dddd D [de] MMMM'),
            'timezone' => $timezone,
            'previewTask' => $previewTask,
            'previewMeeting' => $previewMeeting,
        ]);
    }
}
