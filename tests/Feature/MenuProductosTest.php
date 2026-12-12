<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MenuProductosTest extends TestCase
{
    use RefreshDatabase;

    private User $administrador;
    private User $mesero;
    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->administrador = $this->createUser('admin-menu', 'Administrador');
        $this->mesero = $this->createUser('mesero-menu', 'Mesero');
        $this->chef = $this->createUser('chef-menu', 'Chef');
        $this->createOrderWithProductSnapshot();
    }

    public function test_admin_product_list_includes_both_states_sorted_by_category_and_name(): void
    {
        $this->createProduct('producto-entrada-a', 'Entradas', 'Abanico', false);

        $response = $this->actingAs($this->administrador)->getJson('/api/productos')->assertOk();
        $items = $response->json('items');
        $this->assertSame('Abanico', $items[0]['nombre']);
        $this->assertFalse($items[0]['activo']);
        $this->assertSame('Arepitas de choclo', $items[1]['nombre']);
        $this->assertSame('Entradas', $items[0]['categoria']);
        $this->assertSame('Platos fuertes', $items[4]['categoria']);
    }

    public function test_only_administrator_can_change_product_status_and_missing_products_return_404(): void
    {
        $this->actingAs($this->mesero)
            ->getJson('/api/productos')
            ->assertForbidden();
        $this->actingAs($this->chef)
            ->getJson('/api/productos')
            ->assertForbidden();

        foreach ([$this->mesero, $this->chef] as $user) {
            $this->actingAs($user)
                ->patchJson('/api/productos/arepa-choclo/estado', ['activo' => false])
                ->assertForbidden();
        }

        $this->actingAs($this->administrador)
            ->patchJson('/api/productos/no-existe/estado', ['activo' => false])
            ->assertNotFound();

        $this->actingAs($this->administrador)
            ->patchJson('/api/productos/arepa-choclo/estado', ['activo' => false])
            ->assertOk()
            ->assertJsonPath('item.activo', false);

        $this->assertDatabaseHas('Producto', [
            'id_producto' => 'arepa-choclo',
            'activo' => false,
        ]);
    }

    public function test_deactivated_products_are_hidden_from_orders_but_existing_order_snapshots_remain(): void
    {
        $this->actingAs($this->administrador)
            ->patchJson('/api/productos/arepa-choclo/estado', ['activo' => false])
            ->assertOk();

        $this->actingAs($this->mesero)
            ->getJson('/api/data/menu')
            ->assertOk()
            ->assertJsonMissing(['id' => 'arepa-choclo']);

        $this->actingAs($this->mesero)
            ->getJson('/api/data/pedidos')
            ->assertOk()
            ->assertJsonPath('items.0.items.0.nombre', 'Arepitas guardadas en el pedido')
            ->assertJsonPath('items.0.items.0.precio', 12345);

        $this->actingAs($this->mesero)
            ->putJson('/api/data/pedidos', [
                'upsert' => [[
                    'id' => 'pedido-nuevo',
                    'mesa' => 2,
                    'estado' => 'En cocina',
                    'items' => [['platoId' => 'arepa-choclo', 'cantidad' => 1]],
                ]],
                'delete' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseMissing('Pedido', ['id_pedido' => 'pedido-nuevo']);
        $this->assertDatabaseHas('Detalle_Pedido', [
            'id_pedido' => 'pedido-existente',
            'nombre_plato' => 'Arepitas guardadas en el pedido',
            'precio_unitario' => 12345,
        ]);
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

    private function createProduct(string $id, string $category, string $name, bool $active): void
    {
        DB::table('Producto')->insert([
            'id_producto' => $id,
            'categoria' => $category,
            'nombre' => $name,
            'descripcion' => 'Producto de prueba',
            'precio' => 20000,
            'activo' => $active,
            'creado_en' => now(),
            'actualizado_en' => now(),
        ]);
    }

    private function createOrderWithProductSnapshot(): void
    {
        DB::table('Pedido')->insert([
            'id_pedido' => 'pedido-existente',
            'numero' => 100,
            'mesa' => 1,
            'usuario' => $this->mesero->usuario,
            'estado' => 'En cocina',
            'hora_entrada' => now(),
            'total' => 12345,
        ]);
        DB::table('Detalle_Pedido')->insert([
            'id_pedido' => 'pedido-existente',
            'plato_id' => 'arepa-choclo',
            'nombre_plato' => 'Arepitas guardadas en el pedido',
            'categoria' => 'Entradas',
            'cantidad' => 1,
            'precio_unitario' => 12345,
        ]);
    }
}
