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

    public function test_local_web_client_can_make_credentialed_api_requests(): void
    {
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'http://192.168.1.25:5000',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-csrf-token',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://192.168.1.25:5000')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_public_web_origins_are_not_granted_credentialed_api_access(): void
    {
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://example.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-csrf-token',
        ]);

        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertFalse($response->headers->has('Access-Control-Allow-Credentials'));
    }
}
