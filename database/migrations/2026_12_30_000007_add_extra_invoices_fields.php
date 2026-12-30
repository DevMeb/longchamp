<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Facture divers (perte, dégât) : remarque imprimée, élément de chaque ligne pour reproposer son dernier prix. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_invoices', function (Blueprint $table) {
            $table->string('note', 300)->nullable()->after('kind');
            // Posée par l'écran : un double appui ne facture pas deux fois
            $table->uuid('submission_key')->nullable()->unique()->after('note');
        });
        Schema::table('hotel_invoice_lines', function (Blueprint $table) {
            $table->string('element', 30)->nullable()->index()->after('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_invoice_lines', function (Blueprint $table) {
            $table->dropIndex(['element']);
            $table->dropColumn('element');
        });
        Schema::table('hotel_invoices', function (Blueprint $table) {
            $table->dropUnique(['submission_key']);
            $table->dropColumn(['note', 'submission_key']);
        });
    }
};
