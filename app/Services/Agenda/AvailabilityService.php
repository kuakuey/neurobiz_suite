<?php

namespace App\Services\Agenda;

use App\Enums\MeetingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\BookingLink;
use App\Models\Calendar;
use App\Models\Meeting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AvailabilityService
{
    public function slotsFor(BookingLink $link, CarbonInterface $day, ?Collection $busy = null): array
    {
        $calendar = $link->calendar;
        if (! $calendar || ! $calendar->is_active || ! $link->is_active) {
            return [];
        }

        $timezone = $calendar->timezone;
        $day = Carbon::parse($day->toDateString(), $timezone)->startOfDay();
        $windows = $this->windowsFor($calendar, $day);
        if ($windows === []) {
            return [];
        }

        // Solo cuenta reuniones de ESTE calendario: cada enlace/persona tiene
        // su propia disponibilidad, aunque compartan la misma cuenta.
        $busy ??= $this->busyBetween(
            $calendar->user_id,
            $day->copy()->subDay()->utc(),
            $day->copy()->addDay()->endOfDay()->utc(),
            null,
            $calendar->id,
        );

        if ($this->dayIsFull($calendar, $day, $busy)) {
            return [];
        }

        $duration = max(5, (int) $link->duration_minutes);
        $interval = max(5, (int) $calendar->slot_interval_minutes);
        $earliest = Carbon::now($timezone)->addMinutes((int) $calendar->min_notice_minutes);
        $slots = [];

        foreach ($windows as [$opens, $closes]) {
            $cursor = Carbon::parse($day->toDateString().' '.$opens, $timezone);
            $windowEnd = Carbon::parse($day->toDateString().' '.$closes, $timezone);

            while ($cursor->copy()->addMinutes($duration)->lte($windowEnd)) {
                $slotEnd = $cursor->copy()->addMinutes($duration);
                $free = $cursor->gte($earliest) && ! $this->conflicts(
                    $cursor,
                    $slotEnd,
                    $busy,
                    (int) $calendar->buffer_before_minutes,
                    (int) $calendar->buffer_after_minutes,
                );

                if ($free) {
                    $slots[] = [
                        'start' => $cursor->format('Y-m-d H:i'),
                        'label' => $cursor->format('H:i'),
                    ];
                }

                $cursor->addMinutes($interval);
            }
        }

        return $slots;
    }

    public function assertPublicSlot(BookingLink $link, CarbonInterface $start): Carbon
    {
        $calendar = $link->calendar;
        $start = Carbon::parse($start->format('Y-m-d H:i'), $calendar->timezone);
        $slots = $this->slotsFor($link, $start);

        $wanted = $start->format('Y-m-d H:i');
        if (! collect($slots)->contains(fn (array $slot) => $slot['start'] === $wanted)) {
            throw new SlotUnavailableException('Ese horario ya no está disponible.');
        }

        return $start->copy()->addMinutes((int) $link->duration_minutes);
    }

    public function assertRange(Calendar $calendar, CarbonInterface $start, CarbonInterface $end, ?int $ignoreMeetingId = null): void
    {
        if (! $calendar->is_active) {
            throw new SlotUnavailableException('Este calendario está desactivado.');
        }

        if ($end->lte($start)) {
            throw new SlotUnavailableException('La hora de fin debe ser posterior al inicio.');
        }

        $busy = $this->busyBetween(
            $calendar->user_id,
            $start->copy()->subDay(),
            $end->copy()->addDay(),
            $ignoreMeetingId,
            $calendar->id,
        );

        if ($this->conflicts($start, $end, $busy, (int) $calendar->buffer_before_minutes, (int) $calendar->buffer_after_minutes, $ignoreMeetingId)) {
            throw new SlotUnavailableException('Ese horario se cruza con otra reunión.');
        }

        $day = $start->copy()->timezone($calendar->timezone);
        if ($this->dayIsFull($calendar, $day, $busy, $ignoreMeetingId)) {
            throw new SlotUnavailableException('Ese día ya alcanzó el máximo de reuniones.');
        }
    }

    public function busyBetween(
        int $userId,
        CarbonInterface $from,
        CarbonInterface $until,
        ?int $ignoreMeetingId = null,
        ?int $calendarId = null,
    ): Collection {
        return Meeting::query()
            ->where('user_id', $userId)
            ->where('status', MeetingStatus::Scheduled)
            ->when($calendarId, fn ($query) => $query->where('calendar_id', $calendarId))
            ->when($ignoreMeetingId, fn ($query) => $query->whereKeyNot($ignoreMeetingId))
            ->where('starts_at', '<', $until)
            ->where('ends_at', '>', $from)
            ->get(['id', 'calendar_id', 'starts_at', 'ends_at', 'status']);
    }

    public function windowsFor(Calendar $calendar, CarbonInterface $day): array
    {
        $date = $day->toDateString();
        $override = $calendar->overrides->first(
            fn ($item) => $item->date->toDateString() === $date
        );

        if ($override?->is_blocked) {
            return [];
        }

        if ($override && $override->startsLabel() && $override->endsLabel()) {
            return [[$override->startsLabel(), $override->endsLabel()]];
        }

        return $calendar->availabilities
            ->where('weekday', $day->dayOfWeekIso)
            ->map(fn ($row) => [$row->startsLabel(), $row->endsLabel()])
            ->filter(fn (array $window) => $window[0] < $window[1])
            ->sortBy(fn (array $window) => $window[0])
            ->values()
            ->all();
    }

    private function dayIsFull(Calendar $calendar, CarbonInterface $day, Collection $busy, ?int $ignoreMeetingId = null): bool
    {
        $max = $calendar->max_meetings_per_day;
        if (! $max) {
            return false;
        }

        $count = $busy->filter(function (Meeting $meeting) use ($calendar, $day, $ignoreMeetingId) {
            if ($ignoreMeetingId && (int) $meeting->id === (int) $ignoreMeetingId) {
                return false;
            }

            return (int) $meeting->calendar_id === (int) $calendar->id
                && $meeting->status === MeetingStatus::Scheduled
                && $meeting->starts_at->copy()->timezone($calendar->timezone)->isSameDay($day);
        })->count();

        return $count >= $max;
    }

    private function conflicts(
        CarbonInterface $start,
        CarbonInterface $end,
        Collection $busy,
        int $bufferBefore,
        int $bufferAfter,
        ?int $ignoreMeetingId = null,
    ): bool {
        return $busy->contains(function (Meeting $meeting) use ($start, $end, $bufferBefore, $bufferAfter, $ignoreMeetingId) {
            if ($ignoreMeetingId && (int) $meeting->id === (int) $ignoreMeetingId) {
                return false;
            }

            if ($meeting->status !== MeetingStatus::Scheduled) {
                return false;
            }

            $existingStart = $meeting->starts_at;
            $existingEnd = $meeting->ends_at;

            $candidateHitsBufferedMeeting = $start->lt($existingEnd->copy()->addMinutes($bufferAfter))
                && $end->gt($existingStart->copy()->subMinutes($bufferBefore));

            $bufferedCandidateHitsMeeting = $start->copy()->subMinutes($bufferBefore)->lt($existingEnd)
                && $end->copy()->addMinutes($bufferAfter)->gt($existingStart);

            return $candidateHitsBufferedMeeting || $bufferedCandidateHitsMeeting;
        });
    }
}
