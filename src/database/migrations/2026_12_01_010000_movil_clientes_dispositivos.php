<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clientes de la app móvil: cuentas propias, separadas del personal de los restaurantes.
        Schema::create('clientes', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 120);
            $table->string('email')->unique();
            $table->string('telefono', 30)->nullable();
            $table->string('password');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->index(['cliente_id', 'created_at']);
        });

        // Tokens de Firebase Cloud Messaging por dispositivo (cliente, personal o plataforma).
        Schema::create('dispositivos', function (Blueprint $table): void {
            $table->id();
            $table->morphs('propietario');
            $table->string('token', 512)->unique();
            $table->string('plataforma', 10);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos');
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex(['cliente_id', 'created_at']);
            $table->dropConstrainedForeignId('cliente_id');
        });
        Schema::dropIfExists('clientes');
    }
};
