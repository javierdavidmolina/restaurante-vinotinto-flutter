<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Pedido', function (Blueprint $table) {
            $table->string('estado_cuenta')->default('abierta');
            $table->double('descuento')->default(0);
            $table->string('fecha_cierre')->nullable();
        });

        Schema::create('Pago', function (Blueprint $table) {
            $table->bigIncrements('id_pago');
            $table->string('id_pedido', 100);
            $table->string('metodo_pago');
            $table->double('monto');
            $table->boolean('es_abono')->default(false);
            $table->string('fecha_pago');
            $table->string('usuario');
            $table->foreign('id_pedido')->references('id_pedido')->on('Pedido');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('Pago');

        Schema::table('Pedido', function (Blueprint $table) {
            $table->dropColumn(['estado_cuenta', 'descuento', 'fecha_cierre']);
        });
    }
};
