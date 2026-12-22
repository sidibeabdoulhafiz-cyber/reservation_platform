<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : remerciements et demandes d'avis aussi par notification sur le téléphone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campagnes', function (Blueprint $table) {
            $table->string('canal', 10)->default('email');   // email | push | deux | relais (notification, sinon e-mail)
            $table->string('push_texte', 180)->nullable();
            $table->boolean('automatique')->default(false);
        });
        Schema::table('campagne_envois', function (Blueprint $table) {
            $table->timestamp('push_at')->nullable();        // notification tentée
            $table->boolean('push_ok')->default(false);      // acceptée par au moins un appareil du client
        });
    }

    public function down(): void
    {
        Schema::table('campagne_envois', fn (Blueprint $table) => $table->dropColumn(['push_at', 'push_ok']));
        Schema::table('campagnes', fn (Blueprint $table) => $table->dropColumn(['canal', 'push_texte', 'automatique']));
    }
};
