{{-- Maquette : DocEtatDesLieux. Contenu figé à la fin : App\Hotel\Services\HotelDocuments::inspectionData() --}}
@extends('pdf.cadre')

@section('titre', 'État des lieux, '.$chambre)

@section('reference')
    <div class="titre">État des lieux d’entrée</div>
    {{ $chambre }}<br>
    Le {{ $date }}
@endsection

@section('contenu')
    <p><strong>Locataire</strong><br>{{ $locataire }}</p>

    <table class="cases">
        <tr><th>Élément</th><th style="width: 90px">État</th><th style="width: 45%">Remarque</th></tr>
        @foreach ($elements as $element)
            <tr><td>{{ $element['titre'] }}</td><td>{{ $element['etat'] }}</td><td>{{ $element['remarque'] }}</td></tr>
        @endforeach
    </table>

    {{-- Avant le 30/12/2026 : clés seulement --}}
    @if (isset($badges))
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

    <p>Un autre état des lieux sera fait au départ, et les deux seront comparés.</p>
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
