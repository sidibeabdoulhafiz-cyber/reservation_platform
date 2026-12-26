<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Points de ramassage que les clients demandent à changer. Nouvelle table : aucune donnée existante n'est touchée. */
    public function up(): void
    {
        Schema::create('changements_arret', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('depart_id')->nullable()->constrained('departs')->nullOnDelete();
            $table->foreignId('ancienne_zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->foreignId('nouvelle_zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->integer('difference')->default(0);          // pour toute la réservation, en FCFA (négatif : moins cher)
            $table->string('statut', 20)->index();              // demande, accepte, refuse, retire
            $table->string('motif')->nullable();
            $table->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changements_arret');
    }
};
