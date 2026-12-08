<?php

namespace Tests\Unit;

use App\Enums\MeetingStatus;
use App\Models\BookingLink;
use App\Models\Calendar;
use App\Models\CalendarDateOverride;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Agenda\AvailabilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_slots_skip_busy_time_buffers_blocks_and_daily_limits(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $calendar = $this->calendar($user);
        $link = $this->link($calendar);

        $labels = $this->labels($link);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30'], $labels);

        Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $calendar->id,
            'title' => 'Ocupado',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => 'America/Guayaquil',
            'starts_at' => Carbon::parse('2026-11-23 09:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 09:30', 'America/Guayaquil'),
        ]);

        $this->assertSame(['09:30', '10:00', '10:30'], $this->labels($link));

        $calendar->update(['buffer_after_minutes' => 30]);
        $this->assertSame(['10:00', '10:30'], $this->labels($link->fresh()));

        $calendar->update(['buffer_after_minutes' => 0, 'max_meetings_per_day' => 1]);
        $this->assertSame([], $this->labels($link->fresh()));

        $calendar->update(['max_meetings_per_day' => null]);
        CalendarDateOverride::query()->create([
            'calendar_id' => $calendar->id,
            'date' => '2026-11-23',
            'is_blocked' => true,
        ]);
        $this->assertSame([], $this->labels($link->fresh()));
    }

    public function test_a_meeting_on_another_calendar_does_not_block_this_link(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $primary = $this->calendar($user);
        $other = $this->calendar($user, ['name' => 'Personal']);
        $link = $this->link($primary);

        Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $other->id,
            'title' => 'En otro calendario',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => 'America/Guayaquil',
            'starts_at' => Carbon::parse('2026-11-23 09:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 09:30', 'America/Guayaquil'),
        ]);

        // Cada enlace/calendario es independiente: la cita de "Personal"
        // no debe quitar huecos al enlace de "Laboral".
        $this->assertContains('09:00', $this->labels($link));
    }

    public function test_a_meeting_on_the_same_calendar_blocks_the_slot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $calendar = $this->calendar($user);
        $link = $this->link($calendar);

        Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $calendar->id,
            'title' => 'Ocupado aquí',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => 'America/Guayaquil',
            'starts_at' => Carbon::parse('2026-11-23 09:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 09:30', 'America/Guayaquil'),
        ]);

        $this->assertNotContains('09:00', $this->labels($link));
        $this->assertContains('09:30', $this->labels($link));
    }

    private function labels(BookingLink $link): array
    {
        $link->load('calendar.availabilities', 'calendar.overrides');
        $slots = app(AvailabilityService::class)->slotsFor(
            $link,
            Carbon::parse('2026-11-23', 'America/Guayaquil'),
        );

        return array_column($slots, 'label');
    }

    public function test_a_split_day_offers_morning_and_afternoon_slots_and_skips_the_gap(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $calendar = $this->calendar($user);
        $calendar->availabilities()->where('weekday', 1)->update([
            'starts_at' => '09:00',
            'ends_at' => '12:00',
        ]);
        $calendar->availabilities()->create([
            'weekday' => 1,
            'starts_at' => '14:00',
            'ends_at' => '16:00',
        ]);
        $link = $this->link($calendar);

        $this->assertSame(
            ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '14:00', '14:30', '15:00', '15:30'],
            $this->labels($link),
        );
    }

    private function calendar(User $user, array $overrides = []): Calendar
    {
        $calendar = Calendar::query()->create(array_merge([
            'user_id' => $user->id,
            'name' => 'Laboral',
            'color' => '#0f766e',
            'timezone' => 'America/Guayaquil',
            'is_active' => true,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'min_notice_minutes' => 0,
            'slot_interval_minutes' => 30,
        ], $overrides));

        $calendar->availabilities()->create([
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
        ]);

        return $calendar;
    }

    private function link(Calendar $calendar): BookingLink
    {
        return BookingLink::query()->create([
            'user_id' => $calendar->user_id,
            'calendar_id' => $calendar->id,
            'name' => 'Consulta',
            'slug' => 'consulta-'.$calendar->id,
            'duration_minutes' => 30,
            'location_type' => 'video',
            'kind' => 'individual',
            'is_active' => true,
        ]);
    }
}
