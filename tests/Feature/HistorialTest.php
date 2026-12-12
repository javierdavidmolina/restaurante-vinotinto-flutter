<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HistorialTest extends TestCase
{
    use RefreshDatabase;

    private User $mesero;
    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mesero = $this->createUser('mesero-historial', 'Mesero');
        $this->chef = $this->createUser('chef-historial', 'Chef');
        $this->createOrder('pedido-abierto', 1, $this->mesero->usuario);
    }

    public function test_admin_date_and_method_filters_include_bogota_day_end_and_sum_registered_payments(): void
    {
        $otherWaiter = $this->createUser('otro-mesero-historial', 'Mesero');
        $this->closeOrder('pedido-cierre-bogota', 2, $this->mesero->usuario, '2026-12-04 01:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 6000, 'es_abono' => true, 'usuario' => $this->mesero->usuario],
            ['metodo_pago' => 'tarjeta', 'monto' => 4000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);
        $this->closeOrder('pedido-solo-tarjeta', 3, $otherWaiter->usuario, '2026-12-03 17:00:00', [
            ['metodo_pago' => 'tarjeta', 'monto' => 5000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);

        $admin = $this->createUser('admin-historial', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/historial?fecha_desde=2026-12-03&fecha_hasta=2026-12-03&metodo_pago=efectivo')
            ->assertOk()
            ->assertJsonPath('filtros.fechaDesde', '2026-12-03')
            ->assertJsonPath('filtros.fechaHasta', '2026-12-03')
            ->assertJsonPath('resumen.totalVendido', 10000)
            ->assertJsonPath('resumen.cuentasCerradas', 1)
            ->assertJsonPath('resumen.efectivo', 6000)
            ->assertJsonPath('resumen.tarjeta', 4000)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'pedido-cierre-bogota')
            ->assertJsonPath('items.0.fechaCierre', '2026-12-04T01:00:00+00:00')
            ->assertJsonPath('items.0.pagos.0.esAbono', true)
            ->assertJsonPath('items.0.items.0.nombre', 'Arepitas de choclo');
    }

    public function test_waiter_sees_accounts_with_their_payments_but_only_their_payments_count_in_summary(): void
    {
        $otherWaiter = $this->createUser('otro-cobrador-historial', 'Mesero');
        $this->closeOrder('pedido-compartido', 2, $otherWaiter->usuario, '2026-12-03 18:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 4000, 'es_abono' => true, 'usuario' => $this->mesero->usuario],
            ['metodo_pago' => 'tarjeta', 'monto' => 6000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);
        $this->closeOrder('pedido-ajeno', 3, $otherWaiter->usuario, '2026-12-03 19:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 10000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);

        $this->actingAs($this->mesero)
            ->getJson('/api/historial?fecha_desde=2026-12-03&fecha_hasta=2026-12-03')
            ->assertOk()
            ->assertJsonPath('resumen.totalVendido', 4000)
            ->assertJsonPath('resumen.cuentasCerradas', 1)
            ->assertJsonPath('resumen.efectivo', 4000)
            ->assertJsonPath('resumen.tarjeta', 0)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'pedido-compartido')
            ->assertJsonPath('items.0.totalPagado', 10000)
            ->assertJsonCount(2, 'items.0.pagos');
    }

    public function test_chef_is_forbidden_and_reversed_date_range_is_rejected(): void
    {
        $this->actingAs($this->chef)->getJson('/api/historial')->assertForbidden();

        $admin = $this->createUser('admin-filtros-historial', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/historial?fecha_desde=2026-12-04&fecha_hasta=2026-12-03')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_hasta');
    }

    public function test_admin_dashboard_periods_use_closed_order_dates_and_match_history_totals(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 17:00:00', 'UTC'));

        try {
            $this->closeOrder('pedido-cierre-20h', 2, $this->mesero->usuario, '2026-12-05 01:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 10000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-cierre-19h', 10, $this->mesero->usuario, '2026-12-05 00:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 500, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-cierre-235959', 3, $this->mesero->usuario, '2026-12-05 04:59:59', [
                ['metodo_pago' => 'efectivo', 'monto' => 2000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-cierre-dia-siguiente', 4, $this->mesero->usuario, '2026-12-05 05:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 3000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-inicio-semana', 5, $this->mesero->usuario, '2026-11-30 05:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 4000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-antes-semana', 6, $this->mesero->usuario, '2026-11-30 04:59:59', [
                ['metodo_pago' => 'efectivo', 'monto' => 5000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-descuento-mes', 7, $this->mesero->usuario, '2026-12-01 05:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 8000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-fin-semana', 8, $this->mesero->usuario, '2026-12-07 04:59:59', [
                ['metodo_pago' => 'efectivo', 'monto' => 1500, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            $this->closeOrder('pedido-inicio-lunes', 9, $this->mesero->usuario, '2026-12-07 05:00:00', [
                ['metodo_pago' => 'efectivo', 'monto' => 2500, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
            ]);
            DB::table('Pedido')->where('id_pedido', 'pedido-descuento-mes')->update(['descuento' => 20]);
            DB::table('Pago')->insert([
                'id_pedido' => 'pedido-abierto',
                'metodo_pago' => 'efectivo',
                'monto' => 9000,
                'es_abono' => true,
                'fecha_pago' => '2026-12-05 01:00:00',
                'usuario' => $this->mesero->usuario,
            ]);

            $admin = $this->createUser('admin-ventas-periodos', 'Administrador');
            $dashboard = $this->actingAs($admin)->getJson('/api/dashboard')
                ->assertOk()
                ->assertJsonPath('ventas.hoy.totalVendido', 12500)
                ->assertJsonPath('ventas.hoy.cuentasCerradas', 3)
                ->assertJsonPath('ventas.hoy.fechaDesde', '2026-12-04')
                ->assertJsonPath('ventas.semana.totalVendido', 29000)
                ->assertJsonPath('ventas.semana.cuentasCerradas', 7)
                ->assertJsonPath('ventas.semana.fechaDesde', '2026-11-30')
                ->assertJsonPath('ventas.semana.fechaHasta', '2026-12-06')
                ->assertJsonPath('ventas.mes.totalVendido', 27500)
                ->assertJsonPath('ventas.mes.cuentasCerradas', 7)
                ->assertJsonPath('ventas.mes.fechaDesde', '2026-12-01')
                ->assertJsonPath('ventas.mes.fechaHasta', '2026-12-31')
                ->assertJsonPath('ventas.totales.totalVendido', 36500)
                ->assertJsonPath('ventas.totales.cuentasCerradas', 9);

            foreach (['hoy', 'semana', 'mes', 'totales'] as $period) {
                $sales = $dashboard->json('ventas.'.$period);
                $history = $this->actingAs($admin)->getJson('/api/historial?'.http_build_query([
                    'fecha_desde' => $sales['fechaDesde'],
                    'fecha_hasta' => $sales['fechaHasta'],
                ]))->assertOk();

                $this->assertSame($sales['totalVendido'], $history->json('resumen.totalVendido'));
                $this->assertSame($sales['cuentasCerradas'], $history->json('resumen.cuentasCerradas'));
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_sales_are_only_returned_to_administrators(): void
    {
        $this->closeOrder('pedido-permisos-dashboard', 2, $this->mesero->usuario, '2026-12-04 18:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 10000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
        ]);
        $admin = $this->createUser('admin-permisos-dashboard', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonStructure(['ventas' => ['hoy', 'semana', 'mes', 'totales']])
            ->assertJsonPath('ventas.totales.totalVendido', 10000);

        foreach ([$this->mesero, $this->chef] as $user) {
            $this->actingAs($user)
                ->getJson('/api/dashboard')
                ->assertOk()
                ->assertJsonMissingPath('ventas');
        }

        DB::table('Rol')->insert(['nombre' => 'Cajero']);
        $cashier = $this->createUser('cajero-permisos-dashboard', 'Cajero');
        $this->actingAs($cashier)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonMissingPath('ventas');
    }

    public function test_dashboard_sales_show_zero_when_there_are_no_closed_accounts(): void
    {
        $admin = $this->createUser('admin-ventas-vacias', 'Administrador');

        $response = $this->actingAs($admin)->getJson('/api/dashboard')->assertOk();
        foreach (['hoy', 'semana', 'mes', 'totales'] as $period) {
            $response->assertJsonPath('ventas.'.$period.'.totalVendido', 0)
                ->assertJsonPath('ventas.'.$period.'.cuentasCerradas', 0);
        }
    }

    public function test_history_rejects_malformed_date_filters(): void
    {
        $admin = $this->createUser('admin-fecha-invalida', 'Administrador');

        $this->actingAs($admin)
            ->getJson('/api/historial?fecha_desde=2026-02-30&fecha_hasta=2026-03-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_desde');
    }

    private function closeOrder(string $id, int $number, string $owner, string $closedAt, array $payments): void
    {
        $this->createOrder($id, $number, $owner);
        DB::table('Pedido')->where('id_pedido', $id)->update([
            'estado_cuenta' => 'cerrada',
            'descuento' => 0,
            'fecha_cierre' => $closedAt,
        ]);

        foreach ($payments as $payment) {
            DB::table('Pago')->insert([
                'id_pedido' => $id,
                'metodo_pago' => $payment['metodo_pago'],
                'monto' => $payment['monto'],
                'es_abono' => $payment['es_abono'],
                'fecha_pago' => $closedAt,
                'usuario' => $payment['usuario'],
            ]);
        }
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

    private function createOrder(string $id, int $number, string $username): void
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
