<?php

namespace Database\Seeders;

use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\BillingPeriod;
use App\Hotel\Services\HotelCalendar;
use App\Settings\Models\Establishment;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Hôtel FICTIF pour le développement : noms, numéros, loyers et prix viennent des maquettes
 * (~/DevMeb/docs/specs/hotel-maquettes). Seule la répartition par étage suit le cahier des charges.
 */
class HotelDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeders interdits en production.');
        }

        Establishment::current()->update([
            'legal_name' => 'SOCIÉTÉ FICTIVE', 'name' => 'Le Longchamp · Hôtel (FICTIF)', 'iban' => 'FR00 0000 0000 0000 0000 0000 000', 'bic' => 'FICTFRPP', 'address' => '1 rue Fictive, 75000 Paris', 'phone' => '01 00 00 00 00',
            'siret' => '000 000 000 00000', 'bank_name' => 'Banque fictive', 'signatory_name' => 'Camille Fictif', 'signatory_title' => 'gérant', 'vat_notice' => 'Mention TVA fictive',
        ]);

        $wc = ['private_wc' => true];
        $partage = ['shared_kitchen_wc' => true];
        // [numéro, zone, équipement, prix seul, prix à deux, prénom, nom, loyer]
        $chambres = [
            ['1', ZoneCode::GroundFloor, $wc, 450, 530, 'Karim', 'Bertin', 450],
            ['2', ZoneCode::FirstFloor, [], 400, 480, 'Sylvie', 'Renard', 450],
            ['3', ZoneCode::FirstFloor, $wc, 420, 500, null, null, null],
            ['4', ZoneCode::FirstFloor, [], 400, 480, 'Ahmed', 'Tissot', 450],
            ['5', ZoneCode::Private, $partage, 380, 460, 'Jean-Marc', 'Dubois', 450],
            ['6', ZoneCode::Private, $partage, 380, 460, 'Fatou', 'Simon', 380],
            ['7', ZoneCode::Private, $partage, 380, 460, null, null, null],
            ['8', ZoneCode::SecondFloor, $wc, 440, 520, 'Paul', 'Morel', 520],
            ['9', ZoneCode::SecondFloor, [], 380, 460, 'Nadia', 'Klein', 400],
            ['10', ZoneCode::SecondFloor, $wc, 420, 500, null, null, null],
            ['11', ZoneCode::SecondFloor, [], 380, 460, 'Yannick', 'Leroy', 380],
            ['12', ZoneCode::SecondFloor, [], 380, 460, 'Samir', 'Olivier', 380],
            ['13', ZoneCode::SecondFloor, $wc, 750, 820, 'Brigitte', 'Vidal', 650],
            ['14', ZoneCode::SecondFloor, [], 380, 460, 'Moussa', 'Denis', 450],
            ['15', ZoneCode::SecondFloor, [], 380, 460, 'Claude', 'Fabre', 380],
        ];

        foreach ($chambres as [$numero, $zone, $equipement, $seul, $deux, $prenom, $nom, $loyer]) {
            $room = Room::factory()->inZone($zone)->create([
                'number' => $numero,
                'price_single_cents' => $seul * 100,
                'price_double_cents' => $deux * 100,
                ...$equipement,
            ]);

            if ($prenom !== null) {
                Stay::factory()->for(Person::factory()->state(['first_name' => $prenom, 'last_name' => $nom]))
                    ->inRoom($room, $loyer * 100, '2026-02-03')
                    // Facturé à partir de la prochaine échéance : pas de rattrapage depuis février
                    ->state(['billing_starts_on' => BillingPeriod::nextDueDate(HotelCalendar::today(), 3)])
                    ->create();
            }
        }

        // « Qui l'a louée » : anciens locataires de la chambre 13
        $treize = Room::firstWhere('number', '13') ?? throw new RuntimeException('Chambre 13 absente.');
        foreach ([['Jean', 'Petit', '2025-03-01', '2026-01-31'], ['Aline', 'Garnier', '2024-10-01', '2025-02-28']] as [$prenom, $nom, $du, $au]) {
            Stay::factory()->for(Person::factory()->state(['first_name' => $prenom, 'last_name' => $nom]))
                ->inRoom($treize, 60_000, $du, $au)->create();
        }
    }
}
