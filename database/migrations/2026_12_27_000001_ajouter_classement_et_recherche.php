<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Classement des duels et recherche d'adversaire. Que des ajouts : les comptes et les parties ne changent pas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->integer('points')->default(0));

        // Points gagnés ou perdus dans ce duel. null = la partie ne compte pas au classement
        Schema::table('participants', fn (Blueprint $table) => $table->integer('points')->nullable());

        // Les joueurs qui cherchent un adversaire en ce moment
        Schema::create('recherches', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestamp('vue_at'); // dernier signe de la page : trop vieux, le joueur est parti
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recherches');
        Schema::table('participants', fn (Blueprint $table) => $table->dropColumn('points'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('points'));
    }
};
