<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // Mecánica opcional elegida al crear la sala. El reparto concreto
            // se guarda aparte para poder previsualizarlo y congelarlo al iniciar.
            $table->boolean('special_tiles_enabled')->default(false)->after('arms');
            $table->json('special_layout')->nullable()->after('special_tiles_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['special_tiles_enabled', 'special_layout']);
        });
    }
};
