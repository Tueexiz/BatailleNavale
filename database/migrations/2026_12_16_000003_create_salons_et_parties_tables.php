<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique(); // code à partager pour rejoindre
            $table->foreignId('hote_id')->constrained('users')->cascadeOnDelete(); // HEBERGER
            $table->unsignedTinyInteger('taille_equipe')->default(1); // 1 = 1v1 ... 16 = 16v16
            $table->string('statut', 20)->default('ouvert'); // ouvert | en_partie | ferme
            $table->timestamps();
        });

        // REJOINDRE : table de liaison n,n
        Schema::create('membres_salon', function (Blueprint $table) {
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('equipe'); // 1 ou 2
            $table->boolean('est_pret')->default(false);
            $table->timestamps();

            $table->primary(['salon_id', 'user_id']);
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->nullable()->constrained()->nullOnDelete(); // LANCER (0,1)
            $table->string('mode', 20); // ia | joueur | equipe
            $table->unsignedTinyInteger('taille_grille')->default(10);
            $table->string('statut', 20)->default('placement'); // placement | en_cours | terminee
            $table->unsignedInteger('numero_tour')->default(0);
            $table->unsignedTinyInteger('equipe_gagnante')->nullable();
            $table->timestamp('debut_at')->nullable();
            $table->timestamp('fin_at')->nullable();
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partie_id')->constrained()->cascadeOnDelete(); // PARTICIPER
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // JOUER (0,1) : null = IA
            $table->unsignedTinyInteger('equipe');
            $table->boolean('est_ia')->default(false);
            $table->boolean('placement_valide')->default(false);
            $table->unsignedTinyInteger('ordre_tour')->default(0);
            $table->unsignedInteger('serie_en_cours')->default(0);
            $table->unsignedInteger('meilleure_serie')->default(0);
            $table->unsignedInteger('nb_tirs')->default(0);
            $table->unsignedInteger('nb_touches')->default(0);
            $table->unsignedInteger('xp_gagne')->default(0);
            $table->unsignedInteger('monnaie_gagnee')->default(0);
            // Effets en cours pendant la partie : tirs bonus, brouillage, cases révélées...
            $table->json('effets')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('membres_salon');
        Schema::dropIfExists('salons');
    }
};
