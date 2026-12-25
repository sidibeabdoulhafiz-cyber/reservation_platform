<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additif : quatre colonnes. Seule la nouvelle date « à rembourser depuis » est remplie pour les remboursements déjà en attente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('a_rembourser_at')->nullable();          // à rembourser depuis cette date
            $table->timestamp('rembourse_question_at')->nullable();    // question affichée au client : une seule fois
            $table->string('rembourse_client', 5)->nullable();         // réponse du client : oui | non
            $table->timestamp('rembourse_client_at')->nullable();
        });
        DB::table('reservations')->where('remboursement_a_faire', true)->whereNull('rembourse_at')
            ->update(['a_rembourser_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn(['a_rembourser_at', 'rembourse_question_at', 'rembourse_client', 'rembourse_client_at']));
    }
};
