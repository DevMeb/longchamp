{{-- Maquette : DocFacture --}}
@extends('pdf.cadre')

@use('App\Money\Money')

@section('titre', 'Facture '.$facture->number)

@section('reference')
    <div class="titre">Facture</div>
    N° {{ $facture->number }}<br>
    Date : {{ $facture->issue_date->locale('fr')->isoFormat('D MMMM YYYY') }}
@endsection

@section('contenu')
    <p><strong>Locataire</strong><br>{{ $locataire }}<br>{{ $chambre }}</p>

    <table class="lignes">
        <tr><th>Description</th><th class="droite">Montant</th></tr>
        @foreach ($facture->lines as $ligne)
            <tr><td>{{ $ligne->label }}</td><td class="droite">{{ Money::formatFull($ligne->amount_cents) }}</td></tr>
        @endforeach
    </table>

    <table class="totaux">
        <tr><td>Total</td><td class="droite">{{ Money::formatFull($facture->total()) }}</td></tr>
        <tr><td>Déjà versé par la CAF</td><td class="droite">− {{ Money::formatFull($parCaf) }}</td></tr>
        <tr><td>Déjà versé par le locataire</td><td class="droite">− {{ Money::formatFull($parLocataire) }}</td></tr>
        <tr class="reste"><td>Reste à payer</td><td class="droite">{{ Money::formatFull($facture->remaining()) }}</td></tr>
    </table>

    <p>
        À payer avant le <strong>{{ $facture->due_date->locale('fr')->isoFormat('D MMMM YYYY') }}</strong>, en espèces à l'accueil
        @if ($etablissement->iban) ou par virement : IBAN {{ $etablissement->iban }}@else ou par virement @endif.
    </p>
    @if ($etablissement->vat_notice) <p class="petit">{{ $etablissement->vat_notice }}</p> @endif
@endsection
