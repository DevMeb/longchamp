{{-- Maquette : DocRecu. Contenu figé au moment du paiement : App\Hotel\Services\HotelDocuments::receiptData() --}}
@extends('pdf.cadre')

@section('titre', 'Reçu '.$numero)

@section('reference')
    <div class="titre">Reçu</div>
    N° {{ $numero }}
@endsection

@section('contenu')
    <p class="titre">Attestation de paiement en espèces</p>

    <p>
        {{ $etablissement->legal_name }} atteste avoir reçu de <strong>{{ $locataire }}</strong> la somme de
        <strong>{{ $montant }}</strong> ({{ $en_lettres }}), <strong>en espèces</strong>, le <strong>{{ $date }}</strong>.
    </p>

    @foreach ($factures as $facture)
        <p>
            Pour : {{ $facture['libelle'] }} (facture N° {{ $facture['numero'] }}) : {{ $facture['montant'] }}.<br>
            Reste à payer sur cette facture après ce paiement : <strong>{{ $facture['reste'] }}</strong>.
        </p>
    @endforeach

    @if ($avance) <p>Payé en plus : <strong>{{ $avance }}</strong>.</p> @endif
    @if ($caution) <p>Reçu aussi, en espèces et à part du loyer : une caution de <strong>{{ $caution }}</strong>.</p> @endif
@endsection
