<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\People\Index;
use App\Livewire\People\Show;
use App\Livewire\Whatsapp\Inbox;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Offering;
use App\Models\Person;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PersonInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_contacts_directory_links_to_the_person_card(): void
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
            ->assertSee('Ana Ruiz')
            ->assertSee('bot_activado')
            ->assertSee('Ver ficha')
            ->assertSee(route('contactos.show', $person), false)
            ->assertDontSee('wire:model="editCity"', false);

        $this->actingAs($user)
            ->get(route('contactos.show', $person))
            ->assertOk()
            ->assertSee('Ana Ruiz');
    }

    public function test_saving_a_label_categorizes_the_contact_on_the_card(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Carla Vega',
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->call('startPersonEdit', $person->id)
            ->set('editLabels', 'VIP')
            ->call('savePersonEdit')
            ->assertSee('VIP');

        $this->assertSame(['VIP'], $person->fresh()->labels());

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Carla Vega')
            ->assertSee('VIP');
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
            ->assertDontSee('wire:model="editCity"', false)
            ->call('startPersonEdit', $person->id)
            ->assertSet('tab', 'informacion')
            ->assertSet('editingPerson', true)
            ->assertSee('wire:model="editName"', false)
            ->assertSee('wire:model="editPhone"', false)
            ->assertSee('wire:model="editEmail"', false)
            ->assertSee('wire:model="editSource"', false)
            ->assertSee('wire:model="editContactType"', false)
            ->assertSee('wire:model="editCompany"', false)
            ->assertSee('wire:model="editCity"', false)
            ->assertSee('wire:model="editCountry"', false)
            ->assertSee('wire:model="editChannel"', false)
            ->assertSee('wire:model="editInbox"', false)
            ->assertSee('wire:model="editLabels"', false)
            ->assertSee('wire:model="editNotes"', false)
            ->assertSee('Guardar')
            ->set('editCity', 'Cuenca')
            ->call('savePersonEdit')
            ->assertSet('editingPerson', false)
            ->assertSet('tab', 'informacion')
            ->assertDontSee('wire:model="editCity"', false);

        $this->assertSame('Cuenca', $person->fresh()->city);
    }

    public function test_saving_the_contact_name_shows_it_on_the_card_and_whatsapp(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Nombre viejo',
        ]);
        $account = WhatsappAccount::query()->create([
            'name' => 'Ventas',
            'phone_number_id' => '1001',
            'is_active' => true,
            'credentials' => [
                'access_token' => 'token',
                'app_secret' => 'secret',
                'verify_token' => 'verify-token',
            ],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $person->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Push de WhatsApp',
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->call('startPersonEdit', $person->id)
            ->set('editName', 'Ana Ruiz')
            ->call('savePersonEdit')
            ->assertSee('Ana Ruiz')
            ->assertDontSee('Nombre viejo')
            ->assertDispatched('person-saved')
            ->assertDispatched('toast', message: 'Se guardó Ana Ruiz.');

        $this->assertSame('Ana Ruiz', $person->fresh()->name);
        $this->assertSame('Ana Ruiz', $conversation->fresh()->name);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee('Ana Ruiz')
            ->assertDontSee('Push de WhatsApp')
            ->assertDontSee('Nombre viejo');
    }

    public function test_information_tab_shows_the_same_fields_as_edit_contact(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'María López',
            'phone_raw' => '0991234567',
            'email' => 'maria@example.test',
            'source' => 'whatsapp',
            'notes' => 'Quiere el plan Pro',
            'profile' => [
                'channel' => 'WhatsApp',
                'inbox_name' => 'Neurito',
                'city' => 'Guayaquil',
                'country' => 'Ecuador',
                'company_name' => 'Neurobiz',
                'contact_type' => 'lead',
                'labels' => ['interesado', 'bot_activado'],
            ],
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->set('tab', 'informacion')
            ->assertSee('Nombre')
            ->assertSee('María López')
            ->assertSee('Teléfono')
            ->assertSee('Correo')
            ->assertSee('maria@example.test')
            ->assertSee('Fuente')
            ->assertSee('WhatsApp')
            ->assertSee('Gestor')
            ->assertSee($user->name)
            ->assertSee('Tipo')
            ->assertSee('Lead')
            ->assertSee('Empresa')
            ->assertSee('Neurobiz')
            ->assertSee('Ciudad')
            ->assertSee('Guayaquil')
            ->assertSee('País')
            ->assertSee('Ecuador')
            ->assertSee('Canal')
            ->assertSee('Bandeja')
            ->assertSee('Neurito')
            ->assertSee('Etiqueta')
            ->assertSee('interesado, bot_activado')
            ->assertSee('Notas')
            ->assertSee('Quiere el plan Pro');
    }

    public function test_quick_actions_add_an_activity_to_the_history(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->assertDontSee('Nueva actividad')
            ->assertSee('Agregar al historial')
            ->assertSee('Pipeline')
            ->call('openActivityModal')
            ->assertSet('crmModal', 'activity')
            ->set('activityTitle', 'Llamada de seguimiento')
            ->set('activityType', 'call')
            ->call('saveActivity')
            ->assertSet('crmModal', null)
            ->assertSet('tab', 'historial')
            ->assertSee('Llamada de seguimiento')
            ->assertDispatched('toast');

        $this->assertDatabaseHas('activities', [
            'person_id' => $person->id,
            'user_id' => $user->id,
            'type' => 'call',
            'title' => 'Llamada de seguimiento',
        ]);
        $this->assertSame(1, Activity::query()->where('person_id', $person->id)->count());
    }

    public function test_quick_actions_create_a_deal_in_the_pipeline(): void
    {
        $this->seedCatalog();
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Ana Ruiz']);
        $pipeline = Pipeline::query()->where('slug', 'neurobusiness-b2b')->firstOrFail();
        $stage = $pipeline->firstStage();
        $offering = Offering::query()->where('slug', 'mentoring-mensual')->firstOrFail();

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->call('openDealModal')
            ->assertSet('crmModal', 'deal')
            ->assertSee('Crear en pipeline')
            ->assertSee('Producto')
            ->assertSee($offering->name)
            ->set('dealTitle', 'Oportunidad · Ana Ruiz')
            ->set('dealAmount', '1200')
            ->set('dealOfferingId', $offering->id)
            ->set('dealPipelineId', $pipeline->id)
            ->set('dealStageId', $stage->id)
            ->call('saveDeal')
            ->assertSet('crmModal', null)
            ->assertSet('tab', 'pipeline')
            ->assertSee('Oportunidades de este contacto.')
            ->assertSee('Oportunidad · Ana Ruiz');

        $deal = Deal::query()->where('title', 'Oportunidad · Ana Ruiz')->firstOrFail();
        $this->assertSame($person->id, $deal->person_id);
        $this->assertSame($pipeline->id, $deal->pipeline_id);
        $this->assertSame($offering->id, $deal->offering_id);
        $this->assertSame('manual', $deal->source);
        $this->assertSame('1200.00', (string) $deal->amount);
    }

    public function test_deleting_a_contact_removes_the_person_chats_and_deals(): void
    {
        $this->seedCatalog();
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Ana Ruiz']);
        $account = WhatsappAccount::query()->create([
            'name' => 'Ventas',
            'phone_number_id' => '1001',
            'is_active' => true,
            'credentials' => [
                'access_token' => 'token',
                'app_secret' => 'secret',
                'verify_token' => 'verify-token',
            ],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $person->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Ana Ruiz',
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);
        WhatsappMessage::query()->create([
            'whatsapp_conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'type' => 'text',
            'body' => 'Hola',
            'status' => 'received',
            'wa_timestamp' => now(),
        ]);
        $pipeline = Pipeline::query()->where('slug', 'neurobusiness-b2b')->firstOrFail();
        $deal = Deal::query()->create([
            'person_id' => $person->id,
            'pipeline_id' => $pipeline->id,
            'stage_id' => $pipeline->firstStage()->id,
            'owner_id' => $user->id,
            'title' => 'Oportunidad · Ana Ruiz',
            'amount' => 100,
            'source' => 'whatsapp',
            'status' => 'open',
        ]);
        Activity::query()->create([
            'person_id' => $person->id,
            'deal_id' => $deal->id,
            'user_id' => $user->id,
            'type' => 'note',
            'title' => 'Nota de Ana',
            'is_done' => true,
            'done_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Show::class, ['person' => $person])
            ->assertSee('Eliminar contacto')
            ->call('deletePerson')
            ->assertRedirect(route('contactos.index'));

        $this->assertDatabaseMissing('people', ['id' => $person->id]);
        $this->assertDatabaseMissing('whatsapp_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('whatsapp_messages', ['whatsapp_conversation_id' => $conversation->id]);
        $this->assertDatabaseMissing('deals', ['id' => $deal->id]);
        $this->assertDatabaseMissing('activities', ['title' => 'Nota de Ana']);
    }

    public function test_a_teammate_cannot_delete_someone_elses_contact(): void
    {
        $owner = User::factory()->create();
        $teammate = User::factory()->create(['role' => Role::Equipo]);
        $person = Person::factory()->create(['owner_id' => $owner->id, 'name' => 'Ajeno']);

        $this->actingAs($teammate)
            ->get(route('contactos.show', $person))
            ->assertForbidden();
    }
}
