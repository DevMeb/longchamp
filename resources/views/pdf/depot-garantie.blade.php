{{-- Contenu figé : App\Hotel\Services\HotelDocuments::depositData(). Titre et numéros à part : décision du 30/12/2026 --}}
@extends('pdf.cadre')

@section('titre', 'Dépôt de garantie '.$numero)

@section('reference')
    N° {{ $numero }}<br>
    Date : {{ $date }}
@endsection

@section('contenu')
    <p class="titre">Demande de dépôt de garantie</p>

    <p><strong>Locataire</strong><br>{{ $locataire }}<br>{{ $chambre }}, arrivée le {{ $arrivee }}</p>

    <table class="cases">
        <tr><th>Description</th><th class="montant">Montant</th></tr>
        <tr><td>Dépôt de garantie (caution)</td><td class="montant">{{ $montant }}</td></tr>
        @if ($recu_le) <tr><td>Reçu en espèces le {{ $recu_le }}</td><td class="montant">− {{ $montant }}</td></tr> @endif
        <tr><th>Reste à payer</th><th class="montant">{!! $recu_le ? '0,00&nbsp;€' : e($montant) !!}</th></tr>
    </table>

    @if ($recu_le)
    <p class="titre" style="border: 3px solid #111111; padding: 6px 12px 10px; text-align: center">SOLDÉE</p>

    <p>
        {{ $etablissement->legal_name }} a reçu <strong>{{ $montant }}</strong> ({{ $en_lettres }}), <strong>en espèces</strong>,
        le <strong>{{ $recu_le }}</strong>.
    </p>
    @else
    <p>À payer avant l’arrivée, <strong>en espèces</strong>, à l’accueil : {{ $en_lettres }}.</p>
    @endif
    <p>
        Cette somme n’est pas un loyer. Elle est rendue au départ du locataire, moins les loyers encore dus et le coût des
        dégradations, justificatifs à l’appui.
    </p>
@endsection
