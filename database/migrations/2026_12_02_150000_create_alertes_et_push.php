<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive uniquement. Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alertes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('titre', 160);
            $table->text('texte');
            $table->string('url', 255)->nullable();
            $table->timestamp('lu_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'lu_at']);
        });
        Schema::create('push_abonnements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('empreinte', 64)->unique();
            $table->text('endpoint');
            $table->string('cle_p256dh', 255);
            $table->string('cle_auth', 255);
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('alertes_actives')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('alertes_actives'));
        Schema::dropIfExists('push_abonnements');
        Schema::dropIfExists('alertes');
    }
};
