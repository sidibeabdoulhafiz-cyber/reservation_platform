<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        // Moment où le car est arrivé à cet arrêt (d'après le GPS du conducteur) : sert au suivi en direct.
        Schema::table('depart_zone', fn (Blueprint $t) => $t->timestamp('car_passe_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('depart_zone', fn (Blueprint $t) => $t->dropColumn('car_passe_at'));
    }
};
