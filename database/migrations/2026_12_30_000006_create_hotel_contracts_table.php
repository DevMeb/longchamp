<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Contrat signé une seule fois, avec le règlement intérieur et l'état des lieux en annexes (décision du 30/12/2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            // Annexe 2. Vide pour un locataire déjà là, sans état des lieux
            $table->foreignId('inspection_id')->nullable()->constrained('hotel_inspections')->restrictOnDelete();
            $table->string('mode', 10);
            $table->string('signature_path')->nullable();
            $table->char('signature_sha256', 64)->nullable();
            // Texte exact qui a été signé
            $table->json('print_data');
            // Sur papier : terminé seulement quand la feuille signée est en photo
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('is_valid')->nullable()->virtualAs('case when cancelled_at is null then 1 end');
            $table->timestamps();

            $table->unique(['stay_id', 'is_valid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_contracts');
    }
};
