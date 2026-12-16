<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables "catalogue" : données fixes remplies par les seeders
 * (types de bateaux, armes de la boutique, séries de tirs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_bateaux', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 50);
            $table->unsignedTinyInteger('taille'); // nombre de cases
        });

        Schema::create('armes', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 60);
            $table->text('description');
            $table->unsignedInteger('niveau_requis')->default(1);
            $table->unsignedInteger('prix');
            $table->unsignedTinyInteger('recharge_tirs'); // nb de tirs normaux avant activation
            $table->string('effet', 40); // code de l'effet, interprété par le moteur de jeu
            // COMPATIBLE (0,1) : null = arme universelle
            $table->foreignId('type_bateau_id')->nullable()->constrained('types_bateaux')->nullOnDelete();
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 60);
            $table->text('description');
            $table->unsignedTinyInteger('tirs_requis'); // nb de touches consécutives
            $table->string('effet', 40);
            $table->string('cible', 20); // soi | adversaire
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
        Schema::dropIfExists('armes');
        Schema::dropIfExists('types_bateaux');
    }
};
