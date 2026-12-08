<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lot 28 — Transport privé / VIP. Additive uniquement (nouvelles tables, colonnes facultatives).
// Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories_vip', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80);
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('places_max');
            $table->text('description')->nullable();
            $table->text('conditions')->nullable();
            $table->string('mode_tarif', 10)->default('fixe');           // fixe | devis
            $table->unsignedInteger('tarif_aller_simple')->nullable();     // tarif de base
            $table->unsignedInteger('tarif_aller_retour')->nullable();
            $table->unsignedInteger('tarif_heure')->nullable();            // mise à disposition, par heure
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        // Tarifs particuliers : par commune de départ et/ou par événement (le plus précis l'emporte).
        Schema::create('tarifs_vip', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categorie_vip_id')->constrained('categories_vip')->cascadeOnDelete();
            $table->string('commune', 80)->nullable();
            $table->foreignId('evenement_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('aller_simple')->nullable();
            $table->unsignedInteger('aller_retour')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations_vip', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evenement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('categorie_vip_id')->nullable()->constrained('categories_vip')->nullOnDelete();
            $table->string('commune_depart', 80);
            $table->string('adresse_depart', 200)->nullable();
            $table->string('destination', 200);
            $table->dateTime('depart_at');
            $table->boolean('aller_retour')->default(true);
            $table->dateTime('retour_at')->nullable();
            $table->unsignedSmallInteger('heures_dispo')->nullable();
            $table->unsignedSmallInteger('nb_personnes');
            $table->text('besoins')->nullable();
            $table->string('contact_nom', 120);
            $table->string('contact_tel', 30);
            $table->string('contact_email')->nullable();
            $table->unsignedInteger('prix_estime')->nullable();
            $table->unsignedInteger('prix_final')->nullable();
            $table->string('statut', 30)->default('demande');
            $table->foreignId('vehicule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message_client')->nullable();     // devis ou mot de l'équipe, visible par le client
            $table->text('note_admin')->nullable();         // interne
            $table->text('motif_annulation')->nullable();
            $table->timestamp('confirme_at')->nullable();
            $table->timestamp('termine_at')->nullable();
            $table->timestamp('annule_at')->nullable();
            $table->timestamps();
            $table->index(['statut', 'depart_at']);
            $table->index(['vehicule_id', 'depart_at']);
        });

        Schema::table('vehicules', function (Blueprint $table) {
            $table->foreignId('categorie_vip_id')->nullable()->constrained('categories_vip')->nullOnDelete();
        });

        // Un paiement VIP (total, acompte ou solde) passe par le circuit existant : une réservation de type « vip ».
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('reservation_vip_id')->nullable()->constrained('reservations_vip')->nullOnDelete();
            $table->string('nature_paiement', 10)->nullable();   // total | acompte | solde
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_vip_id');
            $table->dropColumn('nature_paiement');
        });
        Schema::table('vehicules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categorie_vip_id');
        });
        Schema::dropIfExists('reservations_vip');
        Schema::dropIfExists('tarifs_vip');
        Schema::dropIfExists('categories_vip');
    }
};
