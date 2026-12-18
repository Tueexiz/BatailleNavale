<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ce qui se passe sur les grilles pendant une partie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('navires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete(); // DEPLOYER
            $table->foreignId('type_bateau_id')->constrained('types_bateaux'); // ETRE_DE_TYPE
            $table->foreignId('exemplaire_arme_id')->nullable()->constrained('exemplaires_armes')->nullOnDelete(); // EMBARQUER
            $table->unsignedTinyInteger('x');
            $table->unsignedTinyInteger('y');
            $table->char('orientation', 1); // H | V
            $table->boolean('est_coule')->default(false);
            $table->unsignedTinyInteger('compteur_recharge')->default(0);
        });

        Schema::create('caisses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete(); // POSER
            $table->foreignId('recupere_par_id')->nullable()->constrained('participants')->nullOnDelete(); // RECUPERER
            $table->unsignedTinyInteger('equipe_cible'); // grille sur laquelle la caisse est posée
            $table->unsignedTinyInteger('x');
            $table->unsignedTinyInteger('y');
            $table->unsignedInteger('gain_monnaie');
            $table->unsignedInteger('gain_xp');
        });

        Schema::create('tirs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete(); // EFFECTUER
            $table->foreignId('navire_touche_id')->nullable()->constrained('navires')->nullOnDelete(); // TOUCHER
            $table->foreignId('arme_id')->nullable()->constrained('armes')->nullOnDelete(); // UTILISER
            $table->unsignedTinyInteger('equipe_cible');
            $table->unsignedTinyInteger('x');
            $table->unsignedTinyInteger('y');
            $table->string('resultat', 10); // rate | touche | coule | caisse
            $table->string('type_tir', 10)->default('normal'); // normal | arme | serie
            $table->unsignedInteger('numero_tour');
            $table->timestamps();
        });

        // DECLENCHER : n,n avec id technique (une même série peut revenir plusieurs fois)
        Schema::create('series_declenchees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('serie_id')->constrained('series')->cascadeOnDelete();
            $table->unsignedInteger('numero_tour');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series_declenchees');
        Schema::dropIfExists('tirs');
        Schema::dropIfExists('caisses');
        Schema::dropIfExists('navires');
    }
};
