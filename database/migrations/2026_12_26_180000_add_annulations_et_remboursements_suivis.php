<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement : aucune réservation existante n'est modifiée. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('annulee_client_at')->nullable();     // annulée par le client lui-même
            $table->timestamp('reprise_classee_at')->nullable();    // voyage maintenu, sorti de la page Remboursements
            $table->string('rembourse_reference', 120)->nullable(); // référence du virement envoyé au client
            $table->string('rembourse_preuve')->nullable();         // capture privée du virement
            $table->timestamp('reclamation_close_at')->nullable();  // le client disait ne pas avoir reçu : dossier réglé
            $table->timestamp('preuve_envoi_at')->nullable();       // preuve à envoyer au client à partir de cette heure
            $table->timestamp('preuve_envoyee_at')->nullable();
            $table->timestamp('rembourse_mail_demande_at')->nullable(); // e-mail « Avez-vous été remboursé ? » validé par un administrateur
            $table->timestamp('rembourse_mail_at')->nullable();     // parti
            // Payée, départ passé, QR code jamais scanné : ce que le client répond.
            $table->timestamp('absence_question_at')->nullable();
            $table->string('absence_client', 8)->nullable();        // voyage | oui (remboursé) | non (pas remboursé)
            $table->timestamp('absence_client_at')->nullable();
            $table->timestamp('absence_reglee_at')->nullable();
            // Vérifications automatiques : une seule relance par question, un seul message à la fois par client.
            $table->timestamp('suivi_rappel_at')->nullable();
            $table->timestamp('avis_question_at')->nullable();      // fenêtre « Comment s'est passé votre voyage ? » déjà montrée
        });
        Schema::table('departs', fn (Blueprint $t) => $t->timestamp('scan_signale_at')->nullable()); // parti sans aucun QR scanné : équipe prévenue
        Schema::table('paiements', function (Blueprint $table) {
            $table->string('reseau', 40)->nullable();               // wave_ci, orange_ci, djamo_ci, card…
            $table->string('numero_payeur', 20)->nullable();        // numéro débité, donné par SasPay
        });
    }

    public function down(): void
    {
        Schema::table('departs', fn (Blueprint $t) => $t->dropColumn('scan_signale_at'));
        Schema::table('paiements', fn (Blueprint $t) => $t->dropColumn(['reseau', 'numero_payeur']));
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn(['absence_question_at', 'absence_client', 'absence_client_at', 'absence_reglee_at', 'suivi_rappel_at', 'avis_question_at', 'annulee_client_at', 'reprise_classee_at', 'rembourse_reference', 'rembourse_preuve', 'reclamation_close_at', 'preuve_envoi_at', 'preuve_envoyee_at', 'rembourse_mail_demande_at', 'rembourse_mail_at']));
    }
};
