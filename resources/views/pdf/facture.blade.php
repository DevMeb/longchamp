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

    <table class="totaux">
        <tr><td>Total</td><td class="droite">{{ $total }}</td></tr>
        <tr><td>Déjà versé par la CAF</td><td class="droite">− {{ $par_caf }}</td></tr>
        <tr><td>Déjà versé par le locataire</td><td class="droite">− {{ $par_locataire }}</td></tr>
        <tr class="reste"><td>Reste à payer</td><td class="droite">{{ $reste }}</td></tr>
    </table>

    <p>
        À payer avant le <strong>{{ $echeance }}</strong>, en espèces à l'accueil ou par virement{{ $etablissement->iban ? ' : IBAN '.$etablissement->iban : '' }}.
    </p>
    <p class="petit">{{ $etablissement->vat_notice }}</p>
@endsection
