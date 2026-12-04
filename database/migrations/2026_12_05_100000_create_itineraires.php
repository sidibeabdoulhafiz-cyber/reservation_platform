<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bibliothèque d'itinéraires : un trajet (arrêts dans l'ordre, prix, points de rendez-vous, écarts d'horaire)
 * enregistré une fois et réutilisable sur d'autres événements. Un trajet modifié devient une nouvelle variante.
 * Ajouts seulement : retour en arrière par « php artisan migrate:rollback --step=1 ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itineraires', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 150);
            $table->string('commune_depart', 80)->nullable();
            $table->char('empreinte', 40)->unique();      // même trajet + mêmes prix = même itinéraire (jamais de doublon)
            $table->unsignedInteger('utilisations')->default(0);
            $table->timestamp('dernier_usage_at')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('itineraire_arrets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itineraire_id')->constrained('itineraires')->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->unsignedInteger('prix')->default(0);
            $table->string('point_rdv', 120)->nullable();
            $table->smallInteger('decalage_min')->nullable();   // minutes après le premier arrêt
            $table->boolean('principal')->default(false);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->index(['itineraire_id', 'ordre']);
        });

        Schema::table('departs', function (Blueprint $table) {
            $table->foreignId('itineraire_id')->nullable()->after('evenement_id')->constrained('itineraires')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('itineraire_id');
        });
        Schema::dropIfExists('itineraire_arrets');
        Schema::dropIfExists('itineraires');
    }
};
