<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_is_shown(): void
    {
        $this->get('/login')->assertOk()->assertSee('Ingresar')->assertSee('Versión '.config('app.version'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_user_sees_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Inicio')
            ->assertSee('Tareas hoy')
            ->assertSee('Eventos hoy')
            ->assertSee('Notificaciones Hey!')
            ->assertSee('Tareas y eventos')
            ->assertSee('Versión '.config('app.version'))
            ->assertSeeInOrder(['Plegar menú', 'Mi perfil', 'Cerrar sesión']);
    }
}
