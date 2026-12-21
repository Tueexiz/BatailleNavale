<?php

use Database\Seeders\BateauSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Les bateaux de la boutique : le catalogue, qui possède quoi, et le bateau engagé dans une partie. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bateaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_bateau_id')->unique()->constrained('types_bateaux')->cascadeOnDelete(); // le navire qu'il remplace
            $table->string('nom', 50);
            $table->unsignedInteger('niveau_requis');
            $table->unsignedInteger('prix');
            $table->unsignedTinyInteger('bonus_recharge');            // tirs de recharge en moins pour son arme
            $table->unsignedTinyInteger('charge_depart')->default(0); // charge de l'arme au début, en %
        });

        // ACQUERIR : un joueur possède 0 ou 1 fois chaque bateau
        Schema::create('bateau_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bateau_id')->constrained('bateaux')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'bateau_id']);
        });

        // Noté au placement : un achat pendant une partie ne change pas cette partie
        Schema::table('navires', function (Blueprint $table) {
            $table->foreignId('bateau_id')->nullable()->constrained('bateaux')->nullOnDelete();
        });

        // Base déjà en service (elle a ses types de bateaux) : on remplit le catalogue tout de suite.
        // Base neuve : c'est CatalogueSeeder qui le fera.
        if (DB::table('types_bateaux')->exists()) {
            (new BateauSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('navires', fn (Blueprint $table) => $table->dropConstrainedForeignId('bateau_id'));
        Schema::dropIfExists('bateau_user');
        Schema::dropIfExists('bateaux');
    }
};
