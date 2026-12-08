<?php

namespace App\Livewire\Agenda;

use App\Enums\GuestStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Services\Agenda\MeetingService;
use App\Support\AgendaLabels;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class MeetingDetailModal extends Component
{
    public bool $open = false;

    public ?int $meetingId = null;

    public string $title = '';

    public ?int $calendar_id = null;

    public string $starts_at = '';

    public int $duration = 30;

    public string $location = '';

    public string $description = '';

    public string $kind = 'individual';

    public string $invite_name = '';

    public string $invite_email = '';

    public bool $canEdit = false;

    #[On('open-meeting-detail')]
    public function open(int $id): void
    {
        $meeting = $this->findVisible($id);
        $this->meetingId = $meeting->id;
        $this->canEdit = (bool) auth()->user()?->canEditMeeting($meeting);
        $this->fillForm($meeting);
        $this->invite_name = '';
        $this->invite_email = '';
        $this->open = true;
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->open = false;
        $this->meetingId = null;
        $this->canEdit = false;
        $this->resetErrorBag();
    }

    public function save(MeetingService $meetings): void
    {
        $meeting = $this->current();
        abort_unless($meeting && auth()->user()?->canEditMeeting($meeting), 403);
        if ($meeting->status->value !== 'scheduled') {
            return;
        }

        $data = $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'calendar_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'duration' => ['required', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', 'in:'.implode(',', array_keys(AgendaLabels::kinds()))],
        ]);

        $calendar = Calendar::query()
            ->where('user_id', $meeting->user_id)
            ->findOrFail($data['calendar_id']);

        try {
            $meetings->update($meeting, $calendar, $data);
        } catch (SlotUnavailableException $exception) {
            $this->addError('starts_at', $exception->getMessage());

            return;
        }

        $this->close();
        session()->flash('status', 'Reunión actualizada.');
        $this->dispatch('meeting-saved');
    }

    public function invite(MeetingService $meetings): void
    {
        $meeting = $this->current();
        abort_unless($meeting && auth()->user()?->canEditMeeting($meeting), 403);

        $this->validate([
            'invite_name' => ['nullable', 'string', 'max:120'],
            'invite_email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $meetings->invite($meeting, $this->invite_name, $this->invite_email);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->invite_name = '';
        $this->invite_email = '';
        $this->fillForm($this->findVisible($meeting->id));
        session()->flash('status', 'Invitación enviada.');
        $this->dispatch('meeting-saved');
    }

    public function resend(int $guestId, MeetingService $meetings): void
    {
        $meeting = $this->current();
        abort_unless($meeting && auth()->user()?->canEditMeeting($meeting), 403);

        $guest = $meeting->guests()->findOrFail($guestId);
        $meetings->resend($guest);
        session()->flash('status', 'Aviso reenviado.');
    }

    public function cancel(MeetingService $meetings): void
    {
        $meeting = $this->current();
        abort_unless($meeting && auth()->user()?->canEditMeeting($meeting), 403);

        $meetings->cancel($meeting, 'Cancelada por el organizador.');
        $this->close();
        session()->flash('status', 'Reunión cancelada.');
        $this->dispatch('meeting-saved');
    }

    public function complete(MeetingService $meetings): void
    {
        $meeting = $this->current();
        abort_unless($meeting && auth()->user()?->canEditMeeting($meeting), 403);

        $meetings->complete($meeting);
        $this->close();
        session()->flash('status', 'Reunión marcada como realizada.');
        $this->dispatch('meeting-saved');
    }

    public function render()
    {
        $meeting = $this->current();

        return view('livewire.agenda.meeting-detail-modal', [
            'meeting' => $meeting,
            'calendars' => $meeting
                ? Calendar::query()->where('user_id', $meeting->user_id)->orderBy('name')->get()
                : collect(),
            'kinds' => AgendaLabels::kinds(),
            'guestLabels' => GuestStatus::cases(),
            'canEdit' => $this->canEdit,
        ]);
    }

    private function current(): ?Meeting
    {
        if (! $this->meetingId) {
            return null;
        }

        return Meeting::query()
            ->with(['guests', 'person', 'calendar', 'organizer'])
            ->find($this->meetingId);
    }

    private function findVisible(int $id): Meeting
    {
        return Meeting::query()
            ->with(['guests', 'person', 'calendar', 'organizer'])
            ->findOrFail($id);
    }

    private function fillForm(Meeting $meeting): void
    {
        $this->title = $meeting->title;
        $this->calendar_id = $meeting->calendar_id;
        $this->starts_at = $meeting->localStart()->format('Y-m-d\TH:i');
        $this->duration = max(5, (int) abs($meeting->starts_at->diffInMinutes($meeting->ends_at)));
        $this->location = $meeting->location ?? '';
        $this->description = $meeting->description ?? '';
        $this->kind = $meeting->kind;
        $this->canEdit = (bool) auth()->user()?->canEditMeeting($meeting);
    }
}
