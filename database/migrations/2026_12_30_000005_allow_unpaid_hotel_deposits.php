<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Réservation : la caution est demandée avant d'être reçue. Date et moyen vides = pas encore payée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_deposits', function (Blueprint $table) {
            $table->string('method', 20)->nullable()->change();
            $table->date('received_on')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('hotel_deposits')->whereNull('received_on')->exists()) {
            throw new RuntimeException('Des cautions ne sont pas encore reçues : annuler les réservations avant ce retour arrière.');
        }
        Schema::table('hotel_deposits', function (Blueprint $table) {
            $table->string('method', 20)->nullable(false)->change();
            $table->date('received_on')->nullable(false)->change();
        });
    }
};
