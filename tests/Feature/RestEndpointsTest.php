<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RestEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $mesero;
    private User $otroMesero;
    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = $this->createUser('admin-rest', 'Administrador');
        $this->mesero = $this->createUser('mesero-rest', 'Mesero');
        $this->otroMesero = $this->createUser('mesero-rest-otro', 'Mesero');
        $this->chef = $this->createUser('chef-rest', 'Chef');
    }

    public function test_product_rest_routes_create_replace_and_soft_deactivate_for_admin_only(): void
    {
        $product = [
            'id' => 'vino-rest',
            'categoria' => 'Bebidas',
            'nombre' => 'Vino de prueba',
            'descripcion' => 'Botella de prueba',
            'precio' => 25000,
        ];

        $this->actingAs($this->admin)
            ->postJson('/api/productos', $product)
            ->assertCreated()
            ->assertJsonPath('item.id', 'vino-rest')
            ->assertHeader('Location', url('/api/productos/vino-rest'));
        $this->assertDatabaseHas('Producto', ['id_producto' => 'vino-rest', 'activo' => true]);

        $this->actingAs($this->admin)
            ->postJson('/api/productos', $product)
            ->assertStatus(409);
        $this->actingAs($this->admin)
            ->postJson('/api/productos', ['id' => 'producto-invalido'])
            ->assertUnprocessable();
        $this->actingAs($this->mesero)
            ->postJson('/api/productos', $product)
            ->assertForbidden();

        $replacement = array_merge($product, [
            'categoria' => 'Postres',
            'nombre' => 'Vino actualizado',
            'precio' => 30000,
        ]);
        $this->actingAs($this->admin)
            ->putJson('/api/productos/vino-rest', $replacement)
            ->assertOk()
            ->assertJsonPath('item.nombre', 'Vino actualizado');
        $this->actingAs($this->admin)
            ->putJson('/api/productos/vino-rest', ['nombre' => 'Faltan campos'])
            ->assertUnprocessable();
        $this->actingAs($this->admin)
            ->putJson('/api/productos/no-existe', $replacement)
            ->assertNotFound();
        $this->actingAs($this->chef)
            ->putJson('/api/productos/vino-rest', $replacement)
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->deleteJson('/api/productos/vino-rest')
            ->assertNoContent();
        $this->assertDatabaseHas('Producto', ['id_producto' => 'vino-rest', 'activo' => false]);
        $this->actingAs($this->admin)->deleteJson('/api/productos/no-existe')->assertNotFound();
        $this->actingAs($this->mesero)->deleteJson('/api/productos/vino-rest')->assertForbidden();
    }

    public function test_order_rest_routes_reuse_order_rules_and_permissions(): void
    {
        $newOrder = $this->orderPayload('pedido-rest-nuevo', 3);
        $this->actingAs($this->mesero)
            ->postJson('/api/pedidos', $newOrder)
            ->assertCreated()
            ->assertJsonPath('item.id', 'pedido-rest-nuevo')
            ->assertHeader('Location', url('/api/pedidos/pedido-rest-nuevo'));
        $this->assertDatabaseHas('Pedido', [
            'id_pedido' => 'pedido-rest-nuevo',
            'usuario' => $this->mesero->usuario,
        ]);

        $this->actingAs($this->admin)->postJson('/api/pedidos', $newOrder)->assertStatus(409);
        $this->actingAs($this->admin)
            ->postJson('/api/pedidos', array_merge($newOrder, ['items' => []]))
            ->assertUnprocessable();
        $this->actingAs($this->chef)->postJson('/api/pedidos', $newOrder)->assertForbidden();

        $this->createOrder('pedido-rest-propio', 1, $this->mesero->usuario);
        $this->createOrder('pedido-rest-ajeno', 2, $this->otroMesero->usuario);
        $replacement = $this->orderPayload('pedido-rest-propio', 4);
        $this->actingAs($this->mesero)
            ->putJson('/api/pedidos/pedido-rest-propio', $replacement)
            ->assertOk()
            ->assertJsonPath('item.mesa', 4);
        $this->actingAs($this->admin)
            ->putJson('/api/pedidos/pedido-rest-propio', array_merge($replacement, ['items' => []]))
            ->assertUnprocessable();
        $this->actingAs($this->admin)
            ->putJson('/api/pedidos/no-existe', $this->orderPayload('no-existe', 4))
            ->assertNotFound();
        $this->actingAs($this->mesero)
            ->putJson('/api/pedidos/pedido-rest-ajeno', $this->orderPayload('pedido-rest-ajeno', 4))
            ->assertForbidden();
        $this->actingAs($this->chef)
            ->putJson('/api/pedidos/pedido-rest-propio', $this->orderPayload('pedido-rest-propio', 4, 'Listo'))
            ->assertOk()
            ->assertJsonPath('item.estado', 'Listo');
    }

    public function test_reservation_rest_routes_validate_and_delete_by_cancelling(): void
    {
        $reservation = $this->reservationPayload('reserva-rest');
        $this->actingAs($this->admin)
            ->postJson('/api/reservas', $reservation)
            ->assertCreated()
            ->assertJsonPath('item.id', 'reserva-rest')
            ->assertHeader('Location', url('/api/reservas/reserva-rest'));
        $this->assertDatabaseHas('Reserva', ['id_reserva' => 'reserva-rest', 'estado' => 'Confirmada']);

        $this->actingAs($this->admin)
            ->postJson('/api/reservas', array_merge($reservation, [
                'id' => 'reserva-rest-invalida',
                'personas' => 3,
            ]))
            ->assertUnprocessable();
        $this->actingAs($this->chef)->postJson('/api/reservas', $reservation)->assertForbidden();

        $replacement = array_merge($reservation, ['hora' => '14:00']);
        $this->actingAs($this->mesero)
            ->putJson('/api/reservas/reserva-rest', $replacement)
            ->assertOk()
            ->assertJsonPath('item.hora', '14:00');
        $this->actingAs($this->admin)
            ->putJson('/api/reservas/reserva-rest', array_merge($replacement, ['hora' => '11:00']))
            ->assertUnprocessable();
        $this->actingAs($this->admin)
            ->putJson('/api/reservas/no-existe', $this->reservationPayload('no-existe'))
            ->assertNotFound();
        $this->actingAs($this->chef)
            ->putJson('/api/reservas/reserva-rest', $replacement)
            ->assertForbidden();

        $this->actingAs($this->mesero)->deleteJson('/api/reservas/reserva-rest')->assertNoContent();
        $this->assertDatabaseHas('Reserva', ['id_reserva' => 'reserva-rest', 'estado' => 'Cancelada']);
        $this->actingAs($this->admin)->deleteJson('/api/reservas/no-existe')->assertNotFound();
        $this->actingAs($this->chef)->deleteJson('/api/reservas/reserva-rest')->assertForbidden();
    }

    public function test_notice_rest_routes_preserve_ticket_creation_and_update_rules(): void
    {
        $notice = $this->noticePayload('NOV-900');
        unset($notice['ticket']);
        $created = $this->actingAs($this->mesero)
            ->postJson('/api/novedades', $notice)
            ->assertCreated()
            ->assertJsonPath('item.estado', 'Abierta');
        $ticket = $created->json('item.ticket');
        $this->assertDatabaseHas('Novedad', [
            'ticket' => $ticket,
            'estado' => 'Abierta',
            'usuario' => $this->mesero->usuario,
        ]);

        $this->actingAs($this->mesero)
            ->postJson('/api/novedades', array_merge($notice, ['ticket' => $ticket]))
            ->assertStatus(409);
        $this->actingAs($this->mesero)
            ->postJson('/api/novedades', array_merge($notice, ['motivo' => 'Demora en la atención']))
            ->assertUnprocessable();
        $this->actingAs($this->admin)->postJson('/api/novedades', $notice)->assertForbidden();

        $replacement = $this->noticePayload($ticket, 'En gestión');
        $this->actingAs($this->chef)
            ->putJson('/api/novedades/'.$ticket, $replacement)
            ->assertOk()
            ->assertJsonPath('item.estado', 'En gestión');
        $this->actingAs($this->mesero)
            ->putJson('/api/novedades/'.$ticket, array_merge($replacement, ['prioridad' => 'Urgente']))
            ->assertUnprocessable();
        $this->actingAs($this->mesero)
            ->putJson('/api/novedades/NOV-999', $this->noticePayload('NOV-999'))
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->putJson('/api/novedades/'.$ticket, $replacement)
            ->assertForbidden();
    }

    public function test_accounts_have_a_rest_collection_alias_with_existing_role_scope(): void
    {
        $this->createOrder('pedido-cuenta-rest', 1, $this->mesero->usuario);

        $this->actingAs($this->mesero)
            ->getJson('/api/cuentas')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'pedido-cuenta-rest');
        $this->actingAs($this->chef)->getJson('/api/cuentas')->assertForbidden();
    }

    public function test_resource_collection_get_routes_reuse_legacy_queries_and_role_scopes(): void
    {
        $this->createOrder('pedido-get-rest', 1, $this->mesero->usuario);
        $this->actingAs($this->admin)
            ->postJson('/api/reservas', $this->reservationPayload('reserva-get-rest'))
            ->assertCreated();
        $this->actingAs($this->chef)
            ->postJson('/api/novedades', $this->noticePayload('NOV-900'))
            ->assertCreated();

        $this->actingAs($this->mesero)
            ->getJson('/api/pedidos')
            ->assertOk()
            ->assertJsonPath('items.0.id', 'pedido-get-rest');
        $this->actingAs($this->chef)->getJson('/api/pedidos')->assertOk();

        $this->actingAs($this->mesero)
            ->getJson('/api/reservas')
            ->assertOk()
            ->assertJsonPath('items.0.id', 'reserva-get-rest');
        $this->actingAs($this->chef)->getJson('/api/reservas')->assertForbidden();

        $this->actingAs($this->chef)
            ->getJson('/api/novedades')
            ->assertOk()
            ->assertJsonPath('items.0.ticket', 'NOV-001');
        $this->actingAs($this->admin)->getJson('/api/novedades')->assertForbidden();
    }

    public function test_legacy_notice_sync_keeps_placeholder_ticket_mapping(): void
    {
        $this->actingAs($this->mesero)
            ->putJson('/api/data/novedades', [
                'upsert' => [$this->noticePayload('NOV-900')],
                'delete' => [],
            ])
            ->assertOk()
            ->assertJsonPath('mappings.NOV-900', 'NOV-001')
            ->assertJsonPath('items.0.ticket', 'NOV-001');
    }

    public function test_legacy_reservation_sync_keeps_its_physical_delete_contract(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/reservas', $this->reservationPayload('reserva-sync'))
            ->assertCreated();

        $this->actingAs($this->admin)
            ->putJson('/api/data/reservas', [
                'upsert' => [],
                'delete' => ['reserva-sync'],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('Reserva', ['id_reserva' => 'reserva-sync']);
    }

    private function orderPayload(string $id, int $table, string $state = 'En cocina'): array
    {
        return [
            'id' => $id,
            'mesa' => $table,
            'estado' => $state,
            'items' => [['platoId' => 'arepa-choclo', 'cantidad' => 1]],
        ];
    }

    private function reservationPayload(string $id): array
    {
        return [
            'id' => $id,
            'nombre' => 'Reserva de prueba',
            'fecha' => '2026-12-10',
            'hora' => '12:00',
            'personas' => 2,
            'mesa' => 1,
            'estado' => 'Confirmada',
        ];
    }

    private function noticePayload(string $ticket, string $state = 'Abierta'): array
    {
        return [
            'ticket' => $ticket,
            'tipo' => 'Interna',
            'motivo' => 'Producto agotado',
            'descripcion' => 'Registro de prueba',
            'prioridad' => 'Alta',
            'estado' => $state,
        ];
    }

    private function createUser(string $username, string $role): User
    {
        return User::create([
            'usuario' => $username,
            'id_rol' => DB::table('Rol')->where('nombre', $role)->value('id_rol'),
            'nombre' => ucfirst($username),
            'password_hash' => Hash::make('contrasena-segura'),
            'activo' => true,
        ]);
    }

    private function createOrder(string $id, int $table, string $username): void
    {
        DB::table('Pedido')->insert([
            'id_pedido' => $id,
            'numero' => 100 + $table,
            'mesa' => $table,
            'usuario' => $username,
            'estado' => 'En cocina',
            'hora_entrada' => now(),
            'total' => 10000,
        ]);
        DB::table('Detalle_Pedido')->insert([
            'id_pedido' => $id,
            'plato_id' => 'arepa-choclo',
            'nombre_plato' => 'Arepitas de choclo',
            'categoria' => 'Entradas',
            'cantidad' => 1,
            'precio_unitario' => 10000,
        ]);
    }
}
