<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demande de dépôt de garantie : numérotée à part des factures, car une caution n'est pas une recette. Vide pour
 * les cautions d'avant le 30/12/2026 et celles d'un locataire déjà là.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_deposits', function (Blueprint $table) {
            $table->string('number', 20)->nullable()->unique()->after('stay_id');
            $table->json('print_data')->nullable()->after('settled_on');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_deposits', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn(['number', 'print_data']);
        });
    }
};
