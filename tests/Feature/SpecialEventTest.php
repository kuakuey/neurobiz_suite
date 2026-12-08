<?php

namespace Tests\Feature;

use App\Livewire\Agenda\Board;
use App\Livewire\Agenda\Events;
use App\Livewire\Agenda\SpecialEventModal;
use App\Models\Meeting;
use App\Models\SpecialEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SpecialEventTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_special_events_are_shared_and_only_the_creator_can_edit_them(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:00:00', 'America/Guayaquil'));
        $owner = User::factory()->create();
        $other = User::factory()->create();

        Livewire::actingAs($owner)
            ->test(SpecialEventModal::class)
            ->call('open')
            ->set('title', 'Lanzamiento anual')
            ->set('starts_at', '2026-12-15T10:00')
            ->set('location', 'Auditorio')
            ->set('description', 'Presentación del año')
            ->call('save')
            ->assertSet('open', false);

        $event = SpecialEvent::query()->first();
        $this->assertNotNull($event);
        $this->assertSame($owner->id, $event->user_id);

        Meeting::query()->create([
            'user_id' => $owner->id,
            'calendar_id' => $owner->calendars()->create([
                'name' => 'Laboral',
                'color' => '#0f766e',
                'timezone' => 'America/Guayaquil',
                'is_active' => true,
            ])->id,
            'title' => 'Reunión privada del calendario',
            'kind' => 'individual',
            'source' => 'manual',
            'status' => 'scheduled',
            'timezone' => 'America/Guayaquil',
            'starts_at' => Carbon::parse('2026-12-15 11:00', 'America/Guayaquil'),
            'ends_at' => Carbon::parse('2026-12-15 11:30', 'America/Guayaquil'),
        ]);

        $this->actingAs($other)
            ->get(route('agenda.events'))
            ->assertOk()
            ->assertSee('Lanzamiento anual')
            ->assertSee('Auditorio')
            ->assertDontSee('Reunión privada del calendario')
            ->assertDontSee('Editar')
            ->assertDontSee('Todos los calendarios');

        Livewire::actingAs($other)
            ->test(Board::class)
            ->call('selectDay', '2026-12-15')
            ->assertSee('Lanzamiento anual')
            ->assertSee('Reunión privada del calendario');

        Livewire::actingAs($other)
            ->test(SpecialEventModal::class)
            ->call('open', $event->id)
            ->assertForbidden();

        Livewire::actingAs($owner)
            ->test(Events::class)
            ->assertSee('Lanzamiento anual')
            ->assertSee('Editar');

        Livewire::actingAs($owner)
            ->test(SpecialEventModal::class)
            ->call('open', $event->id)
            ->set('title', 'Lanzamiento actualizado')
            ->call('save')
            ->assertSet('open', false);

        $this->assertSame('Lanzamiento actualizado', $event->fresh()->title);
    }
}
