<?php

namespace Tests\Feature;

use App\Livewire\Settings\Integrations;
use App\Models\InboundWebhookLog;
use App\Models\Integration;
use App\Models\OutboundEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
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
        $this->get('/settings/integrations')->assertOk()->assertSee('Webhook')->assertDontSee('Chatwoot')
            ->assertDontSee('Chatbot')->assertSee('WhatsApp')->assertSee('Probar APIs')
            ->assertSee('Tools')
            ->assertSee('Cómo configurar')
            ->assertSee('No tienes que entender este texto')
            ->assertSee('n8n-nodes-base.webhook')
            ->assertSee('Import from JSON')
            ->assertSee('En vivo')
            ->assertSee('Todavía no pasa nada');
        $this->get('/settings/users')->assertOk()->assertSee('Nuevo usuario');
        $this->get('/settings/integrations?tab=tools')->assertOk()
            ->assertSee('Tools')
            ->assertSee('Copiar nodo')
            ->assertSee('Desactivar bot')
            ->assertSee('/api/v1/whatsapp/bot/deactivate')
            ->assertSee('n8n-nodes-base.httpRequest')
            ->assertSee('Crear o actualizar contacto');
        $this->get('/settings/integrations?tab=apis')->assertOk()
            ->assertSee('Probar APIs')
            ->assertSee('Crear calendario')
            ->assertSee('Ver calendario')
            ->assertSee('Ver productos')
            ->assertSee('Ver agendas');
        $this->get('/agenda/eventos')->assertOk()->assertSee('Nuevo evento');
        $this->get('/productos')->assertOk()->assertSee('Productos');
        $this->get('/neuropass')->assertOk()->assertSee('NeuroPass')->assertSee('Agregar nueva');
    }

    public function test_n8n_help_modal_opens(): void
    {
        $user = User::factory()->create(['role' => \App\Enums\Role::Admin]);

        Livewire::actingAs($user)
            ->test(Integrations::class)
            ->assertSet('showN8nHelp', false)
            ->call('openN8nHelp')
            ->assertSet('showN8nHelp', true)
            ->call('closeN8nHelp')
            ->assertSet('showN8nHelp', false);
    }

    public function test_webhook_live_feed_sends_pending_events_and_retries_only_failures(): void
    {
        $user = User::factory()->create(['role' => \App\Enums\Role::Admin]);
        OutboundEvent::query()->create([
            'event_id' => 'evt-pending',
            'type' => 'person.created',
            'destination' => 'n8n',
            'payload' => ['name' => 'Ana'],
            'status' => 'pending',
            'attempts' => 0,
        ]);

        Livewire::actingAs($user)
            ->test(Integrations::class)
            ->assertSee('Error')
            ->assertSee('Reintentar')
            ->assertDontSee('En cola')
            ->assertSee('Integración n8n inactiva o no configurada');

        $this->assertSame('failed', OutboundEvent::query()->where('event_id', 'evt-pending')->value('status'));

        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'secret'],
        ]);
        Http::fake(['https://n8n.test/hook' => Http::response('ok')]);

        Livewire::actingAs($user)
            ->test(Integrations::class)
            ->call('retry', (int) OutboundEvent::query()->where('event_id', 'evt-pending')->value('id'))
            ->assertSee('Llegó a n8n')
            ->assertDontSee('Reintentar')
            ->assertDontSee('En cola');

        $this->assertSame('sent', OutboundEvent::query()->where('event_id', 'evt-pending')->value('status'));
        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook');
    }

    public function test_webhook_live_feed_shows_date_and_can_be_cleared(): void
    {
        config(['app.timezone' => 'America/Guayaquil']);
        date_default_timezone_set('America/Guayaquil');
        Carbon::setTestNow(Carbon::parse('2026-12-29 13:05:09', 'America/Guayaquil'));
        $user = User::factory()->create(['role' => \App\Enums\Role::Admin]);
        OutboundEvent::query()->create([
            'event_id' => 'evt-clear',
            'type' => 'person.created',
            'destination' => 'n8n',
            'payload' => ['name' => 'Ana'],
            'status' => 'failed',
            'attempts' => 1,
            'last_error' => 'falló',
        ]);
        InboundWebhookLog::query()->create([
            'provider' => 'whatsapp',
            'event_type' => 'messages',
            'processed' => true,
            'signature_ok' => true,
        ]);

        Livewire::actingAs($user)
            ->test(Integrations::class)
            ->assertSee('29/12/2026')
            ->assertSee('13:05:09')
            ->assertSee('Vaciar')
            ->call('clearLiveLogs')
            ->assertDontSee('Vaciar')
            ->assertDontSee('29/12/2026')
            ->assertSee('Todavía no pasa nada');

        $this->assertSame(0, OutboundEvent::query()->count());
        $this->assertSame(0, InboundWebhookLog::query()->count());
    }
}
