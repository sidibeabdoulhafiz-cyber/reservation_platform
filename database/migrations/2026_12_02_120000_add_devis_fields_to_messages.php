<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajouts seulement : type de trajet et budget indicatif d'une demande de devis. Retour : migrate:rollback --step=1. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('type_trajet', 20)->nullable();
            $table->unsignedInteger('budget')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['type_trajet', 'budget']);
        });
    }
};
