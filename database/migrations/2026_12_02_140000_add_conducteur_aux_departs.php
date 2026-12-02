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
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('parti_at')->nullable();
            $table->timestamp('arrive_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('departs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conducteur_id');
            $table->dropColumn(['parti_at', 'arrive_at']);
        });
    }
};
