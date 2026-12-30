<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : argent reçu en dehors du site (contrats d'entreprises et d'écoles, espèces, virement). Aucune table existante n'est modifiée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entrees_argent', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('montant');
            $table->date('recu_at')->index();
            $table->string('service', 30)->index();
            $table->string('moyen', 30);
            $table->string('payeur', 150);
            $table->string('note', 500)->nullable();
            $table->foreignId('transport_regulier_id')->nullable()->constrained('transports_reguliers')->nullOnDelete();
            $table->foreignId('note_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annulee_at')->nullable();   // une erreur s'annule, elle ne s'efface pas
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entrees_argent');
    }
};
