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
            $table->foreignId('controleur_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departs', fn (Blueprint $t) => $t->dropConstrainedForeignId('controleur_id'));
    }
};
