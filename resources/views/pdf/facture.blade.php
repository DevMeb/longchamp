{{-- Maquette : DocFacture. Contenu figé à l'émission : App\Hotel\Services\HotelDocuments::invoiceData() --}}
@extends('pdf.cadre')

@section('titre', 'Facture '.$numero)

@section('reference')
    <div class="titre">Facture</div>
    N° {{ $numero }}<br>
    Date : {{ $date }}
@endsection

@section('contenu')
    <p><strong>Locataire</strong><br>{{ $locataire }}<br>{{ $chambre }}</p>

    <table class="lignes">
        <tr><th>Description</th><th class="droite">Montant</th></tr>
        @foreach ($lignes as $ligne)
            <tr><td>{{ $ligne['libelle'] }}</td><td class="droite">{{ $ligne['montant'] }}</td></tr>
        @endforeach
    </table>

    @if (($derniere_apl ?? null) || ($dernieres_especes ?? null))
        <table class="versements">
            <tr><th colspan="2">Derniers versements reçus</th></tr>
            @if ($derniere_apl) <tr><td>APL reçue de la CAF le {{ $derniere_apl['date'] }}</td><td class="droite">{{ $derniere_apl['montant'] }}</td></tr> @endif
            @if ($dernieres_especes) <tr><td>Espèces reçues le {{ $dernieres_especes['date'] }}</td><td class="droite">{{ $dernieres_especes['montant'] }}</td></tr> @endif
        </table>
    @endif

    <table class="totaux">
        <tr><td>Total</td><td class="droite">{{ $total }}</td></tr>
        <tr><td>Versé par la CAF sur cette facture</td><td class="droite">− {{ $par_caf }}</td></tr>
        <tr><td>Versé par le locataire sur cette facture</td><td class="droite">− {{ $par_locataire }}</td></tr>
        <tr class="reste"><td>Reste à payer</td><td class="droite">{{ $reste }}</td></tr>
    </table>

    <p>
        À payer avant le <strong>{{ $echeance }}</strong>, en espèces à l'accueil ou par virement :<br>
        IBAN <strong>{{ $etablissement->iban }}</strong>@if ($etablissement->bic) · BIC <strong>{{ $etablissement->bic }}</strong> @endif
    </p>
    <p class="petit">{{ $etablissement->vat_notice }}</p>
@endsection
