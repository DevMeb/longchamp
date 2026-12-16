<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Models\Contact;
use App\Hotel\Models\Organization;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/**
 * Tuteur d'un locataire et adresses qui recevront ses factures (« envoyé à »). La facture reste au nom du
 * locataire. Un même organisme suit souvent plusieurs locataires : il est partagé, ses référents aussi.
 */
class SetGuardian
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /** @param  list<array{nom: string, email: string}>  $adresses */
    public function handle(Stay $stay, ?string $nom, ?string $telephone, array $adresses): void
    {
        DB::transaction(function () use ($stay, $nom, $telephone, $adresses): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $tuteur = null;
            $contacts = [];

            if ($nom !== null) {
                $tuteur = Organization::firstOrCreate(['kind' => Organization::TUTEUR, 'name' => $nom]);
                $tuteur->update(['phone' => $telephone]);
                foreach ($adresses as $adresse) {
                    $contacts[] = Contact::updateOrCreate(
                        ['organization_id' => $tuteur->id, 'email' => $adresse['email']],
                        ['name' => $adresse['nom']],
                    )->id;
                }
            }

            $stay->update(['guardian_organization_id' => $tuteur?->id]);
            $stay->recipients()->sync($contacts);
            // Ni nom ni adresse dans le journal : une tutelle est une information sensible
            $this->logActivity->handle($tuteur === null ? 'hotel.tuteur.retire' : 'hotel.tuteur.modifie', $stay, after: ['adresses' => count($contacts)]);
        });
    }
}
