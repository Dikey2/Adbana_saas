<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            // Modelo para la app iOS (RealityKit no carga GLB): URL .usdz o referencia a un modelo incluido en la app.
            $table->string('modelo_usdz')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->dropColumn('modelo_usdz');
        });
    }
};
