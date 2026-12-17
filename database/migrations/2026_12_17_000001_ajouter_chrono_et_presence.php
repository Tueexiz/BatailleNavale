<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chrono de tour et gestion des déconnexions (cf. obsidian/Chrono et déconnexion.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Échéance du tour en cours : au-delà, n'importe qui peut faire passer le tour
        Schema::table('parties', function (Blueprint $table) {
            $table->timestamp('fin_tour_at')->nullable()->after('numero_tour');
        });

        Schema::table('participants', function (Blueprint $table) {
            // Tours laissés passer d'affilée (remis à 0 quand le joueur tire ou revient)
            $table->unsignedTinyInteger('tours_manques')->default(0)->after('monnaie_gagnee');
            // Dernier signe de vie (heartbeat) pendant la partie
            $table->timestamp('derniere_activite_at')->nullable()->after('tours_manques');
        });

        // Dernière activité sur le site : sert au statut « en ligne » des amis et au salon
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('derniere_activite_at')->nullable()->after('statut_presence');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('derniere_activite_at'));
        Schema::table('participants', fn (Blueprint $table) => $table->dropColumn(['tours_manques', 'derniere_activite_at']));
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('fin_tour_at'));
    }
};
