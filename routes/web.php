<?php

use App\Http\Controllers\VinotintoApiController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/index.html');
Route::view('/index.html', 'index');
Route::view('/dashboard.html', 'dashboard');
Route::view('/cocina.html', 'cocina');
Route::view('/historial.html', 'historial');
Route::view('/menu.html', 'menu');
Route::view('/novedades.html', 'novedades');
Route::view('/pagos.html', 'pagos');
Route::view('/pedidos.html', 'pedidos');
Route::view('/reservas.html', 'reservas');
Route::view('/404.html', 'errors.404');
Route::view('/500.html', 'errors.500');

Route::get('/api/session', [VinotintoApiController::class, 'session']);
Route::post('/api/login', [VinotintoApiController::class, 'login']);

Route::middleware('auth')->prefix('api')->group(function () {
    Route::post('/logout', [VinotintoApiController::class, 'logout']);
    Route::get('/cuentas', [VinotintoApiController::class, 'paymentAccounts']);
    Route::get('/productos', [VinotintoApiController::class, 'adminProducts']);
    Route::post('/productos', [VinotintoApiController::class, 'storeProduct']);
    Route::put('/productos/{producto}', [VinotintoApiController::class, 'replaceProduct']);
    Route::delete('/productos/{producto}', [VinotintoApiController::class, 'deactivateProduct']);
    Route::patch('/productos/{producto}/estado', [VinotintoApiController::class, 'updateProductStatus']);
    Route::get('/pedidos', [VinotintoApiController::class, 'orders']);
    Route::post('/pedidos', [VinotintoApiController::class, 'storeOrder']);
    Route::put('/pedidos/{pedido}', [VinotintoApiController::class, 'replaceOrder']);
    Route::get('/historial', [VinotintoApiController::class, 'salesHistory']);
    Route::get('/pagos', [VinotintoApiController::class, 'paymentAccounts']);
    Route::get('/reservas', [VinotintoApiController::class, 'reservations']);
    Route::post('/reservas', [VinotintoApiController::class, 'storeReservation']);
    Route::put('/reservas/{reserva}', [VinotintoApiController::class, 'replaceReservation']);
    Route::delete('/reservas/{reserva}', [VinotintoApiController::class, 'cancelReservation']);
    Route::get('/novedades', [VinotintoApiController::class, 'notices']);
    Route::post('/novedades', [VinotintoApiController::class, 'storeNotice']);
    Route::put('/novedades/{ticket}', [VinotintoApiController::class, 'replaceNotice']);
    Route::post('/pedidos/{pedido}/pagos', [VinotintoApiController::class, 'storePayment']);
    Route::get('/data/{resource}', [VinotintoApiController::class, 'data'])
        ->whereIn('resource', ['menu', 'pedidos', 'reservas', 'novedades']);
    Route::put('/data/{resource}', [VinotintoApiController::class, 'sync'])
        ->whereIn('resource', ['menu', 'pedidos', 'reservas', 'novedades']);
    Route::get('/dashboard', [VinotintoApiController::class, 'dashboard']);
});
