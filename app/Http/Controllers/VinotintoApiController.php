<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VinotintoApiController extends Controller
{
    private const REPORT_TIMEZONE = 'America/Bogota';
    private const CATEGORIES = ['Entradas', 'Platos fuertes', 'Bebidas', 'Postres'];
    private const TIME_SLOTS = ['12:00', '14:00', '16:00', '18:00', '20:00'];
    private const TICKET_MOTIVES = [
        'Interna' => [
            'Falla en el sistema o en la tablet',
            'Producto agotado',
            'Falla de un equipo de cocina (estufa, nevera, freidora)',
            'Retraso en la cocina',
            'Problema con el datáfono o la caja',
            'Mesa o reserva mal asignada',
            'Otro',
        ],
        'De cliente' => [
            'Demora en la atención',
            'Error en el pedido',
            'La cuenta no coincide con lo consumido',
            'Problema con el pago',
            'Mala atención del personal',
            'Problema con una reserva',
            'Otro',
        ],
    ];

    public function session(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'user' => $user ? $this->userPayload($user) : null,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'usuario' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $key = strtolower($validated['usuario']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json([
                'message' => 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.',
            ], 429);
        }

        $user = User::with('role')
            ->where('usuario', strtolower($validated['usuario']))
            ->where('activo', true)
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password_hash)) {
            RateLimiter::hit($key, 60);
            return response()->json(['message' => 'Usuario o contraseña incorrectos.'], 401);
        }

        RateLimiter::clear($key);
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $this->userPayload($user),
            'csrf_token' => csrf_token(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function data(Request $request, string $resource): JsonResponse
    {
        return $this->resourceResponse($request, $resource);
    }

    public function orders(Request $request): JsonResponse
    {
        return $this->resourceResponse($request, 'pedidos');
    }

    public function reservations(Request $request): JsonResponse
    {
        return $this->resourceResponse($request, 'reservas');
    }

    public function notices(Request $request): JsonResponse
    {
        return $this->resourceResponse($request, 'novedades');
    }

    private function resourceResponse(Request $request, string $resource): JsonResponse
    {
        $items = $this->resourceData($request->user(), $resource);

        return response()->json(['items' => $items]);
    }

    public function sync(Request $request, string $resource): JsonResponse
    {
        $payload = $request->validate([
            'upsert' => ['present', 'array'],
            'upsert.*' => ['required', 'array'],
            'delete' => ['present', 'array'],
            'delete.*' => ['string', 'max:100'],
        ]);

        $mappings = match ($resource) {
            'menu' => $this->syncMenu($request, $payload),
            'pedidos' => $this->syncOrders($request, $payload),
            'reservas' => $this->syncReservations($request, $payload),
            'novedades' => $this->syncNotices($request, $payload),
            default => abort(404, 'Recurso no encontrado.'),
        };

        return response()->json([
            'items' => $this->resourceData($request->user(), $resource),
            'mappings' => $mappings,
        ]);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);

        $item = DB::transaction(fn () => $this->applyOrderUpsert($request->user(), $request->all(), true));

        return response()->json(['item' => $item], 201, [
            'Location' => url('/api/pedidos/'.rawurlencode($item['id'])),
        ]);
    }

    public function replaceOrder(Request $request, string $pedido): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero', 'Chef']);
        $payload = $request->all();
        $payload['id'] = $pedido;

        return response()->json([
            'item' => DB::transaction(fn () => $this->applyOrderUpsert($request->user(), $payload, false, true)),
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $readyOrders = DB::table('Pedido')
            ->where('estado', 'Listo')
            ->where('usuario', $user->usuario)
            ->orderByDesc('hora_finalizacion')
            ->limit(5)
            ->get()
            ->map(fn ($order) => [
                'id' => $order->id_pedido,
                'numero' => $order->numero,
                'mesa' => $order->mesa,
                'usuario' => $order->usuario,
                'estado' => $order->estado,
                'horaFinalizacion' => $order->hora_finalizacion,
            ]);

        $summary = [
            'pedidosActivos' => DB::table('Pedido')
                ->whereIn('estado', ['En cocina', 'Listo'])->count(),
            'reservasHoy' => DB::table('Reserva')
                ->whereDate('fecha', now()->toDateString())
                ->where('estado', 'Confirmada')
                ->count(),
            'novedadesAbiertas' => DB::table('Novedad')
                ->whereIn('estado', ['Abierta', 'En gestión'])->count(),
            'pedidosListos' => $readyOrders,
        ];

        if ($user->role->nombre === 'Administrador') {
            $summary['ventas'] = $this->dashboardSalesSummaries();
        }

        return response()->json($summary);
    }

    public function adminProducts(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador']);

        $products = DB::table('Producto')
            ->orderByRaw(
                "CASE categoria WHEN 'Entradas' THEN 1 WHEN 'Platos fuertes' THEN 2
                WHEN 'Bebidas' THEN 3 WHEN 'Postres' THEN 4 ELSE 5 END"
            )
            ->orderBy('nombre')
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id_producto,
                'categoria' => $product->categoria,
                'nombre' => $product->nombre,
                'descripcion' => $product->descripcion,
                'precio' => (int) $product->precio,
                'activo' => (bool) $product->activo,
            ])
            ->all();

        return response()->json(['items' => $products]);
    }

    public function updateProductStatus(Request $request, string $producto): JsonResponse
    {
        $this->requireRoles($request, ['Administrador']);

        $validated = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        return response()->json([
            'item' => $this->setProductActive($producto, (bool) $validated['activo']),
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador']);

        $item = DB::transaction(fn () => $this->saveMenuProduct($request->all(), true, true));

        return response()->json(['item' => $item], 201, [
            'Location' => url('/api/productos/'.rawurlencode($item['id'])),
        ]);
    }

    public function replaceProduct(Request $request, string $producto): JsonResponse
    {
        $this->requireRoles($request, ['Administrador']);
        abort_if(!DB::table('Producto')->where('id_producto', $producto)->exists(), 404, 'Producto no encontrado.');

        $item = $request->all();
        $item['id'] = $producto;

        return response()->json([
            'item' => $this->saveMenuProduct($item, true),
        ]);
    }

    public function deactivateProduct(Request $request, string $producto): Response
    {
        $this->requireRoles($request, ['Administrador']);
        $this->setProductActive($producto, false);

        return response()->noContent();
    }

    public function salesHistory(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);

        $validated = $request->validate([
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d'],
            'metodo_pago' => ['nullable', Rule::in(['efectivo', 'tarjeta'])],
        ]);
        $today = CarbonImmutable::now(self::REPORT_TIMEZONE)->toDateString();
        $startDate = $validated['fecha_desde'] ?? $today;
        $endDate = $validated['fecha_hasta'] ?? $today;
        if ($endDate < $startDate) {
            throw ValidationException::withMessages([
                'fecha_hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }

        $user = $request->user();
        $query = $this->closedSalesOrders($startDate, $endDate);

        if ($validated['metodo_pago'] ?? null) {
            $method = $validated['metodo_pago'];
            $query->whereExists(function ($subquery) use ($method) {
                $subquery->selectRaw('1')
                    ->from('Pago as pago_filtro_metodo')
                    ->whereColumn('pago_filtro_metodo.id_pedido', 'Pedido.id_pedido')
                    ->where('pago_filtro_metodo.metodo_pago', $method);
            });
        }

        if ($user->role->nombre === 'Mesero') {
            $query->whereExists(function ($subquery) use ($user) {
                $subquery->selectRaw('1')
                    ->from('Pago as pago_filtro_mesero')
                    ->whereColumn('pago_filtro_mesero.id_pedido', 'Pedido.id_pedido')
                    ->where('pago_filtro_mesero.usuario', $user->usuario);
            });
        }

        $orders = $query->orderByDesc('fecha_cierre')->orderByDesc('numero')->get();
        $orderIds = $orders->pluck('id_pedido')->all();
        $paymentsByOrder = $this->paymentsByOrder($orderIds);
        $detailsByOrder = DB::table('Detalle_Pedido')
            ->whereIn('id_pedido', $orderIds)
            ->orderBy('id_detalle_pedido')
            ->get()
            ->groupBy('id_pedido');

        $salesSummary = $this->summarizeSales(
            $orders,
            $paymentsByOrder,
            $user->role->nombre === 'Mesero' ? $user->usuario : null
        );

        return response()->json([
            'filtros' => [
                'fechaDesde' => $startDate,
                'fechaHasta' => $endDate,
                'metodoPago' => $validated['metodo_pago'] ?? '',
            ],
            'resumen' => $salesSummary,
            'items' => $orders->map(function ($order) use ($paymentsByOrder, $detailsByOrder) {
                $payments = collect($paymentsByOrder->get($order->id_pedido, []));
                $discount = (float) $order->descuento;
                $totalAfterDiscount = $this->discountedOrderTotal((float) $order->total, $discount);
                $paid = round((float) $payments->sum('monto'), 2);

                return [
                    'id' => $order->id_pedido,
                    'numero' => (int) $order->numero,
                    'mesa' => (int) $order->mesa,
                    'fechaCierre' => $this->utcTimestampForDisplay($order->fecha_cierre),
                    'estadoCocina' => $order->estado,
                    'total' => (int) $order->total,
                    'descuento' => $discount,
                    'totalConDescuento' => $totalAfterDiscount,
                    'totalPagado' => $paid,
                    'saldo' => round(max(0, $totalAfterDiscount - $paid), 2),
                    'metodos' => $payments->pluck('metodo_pago')->unique()->values()->all(),
                    'cobradores' => $payments->pluck('usuario')->unique()->values()->all(),
                    'pagos' => $payments->map(fn ($payment) => [
                        'metodo' => $payment->metodo_pago,
                        'monto' => (float) $payment->monto,
                        'esAbono' => (bool) $payment->es_abono,
                        'fechaPago' => $this->utcTimestampForDisplay($payment->fecha_pago),
                        'usuario' => $payment->usuario,
                    ])->all(),
                    'items' => collect($detailsByOrder->get($order->id_pedido, []))
                        ->map(fn ($item) => [
                            'nombre' => $item->nombre_plato,
                            'categoria' => $item->categoria,
                            'cantidad' => (int) $item->cantidad,
                            'precio' => (int) $item->precio_unitario,
                            'subtotal' => (float) $item->subtotal,
                        ])
                        ->all(),
                ];
            })->all(),
        ]);
    }

    public function paymentAccounts(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);

        $user = $request->user();
        $query = DB::table('Pedido')
            ->where('estado_cuenta', 'abierta')
            ->orderBy('mesa')
            ->orderByDesc('hora_entrada');

        if ($user->role->nombre === 'Mesero') {
            $query->where('usuario', $user->usuario);
        }

        $orders = $query->get();
        if ($orders->isEmpty()) {
            return response()->json(['items' => []]);
        }

        $orderIds = $orders->pluck('id_pedido')->all();
        $paymentSummary = DB::table('Pago')
            ->whereIn('id_pedido', $orderIds)
            ->select('id_pedido')
            ->selectRaw('COUNT(*) AS cantidad_pagos, COALESCE(SUM(monto), 0) AS pagado')
            ->groupBy('id_pedido')
            ->get()
            ->keyBy('id_pedido');
        $details = DB::table('Detalle_Pedido')
            ->whereIn('id_pedido', $orderIds)
            ->orderBy('id_detalle_pedido')
            ->get()
            ->groupBy('id_pedido');

        return response()->json([
            'items' => $orders->map(function ($order) use ($paymentSummary, $details) {
                $payments = $paymentSummary->get($order->id_pedido);
                $paid = round((float) ($payments->pagado ?? 0), 2);
                $discount = (float) $order->descuento;
                $totalAfterDiscount = $this->discountedOrderTotal((float) $order->total, $discount);

                return [
                    'id' => $order->id_pedido,
                    'numero' => (int) $order->numero,
                    'mesa' => (int) $order->mesa,
                    'usuario' => $order->usuario,
                    'estadoCocina' => $order->estado,
                    'horaEntrada' => $order->hora_entrada,
                    'total' => (int) $order->total,
                    'descuento' => $discount,
                    'totalConDescuento' => $totalAfterDiscount,
                    'abonos' => $paid,
                    'saldo' => round(max(0, $totalAfterDiscount - $paid), 2),
                    'cantidadPagos' => (int) ($payments->cantidad_pagos ?? 0),
                    'items' => collect($details->get($order->id_pedido, []))
                        ->map(fn ($item) => [
                            'nombre' => $item->nombre_plato,
                            'categoria' => $item->categoria,
                            'cantidad' => (int) $item->cantidad,
                            'precio' => (int) $item->precio_unitario,
                            'subtotal' => (float) $item->subtotal,
                        ])
                        ->all(),
                ];
            })->all(),
        ]);
    }

    public function storePayment(Request $request, string $pedido): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);

        $validated = $request->validate([
            'metodo_pago' => ['required', Rule::in(['efectivo', 'tarjeta'])],
            'monto' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'descuento' => ['required', 'numeric', 'between:0,100'],
        ]);
        $user = $request->user();

        $result = DB::transaction(function () use ($validated, $user, $pedido) {
            $order = DB::table('Pedido')
                ->where('id_pedido', $pedido)
                ->lockForUpdate()
                ->first();

            abort_if(!$order, 404, 'No se encontró el pedido.');
            if ($user->role->nombre === 'Mesero' && $order->usuario !== $user->usuario) {
                abort(403, 'Solo puedes cobrar tus propios pedidos.');
            }
            if ($order->estado_cuenta !== 'abierta') {
                throw ValidationException::withMessages([
                    'pedido' => 'La cuenta ya está cerrada y no admite más pagos.',
                ]);
            }

            $payments = DB::table('Pago')
                ->where('id_pedido', $pedido)
                ->selectRaw('COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS pagado')
                ->first();
            $paymentCount = (int) $payments->cantidad;
            $paid = round((float) $payments->pagado, 2);
            $storedDiscount = (float) $order->descuento;
            $requestedDiscount = (float) $validated['descuento'];

            if ($paymentCount > 0 && abs($requestedDiscount - $storedDiscount) > 0.000001) {
                throw ValidationException::withMessages([
                    'descuento' => 'El descuento queda bloqueado después del primer abono.',
                ]);
            }

            $discount = $paymentCount > 0 ? $storedDiscount : $requestedDiscount;
            $totalAfterDiscount = $this->discountedOrderTotal((float) $order->total, $discount);
            $balance = round(max(0, $totalAfterDiscount - $paid), 2);
            $received = round((float) $validated['monto'], 2);
            $method = $validated['metodo_pago'];

            if ($balance > 0 && $received <= 0) {
                throw ValidationException::withMessages([
                    'monto' => 'El monto recibido debe ser mayor a cero.',
                ]);
            }
            if ($method === 'tarjeta' && $received > $balance) {
                throw ValidationException::withMessages([
                    'monto' => 'El pago con tarjeta no puede superar el saldo pendiente.',
                ]);
            }

            $applied = min($received, $balance);
            $change = $method === 'efectivo' ? round(max(0, $received - $applied), 2) : 0;
            $closesAccount = $balance === 0 || $applied >= $balance;
            $payment = null;
            $paymentDate = now()->toDateTimeString();

            if ($paymentCount === 0 || $closesAccount) {
                $changes = ['descuento' => $discount];
                if ($closesAccount) {
                    $changes['estado_cuenta'] = 'cerrada';
                    $changes['fecha_cierre'] = $paymentDate;
                }
                DB::table('Pedido')->where('id_pedido', $pedido)->update($changes);
            }

            if ($applied > 0) {
                $isPartial = $applied < $balance;
                $paymentId = DB::table('Pago')->insertGetId([
                    'id_pedido' => $pedido,
                    'metodo_pago' => $method,
                    'monto' => $applied,
                    'es_abono' => $isPartial,
                    'fecha_pago' => $paymentDate,
                    'usuario' => $user->usuario,
                ], 'id_pago');

                $payment = [
                    'id' => (int) $paymentId,
                    'metodo' => $method,
                    'monto' => $applied,
                    'esAbono' => $isPartial,
                    'fechaPago' => $paymentDate,
                    'usuario' => $user->usuario,
                ];
            }

            return [
                'cuenta' => [
                    'id' => $pedido,
                    'numero' => (int) $order->numero,
                    'mesa' => (int) $order->mesa,
                    'estadoCocina' => $order->estado,
                    'total' => (int) $order->total,
                    'descuento' => $discount,
                    'totalConDescuento' => $totalAfterDiscount,
                    'abonos' => round($paid + $applied, 2),
                    'saldo' => round(max(0, $balance - $applied), 2),
                    'estadoCuenta' => $closesAccount ? 'cerrada' : 'abierta',
                    'fechaCierre' => $closesAccount ? $paymentDate : null,
                ],
                'pago' => $payment,
                'cambio' => $change,
                'cerrada' => $closesAccount,
                'cobrador' => $user->usuario,
            ];
        });

        return response()->json($result);
    }

    public function storeReservation(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);
        $item = DB::transaction(fn () => $this->saveReservation($request, $request->all(), null, true));

        return response()->json(['item' => $item], 201, [
            'Location' => url('/api/reservas/'.rawurlencode($item['id'])),
        ]);
    }

    public function replaceReservation(Request $request, string $reserva): JsonResponse
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);
        $item = DB::transaction(fn () => $this->saveReservation($request, $request->all(), $reserva, false, true));

        return response()->json(['item' => $item]);
    }

    public function cancelReservation(Request $request, string $reserva): Response
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);
        DB::transaction(fn () => $this->markReservationCancelled($reserva));

        return response()->noContent();
    }

    public function storeNotice(Request $request): JsonResponse
    {
        $this->requireRoles($request, ['Mesero', 'Chef']);
        $result = DB::transaction(fn () => $this->saveNotice($request->user(), $request->all(), true));
        $item = $result['item'];

        return response()->json(['item' => $item], 201, [
            'Location' => url('/api/novedades/'.rawurlencode($item['ticket'])),
        ]);
    }

    public function replaceNotice(Request $request, string $ticket): JsonResponse
    {
        $this->requireRoles($request, ['Mesero', 'Chef']);
        $payload = $request->all();
        $payload['ticket'] = $ticket;
        $result = DB::transaction(fn () => $this->saveNotice($request->user(), $payload, false, true));

        return response()->json(['item' => $result['item']]);
    }

    private function userPayload(User $user): array
    {
        $user->loadMissing('role');

        return [
            'usuario' => $user->usuario,
            'nombre' => $user->nombre,
            'rol' => $user->role->nombre,
        ];
    }

    private function resourceData(User $user, string $resource): array
    {
        $allowedRoles = match ($resource) {
            'menu' => ['Administrador', 'Mesero'],
            'pedidos' => ['Administrador', 'Mesero', 'Chef'],
            'reservas' => ['Administrador', 'Mesero'],
            'novedades' => ['Mesero', 'Chef'],
            default => abort(404, 'Recurso no encontrado.'),
        };
        abort_unless(in_array($user->role->nombre, $allowedRoles, true), 403);

        return match ($resource) {
            'menu' => $this->menuData(),
            'pedidos' => $this->orderData($user),
            'reservas' => $this->reservationData(),
            'novedades' => $this->noticeData(),
            default => abort(404, 'Recurso no encontrado.'),
        };
    }

    private function menuData(): array
    {
        return DB::table('Producto')
            ->where('activo', true)
            ->orderByRaw(
                "CASE categoria WHEN 'Entradas' THEN 1 WHEN 'Platos fuertes' THEN 2
                WHEN 'Bebidas' THEN 3 WHEN 'Postres' THEN 4 ELSE 5 END"
            )
            ->orderBy('nombre')
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id_producto,
                'categoria' => $product->categoria,
                'nombre' => $product->nombre,
                'descripcion' => $product->descripcion,
                'precio' => (int) $product->precio,
            ])
            ->all();
    }

    private function orderData(User $user): array
    {
        $query = DB::table('Pedido')->orderByDesc('hora_entrada')->orderByDesc('numero');
        if ($user->role->nombre === 'Mesero') {
            $query->where('usuario', $user->usuario);
        }

        return $query->get()->map(function ($order) {
            $items = DB::table('Detalle_Pedido')
                ->where('id_pedido', $order->id_pedido)
                ->orderBy('id_detalle_pedido')
                ->get()
                ->map(fn ($item) => [
                    'platoId' => $item->plato_id,
                    'nombre' => $item->nombre_plato,
                    'categoria' => $item->categoria,
                    'precio' => (int) $item->precio_unitario,
                    'cantidad' => (int) $item->cantidad,
                ])
                ->all();

            return [
                'id' => $order->id_pedido,
                'numero' => (int) $order->numero,
                'mesa' => (int) $order->mesa,
                'usuario' => $order->usuario,
                'estado' => $order->estado,
                'estadoCuenta' => $order->estado_cuenta,
                'descuento' => (float) $order->descuento,
                'horaEntrada' => $order->hora_entrada,
                'horaFinalizacion' => $order->hora_finalizacion,
                'actualizadoEn' => $order->actualizado_en,
                'items' => $items,
                'total' => (int) $order->total,
            ];
        })->all();
    }

    private function reservationData(): array
    {
        return DB::table('Reserva')
            ->join('Mesa', 'Reserva.mesa', '=', 'Mesa.numero')
            ->orderBy('fecha')
            ->orderBy('hora')
            ->get([
                'Reserva.*',
                'Mesa.capacidad as capacidad_mesa',
            ])
            ->map(fn ($reservation) => [
                'id' => $reservation->id_reserva,
                'nombre' => $reservation->nombre,
                'fecha' => $reservation->fecha,
                'hora' => substr($reservation->hora, 0, 5),
                'personas' => (int) $reservation->personas,
                'mesa' => (int) $reservation->mesa,
                'capacidadMesa' => (int) $reservation->capacidad_mesa,
                'duracionMinutos' => (int) $reservation->duracion_minutos,
                'estado' => $reservation->estado,
                'usuario' => $reservation->usuario,
                'creadaEn' => $reservation->creada_en,
                'actualizadaEn' => $reservation->actualizada_en,
                'canceladaEn' => $reservation->cancelada_en,
            ])
            ->all();
    }

    private function noticeData(): array
    {
        return DB::table('Novedad')->orderByDesc('fecha_hora')->get()->map(fn ($notice) => [
            'ticket' => $notice->ticket,
            'tipo' => $notice->tipo,
            'motivo' => $notice->motivo,
            'descripcion' => $notice->descripcion,
            'prioridad' => $notice->prioridad,
            'estado' => $notice->estado,
            'usuario' => $notice->usuario,
            'rol' => $notice->rol_registro,
            'fechaHora' => $notice->fecha_hora,
            'actualizadaEn' => $notice->actualizada_en,
            'estadoActualizadoEn' => $notice->estado_actualizado_en,
        ])->all();
    }

    private function saveMenuProduct(array $item, bool $requireAllFields = false, bool $createOnly = false): array
    {
        $existing = DB::table('Producto')->where('id_producto', $item['id'] ?? '')->first();
        abort_if($createOnly && $existing, 409, 'El producto ya existe.');

        $rules = [
            'id' => ['required', 'string', 'max:100'],
            'nombre' => ['required', 'string', 'max:80'],
            'descripcion' => ['required', 'string', 'max:240'],
        ];
        if (!$existing || $requireAllFields) {
            $rules += [
                'categoria' => ['required', Rule::in(self::CATEGORIES)],
                'precio' => ['required', 'integer', 'min:1', 'max:999999999999'],
            ];
        }
        $validated = Validator::make($item, $rules)->validate();

        if ($existing) {
            $changes = [
                'nombre' => $validated['nombre'],
                'descripcion' => $validated['descripcion'],
                'actualizado_en' => now(),
            ];
            if (array_key_exists('categoria', $validated)) {
                $changes['categoria'] = $validated['categoria'];
                $changes['precio'] = $validated['precio'];
            }
            DB::table('Producto')->where('id_producto', $validated['id'])->update($changes);
            $category = $validated['categoria'] ?? $existing->categoria;
            $price = $validated['precio'] ?? $existing->precio;
            $active = (bool) $existing->activo;
        } else {
            $category = $validated['categoria'];
            $price = $validated['precio'];
            $active = true;
            DB::table('Producto')->insert([
                'id_producto' => $validated['id'],
                'categoria' => $category,
                'nombre' => $validated['nombre'],
                'descripcion' => $validated['descripcion'],
                'precio' => $price,
                'activo' => true,
                'creado_en' => now(),
                'actualizado_en' => now(),
            ]);
        }

        return [
            'id' => $validated['id'],
            'categoria' => $category,
            'nombre' => $validated['nombre'],
            'descripcion' => $validated['descripcion'],
            'precio' => (int) $price,
            'activo' => $active,
        ];
    }

    private function setProductActive(string $producto, bool $active): array
    {
        $product = DB::table('Producto')->where('id_producto', $producto)->first();
        abort_if(!$product, 404, 'Producto no encontrado.');

        DB::table('Producto')->where('id_producto', $producto)->update([
            'activo' => $active,
            'actualizado_en' => now(),
        ]);

        return [
            'id' => $product->id_producto,
            'categoria' => $product->categoria,
            'nombre' => $product->nombre,
            'descripcion' => $product->descripcion,
            'precio' => (int) $product->precio,
            'activo' => $active,
        ];
    }

    private function syncMenu(Request $request, array $payload): array
    {
        $this->requireRoles($request, ['Administrador']);
        if ($payload['delete']) {
            throw ValidationException::withMessages([
                'delete' => 'La carta no permite eliminar platos.',
            ]);
        }

        foreach ($payload['upsert'] as $item) {
            $this->saveMenuProduct($item);
        }

        return [];
    }

    private function validateOrderPayload(array $item): array
    {
        return Validator::make($item, [
            'id' => ['required', 'string', 'max:100'],
            'mesa' => ['required', 'integer', 'between:1,10'],
            'estado' => ['required', Rule::in(['En cocina', 'Listo'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.platoId' => ['required', 'string', 'max:100'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000'],
        ])->validate();
    }

    private function applyOrderUpsert(
        User $user,
        array $item,
        bool $mustCreate = false,
        bool $mustUpdate = false
    ): array {
        $validated = $this->validateOrderPayload($item);
        $role = $user->role->nombre;
        $current = DB::table('Pedido')
            ->where('id_pedido', $validated['id'])
            ->lockForUpdate()
            ->first();

        abort_if($mustCreate && $current, 409, 'El pedido ya existe.');
        abort_if($mustUpdate && !$current, 404, 'Pedido no encontrado.');

        if (!$current) {
            if (!in_array($role, ['Administrador', 'Mesero'], true)
                || $validated['estado'] !== 'En cocina') {
                abort(403, 'No puedes crear pedidos desde esta pantalla.');
            }
            $this->storeNewOrder($validated, $user);

            return [
                'id' => $validated['id'],
                'mesa' => $validated['mesa'],
                'estado' => 'En cocina',
                'usuario' => $user->usuario,
            ];
        }

        if ($current->estado === 'Listo') {
            throw ValidationException::withMessages([
                'estado' => 'Un pedido listo ya no se puede modificar.',
            ]);
        }

        if ($validated['estado'] === 'Listo') {
            if (!in_array($role, ['Administrador', 'Chef'], true)) {
                abort(403, 'Solo cocina puede marcar un pedido como listo.');
            }
            DB::table('Pedido')->where('id_pedido', $current->id_pedido)->update([
                'estado' => 'Listo',
                'hora_finalizacion' => now(),
            ]);

            return [
                'id' => $current->id_pedido,
                'mesa' => (int) $current->mesa,
                'estado' => 'Listo',
                'usuario' => $current->usuario,
            ];
        }

        if ($current->estado_cuenta === 'cerrada') {
            throw ValidationException::withMessages([
                'id' => 'No se pueden agregar ni modificar productos en una cuenta cerrada.',
            ]);
        }

        if (!in_array($role, ['Administrador', 'Mesero'], true)
            || $current->usuario !== $user->usuario) {
            abort(403, 'Solo puedes editar tus propios pedidos.');
        }

        $this->replaceOrderItems($current, $validated);
        DB::table('Pedido')->where('id_pedido', $current->id_pedido)->update([
            'mesa' => $validated['mesa'],
            'total' => $this->orderTotal($current->id_pedido),
            'actualizado_en' => now(),
        ]);

        return [
            'id' => $current->id_pedido,
            'mesa' => $validated['mesa'],
            'estado' => 'En cocina',
            'usuario' => $current->usuario,
        ];
    }

    private function syncOrders(Request $request, array $payload): array
    {
        $user = $request->user();
        if (!in_array($user->role->nombre, ['Administrador', 'Mesero', 'Chef'], true)) {
            abort(403);
        }
        if ($payload['delete']) {
            throw ValidationException::withMessages([
                'delete' => 'Los pedidos no se eliminan desde la aplicación.',
            ]);
        }

        DB::transaction(function () use ($payload, $user) {
            foreach ($payload['upsert'] as $item) {
                $this->applyOrderUpsert($user, $item);
            }
        });

        return [];
    }

    private function storeNewOrder(array $order, User $user): void
    {
        $id = $order['id'];
        $items = $this->validatedOrderItems($order['items'], []);
        $total = array_sum(array_map(
            fn ($item) => $item['precio_unitario'] * $item['cantidad'],
            $items
        ));

        DB::table('Pedido')->insert([
            'id_pedido' => $id,
            'numero' => $this->nextOrderNumber(),
            'mesa' => $order['mesa'],
            'usuario' => $user->usuario,
            'estado' => 'En cocina',
            'hora_entrada' => now(),
            'total' => $total,
        ]);
        DB::table('Detalle_Pedido')->insert(array_map(
            fn ($item) => array_merge($item, ['id_pedido' => $id]),
            $items
        ));
    }

    private function replaceOrderItems(object $current, array $order): void
    {
        $previousItems = DB::table('Detalle_Pedido')
            ->where('id_pedido', $current->id_pedido)
            ->get()
            ->keyBy('plato_id')
            ->all();
        $items = $this->validatedOrderItems($order['items'], $previousItems);

        DB::table('Detalle_Pedido')->where('id_pedido', $current->id_pedido)->delete();
        DB::table('Detalle_Pedido')->insert(array_map(
            fn ($item) => array_merge($item, ['id_pedido' => $current->id_pedido]),
            $items
        ));
    }

    private function validatedOrderItems(array $items, array $previousItems): array
    {
        $validated = [];
        foreach ($items as $item) {
            $productId = $item['platoId'];
            $previous = $previousItems[$productId] ?? null;

            if ($previous) {
                $product = [
                    'plato_id' => $previous->plato_id,
                    'nombre_plato' => $previous->nombre_plato,
                    'categoria' => $previous->categoria,
                    'precio_unitario' => (int) $previous->precio_unitario,
                ];
            } else {
                $product = DB::table('Producto')
                    ->where('id_producto', $productId)
                    ->where('activo', true)
                    ->first();
                if (!$product) {
                    throw ValidationException::withMessages([
                        'items' => 'Uno de los platos ya no está disponible en la carta.',
                    ]);
                }
                $product = [
                    'plato_id' => $product->id_producto,
                    'nombre_plato' => $product->nombre,
                    'categoria' => $product->categoria,
                    'precio_unitario' => (int) $product->precio,
                ];
            }

            $validated[] = $product + ['cantidad' => $item['cantidad']];
        }

        return $validated;
    }

    private function orderTotal(string $orderId): int
    {
        return (int) DB::table('Detalle_Pedido')
            ->where('id_pedido', $orderId)
            ->sum(DB::raw('cantidad * precio_unitario'));
    }

    private function discountedOrderTotal(float $total, float $discount): float
    {
        return round($total * (1 - $discount / 100), 0, PHP_ROUND_HALF_UP);
    }

    private function dashboardSalesSummaries(): array
    {
        $today = CarbonImmutable::now(self::REPORT_TIMEZONE)->startOfDay();
        $todayDate = $today->toDateString();
        $weekStart = $today->startOfWeek(1);
        $monthStart = $today->startOfMonth();
        $closedRange = DB::table('Pedido')
            ->where('estado_cuenta', 'cerrada')
            ->whereNotNull('fecha_cierre')
            ->selectRaw('MIN(fecha_cierre) AS fecha_minima, MAX(fecha_cierre) AS fecha_maxima')
            ->first();
        $totalStart = $closedRange->fecha_minima
            ? CarbonImmutable::parse($closedRange->fecha_minima, 'UTC')
                ->setTimezone(self::REPORT_TIMEZONE)
                ->toDateString()
            : $todayDate;
        $totalEnd = $closedRange->fecha_maxima
            ? CarbonImmutable::parse($closedRange->fecha_maxima, 'UTC')
                ->setTimezone(self::REPORT_TIMEZONE)
                ->toDateString()
            : $todayDate;
        $periods = [
            'hoy' => [$todayDate, $todayDate],
            'semana' => [$weekStart->toDateString(), $weekStart->addDays(6)->toDateString()],
            'mes' => [$monthStart->toDateString(), $monthStart->endOfMonth()->toDateString()],
            'totales' => [$totalStart, $totalEnd],
        ];
        $summaries = [];

        foreach ($periods as $period => [$startDate, $endDate]) {
            $summaries[$period] = $this->salesSummaryForRange($startDate, $endDate) + [
                'fechaDesde' => $startDate,
                'fechaHasta' => $endDate,
            ];
        }

        return $summaries;
    }

    private function salesSummaryForRange(string $startDate, string $endDate): array
    {
        $orders = $this->closedSalesOrders($startDate, $endDate)->get();
        $paymentsByOrder = $this->paymentsByOrder($orders->pluck('id_pedido')->all());

        return $this->summarizeSales($orders, $paymentsByOrder);
    }

    private function closedSalesOrders(string $startDate, string $endDate)
    {
        [$startUtc, $endUtc] = $this->utcDateBounds($startDate, $endDate);

        return DB::table('Pedido')
            ->where('estado_cuenta', 'cerrada')
            ->whereNotNull('fecha_cierre')
            ->where('fecha_cierre', '>=', $startUtc)
            ->where('fecha_cierre', '<', $endUtc);
    }

    private function paymentsByOrder(array $orderIds)
    {
        if (!$orderIds) {
            return collect();
        }

        return DB::table('Pago')
            ->whereIn('id_pedido', $orderIds)
            ->orderBy('fecha_pago')
            ->orderBy('id_pago')
            ->get()
            ->groupBy('id_pedido');
    }

    private function summarizeSales($orders, $paymentsByOrder, ?string $paymentUsername = null): array
    {
        $payments = $paymentsByOrder->flatten(1)->filter(function ($payment) use ($paymentUsername) {
            return $paymentUsername === null || $payment->usuario === $paymentUsername;
        });

        return [
            'totalVendido' => round((float) $payments->sum('monto'), 2),
            'cuentasCerradas' => $orders->count(),
            'efectivo' => round((float) $payments->where('metodo_pago', 'efectivo')->sum('monto'), 2),
            'tarjeta' => round((float) $payments->where('metodo_pago', 'tarjeta')->sum('monto'), 2),
        ];
    }

    private function utcDateBounds(string $startDate, string $endDate): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $startDate, self::REPORT_TIMEZONE)
            ->setTimezone('UTC');
        $endExclusive = CarbonImmutable::createFromFormat('!Y-m-d', $endDate, self::REPORT_TIMEZONE)
            ->addDay()
            ->setTimezone('UTC');

        return [
            $start->format('Y-m-d H:i:s'),
            $endExclusive->format('Y-m-d H:i:s'),
        ];
    }

    private function utcTimestampForDisplay(?string $timestamp): ?string
    {
        return $timestamp
            ? CarbonImmutable::parse($timestamp, 'UTC')->utc()->toIso8601String()
            : null;
    }

    private function reservationStateValues(string $state, ?object $current): array
    {
        return [
            'estado' => $state,
            'actualizada_en' => $current ? now() : null,
            'cancelada_en' => $state === 'Cancelada'
                ? ($current?->cancelada_en ?? now())
                : null,
        ];
    }

    private function saveReservation(
        Request $request,
        array $item,
        ?string $resourceId = null,
        bool $mustCreate = false,
        bool $mustUpdate = false
    ): array {
        if ($resourceId !== null) {
            $item['id'] = $resourceId;
        }
        $validated = Validator::make($item, [
            'id' => ['required', 'string', 'max:100'],
            'nombre' => ['required', 'string', 'max:80'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', Rule::in(self::TIME_SLOTS)],
            'personas' => ['required', 'integer', 'between:1,12'],
            'mesa' => ['required', 'integer', 'between:1,10'],
            'estado' => ['required', Rule::in(['Confirmada', 'Cancelada'])],
        ])->validate();

        $current = DB::table('Reserva')
            ->where('id_reserva', $validated['id'])
            ->lockForUpdate()
            ->first();
        abort_if($mustCreate && $current, 409, 'La reserva ya existe.');
        abort_if($mustUpdate && !$current, 404, 'Reserva no encontrada.');

        $capacity = DB::table('Mesa')->where('numero', $validated['mesa'])->value('capacidad');
        if (!$capacity || $validated['personas'] > $capacity) {
            throw ValidationException::withMessages([
                'personas' => 'La mesa no tiene capacidad para ese grupo.',
            ]);
        }

        if ($validated['estado'] === 'Confirmada') {
            $conflict = DB::table('Reserva')
                ->where('mesa', $validated['mesa'])
                ->where('fecha', $validated['fecha'])
                ->where('hora', $validated['hora'])
                ->where('estado', 'Confirmada')
                ->when($current, fn ($query) => $query->where('id_reserva', '<>', $current->id_reserva))
                ->exists();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'hora' => 'La mesa ya está reservada en ese horario.',
                ]);
            }
        }

        $values = [
            'nombre' => $validated['nombre'],
            'fecha' => $validated['fecha'],
            'hora' => $validated['hora'].':00',
            'personas' => $validated['personas'],
            'mesa' => $validated['mesa'],
            'duracion_minutos' => 120,
            'usuario' => $current?->usuario ?? $request->user()->usuario,
        ] + $this->reservationStateValues($validated['estado'], $current);

        if ($current) {
            DB::table('Reserva')->where('id_reserva', $current->id_reserva)->update($values);
        } else {
            DB::table('Reserva')->insert($values + [
                'id_reserva' => $validated['id'],
                'creada_en' => now(),
            ]);
        }

        return [
            'id' => $validated['id'],
            'nombre' => $validated['nombre'],
            'fecha' => $validated['fecha'],
            'hora' => $validated['hora'],
            'personas' => $validated['personas'],
            'mesa' => $validated['mesa'],
            'estado' => $validated['estado'],
        ];
    }

    private function markReservationCancelled(string $id): void
    {
        $current = DB::table('Reserva')
            ->where('id_reserva', $id)
            ->lockForUpdate()
            ->first();
        abort_if(!$current, 404, 'Reserva no encontrada.');

        if ($current->estado !== 'Cancelada') {
            DB::table('Reserva')->where('id_reserva', $id)->update(
                $this->reservationStateValues('Cancelada', $current)
            );
        }
    }

    private function syncReservations(Request $request, array $payload): array
    {
        $this->requireRoles($request, ['Administrador', 'Mesero']);

        DB::transaction(function () use ($request, $payload) {
            foreach ($payload['delete'] as $id) {
                DB::table('Reserva')->where('id_reserva', $id)->delete();
            }

            foreach ($payload['upsert'] as $item) {
                $this->saveReservation($request, $item);
            }
        });

        return [];
    }

    private function validateNoticePayload(array $item, bool $ticketRequired = true): array
    {
        $validated = Validator::make($item, [
            'ticket' => $ticketRequired
                ? ['required', 'regex:/^NOV-\d{3,}$/', 'max:20']
                : ['sometimes', 'nullable', 'regex:/^NOV-\d{3,}$/', 'max:20'],
            'tipo' => ['required', Rule::in(array_keys(self::TICKET_MOTIVES))],
            'motivo' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'prioridad' => ['required', Rule::in(['Alta', 'Media', 'Baja'])],
            'estado' => ['required', Rule::in(['Abierta', 'En gestión', 'Resuelta'])],
        ])->validate();

        if (!in_array($validated['motivo'], self::TICKET_MOTIVES[$validated['tipo']], true)) {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo no corresponde al tipo de novedad.',
            ]);
        }

        return $validated;
    }

    private function saveNotice(
        User $user,
        array $item,
        bool $mustCreate = false,
        bool $mustUpdate = false
    ): array {
        $validated = $this->validateNoticePayload($item, !$mustCreate);
        $current = isset($validated['ticket'])
            ? DB::table('Novedad')->where('ticket', $validated['ticket'])->lockForUpdate()->first()
            : null;
        abort_if($mustCreate && $current, 409, 'La novedad ya existe.');
        abort_if($mustUpdate && !$current, 404, 'Novedad no encontrada.');

        $role = $user->role->nombre;
        if (!$current) {
            $originalTicket = $validated['ticket'] ?? null;
            $validated['ticket'] = $this->nextTicketCode();
            DB::table('Novedad')->insert([
                'ticket' => $validated['ticket'],
                'tipo' => $validated['tipo'],
                'motivo' => $validated['motivo'],
                'descripcion' => $validated['descripcion'] ?? '',
                'prioridad' => $validated['prioridad'],
                'estado' => 'Abierta',
                'usuario' => $user->usuario,
                'rol_registro' => $role,
                'fecha_hora' => now(),
            ]);

            return [
                'item' => [
                    'ticket' => $validated['ticket'],
                    'tipo' => $validated['tipo'],
                    'motivo' => $validated['motivo'],
                    'descripcion' => $validated['descripcion'] ?? '',
                    'prioridad' => $validated['prioridad'],
                    'estado' => 'Abierta',
                    'usuario' => $user->usuario,
                    'rol' => $role,
                ],
                'mappings' => $originalTicket === null ? [] : [$originalTicket => $validated['ticket']],
            ];
        }

        DB::table('Novedad')->where('ticket', $validated['ticket'])->update([
            'tipo' => $validated['tipo'],
            'motivo' => $validated['motivo'],
            'descripcion' => $validated['descripcion'] ?? '',
            'prioridad' => $validated['prioridad'],
            'estado' => $validated['estado'],
            'actualizada_en' => now(),
            'estado_actualizado_en' => $current->estado === $validated['estado']
                ? $current->estado_actualizado_en
                : now(),
        ]);

        return [
            'item' => [
                'ticket' => $validated['ticket'],
                'tipo' => $validated['tipo'],
                'motivo' => $validated['motivo'],
                'descripcion' => $validated['descripcion'] ?? '',
                'prioridad' => $validated['prioridad'],
                'estado' => $validated['estado'],
                'usuario' => $current->usuario,
                'rol' => $current->rol_registro,
            ],
            'mappings' => [],
        ];
    }

    private function syncNotices(Request $request, array $payload): array
    {
        $user = $request->user();
        $this->requireRoles($request, ['Mesero', 'Chef']);
        if ($payload['delete']) {
            throw ValidationException::withMessages([
                'delete' => 'Los tickets se conservan para su seguimiento.',
            ]);
        }

        return DB::transaction(function () use ($payload, $user) {
            $mappings = [];
            foreach ($payload['upsert'] as $item) {
                $result = $this->saveNotice($user, $item);
                $mappings = array_merge($mappings, $result['mappings']);
            }

            return $mappings;
        });
    }

    private function nextTicketCode(): string
    {
        $sequence = DB::table('Secuencia')->where('nombre', 'ticket')->lockForUpdate()->first();
        if (!$sequence) {
            DB::table('Secuencia')->insertOrIgnore(['nombre' => 'ticket', 'valor' => 0]);
            $sequence = DB::table('Secuencia')->where('nombre', 'ticket')->lockForUpdate()->first();
        }

        $highestStored = (int) DB::table('Novedad')
            ->selectRaw("COALESCE(MAX(CAST(SUBSTRING(ticket, 5) AS UNSIGNED)), 0) AS max_ticket")
            ->value('max_ticket');
        $number = max((int) $sequence->valor, $highestStored) + 1;
        DB::table('Secuencia')->where('nombre', 'ticket')->update(['valor' => $number]);

        return 'NOV-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    private function nextOrderNumber(): int
    {
        $sequence = DB::table('Secuencia')->where('nombre', 'pedido')->lockForUpdate()->first();
        if (!$sequence) {
            DB::table('Secuencia')->insertOrIgnore(['nombre' => 'pedido', 'valor' => 0]);
            $sequence = DB::table('Secuencia')->where('nombre', 'pedido')->lockForUpdate()->first();
        }

        $number = max(
            (int) $sequence->valor,
            (int) DB::table('Pedido')->max('numero')
        ) + 1;
        DB::table('Secuencia')->where('nombre', 'pedido')->update(['valor' => $number]);

        return $number;
    }

    private function requireRoles(Request $request, array $roles): void
    {
        abort_unless(in_array($request->user()->role->nombre, $roles, true), 403);
    }
}
