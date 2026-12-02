<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajouts seulement (aucune donnée existante n'est modifiée ni supprimée) :
 *  - journal d'audit des actions sensibles ;
 *  - colonnes de la double authentification (application) des utilisateurs.
 * Retour en arrière : php artisan migrate:rollback --step=1 (supprime uniquement ces ajouts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acteur_nom')->nullable();
            $table->string('action', 60)->index();
            $table->string('cible_type', 60)->nullable();
            $table->unsignedBigInteger('cible_id')->nullable();
            $table->text('resume');
            $table->json('details')->nullable();
            $table->string('motif', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['cible_type', 'cible_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']);
        });
        Schema::dropIfExists('journal_audit');
    }
};
