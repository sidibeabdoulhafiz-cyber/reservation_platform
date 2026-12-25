<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : comptabilité des sorties d'argent. Aucune table existante n'est modifiée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sorties_argent', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 100)->nullable()->unique();   // identifiant SasPay, s'il est connu
            $table->string('source', 20);                              // saspay | solde | manuel | caisse
            $table->unsignedBigInteger('montant')->nullable();         // vide : SasPay n'a pas donné le montant
            $table->timestamp('fait_at')->nullable()->index();
            $table->string('categorie', 30)->nullable()->index();      // vide : à classer
            $table->string('note', 500)->nullable();
            $table->json('reservation_ids')->nullable();               // clients remboursés avec cette sortie
            $table->foreignId('classe_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('classe_at')->nullable();
            $table->timestamp('constate_at')->nullable();              // baisse du solde déjà rapprochée de cette sortie
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sorties_argent');
    }
};
