<?php

namespace Tests\Feature;

use App\Livewire\Deals\Form as DealForm;
use App\Livewire\Deals\Kanban;
use App\Livewire\People\Index as PeopleIndex;
use App\Livewire\People\Show as PersonShow;
use App\Models\Activity;
use App\Models\Deal;
use App\Enums\Role;
use App\Models\Offering;
use App\Models\Person;
use App\Models\Pipeline;
use App\Models\User;
use App\Services\DealService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PipelineContactSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
    }

    public function test_creating_a_contact_does_not_open_a_deal_in_the_pipeline(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Lead Nuevo',
        ]);

        $this->assertFalse(Deal::query()->where('person_id', $person->id)->exists());
        $this->assertSame('Lead', $person->fresh()->crmStatusLabel());

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->assertDontSee('Lead Nuevo');

        $this->assertFalse(Deal::query()->where('person_id', $person->id)->exists());
    }

    public function test_adding_a_deal_from_the_contact_needs_a_value(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Con Valor']);
        $pipeline = Pipeline::query()->where('slug', 'neurobusiness-b2b')->firstOrFail();

        Livewire::actingAs($user)
            ->test(PersonShow::class, ['person' => $person])
            ->call('openDealModal')
            ->set('dealTitle', 'Oportunidad · Con Valor')
            ->set('dealPipelineId', $pipeline->id)
            ->set('dealStageId', $pipeline->firstStage()->id)
            ->call('saveDeal')
            ->assertHasErrors(['dealAmount' => 'required']);

        $this->assertFalse(Deal::query()->where('person_id', $person->id)->exists());
    }

    public function test_only_admin_can_delete_a_deal_from_the_pipeline(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $colaborador = User::factory()->create(['role' => Role::Colaborador]);
        $person = Person::factory()->create(['owner_id' => $colaborador->id, 'name' => 'Para Borrar']);
        $deal = $this->leadDeal($person);

        Livewire::actingAs($colaborador)
            ->test(Kanban::class)
            ->assertDontSee('Eliminar oportunidad')
            ->call('delete', $deal->id)
            ->assertForbidden();

        $this->assertDatabaseHas('deals', ['id' => $deal->id]);

        Livewire::actingAs($admin)
            ->test(Kanban::class)
            ->assertSee('Eliminar oportunidad')
            ->call('delete', $deal->id)
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('deals', ['id' => $deal->id]);
        $this->assertDatabaseHas('people', ['id' => $person->id]);
    }

    public function test_winning_a_deal_turns_the_contact_into_a_client(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Cliente Nuevo']);
        $deal = $this->leadDeal($person);

        app(DealService::class)->changeStage($deal, 'ganado');

        $this->assertSame('won', $deal->fresh()->status);
        $this->assertSame('Cliente', $person->fresh()->crmStatusLabel());
    }

    public function test_owner_changes_sync_between_contact_and_deal(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $owner->id, 'name' => 'Sync Owner']);
        $deal = $this->leadDeal($person);

        $person->update(['owner_id' => $other->id]);
        $this->assertSame($other->id, $deal->fresh()->owner_id);

        $deal->fresh()->update(['owner_id' => $owner->id]);
        $this->assertSame($owner->id, $person->fresh()->owner_id);
    }

    public function test_kanban_move_changes_the_deal_stage(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Arrastre Lead']);
        $deal = $this->leadDeal($person);
        $calificado = $deal->pipeline->stages()->where('slug', 'calificado')->firstOrFail();

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->call('move', $deal->id, $calificado->id)
            ->assertSee('Arrastre Lead');

        $this->assertSame($calificado->id, $deal->fresh()->stage_id);
        $this->assertSame('Prospecto', $person->fresh()->crmStatusLabel());
        $this->assertDatabaseHas('activities', [
            'deal_id' => $deal->id,
            'person_id' => $person->id,
            'type' => 'pipeline',
        ]);
        $this->assertTrue(
            Activity::query()
                ->where('deal_id', $deal->id)
                ->where('type', 'pipeline')
                ->where('title', 'Lead → Calificado')
                ->exists()
        );
    }

    public function test_clicking_a_deal_name_opens_the_contact_pipeline_tab(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Ficha Pipeline']);
        $this->leadDeal($person);
        $url = route('contactos.show', ['person' => $person, 'tab' => 'pipeline']);

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->assertSee($url, false);

        Livewire::actingAs($user)
            ->withQueryParams(['tab' => 'pipeline'])
            ->test(PersonShow::class, ['person' => $person])
            ->assertSet('tab', 'pipeline')
            ->assertSee('Oportunidades de este contacto.');
    }

    public function test_kanban_does_not_filter_by_status(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->assertDontSee('Todos los estados')
            ->assertDontSeeHtml('wire:model.live="estado"');
    }

    public function test_clearing_filters_keeps_the_selected_pipeline_and_view(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->set('pipelineId', 2)
            ->set('responsable', (string) $user->id)
            ->set('desde', '2026-01-01')
            ->assertSee('Limpiar')
            ->call('clearFilters')
            ->assertSet('responsable', '')
            ->assertSet('desde', '')
            ->assertSet('pipelineId', 2)
            ->assertDontSee('Limpiar');

        Livewire::actingAs($user)
            ->test(PeopleIndex::class)
            ->call('setVista', 'list')
            ->set('q', 'nadie')
            ->set('filtro', 'leads')
            ->call('clearFilters')
            ->assertSet('q', '')
            ->assertSet('filtro', '')
            ->assertSet('vista', 'list')
            ->assertDontSee('Limpiar');
    }

    public function test_creating_a_deal_can_pick_an_optional_product(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Con Producto']);
        $offering = Offering::query()->where('slug', 'mentoring-mensual')->firstOrFail();
        $pipeline = $offering->pipeline;
        $stage = $pipeline->firstStage();

        Livewire::actingAs($user)
            ->test(DealForm::class)
            ->assertSee('Producto')
            ->assertSee('Sin producto')
            ->assertSee($offering->name)
            ->set('title', 'Oportunidad con producto')
            ->set('person_id', $person->id)
            ->set('offering_id', $offering->id)
            ->set('pipeline_id', $pipeline->id)
            ->set('stage_id', $stage->id)
            ->call('save');

        $deal = Deal::query()->where('title', 'Oportunidad con producto')->firstOrFail();
        $this->assertSame($offering->id, $deal->offering_id);
        $this->assertSame($person->id, $deal->person_id);
    }

    public function test_lost_deals_appear_on_the_board(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Oportunidad perdida']);
        $deal = $this->leadDeal($person);
        app(DealService::class)->changeStage($deal, 'perdido');

        Livewire::actingAs($user)
            ->test(Kanban::class)
            ->assertSee('Oportunidad perdida')
            ->assertSee('Cerrado perdido')
            ->assertSee('Perdidas');
    }

    public function test_contacts_lead_filter_keeps_entry_stage_deals(): void
    {
        $user = User::factory()->create();
        $lead = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Solo Lead']);
        $follow = Person::factory()->create(['owner_id' => $user->id, 'name' => 'En Diagnóstico']);
        $prospect = Person::factory()->create(['owner_id' => $user->id, 'name' => 'En Calificado']);
        app(DealService::class)->changeStage($this->leadDeal($follow), 'diagnostico-gratuito');
        app(DealService::class)->changeStage($this->leadDeal($prospect), 'calificado');

        $this->assertSame('lead', $lead->fresh()->contactType());

        Livewire::actingAs($user)
            ->test(PeopleIndex::class)
            ->set('filtro', 'leads')
            ->assertSee('Solo Lead')
            ->assertDontSee('En Diagnóstico')
            ->assertDontSee('En Calificado')
            ->set('filtro', 'seguimiento')
            ->assertSee('En Diagnóstico')
            ->assertDontSee('Solo Lead')
            ->assertDontSee('En Calificado')
            ->set('filtro', 'prospectos')
            ->assertSee('En Calificado')
            ->assertDontSee('En Diagnóstico');
    }

    public function test_contact_type_advances_with_the_pipeline_and_never_goes_back(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Avanza Tipo']);
        $deal = $this->leadDeal($person);
        $service = app(DealService::class);

        $this->assertSame('Lead', $person->fresh()->contactTypeLabel());

        $service->changeStage($deal, 'diagnostico-gratuito');
        $this->assertSame('seguimiento', $person->fresh()->contactType());

        $service->changeStage($deal->fresh(), 'propuesta-sprint');
        $this->assertSame('prospecto', $person->fresh()->contactType());

        $service->changeStage($deal->fresh(), 'lead');
        $this->assertSame('prospecto', $person->fresh()->contactType());

        $service->changeStage($deal->fresh(), 'ganado');
        $this->assertSame('cliente', $person->fresh()->contactType());
    }

    public function test_renaming_a_contact_renames_its_lead_deal(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Nombre Viejo']);
        $deal = $this->leadDeal($person);

        $person->update(['name' => 'Nombre Nuevo']);

        $this->assertSame('Nombre Nuevo', $deal->fresh()->title);
    }

    private function leadDeal(Person $person): Deal
    {
        return app(DealService::class)->create([
            'person_id' => $person->id,
            'pipeline_id' => Pipeline::query()->where('slug', 'neurobusiness-b2b')->value('id'),
            'owner_id' => $person->owner_id,
            'title' => $person->name,
        ]);
    }
}
