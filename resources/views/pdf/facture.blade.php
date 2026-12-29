{{-- Maquette : DocFacture. Contenu figé à l'émission : App\Hotel\Services\HotelDocuments::invoiceData() --}}
@extends('pdf.cadre')

@section('titre', 'Facture '.$numero)

@section('reference')
    <div class="titre">Facture</div>
    N° {{ $numero }}<br>
    Date : {{ $date }}
@endsection

@section('contenu')
    <table class="deux">
        <tr>
            <td><strong>Locataire</strong><br>{{ $locataire }}<br>{{ $chambre }}</td>
            <td>@if ($copie_a ?? null) <strong>Copie à</strong><br>{{ $copie_a }} @endif</td>
        </tr>
    </table>

    <table class="cases">
        <tr><th>Description</th><th class="montant">Montant</th></tr>
        @foreach ($lignes as $ligne)
            <tr><td>{{ $ligne['libelle'] }}</td><td class="montant">{{ $ligne['montant'] }}</td></tr>
        @endforeach
    </table>

    @if (($derniere_apl ?? null) || ($dernieres_especes ?? null))
        <table class="cases">
            <tr><th colspan="2">Derniers versements reçus</th></tr>
            @if ($derniere_apl) <tr><td>APL reçue de la CAF le {{ $derniere_apl['date'] }}</td><td class="montant">{{ $derniere_apl['montant'] }}</td></tr> @endif
            @if ($dernieres_especes) <tr><td>Espèces reçues le {{ $dernieres_especes['date'] }}</td><td class="montant">{{ $dernieres_especes['montant'] }}</td></tr> @endif
        </table>
    @endif

    <table class="cases totaux">
        <tr><td>Total</td><td class="montant fort">{{ $total }}</td></tr>
        <tr><td>Déjà versé par la CAF</td><td class="montant">− {{ $par_caf }}</td></tr>
        <tr><td>Déjà versé par le locataire</td><td class="montant">− {{ $par_locataire }}</td></tr>
        @if ($anterieur ?? null) <tr><td>Reste dû des mois précédents<br>(facture {{ $anterieur_numeros }}, au {{ $situation_le }})</td><td class="montant">+ {{ $anterieur }}</td></tr> @endif
        @if ($attendu_caf ?? null) <tr><td>Attendu de la CAF</td><td class="montant">− {{ $attendu_caf }}</td></tr> @endif
        <tr><th>Reste à payer{{ ($attendu_caf ?? null) ? ' par le locataire' : '' }}</th><th class="montant reste">{{ $a_payer ?? $reste }}</th></tr>
    </table>

    <p>
        À payer avant le <strong>{{ $echeance }}</strong>, en espèces à l'accueil ou par virement.
    </p>
    <p>{{ $etablissement->vat_notice }}</p>
@endsection

@section('signature_gauche')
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
@endsection
