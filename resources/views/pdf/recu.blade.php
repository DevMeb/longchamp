{{-- Maquette : DocRecu --}}
@extends('pdf.cadre')

@use('App\Money\Money')

@section('titre', 'Reçu '.$paiement->receipt_number)

@section('reference')
    <div class="titre">Reçu</div>
    N° {{ $paiement->receipt_number }}
@endsection

@section('contenu')
    <p class="titre">Attestation de paiement en espèces</p>

    <p>
        {{ $etablissement->name ?? 'L’hôtel' }} atteste avoir reçu de <strong>{{ $locataire }}</strong> la somme de
        <strong>{{ Money::formatFull($paiement->amount_cents) }}</strong> ({{ $enLettres }}), <strong>en espèces</strong>,
        le <strong>{{ $paiement->received_on->locale('fr')->isoFormat('D MMMM YYYY') }}</strong>.
    </p>

    @foreach ($factures as $part)
        <p>
            Pour : {{ $part->invoice->lines->first()?->label }} (facture N° {{ $part->invoice->number }}) : {{ Money::formatFull($part->amount_cents) }}.<br>
            Reste à payer sur cette facture après ce paiement : <strong>{{ Money::formatFull($part->invoice->remaining()) }}</strong>.
        </p>
    @endforeach

    @if ($avance > 0) <p>Payé d'avance : <strong>{{ Money::formatFull($avance) }}</strong>.</p> @endif
    @if ($caution) <p>Reçu aussi, en espèces et à part du loyer : une caution de <strong>{{ $caution }}</strong>.</p> @endif
@endsection
