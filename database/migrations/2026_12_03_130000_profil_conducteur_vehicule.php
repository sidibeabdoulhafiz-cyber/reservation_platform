<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicules', function (Blueprint $table) {
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('marque_modele', 80)->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('photo_path'));
        Schema::table('vehicules', function (Blueprint $t) {
            $t->dropConstrainedForeignId('conducteur_id');
            $t->dropColumn('marque_modele');
        });
    }
};
