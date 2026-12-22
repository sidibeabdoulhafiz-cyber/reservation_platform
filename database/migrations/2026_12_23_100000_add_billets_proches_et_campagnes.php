<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : billets achetés pour des proches, remerciements après un événement. Aucune donnée existante n'est modifiée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            // false (toutes les réservations d'avant) : le premier passager est celui qui a réservé.
            $table->boolean('pour_tiers')->default(false);
            $table->json('passagers_tel')->nullable();
            $table->timestamp('proches_masques_at')->nullable();
        });
        Schema::table('billets', function (Blueprint $table) {
            $table->string('tel_passager', 20)->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('offres_refusees_at')->nullable();
        });
        Schema::create('campagnes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('evenements')->cascadeOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sujet', 150);
            $table->text('message');
            $table->json('services')->nullable();
            $table->boolean('evenements_a_venir')->default(true);
            $table->string('cible', 10)->default('tous');   // tous | scannes | choix
            $table->json('clients')->nullable();            // comptes choisis, si cible = choix
            $table->timestamp('programmee_at')->nullable();
            $table->timestamp('preparee_at')->nullable();   // liste des clients arrêtée
            $table->timestamp('pausee_at')->nullable();
            $table->timestamp('arretee_at')->nullable();
            $table->timestamps();
        });
        Schema::create('campagne_envois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campagne_id')->constrained('campagnes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->timestamp('envoye_at')->nullable();
            $table->timestamps();
            $table->unique(['campagne_id', 'user_id']);
            $table->index(['envoye_at', 'tentatives']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campagne_envois');
        Schema::dropIfExists('campagnes');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('offres_refusees_at'));
        Schema::table('billets', fn (Blueprint $table) => $table->dropColumn('tel_passager'));
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn(['pour_tiers', 'passagers_tel', 'proches_masques_at']));
    }
};
