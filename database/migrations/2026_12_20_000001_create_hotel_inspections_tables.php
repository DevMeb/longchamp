<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * États des lieux (~/DevMeb/docs/rapports/2026-12-19-longchamp-conception-contrat-etat-des-lieux.md).
 * Rattachés à l'occupation d'une chambre, pas au séjour : un locataire peut changer de chambre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_room_id')->constrained('hotel_stay_rooms')->restrictOnDelete();
            $table->string('direction', 10);
            $table->unsignedTinyInteger('keys_count')->nullable();
            $table->string('mode', 10)->nullable();
            $table->string('refusal_reason', 300)->nullable();
            $table->string('signature_path')->nullable();
            $table->char('signature_sha256', 64)->nullable();
            // Contenu imprimé, figé quand le patron touche « Terminer »
            $table->json('print_data')->nullable();
            $table->timestamp('closed_at')->nullable();
            // Sur papier : terminé seulement quand la feuille signée est en photo
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('is_valid')->nullable()->virtualAs('case when cancelled_at is null then 1 end');
            $table->timestamps();

            $table->unique(['stay_room_id', 'direction', 'is_valid']);
        });

        Schema::create('hotel_inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('hotel_inspections')->restrictOnDelete();
            $table->string('element', 30);
            $table->string('label');
            $table->unsignedTinyInteger('position');
            $table->string('state', 20)->default('good');
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->unique(['inspection_id', 'element']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_inspection_items');
        Schema::dropIfExists('hotel_inspections');
    }
};
