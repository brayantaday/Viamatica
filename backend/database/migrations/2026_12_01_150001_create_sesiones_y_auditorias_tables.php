<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->text('agente_usuario')->nullable();
            $table->timestamp('ultima_actividad')->nullable()->index();
            $table->timestamp('expira_en')->index();
            $table->timestamp('revocada_en')->nullable()->index();
            $table->timestamps();
            $table->index(['usuario_id', 'revocada_en']);
        });

        Schema::create('eventos_autenticacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()
                ->constrained('usuarios')->nullOnDelete();
            $table->string('correo_intentado', 120)->nullable()->index();
            $table->string('tipo', 40);
            $table->string('resultado', 20);
            $table->string('ip', 45)->nullable();
            $table->text('agente_usuario')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tipo', 'created_at']);
        });

        Schema::create('auditorias_acciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()
                ->constrained('usuarios')->nullOnDelete();
            $table->string('accion', 80);
            $table->string('recurso', 80);
            $table->string('recurso_id', 80)->nullable();
            $table->json('cambios')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('agente_usuario')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['recurso', 'recurso_id']);
            $table->index(['usuario_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias_acciones');
        Schema::dropIfExists('eventos_autenticacion');
        Schema::dropIfExists('sesiones');
    }
};
