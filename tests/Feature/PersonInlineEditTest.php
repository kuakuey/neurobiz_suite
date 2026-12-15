<?php

namespace Tests\Feature;

use App\Livewire\People\Index;
use App\Livewire\People\Show;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PersonInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_card_turns_fields_into_inputs_and_saves_them(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Ana Ruiz',
            'email' => 'ana@example.test',
            'source' => 'reserva',
            'profile' => [
                'country' => 'Ecuador',
                'channel' => 'WhatsApp',
                'labels' => ['bot_activado'],
            ],
        ]);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Editar')
            ->assertDontSee('wire:model="editCity"', false)
            ->call('startPersonEdit', $person->id)
            ->assertSet('editingPerson', true)
            ->assertSet('editCountry', 'Ecuador')
            ->assertSee('wire:model="editCity"', false)
            ->assertSee('Guardar')
            ->set('editCity', 'Quito')
            ->set('editName', 'Ana Ruiz actualizada')
            ->call('savePersonEdit')
            ->assertSet('editingPerson', false)
            ->assertHasNoErrors();

        $fresh = $person->fresh();
        $this->assertSame('Ana Ruiz actualizada', $fresh->name);
        $this->assertSame('Quito', $fresh->city);
        $this->assertSame('Ecuador', $fresh->country);
        $this->assertSame('reserva', $fresh->source);
        $this->assertSame('WhatsApp', $fresh->profile['channel']);
        $this->assertSame(['bot_activado'], $fresh->labels());
    }

    public function test_person_page_edits_in_place_without_leaving_the_card(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'profile' => ['country' => 'Ecuador'],
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->call('startPersonEdit', $person->id)
            ->set('editCity', 'Cuenca')
            ->call('savePersonEdit')
            ->assertSet('editingPerson', false);

        $this->assertSame('Cuenca', $person->fresh()->city);
    }
}
