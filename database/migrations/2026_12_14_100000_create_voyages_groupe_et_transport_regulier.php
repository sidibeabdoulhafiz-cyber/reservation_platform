<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lot 31 — Voyages de groupe de ville en ville et transport régulier (scolaire, universitaire, personnel).
// Additive uniquement : nouvelles tables et une colonne facultative sur « reservations ». Aucune donnée existante n'est modifiée.
// Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voyages_groupe', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 20)->unique();
            $table->string('jeton', 64)->unique();                 // lien de suivi secret (pas besoin de compte)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ville_depart', 80);
            $table->string('lieu_depart', 200)->nullable();
            $table->string('ville_arrivee', 80);
            $table->string('lieu_arrivee', 200)->nullable();
            $table->dateTime('aller_at');
            $table->boolean('aller_retour')->default(false);
            $table->dateTime('retour_at')->nullable();
            $table->unsignedSmallInteger('nb_personnes');
            $table->unsignedSmallInteger('nb_vehicules')->nullable();
            $table->string('motif', 30)->nullable();
            $table->text('besoins')->nullable();
            $table->string('organisation', 150)->nullable();
            $table->string('contact_nom', 120);
            $table->string('contact_tel', 30);
            $table->string('contact_email')->nullable();
            $table->unsignedInteger('prix_final')->nullable();
            $table->string('statut', 30)->default('demande');
            $table->text('message_client')->nullable();
            $table->text('note_admin')->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamp('devis_at')->nullable();
            $table->timestamp('accepte_at')->nullable();
            $table->timestamp('confirme_at')->nullable();
            $table->timestamp('termine_at')->nullable();
            $table->timestamp('annule_at')->nullable();
            $table->timestamps();
            $table->index(['statut', 'aller_at']);
        });

        Schema::create('transports_reguliers', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 20)->unique();
            $table->string('jeton', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type_client', 20);                     // ecole | universite | entreprise
            $table->string('etablissement', 150);
            $table->string('commune_etablissement', 80);
            $table->string('adresse_etablissement', 200)->nullable();
            $table->json('zones')->nullable();                     // communes / quartiers desservis
            $table->unsignedSmallInteger('effectif');
            $table->json('jours')->nullable();                     // lun, mar, mer, jeu, ven, sam, dim
            $table->string('service', 12)->default('matin_soir'); // matin | soir | matin_soir
            $table->string('heure_arrivee', 5)->nullable();        // arrivée à l'établissement (matin)
            $table->string('heure_depart', 5)->nullable();         // départ de l'établissement (soir)
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->text('besoins')->nullable();
            $table->string('contact_nom', 120);
            $table->string('contact_fonction', 120)->nullable();
            $table->string('contact_tel', 30);
            $table->string('contact_email');
            $table->unsignedInteger('prix_mensuel')->nullable();
            $table->unsignedSmallInteger('nb_vehicules')->nullable();
            $table->string('statut', 30)->default('demande');
            $table->text('message_client')->nullable();
            $table->text('note_admin')->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamp('devis_at')->nullable();
            $table->timestamp('accepte_at')->nullable();
            $table->timestamp('demarre_at')->nullable();
            $table->timestamp('termine_at')->nullable();
            $table->timestamp('annule_at')->nullable();
            $table->timestamps();
            $table->index(['statut', 'date_debut']);
        });

        // Véhicules et chauffeurs affectés à un voyage de groupe ou à un contrat de transport régulier (un ou plusieurs).
        Schema::create('affectations_transport', function (Blueprint $table) {
            $table->id();
            $table->morphs('affectable');
            $table->foreignId('vehicule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 150)->nullable();               // ex. « Ligne Yopougon – Plateau »
            $table->timestamps();
        });

        // Paiement en ligne d'un voyage de groupe : une réservation de type « groupe » (même circuit que le transport privé).
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('voyage_groupe_id')->nullable()->constrained('voyages_groupe')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voyage_groupe_id');
        });
        Schema::dropIfExists('affectations_transport');
        Schema::dropIfExists('transports_reguliers');
        Schema::dropIfExists('voyages_groupe');
    }
};
