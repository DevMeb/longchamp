{{-- Contrat, règlement et état des lieux, une seule signature. Contenu figé : App\Hotel\Actions\SignContract --}}
@extends('pdf.cadre')

@section('titre', 'Contrat de location')

@section('reference')
    <div class="titre">Contrat</div>
    @if ($numero) N° {{ $numero }}<br> @endif
    Le {{ $date }}
@endsection

@section('contenu')
    @if ($statut) <p class="titre" style="border: 3px solid #D7192A; padding: 6px 12px 10px; text-align: center">{{ $statut }}</p> @endif
    <p class="titre" style="margin-bottom: 4px">Contrat de location d’une chambre meublée</p>
    <div class="articles serre">
        @foreach ($articles as $rang => $article)
            <h2>{{ $rang + 1 }}. {{ $article['titre'] }}</h2>
            @foreach ($article['textes'] as $texte) <p>{{ $texte }}</p> @endforeach
        @endforeach
    </div>
    <p style="margin-top: 10px"><strong>Annexe 1</strong> : règlement intérieur. <strong>Annexe 2</strong> : état des lieux d’entrée{{ $etat_des_lieux === null ? ' (pas fait à ce jour)' : '' }}. La signature est à la fin et vaut pour l’ensemble.</p>

    <div class="annexe">
        <p class="titre">Annexe 1 : règlement intérieur</p>
        @include('pdf.regles')
    </div>

    <div class="annexe">
        <p class="titre">Annexe 2 : état des lieux d’entrée</p>
        <p>{{ $chambre }} · {{ $locataire }}</p>
        @if ($etat_des_lieux === null)
            <p>Pas d’état des lieux joint à ce jour.</p>
        @else
            <table class="cases">
                <tr><th>Élément</th><th style="width: 90px">État</th><th style="width: 45%">Remarque</th></tr>
                @foreach ($etat_des_lieux['elements'] as $element)
                    <tr><td>{{ $element['titre'] }}</td><td>{{ $element['etat'] }}</td><td>{{ $element['remarque'] }}</td></tr>
                @endforeach
            </table>
            <p>Remis au locataire : <strong>{{ $etat_des_lieux['cles'] ?? 0 }} {{ ($etat_des_lieux['cles'] ?? 0) > 1 ? 'clés' : 'clé' }}, {{ $etat_des_lieux['badges'] ?? 0 }} {{ ($etat_des_lieux['badges'] ?? 0) > 1 ? 'badges' : 'badge' }}</strong></p>
            @if ($images !== [])
                <table class="photos">
                    @foreach (array_chunk($images, 2) as $rangee)
                        <tr>
                            @foreach ($rangee as $image)
                                <td><img src="{{ $image['image'] }}" alt=""><br>Photo : {{ $image['titre'] }}</td>
                            @endforeach
                            @if (count($rangee) === 1) <td></td> @endif
                        </tr>
                    @endforeach
                </table>
            @elseif ($etat_des_lieux['photos'] > 0)
                <p>{{ $etat_des_lieux['photos'] }} {{ $etat_des_lieux['photos'] > 1 ? 'photos' : 'photo' }} à joindre à la signature.</p>
            @endif
        @endif
        <p><strong>Je reconnais avoir lu et accepté le contrat, le règlement intérieur{{ $etat_des_lieux === null ? '' : ' et l’état des lieux' }}.</strong></p>
    </div>
@endsection

@section('signature_gauche')
    <strong>{{ $signataire ? 'Le tuteur' : 'Le locataire' }}</strong>
    @if ($mode === 'paper')
        <p>Signé le ......................</p>
    @elseif ($signature_locataire)
        <div class="images"><img src="{{ $signature_locataire }}" alt=""></div>
    @endif
    @if ($signataire) <p>{{ $signataire }}, pour {{ $locataire }}</p> @endif
@endsection
