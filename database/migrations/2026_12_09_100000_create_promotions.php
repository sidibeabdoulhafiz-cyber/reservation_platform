<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lot 28 — Promotions. Additive uniquement : les prix de base (depart_zone.prix) ne sont jamais modifiés.
// Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120);
            $table->text('description')->nullable();
            $table->string('type_reduction', 20);          // montant | pourcentage
            $table->unsignedInteger('valeur');             // FCFA ou %
            $table->string('portee', 20);                  // itineraire | commune | arrets
            $table->json('itineraire_ids')->nullable();
            $table->json('communes')->nullable();
            $table->json('zone_ids')->nullable();
            $table->foreignId('evenement_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('debut_at');
            $table->dateTime('fin_at');
            $table->string('etat', 20)->default('brouillon'); // brouillon | publiee | desactivee
            $table->unsignedSmallInteger('priorite')->default(0);
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['etat', 'debut_at', 'fin_at']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->unsignedInteger('prix_initial')->nullable()->after('prix_unitaire');
            $table->foreignId('promotion_id')->nullable()->after('prix_initial')->constrained('promotions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn('prix_initial');
        });
        Schema::dropIfExists('promotions');
    }
};
