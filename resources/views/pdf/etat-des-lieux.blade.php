{{-- Maquette : DocEtatDesLieux. Contenu figé à la fin : App\Hotel\Services\HotelDocuments::inspectionData() --}}
@extends('pdf.cadre')

@section('titre', 'État des lieux, '.$chambre)

@section('reference')
    <div class="titre">État des lieux {{ ($sortie ?? false) ? 'de sortie' : 'd’entrée' }}</div>
    {{ $chambre }}<br>
    Le {{ $date }}
@endsection

@section('contenu')
    <p><strong>Locataire</strong><br>{{ $locataire }}</p>

    <table class="cases">
        <tr><th>Élément</th>@if ($sortie ?? false) <th style="width: 80px">Entrée</th><th style="width: 80px">Sortie</th><th style="width: 38%">Remarque</th> @else <th style="width: 90px">État</th><th style="width: 45%">Remarque</th> @endif</tr>
        @foreach ($elements as $element)
            <tr><td>{{ $element['titre'] }}</td>@if ($sortie ?? false) <td>{{ $element['avant'] ?? '–' }}</td> @endif<td>@if (($sortie ?? false) && ($element['avant'] ?? $element['etat']) !== $element['etat']) <strong>{{ $element['etat'] }}</strong> @else {{ $element['etat'] }} @endif</td><td>{{ $element['remarque'] }}</td></tr>
        @endforeach
    </table>

    {{-- Avant le 30/12/2026 : clés seulement --}}
    @if ($sortie ?? false)
        <p>Rendu par le locataire : <strong>{{ $cles }} {{ $cles > 1 ? 'clés' : 'clé' }}{{ ($entree['cles'] ?? null) === null ? '' : ' sur '.$entree['cles'] }}, {{ $badges }} {{ $badges > 1 ? 'badges' : 'badge' }}{{ ($entree['badges'] ?? null) === null ? '' : ' sur '.$entree['badges'] }}</strong></p>
    @elseif (isset($badges))
        <p>Remis au locataire : <strong>{{ $cles }} {{ $cles > 1 ? 'clés' : 'clé' }}, {{ $badges }} {{ $badges > 1 ? 'badges' : 'badge' }}</strong></p>
    @else
        <p>Clés remises : <strong>{{ $cles }}</strong></p>
    @endif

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
    @endif

    @if ($sortie ?? false)
        <p>{{ $entree === null ? 'Aucun état des lieux d’entrée n’a été fait.' : 'Comparé à l’état des lieux d’entrée du '.$entree['date'].'.' }}</p>
    @else
        <p>Un autre état des lieux sera fait au départ, et les deux seront comparés.</p>
    @endif
@endsection

@section('signature_gauche')
    <strong>Le locataire</strong>
    @if ($mode === 'refused')
        <p>Le locataire n’a pas signé. Motif : {{ $motif }}</p>
    @elseif ($mode === 'paper')
        <p>Signé le ......................</p>
    @elseif ($signature_locataire)
        <div class="images"><img src="{{ $signature_locataire }}" alt=""></div>
    @endif
@endsection
