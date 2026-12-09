<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Événements sur plusieurs jours. Ajouts seulement, rien d'existant n'est modifié :
 *  - evenements.jours : les dates de l'événement (vide = un seul jour, celui du début) ;
 *  - types_billets.jour : le jour d'une catégorie de billet d'entrée (vide = valable tous les jours, « pass ») ;
 *  - billets.entrees : les entrées contrôlées, une par jour, pour qu'un billet ne serve qu'une fois par jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evenements', fn (Blueprint $t) => $t->json('jours')->nullable()->after('fin_at'));
        Schema::table('types_billets', fn (Blueprint $t) => $t->date('jour')->nullable()->after('evenement_id'));
        Schema::table('billets', fn (Blueprint $t) => $t->json('entrees')->nullable()->after('utilise_at'));
    }

    public function down(): void
    {
        Schema::table('billets', fn (Blueprint $t) => $t->dropColumn('entrees'));
        Schema::table('types_billets', fn (Blueprint $t) => $t->dropColumn('jour'));
        Schema::table('evenements', fn (Blueprint $t) => $t->dropColumn('jours'));
    }
};
