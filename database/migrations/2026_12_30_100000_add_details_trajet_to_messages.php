<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajouts seulement : type d'événement, horaires, points de ramassage et déroulement d'une demande de devis. Les demandes déjà reçues restent telles quelles. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('type_evenement', 20)->nullable();
            $table->string('heure_depart', 5)->nullable();      // HH:MM
            $table->date('date_retour')->nullable();            // vide : retour le jour même
            $table->string('heure_retour', 5)->nullable();
            $table->text('points_ramassage')->nullable();
            $table->text('deroulement')->nullable();
            $table->timestamp('complete_at')->nullable();       // le client a complété sa demande avec son lien
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['type_evenement', 'heure_depart', 'date_retour', 'heure_retour', 'points_ramassage', 'deroulement', 'complete_at']);
        });
    }
};
