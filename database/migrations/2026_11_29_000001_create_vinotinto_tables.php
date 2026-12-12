<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('Rol', function (Blueprint $table) {
            $table->increments('id_rol');
            $table->string('nombre', 30)->unique();
        });

        Schema::create('Usuario', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('usuario', 40)->unique();
            $table->unsignedInteger('id_rol');
            $table->string('nombre', 80);
            $table->string('password_hash');
            $table->boolean('activo')->default(true);
            $table->dateTime('creado_en')->useCurrent();
            $table->foreign('id_rol')->references('id_rol')->on('Rol');
        });

        Schema::create('Mesa', function (Blueprint $table) {
            $table->unsignedTinyInteger('numero')->primary();
            $table->unsignedTinyInteger('capacidad');
        });

        Schema::create('Producto', function (Blueprint $table) {
            $table->string('id_producto', 100)->primary();
            $table->string('categoria', 40);
            $table->string('nombre', 80);
            $table->string('descripcion', 240);
            $table->decimal('precio', 12, 0)->unsigned();
            $table->boolean('activo')->default(true);
            $table->dateTime('creado_en')->useCurrent();
            $table->dateTime('actualizado_en')->useCurrent();
        });

        Schema::create('Pedido', function (Blueprint $table) {
            $table->string('id_pedido', 100)->primary();
            $table->unsignedBigInteger('numero')->unique();
            $table->unsignedTinyInteger('mesa');
            $table->string('usuario', 40);
            $table->enum('estado', ['En cocina', 'Listo'])->default('En cocina');
            $table->dateTime('hora_entrada')->useCurrent();
            $table->dateTime('hora_finalizacion')->nullable();
            $table->dateTime('actualizado_en')->nullable();
            $table->decimal('total', 12, 0)->unsigned()->default(0);
            $table->foreign('mesa')->references('numero')->on('Mesa');
            $table->foreign('usuario')->references('usuario')->on('Usuario');
            $table->index(['estado', 'hora_entrada']);
            $table->index(['usuario', 'hora_entrada']);
        });

        Schema::create('Detalle_Pedido', function (Blueprint $table) {
            $table->bigIncrements('id_detalle_pedido');
            $table->string('id_pedido', 100);
            $table->string('plato_id', 100)->nullable();
            $table->string('nombre_plato', 80);
            $table->string('categoria', 40);
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_unitario', 12, 0)->unsigned();
            $table->decimal('subtotal', 22, 0)->unsigned()->storedAs('cantidad * precio_unitario');
            $table->foreign('id_pedido')->references('id_pedido')->on('Pedido')->cascadeOnDelete();
            $table->foreign('plato_id')->references('id_producto')->on('Producto')->nullOnDelete();
            $table->index('id_pedido');
        });

        Schema::create('Reserva', function (Blueprint $table) {
            $table->string('id_reserva', 100)->primary();
            $table->string('nombre', 80);
            $table->date('fecha');
            $table->time('hora');
            $table->unsignedTinyInteger('personas');
            $table->unsignedTinyInteger('mesa');
            $table->unsignedSmallInteger('duracion_minutos')->default(120);
            $table->enum('estado', ['Confirmada', 'Cancelada'])->default('Confirmada');
            $table->string('usuario', 40);
            $table->dateTime('creada_en')->useCurrent();
            $table->dateTime('actualizada_en')->nullable();
            $table->dateTime('cancelada_en')->nullable();
            $table->foreign('mesa')->references('numero')->on('Mesa');
            $table->foreign('usuario')->references('usuario')->on('Usuario');
            $table->index(['fecha', 'estado']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE Reserva
                ADD COLUMN fecha_hora_activa DATETIME
                GENERATED ALWAYS AS (
                    CASE WHEN estado = 'Confirmada' THEN TIMESTAMP(fecha, hora) ELSE NULL END
                ) STORED"
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_reserva_mesa_horario ON Reserva (mesa, fecha_hora_activa)'
            );
        }

        Schema::create('Novedad', function (Blueprint $table) {
            $table->string('ticket', 20)->primary();
            $table->enum('tipo', ['Interna', 'De cliente']);
            $table->string('motivo', 120);
            $table->string('descripcion', 1000)->nullable();
            $table->enum('prioridad', ['Alta', 'Media', 'Baja']);
            $table->enum('estado', ['Abierta', 'En gestión', 'Resuelta'])->default('Abierta');
            $table->string('usuario', 40);
            $table->enum('rol_registro', ['Mesero', 'Chef']);
            $table->dateTime('fecha_hora')->useCurrent();
            $table->dateTime('actualizada_en')->nullable();
            $table->dateTime('estado_actualizado_en')->nullable();
            $table->foreign('usuario')->references('usuario')->on('Usuario');
            $table->index(['estado', 'fecha_hora']);
            $table->index(['tipo', 'estado']);
        });

        Schema::create('Secuencia', function (Blueprint $table) {
            $table->string('nombre', 20)->primary();
            $table->unsignedBigInteger('valor')->default(0);
        });

        DB::table('Secuencia')->insert([
            ['nombre' => 'pedido', 'valor' => 0],
            ['nombre' => 'ticket', 'valor' => 0],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('Secuencia');
        Schema::dropIfExists('Novedad');
        Schema::dropIfExists('Reserva');
        Schema::dropIfExists('Detalle_Pedido');
        Schema::dropIfExists('Pedido');
        Schema::dropIfExists('Producto');
        Schema::dropIfExists('Mesa');
        Schema::dropIfExists('Usuario');
        Schema::dropIfExists('Rol');
    }
};
