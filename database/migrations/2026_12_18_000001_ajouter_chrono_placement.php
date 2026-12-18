<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chrono de PLACEMENT (cf. obsidian/Chrono et déconnexion.md).
 * Échéance du placement en ligne : passé cette heure, les joueurs qui n'ont pas
 * validé reçoivent une flotte et des caisses au hasard, et la partie démarre.
 * null = pas de chrono (partie contre l'IA, ou placement terminé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->timestamp('fin_placement_at')->nullable()->after('numero_tour');
        });
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('fin_placement_at'));
    }
};
