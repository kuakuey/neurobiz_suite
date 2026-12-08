<?php

namespace App\Livewire\Agenda;

use App\Enums\GuestStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Calendar;
use App\Models\Person;
use App\Services\Agenda\AgendaProvisioner;
use App\Services\Agenda\MeetingService;
use App\Support\AgendaLabels;
use Carbon\Carbon;
use Livewire\Attributes\On;
use Livewire\Component;

class MeetingModal extends Component
{
    public bool $open = false;

    public string $title = '';

    public ?int $calendar_id = null;

    public ?int $person_id = null;

    public string $personLabel = '';

    public string $personQuery = '';

    public string $starts_at = '';

    public int $duration = 30;

    public string $location = '';

    public string $description = '';

    public string $kind = 'individual';

    public string $invite_name = '';

    public string $invite_email = '';

    #[On('open-meeting')]
    public function open(?string $date = null): void
    {
        $calendar = auth()->user()->calendars()->where('is_active', true)->oldest('id')->first();
        if (! $calendar) {
            $this->dispatch('open-calendar');

            return;
        }

        $timezone = $calendar->timezone ?: AgendaProvisioner::DEFAULT_TIMEZONE;
        $start = $date
            ? Carbon::parse($date, $timezone)->setTime(9, 0)
            : now($timezone)->addHour()->minute(0)->second(0);

        if ($date && Carbon::parse($date, $timezone)->isToday() && $start->lt(now($timezone))) {
            $start = now($timezone)->addHour()->minute(0)->second(0);
        }

        $this->reset(
            'title',
            'person_id',
            'personLabel',
            'personQuery',
            'location',
            'description',
            'invite_name',
            'invite_email',
        );
        $this->calendar_id = $calendar?->id;
        $this->duration = 30;
        $this->kind = 'individual';
        $this->starts_at = $start->format('Y-m-d\TH:i');
        $this->open = true;
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->open = false;
        $this->resetErrorBag();
    }

    public function pickPerson(int $id): void
    {
        $person = Person::query()->findOrFail($id);
        $this->person_id = $person->id;
        $this->personLabel = $person->name;
        $this->personQuery = '';
        if ($person->email) {
            $this->invite_email = $person->email;
            $this->invite_name = $person->name;
        }
    }

    public function clearPerson(): void
    {
        $this->person_id = null;
        $this->personLabel = '';
    }

    public function save(MeetingService $meetings): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'calendar_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'duration' => ['required', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', 'in:'.implode(',', array_keys(AgendaLabels::kinds()))],
            'invite_name' => ['nullable', 'string', 'max:120'],
            'invite_email' => ['nullable', 'email', 'max:255'],
        ]);

        $calendar = Calendar::query()->where('user_id', auth()->id())->findOrFail($data['calendar_id']);
        $start = Carbon::parse($data['starts_at'], $calendar->timezone);
        $guests = [];
        if ($data['invite_email']) {
            $guests[] = [
                'name' => $data['invite_name'] ?: $data['invite_email'],
                'email' => $data['invite_email'],
                'person_id' => $this->person_id,
                'status' => GuestStatus::Pending,
            ];
        }

        try {
            $meetings->schedule(
                auth()->user(),
                $calendar,
                $data['title'],
                $start,
                $start->copy()->addMinutes((int) $data['duration']),
                [
                    'description' => $data['description'] ?: null,
                    'location' => $data['location'] ?: null,
                    'kind' => $data['kind'],
                    'source' => 'manual',
                    'person_id' => $this->person_id,
                ],
                $guests,
            );
        } catch (SlotUnavailableException $exception) {
            $this->addError('starts_at', $exception->getMessage());

            return;
        }

        $this->open = false;
        session()->flash('status', 'Reunión creada.');
        $this->dispatch('meeting-saved');
    }

    public function render()
    {
        $people = collect();
        if (strlen(trim($this->personQuery)) >= 2) {
            $term = '%'.trim($this->personQuery).'%';
            $people = Person::query()
                ->where(function ($query) use ($term) {
                    $query->where('name', 'like', $term)->orWhere('email', 'like', $term);
                })
                ->orderBy('name')
                ->limit(8)
                ->get();
        }

        return view('livewire.agenda.meeting-modal', [
            'calendars' => auth()->user()->calendars()->orderBy('name')->get(),
            'people' => $people,
            'kinds' => AgendaLabels::kinds(),
        ]);
    }
}
