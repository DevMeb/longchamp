<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Badges remis, à côté des clés. Vide sur les états des lieux déjà terminés : la question n'était pas posée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_inspections', function (Blueprint $table) {
            $table->unsignedTinyInteger('badges_count')->nullable()->after('keys_count');
        });

        // En cours de saisie : mêmes valeurs de départ qu'un nouveau, une clé et un badge
        $enCours = fn () => DB::table('hotel_inspections')->whereNull('closed_at')->whereNull('cancelled_at');
        $enCours()->update(['badges_count' => 1]);
        $enCours()->whereNull('keys_count')->update(['keys_count' => 1]);
    }

    public function down(): void
    {
        Schema::table('hotel_inspections', function (Blueprint $table) {
            $table->dropColumn('badges_count');
        });
    }
};
