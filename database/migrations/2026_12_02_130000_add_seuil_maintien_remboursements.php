<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departs', function (Blueprint $table) {
            $table->timestamp('seuil_evalue_at')->nullable();
            $table->timestamp('annule_at')->nullable();
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->boolean('remboursement_a_faire')->default(false)->index();
            $table->timestamp('rembourse_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['remboursement_a_faire', 'rembourse_at']);
        });
        Schema::table('departs', function (Blueprint $table) {
            $table->dropColumn(['seuil_evalue_at', 'annule_at']);
        });
    }
};
