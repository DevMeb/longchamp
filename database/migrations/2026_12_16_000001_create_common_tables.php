<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables communes (socle « Le Longchamp », ~/DevMeb/docs/specs/hotel-social-donnees.md).
 * Aucune ne dépend d'une table `hotel_*` : les liens vers un module passent par un couple type / id.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Une seule ligne : l'établissement
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name')->nullable();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('rcs')->nullable();
            $table->string('siret')->nullable();
            $table->string('iban')->nullable();
            $table->string('bic')->nullable();
            $table->string('vat_notice')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('stamp_path')->nullable();
            $table->unsignedTinyInteger('invoice_lead_days')->default(5);
            $table->unsignedTinyInteger('caf_late_day')->default(10);
            $table->unsignedTinyInteger('morning_digest_hour')->default(9);
            $table->unsignedTinyInteger('quote_validity_days')->default(30);
            // Dernière sauvegarde de nuit réussie, notée par le script du serveur
            $table->timestamp('last_backup_at')->nullable();
            $table->timestamps();
        });

        // Numérotation sans trou ni doublon : ligne verrouillée pendant l'incrément
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('period', 7);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['type', 'period']);
        });

        // Tout PDF produit, archivé à l'émission sur le disque privé
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('type', 30);
            $table->string('number', 30)->nullable();
            // Un document émis n'est jamais réécrit : une facture corrigée avant paiement donne une version 2
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('path');
            $table->char('sha256', 64);
            $table->timestamp('generated_at');
            $table->timestamp('signed_at')->nullable();
            $table->string('signature_mode', 20)->nullable();
            $table->timestamps();

            $table->unique(['type', 'number', 'version']);
        });

        // Écran « Alertes » (notifications Laravel en base)
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            // Même alerte, même clé : créée une seule fois par personne, même si la tâche de nuit retourne
            $table->string('key', 100)->nullable();
            $table->timestamps();

            $table->unique(['notifiable_type', 'notifiable_id', 'key']);
        });

        // Journal d'activité : on ajoute, on ne modifie jamais
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['activity_log', 'notifications', 'documents', 'number_sequences', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
