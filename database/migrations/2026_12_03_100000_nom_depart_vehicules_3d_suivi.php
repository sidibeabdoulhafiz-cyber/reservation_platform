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
            $table->string('commune_depart', 80)->nullable();
            $table->decimal('pos_lat', 10, 7)->nullable();
            $table->decimal('pos_lng', 10, 7)->nullable();
            $table->timestamp('pos_at')->nullable();
        });
        Schema::table('depart_zone', function (Blueprint $table) {
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
        });
        Schema::table('vehicules', function (Blueprint $table) {
            $table->string('categorie', 20)->default('standard');
            $table->string('couleur', 7)->default('#FB7212');
            $table->string('modele_3d_path')->nullable();
            $table->text('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vehicules', fn (Blueprint $t) => $t->dropColumn(['categorie', 'couleur', 'modele_3d_path', 'description']));
        Schema::table('depart_zone', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng']));
        Schema::table('departs', fn (Blueprint $t) => $t->dropColumn(['commune_depart', 'pos_lat', 'pos_lng', 'pos_at']));
    }
};
