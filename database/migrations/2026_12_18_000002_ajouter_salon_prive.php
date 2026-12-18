<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salon PRIVÉ : il n'apparaît pas dans la liste publique des salons ouverts.
 * On ne le rejoint qu'avec son code (donné par un ami) ou par une invitation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salons', function (Blueprint $table) {
            $table->boolean('est_prive')->default(false)->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('salons', fn (Blueprint $table) => $table->dropColumn('est_prive'));
    }
};
