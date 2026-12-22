<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : avis des voyageurs après un événement. Rien n'est public sans l'accord du client ET le choix de l'administrateur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('evenement_id')->constrained('evenements')->cascadeOnDelete();
            $table->unsignedTinyInteger('note');
            $table->string('texte', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('accord_public')->nullable();   // vide : le client n'a pas encore répondu
            $table->timestamp('publie_at')->nullable()->index();
            $table->timestamp('vu_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'evenement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avis');
    }
};
