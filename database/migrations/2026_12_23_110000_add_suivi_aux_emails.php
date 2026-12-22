<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : par quel service chaque e-mail est parti, et s'il a été reçu. Les lignes existantes ne changent pas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_emails', function (Blueprint $table) {
            $table->string('service', 20)->nullable();              // brevo | lws | autre (vide : e-mails d'avant)
            $table->unsignedSmallInteger('nombre')->default(1);     // destinataires : chacun compte pour un e-mail
            $table->string('suivi', 20)->nullable()->index();       // retarde | recu | ouvert | refuse | spam
            $table->string('suivi_raison', 300)->nullable();
            $table->timestamp('suivi_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('journal_emails', function (Blueprint $table) {
            $table->dropIndex(['suivi']);
            $table->dropColumn(['service', 'nombre', 'suivi', 'suivi_raison', 'suivi_at']);
        });
    }
};
