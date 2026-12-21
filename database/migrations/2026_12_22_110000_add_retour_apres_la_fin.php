<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        // Retour « 30 minutes / 1 heure après la fin » au lieu d'une heure précise. Vide = heure précise (retour_at) ou non indiquée.
        Schema::table('departs', fn (Blueprint $t) => $t->unsignedSmallInteger('retour_apres_min')->nullable());
    }

    public function down(): void
    {
        Schema::table('departs', fn (Blueprint $t) => $t->dropColumn('retour_apres_min'));
    }
};
