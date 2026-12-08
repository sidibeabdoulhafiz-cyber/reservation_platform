<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lot 28 — Événements privés (accès par lien). Additive : tous les événements existants restent « public ».
// Retour arrière : php artisan migrate:rollback --step=1
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->string('visibilite', 10)->default('public')->after('statut');   // public | prive
            $table->string('jeton_acces', 64)->nullable()->unique()->after('visibilite');
            $table->boolean('lien_actif')->default(true)->after('jeton_acces');
            $table->dateTime('lien_expire_at')->nullable()->after('lien_actif');
            $table->text('code_acces')->nullable()->after('lien_expire_at');          // chiffré (facultatif)
        });
    }

    public function down(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->dropUnique(['jeton_acces']);
            $table->dropColumn(['visibilite', 'jeton_acces', 'lien_actif', 'lien_expire_at', 'code_acces']);
        });
    }
};
