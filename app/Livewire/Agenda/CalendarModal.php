<?php

namespace App\Livewire\Agenda;

use App\Models\Calendar;
use App\Services\Agenda\AgendaProvisioner;
use App\Support\AgendaLabels;
use Livewire\Attributes\On;
use Livewire\Component;

class CalendarModal extends Component
{
    public bool $open = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $color = '#7c3aed';

    public string $timezone = AgendaProvisioner::DEFAULT_TIMEZONE;

    public bool $is_active = true;

    public int $buffer_before_minutes = 0;

    public int $buffer_after_minutes = 10;

    public int $min_notice_amount = 1;

    public string $min_notice_unit = 'hours';

    public int $slot_interval_minutes = 30;

    public ?string $maxMeetings = null;

    public array $hours = [];

    public string $overrideDate = '';

    public bool $overrideBlocked = true;

    public string $overrideStart = '09:00';

    public string $overrideEnd = '13:00';

    public string $overrideReason = '';

    public function mount(): void
    {
        $this->blankHours();
    }

    #[On('open-calendar')]
    public function open(?int $id = null): void
    {
        if ($id) {
            $this->edit($id);

            return;
        }

        $this->createNew();
    }

    public function cancel(): void
    {
        $this->open = false;
        $this->resetErrorBag();
    }

    public function createNew(): void
    {
        $this->open = true;
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->color = '#7c3aed';
        $this->timezone = AgendaProvisioner::DEFAULT_TIMEZONE;
        $this->is_active = true;
        $this->buffer_before_minutes = 0;
        $this->buffer_after_minutes = 0;
        $this->min_notice_amount = 1;
        $this->min_notice_unit = 'hours';
        $this->slot_interval_minutes = 30;
        $this->maxMeetings = null;
        $this->blankHours();
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        $calendar = $this->editable($id);
        $calendar->load('availabilities', 'overrides');
        $this->open = true;
        $this->editingId = $calendar->id;
        $this->name = $calendar->name;
        $this->description = $calendar->description ?? '';
        $this->color = $calendar->color;
        $this->timezone = $calendar->timezone;
        $this->is_active = $calendar->is_active;
        $this->buffer_before_minutes = $calendar->buffer_before_minutes;
        $this->buffer_after_minutes = $calendar->buffer_after_minutes;
        $this->applyNotice((int) $calendar->min_notice_minutes);
        $this->slot_interval_minutes = $calendar->slot_interval_minutes;
        $this->maxMeetings = $calendar->max_meetings_per_day ? (string) $calendar->max_meetings_per_day : null;
        $this->blankHours();

        foreach ($calendar->availabilities->groupBy(fn ($row) => (string) $row->weekday) as $weekday => $rows) {
            $rows = $rows->sortBy(fn ($row) => $row->startsLabel())->values();
            $first = $rows->get(0);
            $second = $rows->get(1);
            $this->hours[$weekday] = [
                'enabled' => true,
                'starts_at' => $first->startsLabel(),
                'ends_at' => $first->endsLabel(),
                'second_enabled' => $second !== null,
                'second_starts_at' => $second?->startsLabel() ?? '14:00',
                'second_ends_at' => $second?->endsLabel() ?? '16:00',
            ];
        }

        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->normalizeHours();

        $this->maxMeetings = $this->maxMeetings === '' ? null : $this->maxMeetings;

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['required', 'in:'.implode(',', array_keys(AgendaLabels::colors()))],
            'timezone' => ['required', 'timezone'],
            'is_active' => ['boolean'],
            'buffer_before_minutes' => ['integer', 'min:0', 'max:240'],
            'buffer_after_minutes' => ['integer', 'min:0', 'max:240'],
            'min_notice_amount' => ['integer', 'min:0', 'max:'.($this->min_notice_unit === 'days' ? 45 : 720)],
            'min_notice_unit' => ['required', 'in:hours,days'],
            'slot_interval_minutes' => ['integer', 'in:15,20,30,60'],
            'maxMeetings' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        foreach ($this->hours as $hour) {
            if (! ($hour['enabled'] ?? false)) {
                continue;
            }
            if ($hour['starts_at'] >= $hour['ends_at']) {
                $this->addError('hours', 'Cada día activo necesita una hora de fin posterior al inicio.');

                return;
            }
            if (! ($hour['second_enabled'] ?? false)) {
                continue;
            }
            if ($hour['second_starts_at'] >= $hour['second_ends_at']) {
                $this->addError('hours', 'El segundo horario necesita una hora de fin posterior al inicio.');

                return;
            }
            $overlaps = $hour['starts_at'] < $hour['second_ends_at'] && $hour['second_starts_at'] < $hour['ends_at'];
            if ($overlaps) {
                $this->addError('hours', 'Los dos horarios del mismo día no pueden cruzarse.');

                return;
            }
        }

        $calendar = $this->editingId ? $this->editable($this->editingId) : new Calendar(['user_id' => auth()->id()]);
        $calendar->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?: null,
            'color' => $data['color'],
            'timezone' => $data['timezone'],
            'is_active' => $data['is_active'],
            'buffer_before_minutes' => $data['buffer_before_minutes'],
            'buffer_after_minutes' => $data['buffer_after_minutes'],
            'min_notice_minutes' => $this->noticeMinutes(),
            'slot_interval_minutes' => $data['slot_interval_minutes'],
            'max_meetings_per_day' => $data['maxMeetings'] ?: null,
        ])->save();

        $calendar->availabilities()->delete();
        foreach ($this->hours as $weekday => $hour) {
            if (! ($hour['enabled'] ?? false)) {
                continue;
            }
            $calendar->availabilities()->create([
                'weekday' => (int) $weekday,
                'starts_at' => $hour['starts_at'],
                'ends_at' => $hour['ends_at'],
            ]);
            if ($hour['second_enabled'] ?? false) {
                $calendar->availabilities()->create([
                    'weekday' => (int) $weekday,
                    'starts_at' => $hour['second_starts_at'],
                    'ends_at' => $hour['second_ends_at'],
                ]);
            }
        }

        $this->editingId = $calendar->id;
        $this->open = false;
        session()->flash('status', 'Calendario guardado.');
        $this->dispatch('calendar-saved');
    }

    public function toggle(int $id): void
    {
        $calendar = $this->editable($id);
        $calendar->is_active = ! $calendar->is_active;
        $calendar->save();
        if ($this->editingId === $id) {
            $this->is_active = $calendar->is_active;
        }
        $this->dispatch('calendar-saved');
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->canDeleteCalendar(), 403);

        $calendar = Calendar::query()->findOrFail($id);
        if ($calendar->meetings()->exists()) {
            $this->addError('name', 'Este calendario tiene reuniones. Cancélalas antes de eliminarlo.');

            return;
        }

        $calendar->bookingLinks()->delete();
        $calendar->availabilities()->delete();
        $calendar->overrides()->delete();
        $calendar->delete();
        $this->open = false;
        $this->editingId = null;
        session()->flash('status', 'Calendario eliminado.');
        $this->dispatch('calendar-saved');
    }

    public function copyDayToOthers(string $weekday): void
    {
        if (! isset($this->hours[$weekday])) {
            return;
        }

        $source = $this->hours[$weekday];
        foreach ($this->hours as $key => $hour) {
            if ((string) $key === $weekday || ! ($hour['enabled'] ?? false)) {
                continue;
            }

            $this->hours[$key] = array_merge($hour, [
                'starts_at' => $source['starts_at'],
                'ends_at' => $source['ends_at'],
                'second_enabled' => $source['second_enabled'] ?? false,
                'second_starts_at' => $source['second_starts_at'] ?? '14:00',
                'second_ends_at' => $source['second_ends_at'] ?? '16:00',
            ]);
        }
    }

    public function addSecondRange(string $weekday): void
    {
        if (! isset($this->hours[$weekday])) {
            return;
        }

        $this->hours[$weekday]['second_enabled'] = true;
    }

    public function removeSecondRange(string $weekday): void
    {
        if (! isset($this->hours[$weekday])) {
            return;
        }

        $this->hours[$weekday]['second_enabled'] = false;
    }

    public function addOverride(): void
    {
        if (! $this->editingId) {
            $this->addError('overrideDate', 'Guarda el calendario antes de agregar excepciones.');

            return;
        }

        $this->overrideStart = substr($this->overrideStart ?: '09:00', 0, 5);
        $this->overrideEnd = substr($this->overrideEnd ?: '13:00', 0, 5);

        $this->validate([
            'overrideDate' => ['required', 'date'],
            'overrideBlocked' => ['boolean'],
            'overrideStart' => ['nullable', 'date_format:H:i'],
            'overrideEnd' => ['nullable', 'date_format:H:i'],
            'overrideReason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->overrideBlocked && $this->overrideStart >= $this->overrideEnd) {
            $this->addError('overrideEnd', 'Indica un horario válido o marca el día como bloqueado.');

            return;
        }

        $this->editable($this->editingId)->overrides()->updateOrCreate(
            ['date' => $this->overrideDate],
            [
                'is_blocked' => $this->overrideBlocked,
                'starts_at' => $this->overrideBlocked ? null : $this->overrideStart,
                'ends_at' => $this->overrideBlocked ? null : $this->overrideEnd,
                'reason' => $this->overrideReason ?: null,
            ],
        );

        $this->reset('overrideDate', 'overrideReason');
        $this->overrideBlocked = true;
        session()->flash('status', 'Excepción guardada.');
    }

    public function removeOverride(int $id): void
    {
        if (! $this->editingId) {
            return;
        }

        $this->editable($this->editingId)->overrides()->whereKey($id)->delete();
    }

    public function render()
    {
        $overrides = $this->editingId
            ? Calendar::query()->find($this->editingId)?->overrides()->orderBy('date')->get() ?? collect()
            : collect();

        return view('livewire.agenda.calendar-modal', [
            'overrides' => $overrides,
            'weekdays' => AgendaLabels::weekdays(),
            'timezones' => AgendaLabels::timezones(),
            'colors' => AgendaLabels::colors(),
            'canDelete' => (bool) auth()->user()?->canDeleteCalendar(),
        ]);
    }

    private function blankHours(): void
    {
        $this->hours = [];
        foreach (array_keys(AgendaLabels::weekdays()) as $weekday) {
            $this->hours[(string) $weekday] = [
                'enabled' => false,
                'starts_at' => '09:00',
                'ends_at' => '17:00',
                'second_enabled' => false,
                'second_starts_at' => '14:00',
                'second_ends_at' => '16:00',
            ];
        }
    }

    private function normalizeHours(): void
    {
        foreach ($this->hours as $key => $hour) {
            $this->hours[$key]['starts_at'] = substr((string) ($hour['starts_at'] ?? '09:00'), 0, 5);
            $this->hours[$key]['ends_at'] = substr((string) ($hour['ends_at'] ?? '17:00'), 0, 5);
            $this->hours[$key]['second_starts_at'] = substr((string) ($hour['second_starts_at'] ?? '14:00'), 0, 5);
            $this->hours[$key]['second_ends_at'] = substr((string) ($hour['second_ends_at'] ?? '16:00'), 0, 5);
        }
    }

    private function applyNotice(int $minutes): void
    {
        if ($minutes > 0 && $minutes % 1440 === 0) {
            $this->min_notice_unit = 'days';
            $this->min_notice_amount = intdiv($minutes, 1440);

            return;
        }

        $this->min_notice_unit = 'hours';
        $this->min_notice_amount = (int) ceil($minutes / 60);
    }

    private function noticeMinutes(): int
    {
        $amount = max(0, $this->min_notice_amount);

        return $this->min_notice_unit === 'days' ? $amount * 1440 : $amount * 60;
    }

    private function editable(int $id): Calendar
    {
        $calendar = Calendar::query()->findOrFail($id);
        abort_unless(auth()->user()?->canEditCalendar($calendar), 403);

        return $calendar;
    }
}
