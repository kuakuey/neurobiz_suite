<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\People\Form;
use App\Livewire\People\PersonModal;
use App\Livewire\Settings\ApiTester;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PeopleContactApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_contact_creates_and_then_updates_the_same_person(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $create = $this->postJson('/api/v1/people', $this->contactPayload('Cristhian 🌪️'));

        $create->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('data.name', 'Cristhian 🌪️')
            ->assertJsonPath('data.phone_e164', '+593995737927')
            ->assertJsonPath('data.source', 'whatsapp')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.profile.channel', 'WhatsApp')
            ->assertJsonPath('data.profile.inbox_name', 'Neurito WhatsApp')
            ->assertJsonPath('data.profile.contact_type', 'lead')
            ->assertJsonPath('data.profile.labels.0', 'bot_activado')
            ->assertJsonPath('data.profile.city', 'Quito')
            ->assertJsonPath('data.profile.country', 'Ecuador')
            ->assertJsonPath('data.profile.company_name', 'Neurobiz');

        $this->assertSame(1, Person::query()->count());

        $person = Person::query()->firstOrFail();
        $person->email = 'cristhian@example.test';
        $person->notes = 'Nota previa';
        $person->save();

        $update = $this->postJson('/api/v1/people', $this->contactPayload('Cristhian actualizado', withPlace: false));

        $update->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('data.id', $person->id)
            ->assertJsonPath('data.name', 'Cristhian actualizado')
            ->assertJsonPath('data.email', 'cristhian@example.test')
            ->assertJsonPath('data.notes', 'Nota previa')
            ->assertJsonPath('data.profile.city', 'Quito')
            ->assertJsonPath('data.profile.company_name', 'Neurobiz');

        $this->assertSame(1, Person::query()->count());
        $this->assertSame($user->id, $person->fresh()->owner_id);
    }

    public function test_patch_updates_a_person_and_rejects_another_contacts_phone(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Ana',
            'phone_raw' => '0991112233',
        ]);
        $other = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Luis',
            'phone_raw' => '0990001122',
        ]);

        $this->patchJson("/api/v1/people/{$person->id}", [
            'notes' => 'Pidió el catálogo',
        ])->assertOk()
            ->assertJsonPath('data.notes', 'Pidió el catálogo')
            ->assertJsonPath('data.name', 'Ana');

        $this->patchJson("/api/v1/people/{$person->id}", [
            'phone' => '0990001122',
        ])->assertStatus(409)
            ->assertJsonPath('person_id', $other->id);

        $this->assertSame('+593991112233', $person->fresh()->phone_e164);
    }

    public function test_manual_modal_updates_the_same_phone(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(PersonModal::class)
            ->call('open')
            ->set('name', 'Cristhian')
            ->set('phone_raw', '+593995737927')
            ->set('channel', 'WhatsApp')
            ->set('inbox_name', 'Neurito WhatsApp')
            ->set('city', 'Quito')
            ->set('labels', 'interesado, bot_activado')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Person::query()->count());
        $person = Person::query()->firstOrFail();
        $this->assertSame($user->id, $person->owner_id);
        $this->assertSame('Quito', $person->profileText('city'));
        $this->assertSame('WhatsApp · Neurito WhatsApp', $person->originLine());
        $this->assertSame(['interesado', 'bot_activado'], $person->labels());

        Livewire::actingAs($user)
            ->test(PersonModal::class)
            ->call('open')
            ->set('name', 'Cristhian 🌪️')
            ->set('phone_raw', '0995737927')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Person::query()->count());
        $this->assertSame('Cristhian 🌪️', $person->fresh()->name);
    }

    public function test_manual_edit_keeps_the_record_and_blocks_a_taken_phone(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Ana',
            'phone_raw' => '0991112233',
            'profile' => [
                'channel' => 'WhatsApp',
                'conversation_id' => '291',
                'city' => 'Quito',
            ],
        ]);
        Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Luis',
            'phone_raw' => '0990001122',
        ]);

        Livewire::actingAs($user)
            ->test(Form::class, ['person' => $person])
            ->set('name', 'Ana María')
            ->set('notes', 'Actualizada a mano')
            ->set('city', 'Guayaquil')
            ->call('save')
            ->assertRedirect();

        $fresh = $person->fresh();
        $this->assertSame('Ana María', $fresh->name);
        $this->assertSame('Actualizada a mano', $fresh->notes);
        $this->assertSame('Guayaquil', $fresh->profileText('city'));
        $this->assertSame('291', $fresh->profile['conversation_id']);
        $this->assertSame('WhatsApp', $fresh->profileText('channel'));

        Livewire::actingAs($user)
            ->test(Form::class, ['person' => $person->fresh()])
            ->set('phone_raw', '0990001122')
            ->call('save')
            ->assertHasErrors(['phone_raw']);

        $this->assertSame('+593991112233', $person->fresh()->phone_e164);
    }

    public function test_ecuador_phone_sets_the_country_when_the_payload_omits_it(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $payload = $this->contactPayload('Cristhian 🌪️', withPlace: false);

        $this->postJson('/api/v1/people', $payload)
            ->assertCreated()
            ->assertJsonPath('data.country', 'Ecuador')
            ->assertJsonPath('data.city', null);

        $this->assertSame('Ecuador', Person::query()->firstOrFail()->country);
    }

    public function test_api_tester_creates_and_edits_city_and_country(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $component = Livewire::actingAs($admin)
            ->test(ApiTester::class)
            ->call('generateApiToken')
            ->set('endpoint', 'people.store')
            ->set('requestBody', json_encode([
                'name' => 'Ana API',
                'phone' => '0991230001',
                'city' => 'Cuenca',
                'country' => 'Ecuador',
            ], JSON_UNESCAPED_UNICODE))
            ->call('run')
            ->assertSet('error', null)
            ->assertSet('responseStatus', 201);

        $person = Person::query()->where('name', 'Ana API')->firstOrFail();
        $this->assertSame('Cuenca', $person->city);
        $this->assertSame('Ecuador', $person->country);

        $component
            ->set('endpoint', 'people.update')
            ->set('resourceId', (string) $person->id)
            ->set('requestBody', json_encode([
                'city' => 'Quito',
                'country' => 'Ecuador',
            ], JSON_UNESCAPED_UNICODE))
            ->call('run')
            ->assertSet('error', null)
            ->assertSet('responseStatus', 200);

        $this->assertSame('Quito', $person->fresh()->city);
    }

    /**
     * @return array<string, mixed>
     */
    private function contactPayload(string $name, bool $withPlace = true): array
    {
        $payload = [
            'name' => $name,
            'phone' => '+593995737927',
            'source' => 'whatsapp',
            'channel' => 'WhatsApp',
            'inbox_name' => 'Neurito WhatsApp',
            'contact_type' => 'lead',
            'labels' => ['bot_activado'],
        ];

        if ($withPlace) {
            $payload['city'] = 'Quito';
            $payload['country'] = 'Ecuador';
            $payload['company_name'] = 'Neurobiz';
        }

        return $payload;
    }
}
