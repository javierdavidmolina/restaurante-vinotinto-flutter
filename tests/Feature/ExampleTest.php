<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_to_the_existing_frontend(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/index.html');
    }

    public function test_frontend_pages_are_rendered_from_blade_views(): void
    {
        foreach ([
            '/index.html',
            '/dashboard.html',
            '/cocina.html',
            '/historial.html',
            '/menu.html',
            '/novedades.html',
            '/pagos.html',
            '/pedidos.html',
            '/reservas.html',
            '/404.html',
            '/500.html',
        ] as $path) {
            $response = $this->get($path)->assertOk();

            $this->assertMatchesRegularExpression(
                '/<link rel="stylesheet" href="[^"]*\/css\/identidad\.css">/',
                $response->getContent()
            );
        }
    }

    public function test_unknown_pages_use_the_custom_blade_error_view(): void
    {
        $this->get('/pagina-inexistente')
            ->assertNotFound()
            ->assertSee('Esta mesa no existe')
            ->assertSee('/css/identidad.css');
    }

    public function test_a_user_can_log_in_and_read_their_orders(): void
    {
        $this->seed();
        $roleId = DB::table('Rol')->where('nombre', 'Mesero')->value('id_rol');
        $user = User::create([
            'usuario' => 'mesero-test',
            'id_rol' => $roleId,
            'nombre' => 'Mesero de prueba',
            'password_hash' => Hash::make('correcta-contraseña'),
            'activo' => true,
        ]);

        $csrfToken = $this->getJson('/api/session')->assertOk()->json('csrf_token');

        $this->withHeader('X-CSRF-TOKEN', $csrfToken)->postJson('/api/login', [
            'usuario' => $user->usuario,
            'password' => 'correcta-contraseña',
        ])->assertOk()
            ->assertJsonPath('user.usuario', 'mesero-test')
            ->assertJsonPath('user.rol', 'Mesero');

        $this->getJson('/api/data/pedidos')
            ->assertOk()
            ->assertJsonPath('items', []);
    }

    public function test_data_api_requires_a_session(): void
    {
        $this->getJson('/api/data/pedidos')->assertUnauthorized();
    }
}
