<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un exemplaire = une arme achetée. POSSEDER (user_id) + CORRESPONDRE (arme_id) + EQUIPER (type_bateau_equipe_id)
        Schema::create('exemplaires_armes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('arme_id')->constrained('armes')->cascadeOnDelete();
            // EQUIPER (0,1) : null = dans l'inventaire, non équipé
            $table->foreignId('type_bateau_equipe_id')->nullable()->constrained('types_bateaux')->nullOnDelete();
            $table->timestamps();

            // Règle de gestion : un seul exemplaire équipé par bateau et par joueur
            $table->unique(['user_id', 'type_bateau_equipe_id']);
        });

        // ETRE_AMI : association réflexive JOUEUR <-> JOUEUR
        Schema::create('amities', function (Blueprint $table) {
            $table->foreignId('demandeur_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receveur_id')->constrained('users')->cascadeOnDelete();
            $table->string('statut', 20)->default('en_attente'); // en_attente | acceptee
            $table->timestamps();

            $table->primary(['demandeur_id', 'receveur_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amities');
        Schema::dropIfExists('exemplaires_armes');
    }
};
