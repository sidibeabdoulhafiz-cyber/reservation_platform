<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajouts seulement : qui réserve les places, heure d'arrivée voulue, et le choix « Je laisse CotaTrans gérer ». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('ouverture', 10)->nullable();        // groupe, prive, public ; vide : déduit du type d'événement
            $table->string('heure_arrivee', 5)->nullable();     // HH:MM
            $table->boolean('cotatrans_gere')->default(false);
            $table->text('quartiers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['ouverture', 'heure_arrivee', 'cotatrans_gere', 'quartiers']);
        });
    }
};
