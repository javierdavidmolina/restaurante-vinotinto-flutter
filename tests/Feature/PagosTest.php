<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PagosTest extends TestCase
{
    use RefreshDatabase;

    private User $mesero;
    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mesero = $this->createUser('mesero-pagos', 'Mesero');
        $this->chef = $this->createUser('chef-pagos', 'Chef');
        $this->createOrder();
    }

    public function test_waiter_sees_their_open_accounts_and_can_register_an_abono_then_close(): void
    {
        $otherWaiter = $this->createUser('otro-mesero', 'Mesero');
        $this->createOrder('pedido-otro', 2, $otherWaiter->usuario);

        $this->actingAs($this->mesero)
            ->getJson('/api/pagos')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.estadoCocina', 'En cocina')
            ->assertJsonPath('items.0.items.0.subtotal', 10000);

        $this->postPayment(['monto' => 3000, 'descuento' => 10])
            ->assertOk()
            ->assertJsonPath('pago.esAbono', true)
            ->assertJsonPath('pago.monto', 3000)
            ->assertJsonPath('cuenta.saldo', 6000)
            ->assertJsonPath('cuenta.estadoCuenta', 'abierta')
            ->assertJsonPath('cuenta.estadoCocina', 'En cocina');

        $this->postPayment(['monto' => 6000, 'descuento' => 10])
            ->assertOk()
            ->assertJsonPath('pago.esAbono', false)
            ->assertJsonPath('cuenta.abonos', 9000)
            ->assertJsonPath('cuenta.saldo', 0)
            ->assertJsonPath('cuenta.estadoCuenta', 'cerrada');

        $this->assertDatabaseHas('Pedido', [
            'id_pedido' => 'pedido-1',
            'estado' => 'En cocina',
            'estado_cuenta' => 'cerrada',
            'descuento' => 10,
        ]);
        $this->assertDatabaseCount('Pago', 2);
    }

    public function test_cash_overpayment_returns_change_but_card_overpayment_is_rejected(): void
    {
        $this->postPayment(['monto' => 12000, 'metodo_pago' => 'efectivo'])
            ->assertOk()
            ->assertJsonPath('pago.monto', 10000)
            ->assertJsonPath('cambio', 2000)
            ->assertJsonPath('cerrada', true);

        $this->createOrder('pedido-tarjeta', 2);
        $this->actingAs($this->mesero)
            ->postJson('/api/pedidos/pedido-tarjeta/pagos', [
                'metodo_pago' => 'tarjeta',
                'monto' => 10001,
                'descuento' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monto');

        $this->assertDatabaseCount('Pago', 1);
        $this->assertDatabaseHas('Pedido', [
            'id_pedido' => 'pedido-tarjeta',
            'estado_cuenta' => 'abierta',
        ]);
    }

    public function test_discount_is_locked_after_first_payment_and_amount_must_be_positive(): void
    {
        $this->postPayment(['monto' => 1000, 'descuento' => 10])->assertOk();

        $this->postPayment(['monto' => 1000, 'descuento' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('descuento');

        $this->postPayment(['monto' => 0, 'descuento' => 10])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monto');

        $this->assertDatabaseCount('Pago', 1);
    }

    public function test_zero_balance_can_close_without_creating_a_payment(): void
    {
        $this->postPayment(['monto' => 0, 'descuento' => 100])
            ->assertOk()
            ->assertJsonPath('pago', null)
            ->assertJsonPath('cerrada', true)
            ->assertJsonPath('cuenta.estadoCuenta', 'cerrada');

        $this->assertDatabaseCount('Pago', 0);
        $this->assertDatabaseHas('Pedido', [
            'id_pedido' => 'pedido-1',
            'estado_cuenta' => 'cerrada',
            'descuento' => 100,
            'estado' => 'En cocina',
        ]);
    }

    public function test_payment_access_is_limited_to_administrators_and_the_account_owner(): void
    {
        $otherWaiter = $this->createUser('otro-mesero', 'Mesero');
        $this->createOrder('pedido-otro', 2, $otherWaiter->usuario);

        $this->actingAs($this->chef)->getJson('/api/pagos')->assertForbidden();
        $this->actingAs($this->chef)->postJson('/api/pedidos/pedido-1/pagos', [
            'metodo_pago' => 'efectivo',
            'monto' => 1000,
            'descuento' => 0,
        ])->assertForbidden();

        $this->actingAs($this->mesero)->postJson('/api/pedidos/pedido-otro/pagos', [
            'metodo_pago' => 'efectivo',
            'monto' => 1000,
            'descuento' => 0,
        ])->assertForbidden();

        $admin = $this->createUser('admin-pagos', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/pagos')
            ->assertOk()
            ->assertJsonCount(2, 'items');
    }

    public function test_closed_account_blocks_product_edits_but_chef_can_still_mark_order_ready(): void
    {
        $this->postPayment(['monto' => 10000])->assertOk();

        $this->actingAs($this->mesero)
            ->putJson('/api/data/pedidos', [
                'upsert' => [[
                    'id' => 'pedido-1',
                    'mesa' => 1,
                    'estado' => 'En cocina',
                    'items' => [['platoId' => 'arepa-choclo', 'cantidad' => 2]],
                ]],
                'delete' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id');

        $this->actingAs($this->chef)
            ->getJson('/api/data/pedidos')
            ->assertOk()
            ->assertJsonPath('items.0.estadoCuenta', 'cerrada')
            ->assertJsonPath('items.0.estado', 'En cocina');

        $this->actingAs($this->chef)
            ->putJson('/api/data/pedidos', [
                'upsert' => [[
                    'id' => 'pedido-1',
                    'mesa' => 1,
                    'estado' => 'Listo',
                    'items' => [['platoId' => 'arepa-choclo', 'cantidad' => 1]],
                ]],
                'delete' => [],
            ])
            ->assertOk();

        $this->assertDatabaseHas('Pedido', [
            'id_pedido' => 'pedido-1',
            'estado' => 'Listo',
            'estado_cuenta' => 'cerrada',
        ]);
    }

    private function postPayment(array $overrides = [])
    {
        return $this->actingAs($this->mesero)->postJson('/api/pedidos/pedido-1/pagos', array_merge([
            'metodo_pago' => 'efectivo',
            'monto' => 1000,
            'descuento' => 0,
        ], $overrides));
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

    private function createOrder(string $id = 'pedido-1', int $number = 1, string $username = 'mesero-pagos'): void
    {
        DB::table('Pedido')->insert([
            'id_pedido' => $id,
            'numero' => $number,
            'mesa' => $number,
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
