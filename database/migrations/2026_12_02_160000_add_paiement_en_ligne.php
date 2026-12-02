<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('saspay_session_id', 120)->nullable()->index();
            $table->text('checkout_url')->nullable();
        });
        Schema::table('paiements', function (Blueprint $table) {
            $table->string('fournisseur', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('paiements', fn (Blueprint $t) => $t->dropColumn('fournisseur'));
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn(['saspay_session_id', 'checkout_url']));
    }
};
