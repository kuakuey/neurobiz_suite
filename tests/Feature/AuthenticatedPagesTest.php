<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticatedPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_pages_render_for_admin(): void
    {
        $this->seedCatalog();
        $user = User::factory()->create(['role' => \App\Enums\Role::Admin]);

        $this->actingAs($user);

        $this->get('/dashboard')->assertOk()->assertSee('Inicio')->assertSee('Tareas hoy')->assertSee('Eventos hoy')->assertSee('Notificaciones Hey!')->assertSee('aria-label="Navegación principal"', false)->assertSee('Más')->assertSee('Cerrar sesión');
        $this->get('/people')->assertOk()->assertSee('Contactos')->assertDontSee('Nuevo Contacto');
        $this->get('/people/create')->assertOk()->assertSee('Nombre');
        $this->get('/organizations')->assertNotFound();
        $this->get('/organizations/create')->assertNotFound();
        $this->get('/deals')->assertOk()->assertSee('Pipeline de Ventas')->assertSee('NeuroBusiness B2B')->assertDontSee('Todos los estados')->assertDontSee('Nueva oportunidad');
        $this->get('/deals/create')->assertOk()->assertSee('Nueva oportunidad')->assertSee('Producto')->assertSee('Sin producto');
        $this->get('/deals/1')->assertNotFound();
        $this->get('/activities')->assertOk()->assertSee('Pendientes');
        $this->get('/reports')->assertOk()->assertSee('B2B abiertos');
        $this->get('/settings/integrations')->assertOk()->assertSee('n8n')->assertDontSee('Chatwoot');
        $this->get('/settings/users')->assertOk()->assertSee('Nuevo usuario');
        $this->get('/settings/api-tester')->assertOk()
            ->assertSee('Probar APIs')
            ->assertSee('Crear calendario')
            ->assertSee('Ver calendario')
            ->assertSee('Ver productos')
            ->assertSee('Ver agendas');
        $this->get('/agenda/eventos')->assertOk()->assertSee('Nuevo evento');
        $this->get('/productos')->assertOk()->assertSee('Productos');
        $this->get('/neuropass')->assertOk()->assertSee('NeuroPass')->assertSee('Agregar nueva');
    }
}
