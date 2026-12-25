<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : trois colonnes vides, aucune réservation existante n'est modifiée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('reprise_proposee_at')->nullable();   // annulation levée, le client doit confirmer
            $table->string('reprise_reponse', 5)->nullable();       // oui | non ; vide : pas encore répondu
            $table->timestamp('reprise_reponse_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn(['reprise_proposee_at', 'reprise_reponse', 'reprise_reponse_at']));
    }
};
