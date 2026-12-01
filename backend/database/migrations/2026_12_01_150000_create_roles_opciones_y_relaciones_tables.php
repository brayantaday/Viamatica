<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 50)->unique();
            $table->string('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('opciones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('ruta', 150)->nullable()->unique();
            $table->string('icono', 80)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->foreignId('opcion_padre_id')->nullable()
                ->constrained('opciones')->nullOnDelete();
            $table->timestamps();
            $table->index(['opcion_padre_id', 'orden']);
        });

        Schema::create('rol_usuario', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['rol_id', 'usuario_id']);
            $table->index('usuario_id');
        });

        Schema::create('opcion_rol', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('opcion_id')->constrained('opciones')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['rol_id', 'opcion_id']);
            $table->index('opcion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opcion_rol');
        Schema::dropIfExists('rol_usuario');
        Schema::dropIfExists('opciones');
        Schema::dropIfExists('roles');
    }
};
