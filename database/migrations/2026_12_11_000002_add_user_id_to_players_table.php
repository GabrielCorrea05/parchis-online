<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            // Un jugador invitado no tiene cuenta. Los usuarios registrados
            // conservan el vínculo para calcular estadísticas e historial.
            $table->foreignId('user_id')
                ->nullable()
                ->after('game_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
