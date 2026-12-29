<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Versement habituel de la CAF écrit par le patron, et quand : il vaut jusqu'au prochain versement reçu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_stays', function (Blueprint $table) {
            $table->unsignedInteger('usual_caf_cents')->nullable()->after('opening_caf_due_cents');
            $table->timestamp('usual_caf_set_at')->nullable()->after('usual_caf_cents');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_stays', function (Blueprint $table) {
            $table->dropColumn(['usual_caf_cents', 'usual_caf_set_at']);
        });
    }
};
