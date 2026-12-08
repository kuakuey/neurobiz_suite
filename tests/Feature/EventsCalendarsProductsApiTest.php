<?php

namespace Tests\Feature;

use App\Enums\MeetingStatus;
use App\Enums\Role;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Models\Offering;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventsCalendarsProductsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/v1/events')->assertUnauthorized();
        $this->getJson('/api/v1/agendas')->assertUnauthorized();
        $this->getJson('/api/v1/calendars')->assertUnauthorized();
        $this->postJson('/api/v1/calendars', ['name' => 'Nuevo'])->assertUnauthorized();
        $this->getJson('/api/v1/products')->assertUnauthorized();
    }

    public function test_lists_and_verifies_events_calendars_and_products(): void
    {
        $this->seedCatalog();

        $user = User::factory()->create(['role' => Role::Admin]);
        Sanctum::actingAs($user);

        $calendar = Calendar::query()->create([
            'user_id' => $user->id,
            'name' => 'Principal',
            'color' => '#0f766e',
            'timezone' => 'America/Guayaquil',
            'is_active' => true,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'min_notice_minutes' => 0,
            'slot_interval_minutes' => 30,
        ]);

        $meeting = Meeting::query()->create([
            'user_id' => $user->id,
            'calendar_id' => $calendar->id,
            'title' => 'Kickoff API',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => $calendar->timezone,
            'starts_at' => Carbon::parse('2026-12-10 10:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-12-10 10:30', 'America/Guayaquil'),
        ]);

        $product = Offering::query()->firstOrFail();

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('data.0.id', $meeting->id)
            ->assertJsonPath('data.0.title', 'Kickoff API');

        $this->getJson('/api/v1/events/'.$meeting->id)
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('data.id', $meeting->id);

        $this->getJson('/api/v1/calendars')
            ->assertOk()
            ->assertJsonPath('data.0.id', $calendar->id)
            ->assertJsonPath('data.0.name', 'Principal');

        $this->getJson('/api/v1/calendars/'.$calendar->id)
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('data.id', $calendar->id);

        $this->getJson('/api/v1/agendas')
            ->assertOk()
            ->assertJsonPath('data.0.id', $meeting->id)
            ->assertJsonPath('data.0.title', 'Kickoff API');

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => $product->name,
                'amount' => $product->default_amount !== null ? (float) $product->default_amount : null,
                'days' => $product->duration_days,
            ])
            ->assertJsonStructure(['data' => [['id', 'name', 'amount', 'days', 'short_description', 'long_description', 'link', 'brochure_link']]]);

        $productPayload = $this->getJson('/api/v1/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->json('data');

        $this->assertSame($product->id, $productPayload['id']);
        $this->assertSame($product->name, $productPayload['name']);
        $this->assertEquals(
            $product->default_amount !== null ? (float) $product->default_amount : null,
            $productPayload['amount']
        );
        $this->assertSame($product->duration_days, $productPayload['days']);
        $this->assertSame($product->short_description, $productPayload['short_description']);
        $this->assertSame($product->description, $productPayload['long_description']);
        $this->assertSame($product->link, $productPayload['link']);
        $this->assertSame($product->brochure_link, $productPayload['brochure_link']);
    }

    public function test_event_and_calendar_show_hide_foreign_records_for_equipo(): void
    {
        $owner = User::factory()->create(['role' => Role::Colaborador]);
        $equipo = User::factory()->create(['role' => Role::Equipo]);

        $calendar = Calendar::query()->create([
            'user_id' => $owner->id,
            'name' => 'Ajeno',
            'color' => '#7c3aed',
            'timezone' => 'America/Guayaquil',
            'is_active' => true,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'min_notice_minutes' => 0,
            'slot_interval_minutes' => 30,
        ]);

        $meeting = Meeting::query()->create([
            'user_id' => $owner->id,
            'calendar_id' => $calendar->id,
            'title' => 'Privado',
            'kind' => 'private',
            'source' => 'manual',
            'status' => MeetingStatus::Scheduled,
            'timezone' => $calendar->timezone,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addMinutes(30),
        ]);

        Sanctum::actingAs($equipo);

        $this->getJson('/api/v1/events/'.$meeting->id)->assertNotFound();
        $this->getJson('/api/v1/calendars/'.$calendar->id)->assertNotFound();
        $this->getJson('/api/v1/calendars')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/agendas')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_creates_a_calendar_for_the_token_owner(): void
    {
        $user = User::factory()->create(['role' => Role::Equipo]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/calendars', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $response = $this->postJson('/api/v1/calendars', [
            'name' => 'Comercial API',
            'description' => 'Para n8n',
            'timezone' => 'America/Guayaquil',
            'color' => '#7c3aed',
        ])->assertCreated();

        $response
            ->assertJsonPath('data.name', 'Comercial API')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.timezone', 'America/Guayaquil')
            ->assertJsonCount(5, 'data.availabilities');

        $this->assertDatabaseHas('calendars', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'name' => 'Comercial API',
        ]);

        $this->postJson('/api/v1/calendars', [
            'name' => 'Solo sábado',
            'hours' => [
                ['weekday' => 6, 'starts_at' => '10:00', 'ends_at' => '13:00'],
            ],
        ])->assertCreated()->assertJsonCount(1, 'data.availabilities');

        $this->postJson('/api/v1/calendars', [
            'name' => 'Horario inválido',
            'hours' => [
                ['weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '09:00'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('hours');
    }
}
