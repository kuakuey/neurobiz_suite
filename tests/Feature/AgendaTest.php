<?php

namespace Tests\Feature;

use App\Enums\GuestStatus;
use App\Enums\MeetingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Livewire\Agenda\Board;
use App\Livewire\Agenda\CalendarModal;
use App\Livewire\Agenda\Book;
use App\Livewire\Agenda\Meetings;
use App\Livewire\Agenda\RespondInvitation;
use App\Mail\AgendaMessage;
use App\Models\BookingLink;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Models\Person;
use App\Models\User;
use App\Services\Agenda\AvailabilityService;
use App\Services\Agenda\BookingService;
use App\Services\Agenda\MeetingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_agenda_pages_and_public_booking_do_not_leak_private_meetings(): void
    {
        Queue::fake();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));

        $user = User::factory()->create();
        $other = User::factory()->create();
        [$calendar, $link] = $this->openMonday($user);

        Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $calendar->id,
            'title' => 'SecretoInternoXYZ',
            'kind' => 'private',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => $calendar->timezone,
            'starts_at' => Carbon::parse('2026-11-23 09:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 09:30', 'America/Guayaquil'),
        ]);

        $this->actingAs($user)
            ->get(route('agenda.board'))
            ->assertOk()
            ->assertSee('Agenda')
            ->assertSee('SecretoInternoXYZ');

        $this->get(route('agenda.links'))->assertOk()->assertSee('Consulta');
        $this->get(route('agenda.meetings'))->assertOk()->assertSee('SecretoInternoXYZ');
        $this->get(route('agenda.invitations'))->assertOk();

        $this->get(route('settings.calendars'))->assertForbidden();
        $admin = User::factory()->create(['role' => \App\Enums\Role::Admin]);
        $this->actingAs($admin)
            ->get(route('settings.calendars'))
            ->assertOk()
            ->assertSee('Laboral');

        // Equipo/Colaborador pueden ver agendas ajenas; la edición se controla aparte.
        $this->actingAs($other)
            ->get(route('agenda.meetings.show', Meeting::query()->first()))
            ->assertOk()
            ->assertSee('SecretoInternoXYZ');

        $this->get(route('agenda.book', $link->slug))
            ->assertOk()
            ->assertSee('Consulta')
            ->assertDontSee('SecretoInternoXYZ');

        $link->update(['is_active' => false]);
        $this->get(route('agenda.book', $link->slug))->assertNotFound();
    }

    public function test_public_booking_creates_contact_and_rejects_a_second_reservation(): void
    {
        Queue::fake();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));

        $user = User::factory()->create();
        [, $link] = $this->openMonday($user);

        Livewire::test(Book::class, ['slug' => $link->slug])
            ->set('selectedSlot', '2026-11-23 09:30')
            ->set('guestName', 'Ana Ruiz')
            ->set('guestEmail', 'ana@example.com')
            ->set('guestPhone', '0980918462')
            ->call('confirm')
            ->assertSet('booked', true);

        $person = Person::query()->where('email', 'ana@example.com')->first();
        $this->assertNotNull($person);
        $this->assertSame('+593980918462', $person->phone_e164);
        $this->assertSame('reserva', $person->source);
        $this->assertDatabaseHas('meetings', [
            'booking_link_id' => $link->id,
            'person_id' => $person->id,
            'status' => MeetingStatus::Scheduled->value,
        ]);
        $this->assertDatabaseHas('activities', [
            'person_id' => $person->id,
            'type' => 'meeting',
        ]);
        Mail::assertSent(AgendaMessage::class);

        try {
            app(BookingService::class)->book($link->fresh(), '2026-11-23 09:30', [
                'name' => 'Otra persona',
                'email' => 'otra@example.com',
            ]);
            $this->fail('La segunda reserva debía rechazarse.');
        } catch (SlotUnavailableException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
    }

    public function test_guest_can_cancel_a_booking_and_free_the_slot(): void
    {
        Queue::fake();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));

        $user = User::factory()->create();
        [, $link] = $this->openMonday($user);
        $meeting = app(BookingService::class)->book($link, '2026-11-23 10:00', [
            'name' => 'Luis Mora',
            'email' => 'luis@example.com',
        ]);

        $guest = $meeting->guests()->first();
        Livewire::test(RespondInvitation::class, ['token' => $guest->token])
            ->call('cancelBooking');

        $this->assertSame(MeetingStatus::Cancelled, $meeting->fresh()->status);

        $slots = app(AvailabilityService::class)->slotsFor(
            $link->fresh()->load('calendar.availabilities', 'calendar.overrides'),
            Carbon::parse('2026-11-23', 'America/Guayaquil'),
        );
        $this->assertContains('10:00', array_column($slots, 'label'));
    }

    public function test_invited_user_can_confirm_from_the_token_page(): void
    {
        Queue::fake();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));

        $organizer = User::factory()->create();
        $guestUser = User::factory()->create(['email' => 'invitado@neurobiz.test']);
        [$calendar] = $this->openMonday($organizer);

        $meeting = app(MeetingService::class)->schedule(
            $organizer,
            $calendar,
            'Revisión comercial',
            Carbon::parse('2026-11-23 09:00', 'America/Guayaquil'),
            Carbon::parse('2026-11-23 09:30', 'America/Guayaquil'),
            ['source' => 'manual', 'kind' => 'individual'],
            [[
                'name' => 'Invitado',
                'email' => $guestUser->email,
                'status' => GuestStatus::Pending,
            ]],
        );

        $guest = $meeting->guests()->first();
        $this->assertSame($guestUser->id, $guest->user_id);

        $this->get(route('agenda.invitation', $guest->token))
            ->assertOk()
            ->assertSee('Confirmar asistencia')
            ->assertDontSee('SecretoInternoXYZ');

        Livewire::test(RespondInvitation::class, ['token' => $guest->token])
            ->call('confirm');

        $this->assertSame(GuestStatus::Confirmed, $guest->fresh()->status);

        $this->actingAs($guestUser)
            ->get(route('agenda.invitations'))
            ->assertOk()
            ->assertSee('Revisión comercial');
    }

    public function test_month_export_is_a_landscape_sheet_of_that_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $work = $this->calendarFor($user, 'Laboral', '#0f766e');
        $clients = $this->calendarFor($user, 'Clientes', '#be123c');

        $this->meetingOn($work, 'Reunión laboral');
        $this->meetingOn($clients, 'Reunión cliente', '10:00', '10:30');
        Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $work->id,
            'title' => 'Reunión cancelada',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Cancelled,
            'timezone' => $work->timezone,
            'starts_at' => Carbon::parse('2026-11-23 11:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 11:30', 'America/Guayaquil'),
        ]);

        $this->get(route('agenda.export', ['month' => '2026-11']))->assertRedirect(route('login'));

        $response = $this->actingAs($user)->get(route('agenda.export', ['month' => '2026-11']));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringStartsWith('inline;', $disposition);
        $this->assertStringNotContainsString('attachment', $disposition);
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('841.890 595.280', $response->getContent());

        $sheet = app(\App\Http\Controllers\Agenda\ExportMonthController::class)
            ->sheet(request()->duplicate(['month' => '2026-11']), '2026-11');
        $html = view('agenda.month-export', $sheet)->render();
        $this->assertStringContainsString('Noviembre 2026', $html);
        $this->assertStringContainsString('Todos los calendarios', $html);
        $this->assertStringContainsString('Reunión laboral', $html);
        $this->assertStringContainsString('09:00', $html);
        $this->assertStringContainsString('Reunión cliente', $html);
        $this->assertStringContainsString('10:00', $html);
        $this->assertStringNotContainsString('Reunión cancelada', $html);

        $filtered = app(\App\Http\Controllers\Agenda\ExportMonthController::class)
            ->sheet(request()->duplicate(['month' => '2026-11', 'calendar' => $work->id]), '2026-11');
        $filteredHtml = view('agenda.month-export', $filtered)->render();
        $this->assertStringContainsString('Laboral', $filteredHtml);
        $this->assertStringContainsString('Reunión laboral', $filteredHtml);
        $this->assertStringNotContainsString('Reunión cliente', $filteredHtml);

        $this->get(route('agenda.export', ['month' => 'no-es-un-mes']))->assertNotFound();
    }

    public function test_calendar_form_saves_notice_in_days_and_a_split_day(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CalendarModal::class)
            ->call('createNew')
            ->set('name', 'Consultas')
            ->set('min_notice_amount', 2)
            ->set('min_notice_unit', 'days')
            ->set('hours.1.enabled', true)
            ->set('hours.1.starts_at', '09:00')
            ->set('hours.1.ends_at', '12:00')
            ->call('addSecondRange', '1')
            ->set('hours.1.second_starts_at', '14:00')
            ->set('hours.1.second_ends_at', '16:00')
            ->call('save')
            ->assertHasNoErrors();

        $calendar = Calendar::query()->where('name', 'Consultas')->first();
        $this->assertNotNull($calendar);
        $this->assertSame(2 * 1440, $calendar->min_notice_minutes);
        $this->assertSame(
            ['09:00', '14:00'],
            $calendar->availabilities()->where('weekday', 1)->orderBy('starts_at')->pluck('starts_at')->map(fn ($time) => substr((string) $time, 0, 5))->all(),
        );

        Livewire::test(CalendarModal::class)
            ->call('edit', $calendar->id)
            ->assertSet('min_notice_unit', 'days')
            ->assertSet('min_notice_amount', 2)
            ->assertSet('hours.1.second_enabled', true)
            ->assertSet('hours.1.second_starts_at', '14:00');
    }

    public function test_calendar_form_hides_times_of_unchecked_days_and_copies_a_day(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Livewire::test(CalendarModal::class)
            ->call('createNew')
            ->assertSee('Horario semanal')
            // Todos los días vienen desmarcados: sin campos de hora.
            ->assertSee('No disponible')
            ->assertDontSeeHtml('wire:model="hours.1.starts_at"')
            ->assertDontSeeHtml('wire:model="hours.6.starts_at"')
            ->set('hours.6.enabled', true)
            ->assertSeeHtml('wire:model="hours.6.starts_at"')
            ->set('hours.6.enabled', false)
            ->assertDontSeeHtml('wire:model="hours.6.starts_at"')
            ->set('hours.1.enabled', true)
            ->set('hours.3.enabled', true);

        $component
            ->set('hours.1.starts_at', '08:00')
            ->set('hours.1.ends_at', '12:00')
            ->call('addSecondRange', '1')
            ->set('hours.1.second_starts_at', '14:00')
            ->set('hours.1.second_ends_at', '18:00')
            ->call('copyDayToOthers', '1')
            ->assertSet('hours.3.starts_at', '08:00')
            ->assertSet('hours.3.second_enabled', true)
            ->assertSet('hours.3.second_ends_at', '18:00')
            // Un día desmarcado no se toca al copiar.
            ->assertSet('hours.6.starts_at', '09:00')
            ->assertSet('hours.6.second_enabled', false);
    }

    public function test_board_shows_calendars_by_color_and_filters_one(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'America/Guayaquil'));
        $user = User::factory()->create();
        $work = $this->calendarFor($user, 'Laboral', '#0f766e');
        $clients = $this->calendarFor($user, 'Clientes', '#be123c');

        $this->meetingOn($work, 'Reunión laboral');
        $this->meetingOn($clients, 'Reunión cliente', '10:00', '10:30');

        $this->actingAs($user);

        Livewire::test(Board::class)
            ->assertSee('Laboral')
            ->assertSee('Clientes')
            ->assertSee('Reunión laboral')
            ->assertSee('Reunión cliente')
            ->assertSee('#0f766e')
            ->assertSee('#be123c')
            ->assertDontSee('Editar')
            ->set('calendarId', (string) $clients->id)
            ->assertSee('Editar')
            ->assertSee('Reunión cliente')
            ->assertDontSee('Reunión laboral');

        Livewire::test(Meetings::class)
            ->set('calendarId', (string) $work->id)
            ->assertSee('Reunión laboral')
            ->assertDontSee('Reunión cliente');

        $other = User::factory()->create();
        $this->actingAs($other);
        Livewire::test(Board::class)
            ->set('calendarId', (string) $work->id)
            ->assertDontSee('Editar');
    }

    private function calendarFor(User $user, string $name, string $color): Calendar
    {
        $calendar = Calendar::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'color' => $color,
            'timezone' => 'America/Guayaquil',
            'is_active' => true,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'min_notice_minutes' => 0,
            'slot_interval_minutes' => 30,
        ]);
        $calendar->availabilities()->create([
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '17:00',
        ]);

        return $calendar;
    }

    private function meetingOn(Calendar $calendar, string $title, string $start = '09:00', string $end = '09:30'): void
    {
        Meeting::query()->create([
            'user_id' => $calendar->user_id,
            'calendar_id' => $calendar->id,
            'title' => $title,
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => $calendar->timezone,
            'starts_at' => Carbon::parse('2026-11-23 '.$start, 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-11-23 '.$end, 'America/Guayaquil'),
        ]);
    }

    private function openMonday(User $user): array
    {
        $calendar = Calendar::query()->create([
            'user_id' => $user->id,
            'name' => 'Laboral',
            'color' => '#0f766e',
            'timezone' => 'America/Guayaquil',
            'is_active' => true,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'min_notice_minutes' => 0,
            'slot_interval_minutes' => 30,
        ]);
        $calendar->availabilities()->create([
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
        ]);

        $link = BookingLink::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $calendar->id,
            'name' => 'Consulta',
            'slug' => 'consulta-'.$user->id,
            'duration_minutes' => 30,
            'location_type' => 'video',
            'kind' => 'consultation',
            'is_active' => true,
        ]);

        return [$calendar, $link];
    }
}
