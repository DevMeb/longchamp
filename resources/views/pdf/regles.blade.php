{{-- Règlement intérieur, commun à l'annexe du contrat et à l'affiche. Numérotation continue --}}
@php($numero_regle = 0)
<div class="articles">
    @foreach ($reglement as $partie)
        <h2>{{ $partie['titre'] }}</h2>
        @foreach ($partie['regles'] as $regle)
            <p>{{ ++$numero_regle }}. {{ $regle }}</p>
        @endforeach
    @endforeach
</div>
