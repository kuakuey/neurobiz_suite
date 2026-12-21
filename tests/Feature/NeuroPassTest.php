<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\NeuroPass\Index;
use App\Models\NeuroPassActivity;
use App\Models\NeuroPassEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class NeuroPassTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_can_open_neuropass(): void
    {
        $user = User::factory()->create(['role' => Role::Equipo]);
        $entry = NeuroPassEntry::factory()->create([
            'name' => 'Meta Ads',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('neuropass.index'))
            ->assertOk()
            ->assertSee('NeuroPass')
            ->assertSee('Meta Ads')
            ->assertDontSee('Nuevo acceso')
            ->assertDontSee('Agregar nueva')
            ->assertSee($entry->username)
            ->assertDontSee($entry->password);
    }

    public function test_admin_creates_an_encrypted_entry_from_catalog(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->assertSee('Agregar nueva')
            ->assertSet('showForm', false)
            ->call('createNew')
            ->assertSet('showForm', true)
            ->assertSee('Agregar nueva herramienta')
            ->set('tool', 'chatgpt')
            ->set('username', 'equipo@neurobiz.com')
            ->set('password', 'clave-secreta')
            ->set('notes', '2FA en el teléfono de operaciones')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('ChatGPT')
            ->assertSee('Se agregó ChatGPT')
            ->assertDispatched('toast');

        $entry = NeuroPassEntry::query()->firstOrFail();
        $this->assertSame('ChatGPT', $entry->name);
        $this->assertSame('chatgpt', $entry->tool);
        $this->assertSame('IA', $entry->category);
        $this->assertSame('equipo@neurobiz.com', $entry->username);
        $this->assertSame('clave-secreta', $entry->password);
        $this->assertSame('2FA en el teléfono de operaciones', $entry->notes);
        $this->assertSame($admin->id, $entry->created_by);

        $raw = DB::table('neuropass_entries')->where('id', $entry->id)->first();
        $this->assertNotSame('clave-secreta', $raw->password);
        $this->assertNotSame('equipo@neurobiz.com', $raw->username);
        $this->assertNotSame('2FA en el teléfono de operaciones', $raw->notes);

        $this->assertDatabaseHas('neuropass_activities', [
            'action' => 'created',
            'entry_name' => 'ChatGPT',
            'user_id' => $admin->id,
        ]);
    }

    public function test_admin_creates_a_custom_tool(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('createNew')
            ->set('tool', 'other')
            ->set('name', 'Google Analytics')
            ->set('url', 'https://analytics.google.com')
            ->set('username', 'equipo@neurobiz.com')
            ->set('password', 'clave-secreta')
            ->set('category', 'Productividad')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Google Analytics');

        $entry = NeuroPassEntry::query()->firstOrFail();
        $this->assertSame('other', $entry->tool);
        $this->assertSame('Productividad', $entry->category);
        $this->assertSame('https://analytics.google.com', $entry->url);
    }

    public function test_equipo_cannot_create_or_delete_entries(): void
    {
        $equipo = User::factory()->create(['role' => Role::Equipo]);
        $entry = NeuroPassEntry::factory()->create(['created_by' => User::factory()]);

        Livewire::actingAs($equipo)
            ->test(Index::class)
            ->call('createNew')
            ->assertForbidden();

        Livewire::actingAs($equipo)
            ->test(Index::class)
            ->call('edit', $entry->id)
            ->assertForbidden();

        Livewire::actingAs($equipo)
            ->test(Index::class)
            ->call('delete', $entry->id)
            ->assertForbidden();

        $this->assertDatabaseHas('neuropass_entries', ['id' => $entry->id]);
    }

    public function test_admin_can_reveal_and_delete_an_entry(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $entry = NeuroPassEntry::factory()->create([
            'name' => 'Canva Pro',
            'tool' => 'canva',
            'password' => 'canva-pass',
            'created_by' => $admin->id,
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->assertDontSee('canva-pass')
            ->call('toggleReveal', $entry->id)
            ->assertSee('canva-pass')
            ->call('edit', $entry->id)
            ->assertSet('showForm', true)
            ->assertSee('Editar herramienta')
            ->call('cancelEdit')
            ->assertSet('showForm', false)
            ->call('delete', $entry->id)
            ->assertSee('Se eliminó Canva Pro');

        $this->assertDatabaseMissing('neuropass_entries', ['id' => $entry->id]);
        $this->assertTrue(NeuroPassActivity::query()->where('action', 'deleted')->where('entry_name', 'Canva Pro')->exists());
    }

    public function test_search_filters_by_tool_name(): void
    {
        $user = User::factory()->create();
        NeuroPassEntry::factory()->create(['name' => 'Meta Ads', 'created_by' => $user->id]);
        NeuroPassEntry::factory()->create(['name' => 'HubSpot', 'created_by' => $user->id]);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->set('q', 'Hub')
            ->assertSee('HubSpot')
            ->assertDontSee('Meta Ads');
    }

    public function test_filters_by_category_and_status(): void
    {
        $user = User::factory()->create();
        NeuroPassEntry::factory()->create([
            'name' => 'ChatGPT Equipo',
            'category' => 'IA',
            'status' => 'activo',
            'created_by' => $user->id,
        ]);
        NeuroPassEntry::factory()->create([
            'name' => 'Meta Ads Pro',
            'category' => 'Redes Sociales',
            'status' => 'inactivo',
            'created_by' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->set('categoria', 'IA')
            ->assertSee('ChatGPT Equipo')
            ->assertDontSee('Meta Ads Pro')
            ->set('categoria', '')
            ->set('estado', 'inactivo')
            ->assertSee('Meta Ads Pro')
            ->assertDontSee('ChatGPT Equipo')
            ->call('clearFilters')
            ->assertSet('estado', '')
            ->assertSee('ChatGPT Equipo')
            ->assertSee('Meta Ads Pro');
    }
}
