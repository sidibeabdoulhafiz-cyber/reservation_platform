<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additif : un même retrait partagé entre plusieurs usages. Les sorties déjà classées ne changent pas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sorties_argent', fn (Blueprint $table) => $table->json('parts')->nullable());
    }

    public function down(): void
    {
        Schema::table('sorties_argent', fn (Blueprint $table) => $table->dropColumn('parts'));
    }
};
