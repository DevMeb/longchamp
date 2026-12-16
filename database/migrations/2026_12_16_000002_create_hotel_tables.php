<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du module Hôtel (~/DevMeb/docs/specs/hotel-social-donnees.md).
 * - Montants en centimes, entiers. Aucun solde stocké.
 * - Rien ne s'efface : toutes les clés étrangères sont en `restrict`.
 * - Colonnes calculées `is_open` / `is_active` : valent 1 ou NULL. Un index unique ignore les NULL,
 *   la base elle-même refuse donc deux occupants dans une chambre ou deux séjours actifs.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- Lieux
        Schema::create('hotel_zones', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->unsignedTinyInteger('position');
            $table->timestamps();
        });

        Schema::create('hotel_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 10)->unique();
            $table->foreignId('zone_id')->constrained('hotel_zones')->restrictOnDelete();
            $table->boolean('private_wc')->default(false);
            $table->boolean('shared_kitchen_wc')->default(false);
            $table->unsignedTinyInteger('max_occupants')->default(2);
            $table->unsignedInteger('price_single_cents');
            $table->unsignedInteger('price_double_cents')->nullable();
            $table->timestamps();
        });

        // --- Personnes et organismes (pas de date de naissance, décision du 15/12/2026)
        Schema::create('hotel_people', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
        });

        Schema::create('hotel_organizations', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('hotel_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('hotel_organizations')->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        // Devis (lot 2). Le séjour issu d'un devis se retrouve par hotel_stays.quote_id.
        Schema::create('hotel_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('organization_id')->constrained('hotel_organizations')->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('hotel_contacts')->restrictOnDelete();
            $table->string('guest_name')->nullable();
            $table->foreignId('person_id')->nullable()->constrained('hotel_people')->restrictOnDelete();
            $table->date('start_date');
            $table->unsignedSmallInteger('nights');
            $table->unsignedTinyInteger('occupants')->default(1);
            $table->unsignedInteger('price_per_night_cents');
            $table->unsignedInteger('total_cents');
            $table->string('status', 20);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        // --- Séjours
        Schema::create('hotel_stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('hotel_people')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20)->index();
            $table->date('start_date');
            $table->unsignedTinyInteger('billing_day')->nullable();
            // Première période facturée par l'application : start_date pour une arrivée, la première échéance
            // après la reprise pour un locataire déjà présent (sinon le rattrapage remonterait à son arrivée)
            $table->date('billing_starts_on');
            $table->date('planned_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('payer', 20)->default('person');
            $table->foreignId('payer_organization_id')->nullable()->constrained('hotel_organizations')->restrictOnDelete();
            $table->foreignId('payer_contact_id')->nullable()->constrained('hotel_contacts')->restrictOnDelete();
            // Tuteur (UDAF, mandataire…) : il reçoit les factures, qui restent au nom du locataire
            $table->foreignId('guardian_organization_id')->nullable()->constrained('hotel_organizations')->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->unique()->constrained('hotel_quotes')->restrictOnDelete();
            // Reprise : positif = doit déjà, négatif = a payé d'avance
            $table->integer('opening_balance_cents')->default(0);
            // Reprise seulement : versement habituel de la CAF, en attendant le premier noté dans l'application
            $table->unsignedInteger('opening_caf_cents')->nullable();
            // Reprise : part du solde de départ que la CAF n'a pas encore versée (0 = tout est dû par le locataire)
            $table->unsignedInteger('opening_caf_due_cents')->default(0);
            // Posée par l'écran « Faire entrer » : le même formulaire renvoyé ne crée pas un second séjour
            $table->uuid('submission_key')->nullable()->unique();
            $table->unsignedTinyInteger('is_active')->nullable()->virtualAs("case when status = 'active' then 1 end");
            $table->timestamps();

            $table->unique(['person_id', 'is_active']);
        });

        // « Envoyé à », distinct de « facturé à » : personnes qui reçoivent les factures d'un séjour
        Schema::create('hotel_stay_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('hotel_contacts')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['stay_id', 'contact_id']);
        });

        // from_date : premier jour. to_date : jour du départ ou du changement, la chambre est libre ce jour-là.
        // Une ligne ouverte est toujours fermée dans la transaction qui termine ou annule le séjour.
        Schema::create('hotel_stay_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->foreignId('room_id')->constrained('hotel_rooms')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->unsignedTinyInteger('is_open')->nullable()->virtualAs('case when to_date is null then 1 end');
            $table->timestamps();

            $table->unique(['room_id', 'is_open']);
            $table->unique(['stay_id', 'is_open']);
        });

        Schema::create('hotel_stay_rents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('unit', 10);
            $table->unsignedTinyInteger('occupants')->default(1);
            // Valable jusqu'à la ligne suivante : pas de date de fin, qui pourrait la contredire
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['stay_id', 'effective_from']);
        });

        // Aucun montant : l'APL varie d'un mois à l'autre
        Schema::create('hotel_stay_caf_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->string('status', 20);
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['stay_id', 'effective_from']);
        });

        // --- Argent
        Schema::create('hotel_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->string('bill_to', 20)->default('person');
            $table->foreignId('organization_id')->nullable()->constrained('hotel_organizations')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('issue_date');
            $table->date('due_date')->index();
            $table->string('kind', 20);
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            // Contenu imprimé, figé à l'émission : le PDF ne dépend pas du moment où il est fabriqué
            $table->json('print_data')->nullable();
            $table->unsignedTinyInteger('is_valid')->nullable()->virtualAs("case when cancelled_at is null and kind <> 'extra' then 1 end");
            $table->timestamps();

            // Une seule facture valable par période : la création automatique peut tourner plusieurs fois sans
            // doublon, et le patron peut refaire une facture annulée par erreur (décision du 15/12/2026)
            $table->unique(['stay_id', 'period_start', 'kind', 'is_valid']);
        });

        Schema::create('hotel_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('hotel_invoices')->restrictOnDelete();
            $table->string('label');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('amount_cents');
            $table->timestamps();
        });

        Schema::create('hotel_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->string('payer_kind', 20);
            $table->foreignId('organization_id')->nullable()->constrained('hotel_organizations')->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            // Vide pour une caution gardée pour une dette (payer_kind = deposit)
            $table->string('method', 20)->nullable();
            $table->date('received_on');
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->string('note')->nullable();
            $table->string('overpayment_decision', 20)->nullable();
            // Part de l'argent en trop que le patron a choisi de garder et qui n'a pas encore servi
            $table->unsignedInteger('kept_cents')->default(0);
            $table->json('print_data')->nullable();
            // Posée par l'écran : un double appui sur « Enregistrer » ne crée qu'un paiement
            $table->uuid('submission_key')->nullable()->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hotel_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('hotel_payments')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('hotel_invoices')->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->timestamps();

            $table->unique(['payment_id', 'invoice_id']);
        });

        Schema::create('hotel_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('method', 20);
            $table->date('received_on');
            $table->string('settlement', 20)->nullable();
            $table->unsignedInteger('returned_cents')->nullable();
            $table->unsignedInteger('kept_cents')->nullable();
            $table->string('kept_reason')->nullable();
            $table->date('settled_on')->nullable();
            // Saisie par erreur : annulée, puis ressaisie
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('is_valid')->nullable()->virtualAs('case when cancelled_at is null then 1 end');
            $table->timestamps();

            $table->unique(['stay_id', 'is_valid']);
        });

        Schema::create('hotel_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('hotel_stays')->restrictOnDelete();
            // Trop-perçu rendu : le paiement dont il vient
            $table->foreignId('payment_id')->nullable()->constrained('hotel_payments')->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('method', 20);
            $table->date('refunded_on');
            $table->string('reason', 20);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = [
            'hotel_refunds', 'hotel_deposits', 'hotel_payment_allocations', 'hotel_payments', 'hotel_invoice_lines',
            'hotel_invoices', 'hotel_stay_caf_statuses', 'hotel_stay_rents', 'hotel_stay_rooms', 'hotel_stay_recipients', 'hotel_stays',
            'hotel_quotes', 'hotel_contacts', 'hotel_organizations', 'hotel_people', 'hotel_rooms', 'hotel_zones',
        ];
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
