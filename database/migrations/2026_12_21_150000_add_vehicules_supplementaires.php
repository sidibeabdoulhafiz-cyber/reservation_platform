<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commande plus grande que les places restantes : elle est acceptée et attend un véhicule supplémentaire.
 * reservations.renfort_at : rempli tant que la réservation n'a pas de véhicule. departs.renfort_de_id : le départ que ce véhicule complète.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('renfort_at')->nullable()->index();
        });
        Schema::table('departs', function (Blueprint $table) {
            $table->foreignId('renfort_de_id')->nullable()->constrained('departs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departs', fn (Blueprint $t) => $t->dropConstrainedForeignId('renfort_de_id'));
        Schema::table('reservations', function (Blueprint $t) {
            $t->dropIndex(['renfort_at']);
            $t->dropColumn('renfort_at');
        });
    }
};
