<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajout seulement : journal de chaque e-mail (statut et cause). Retour en arrière : migrate:rollback --step=1. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_emails', function (Blueprint $table) {
            $table->id();
            $table->string('destinataire');
            $table->string('sujet', 250)->nullable();
            $table->string('type', 80)->nullable()->index();
            $table->string('statut', 20)->index(); // remis (accepté par le service d'envoi) | echec
            $table->string('erreur', 500)->nullable();
            $table->string('message_id')->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_emails');
    }
};
