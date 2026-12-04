<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carrousel de la page d'accueil (diapositives libres ou événements) et mise en avant des événements (« À la une »).
 * Ajouts seulement : retour en arrière par « php artisan migrate:rollback --step=1 ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diapositives', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12)->default('libre');               // libre | evenement
            $table->foreignId('evenement_id')->nullable()->constrained('evenements')->cascadeOnDelete();
            $table->string('titre', 120)->nullable();                     // vide = titre de l'événement
            $table->string('sous_titre', 220)->nullable();
            $table->string('image_path')->nullable();                     // vide = affiche de l'événement
            $table->string('bouton_texte', 40)->nullable();
            $table->string('bouton_lien', 255)->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamp('debut_at')->nullable();                    // affichage à partir de…
            $table->timestamp('fin_at')->nullable();                      // … jusqu'à
            $table->timestamps();
            $table->index(['actif', 'ordre']);
        });

        Schema::table('evenements', function (Blueprint $table) {
            $table->boolean('a_la_une')->default(false)->after('statut');
            $table->unsignedSmallInteger('position_une')->nullable()->after('a_la_une');   // 1 = tout en haut
            $table->index(['a_la_une', 'position_une']);
        });
    }

    public function down(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->dropIndex(['a_la_une', 'position_une']);
            $table->dropColumn(['a_la_une', 'position_une']);
        });
        Schema::dropIfExists('diapositives');
    }
};
