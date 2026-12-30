{{-- Maquette : DocFacture. Contenu figé à l'émission : App\Hotel\Services\HotelDocuments::invoiceData() --}}
@extends('pdf.cadre')

@section('titre', 'Facture '.$numero)

@section('reference')
    <div class="titre">Facture</div>
    N° {{ $numero }}<br>
    Date : {{ $date }}
@endsection

@section('contenu')
    {{-- Au nom du locataire seul : le tuteur n'est pas mentionné (décision du 29/12/2026) --}}
    <p><strong>Locataire</strong><br>{{ $locataire }}<br>{{ $chambre }}</p>

    <table class="cases">
        <tr><th>Description</th><th class="montant">Montant</th></tr>
        @foreach ($lignes as $ligne)
            <tr><td>{{ $ligne['libelle'] }}</td><td class="montant">{{ $ligne['montant'] }}</td></tr>
        @endforeach
    </table>

    @if ($remarque ?? null) <p><strong>Remarque</strong> : {{ $remarque }}</p> @endif

    @if ($payee_le ?? null)
        <table class="cases">
            <tr><th colspan="2">Paiements de cette facture</th></tr>
            @foreach ($paiements as $paiement)
                <tr><td>{{ $paiement['libelle'] }}</td><td class="montant">{{ $paiement['montant'] }}</td></tr>
            @endforeach
        </table>
    @elseif (! ($divers ?? false) && (($derniere_apl ?? null) || ($dernieres_especes ?? null)))
        <table class="cases">
            <tr><th colspan="2">Derniers versements reçus</th></tr>
            @if ($derniere_apl) <tr><td>APL reçue de la CAF le {{ $derniere_apl['date'] }}</td><td class="montant">{{ $derniere_apl['montant'] }}</td></tr> @endif
            @if ($dernieres_especes) <tr><td>Espèces reçues le {{ $dernieres_especes['date'] }}</td><td class="montant">{{ $dernieres_especes['montant'] }}</td></tr> @endif
        </table>
    @endif

    <table class="cases totaux">
        <tr><td>Total</td><td class="montant fort">{{ $total }}</td></tr>
        @unless ($divers ?? false) <tr><td>Déjà versé par la CAF</td><td class="montant">− {{ $par_caf }}</td></tr> @endunless
        <tr><td>Déjà versé par le locataire</td><td class="montant">− {{ $par_locataire }}</td></tr>
        @if ($anterieur ?? null) <tr><td>Reste dû des mois précédents<br>(facture {{ $anterieur_numeros }}, au {{ $situation_le }})</td><td class="montant">+ {{ $anterieur }}</td></tr> @endif
        @if ($attendu_caf ?? null) <tr><td>Attendu de la CAF</td><td class="montant">− {{ $attendu_caf }}</td></tr> @endif
        <tr><th>Reste à payer{{ ($attendu_caf ?? null) ? ' par le locataire' : '' }}</th><th class="montant reste">{{ $a_payer ?? $reste }}</th></tr>
    </table>

    @if ($payee_le ?? null)
        <p class="titre" style="border: 3px solid #111111; padding: 6px 12px 10px; text-align: center">PAYÉE le {{ $payee_le }}</p>
    @else
        <p>
            À payer avant le <strong>{{ $echeance }}</strong>, en espèces à l'accueil ou par virement.
        </p>
    @endif
    <p>{{ $etablissement->vat_notice }}</p>
@endsection

@section('apres_signature')
    @if (($images ?? []) !== [])
        <div class="annexe">
            <p class="titre">Photos</p>
            <p>Facture N° {{ $numero }} · {{ $locataire }}</p>
            <table class="photos">
                @foreach (array_chunk($images, 2) as $rangee)
                    <tr>@foreach ($rangee as $image) <td><img src="{{ $image }}" alt=""></td> @endforeach @if (count($rangee) === 1) <td></td> @endif</tr>
                @endforeach
            </table>
        </div>
    @endif
@endsection

@section('signature_gauche')
    @unless ($payee_le ?? null)
    <table class="cases rib">
        <tr><th>Pour payer par virement</th></tr>
        <tr><td>
            Titulaire : {{ $etablissement->legal_name }}<br>
            @if ($etablissement->bank_name) Banque : {{ $etablissement->bank_name }}<br> @endif
            IBAN :<br><strong class="iban">{{ $etablissement->formattedIban() }}</strong><br>
            @if ($etablissement->bic) BIC : <strong>{{ $etablissement->bic }}</strong><br> @endif
            Référence à écrire :<br><strong>{{ $reference ?? $numero }}</strong>
        </td></tr>
    </table>
    @endunless
@endsection
