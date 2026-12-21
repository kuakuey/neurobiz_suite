<?php

namespace Tests\Feature;

use App\Livewire\People\Index;
use App\Livewire\People\PersonModal;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PersonModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_contacts_page_does_not_show_new_contact_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('contactos.index'))
            ->assertOk()
            ->assertDontSee('Nuevo Contacto')
            ->assertDontSee('open-person', false)
            ->assertDontSee(route('people.create'), false);
    }

    public function test_modal_creates_person_and_notifies_the_list(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(PersonModal::class)
            ->call('open')
            ->assertSet('open', true)
            ->assertSet('owner_id', $user->id)
            ->set('name', 'Laura Mena')
            ->set('email', 'laura@example.test')
            ->set('phone_raw', '0991112233')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('open', false)
            ->assertDispatched('person-saved');

        $person = Person::query()->where('email', 'laura@example.test')->firstOrFail();
        $this->assertSame('Laura Mena', $person->name);
        $this->assertSame($user->id, $person->owner_id);
    }

    public function test_modal_requires_a_name(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(PersonModal::class)
            ->call('open')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);

        $this->assertSame(0, Person::query()->count());
    }

    public function test_contacts_list_picks_up_a_person_created_after_mount(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(Index::class);
        $component->assertDontSee('Lead WhatsApp');

        Person::factory()->create(['name' => 'Lead WhatsApp', 'owner_id' => $user->id]);

        $component->call('$refresh')->assertSee('Lead WhatsApp');
    }

    public function test_list_shows_the_person_saved_from_the_modal(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['name' => 'Nuevo Contacto', 'owner_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->set('q', 'otro')
            ->dispatch('person-saved', id: $person->id)
            ->assertSet('q', '')
            ->assertSee('Nuevo Contacto')
            ->assertSee('Ver ficha')
            ->assertSee(route('contactos.show', $person), false);
    }
}
