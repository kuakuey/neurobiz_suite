<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Products\Index as ProductsIndex;
use App\Livewire\Settings\ApiTester;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EventsProductsPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_agenda_events_and_products_pages_render(): void
    {
        $this->seedCatalog();
        $user = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($user)
            ->get(route('agenda.events'))
            ->assertOk()
            ->assertSee('Nuevo evento')
            ->assertSee('Eventos');

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Productos')
            ->assertSee(Offering::query()->first()->name);

        $this->get(route('settings.integrations', ['tab' => 'apis']))
            ->assertOk()
            ->assertSee('Probar APIs');
    }

    public function test_api_tester_is_admin_only(): void
    {
        $equipo = User::factory()->create(['role' => Role::Equipo]);

        $this->actingAs($equipo)
            ->get(route('settings.integrations', ['tab' => 'apis']))
            ->assertForbidden();
    }

    public function test_equipo_can_view_products_but_not_edit(): void
    {
        $this->seedCatalog();
        $equipo = User::factory()->create(['role' => Role::Equipo]);
        $product = Offering::query()->firstOrFail();

        $this->actingAs($equipo)
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee($product->name)
            ->assertDontSee('Nuevo producto')
            ->assertDontSee('Editar');

        Livewire::actingAs($equipo)
            ->test(ProductsIndex::class)
            ->call('createNew')
            ->assertForbidden();

        Livewire::actingAs($equipo)
            ->test(ProductsIndex::class)
            ->call('edit', $product->id)
            ->assertForbidden();

        Livewire::actingAs($equipo)
            ->test(ProductsIndex::class)
            ->call('delete', $product->id)
            ->assertForbidden();
    }

    public function test_admin_can_delete_a_product(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $product = Offering::query()->firstOrFail();
        $productId = $product->id;

        Livewire::actingAs($admin)
            ->test(ProductsIndex::class)
            ->call('delete', $productId)
            ->assertSee('eliminado.');

        $this->assertDatabaseMissing('offerings', ['id' => $productId]);
    }

    public function test_admin_creates_product_from_modal(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => Role::Admin]);

        Livewire::actingAs($admin)
            ->test(ProductsIndex::class)
            ->assertSee('Nuevo producto')
            ->call('createNew')
            ->assertSet('showForm', true)
            ->assertSet('editingId', null)
            ->assertSee('Crear')
            ->set('name', 'Sprint de ventas')
            ->set('default_amount', '4500')
            ->set('duration_days', '21')
            ->set('short_description', 'Sprint comercial')
            ->set('description', 'Implementación de 3 semanas.')
            ->set('link', 'https://neurobiz.local/sprint-ventas')
            ->set('brochure_link', 'https://neurobiz.local/sprint-ventas.pdf')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('Producto creado.');

        $this->assertDatabaseHas('offerings', [
            'name' => 'Sprint de ventas',
            'slug' => 'sprint-de-ventas',
            'type' => 'b2b',
            'default_amount' => 4500,
            'duration_days' => 21,
            'short_description' => 'Sprint comercial',
            'description' => 'Implementación de 3 semanas.',
            'link' => 'https://neurobiz.local/sprint-ventas',
            'brochure_link' => 'https://neurobiz.local/sprint-ventas.pdf',
        ]);
    }

    public function test_admin_edits_product_from_modal_and_saves_api_skeleton(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $product = Offering::query()->firstOrFail();

        Livewire::actingAs($admin)
            ->test(ProductsIndex::class)
            ->call('edit', $product->id)
            ->assertSet('editingId', $product->id)
            ->assertSee('Editar producto')
            ->set('name', 'Producto API')
            ->set('default_amount', '1999.50')
            ->set('duration_days', '14')
            ->set('short_description', 'Resumen corto')
            ->set('description', 'Descripción larga para n8n')
            ->set('link', 'https://neurobiz.local/producto')
            ->set('brochure_link', 'https://neurobiz.local/brochure.pdf')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null)
            ->assertSee('Producto actualizado.');

        $this->assertDatabaseHas('offerings', [
            'id' => $product->id,
            'name' => 'Producto API',
            'default_amount' => 1999.50,
            'duration_days' => 14,
            'short_description' => 'Resumen corto',
            'description' => 'Descripción larga para n8n',
            'link' => 'https://neurobiz.local/producto',
            'brochure_link' => 'https://neurobiz.local/brochure.pdf',
        ]);
    }

    public function test_api_tester_generates_token_and_runs_products_list(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => Role::Admin]);

        $component = Livewire::actingAs($admin)
            ->test(ApiTester::class)
            ->call('generateApiToken');

        $this->assertIsString($component->get('apiToken'));
        $this->assertGreaterThan(10, strlen($component->get('apiToken')));

        $component
            ->set('endpoint', 'products.index')
            ->call('run')
            ->assertSet('responseStatus', 200)
            ->assertSet('error', null);
    }
}
