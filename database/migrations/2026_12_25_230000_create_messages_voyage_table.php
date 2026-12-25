<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Discussion entre l'agent de bord d'un départ et chacun de ses clients. Nouvelle table, rien d'autre ne change. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages_voyage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depart_id')->constrained('departs')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('de_client');
            $table->boolean('a_tous')->default(false);
            $table->string('uuid', 64);   // choisi par le téléphone : un message renvoyé après une coupure n'est pas doublé
            $table->text('texte');
            $table->timestamp('lu_at')->nullable();
            $table->timestamps();
            $table->index(['depart_id', 'client_id', 'id']);
            $table->index(['client_id', 'de_client', 'lu_at']);
            $table->unique(['auteur_id', 'uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_voyage');
    }
};
