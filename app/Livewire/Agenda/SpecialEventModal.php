<?php

namespace App\Livewire\Agenda;

use App\Models\SpecialEvent;
use App\Services\Agenda\AgendaProvisioner;
use Carbon\Carbon;
use Livewire\Attributes\On;
use Livewire\Component;

class SpecialEventModal extends Component
{
    public bool $open = false;

    public ?int $eventId = null;

    public string $title = '';

    public string $starts_at = '';

    public string $location = '';

    public string $description = '';

    #[On('open-special-event')]
    public function open(?int $id = null): void
    {
        $this->resetErrorBag();

        if ($id) {
            $event = SpecialEvent::query()->findOrFail($id);
            abort_unless((int) $event->user_id === (int) auth()->id(), 403);
            $this->eventId = $event->id;
            $this->title = $event->title;
            $this->starts_at = $event->localStart()->format('Y-m-d\TH:i');
            $this->location = $event->location ?? '';
            $this->description = $event->description ?? '';
            $this->open = true;

            return;
        }

        $start = now(AgendaProvisioner::DEFAULT_TIMEZONE)->addHour()->minute(0)->second(0);
        $this->eventId = null;
        $this->title = '';
        $this->location = '';
        $this->description = '';
        $this->starts_at = $start->format('Y-m-d\TH:i');
        $this->open = true;
    }

    public function cancel(): void
    {
        $this->open = false;
        $this->eventId = null;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'starts_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $startsAt = Carbon::parse($data['starts_at'], AgendaProvisioner::DEFAULT_TIMEZONE);
        $payload = [
            'title' => $data['title'],
            'starts_at' => $startsAt,
            'location' => $data['location'] ?: null,
            'description' => $data['description'] ?: null,
        ];

        if ($this->eventId) {
            $event = SpecialEvent::query()->findOrFail($this->eventId);
            abort_unless((int) $event->user_id === (int) auth()->id(), 403);
            $event->update($payload);
            session()->flash('status', 'Evento actualizado.');
        } else {
            auth()->user()->specialEvents()->create($payload);
            session()->flash('status', 'Evento creado.');
        }

        $this->cancel();
        $this->dispatch('special-event-saved');
    }

    public function delete(): void
    {
        $event = SpecialEvent::query()->findOrFail($this->eventId);
        abort_unless((int) $event->user_id === (int) auth()->id(), 403);
        $event->delete();
        session()->flash('status', 'Evento eliminado.');
        $this->cancel();
        $this->dispatch('special-event-saved');
    }

    public function render()
    {
        return view('livewire.agenda.special-event-modal', [
            'editing' => $this->eventId !== null,
        ]);
    }
}
