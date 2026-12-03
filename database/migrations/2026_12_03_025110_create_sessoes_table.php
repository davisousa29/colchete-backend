<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada login ativo de um usuário (um aparelho/navegador). Base do limite de dispositivos.
        Schema::create('sessoes', function (Blueprint $table) {
            $table->uuid('id')->primary();                 // vai no token como "sid"
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('plataforma', 20);              // ios, android ou web
            $table->string('dispositivo', 100)->nullable(); // ex.: "iPhone 15", "Chrome no macOS"
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('ultimo_acesso_em');
            $table->timestamp('encerrada_em')->nullable();
            $table->string('motivo_encerramento', 30)->nullable(); // logout, substituida, desconectada, expirada
            $table->timestamps();

            $table->index(['user_id', 'encerrada_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes');
    }
};
