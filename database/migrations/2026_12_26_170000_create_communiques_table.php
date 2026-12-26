<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Communiqués de l'équipe (information, excuses, nouveauté). Deux nouvelles tables : aucune donnée existante n'est touchée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('genre', 20);                    // info | excuses | nouveaute
            $table->string('cible', 20);                    // evenement | depart | choix | tous
            $table->foreignId('evenement_id')->nullable()->constrained('evenements')->nullOnDelete();
            $table->foreignId('depart_id')->nullable()->constrained('departs')->nullOnDelete();
            $table->json('clients')->nullable();
            $table->string('sujet', 150);
            $table->text('message');
            $table->string('bouton_texte', 40)->nullable();
            $table->string('bouton_url', 500)->nullable();
            $table->boolean('notification')->default(true);
            $table->timestamp('arrete_at')->nullable();
            $table->timestamps();
        });
        Schema::create('communique_envois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('communique_id')->constrained('communiques')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->timestamp('notifie_at')->nullable();
            $table->timestamp('envoye_at')->nullable();
            $table->timestamps();
            $table->unique(['communique_id', 'user_id']);
            $table->index(['envoye_at', 'tentatives']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communique_envois');
        Schema::dropIfExists('communiques');
    }
};
