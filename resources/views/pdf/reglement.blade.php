{{-- À afficher dans l'hôtel : App\Hotel\Services\HotelDocuments::rulesPoster() --}}
@extends('pdf.cadre', ['sans_signature' => true])

@section('titre', 'Règlement intérieur')

@section('contenu')
    <p class="titre" style="text-align: center">Règlement intérieur</p>
    <div style="font-size: 12.5pt; line-height: 1.15">@include('pdf.regles')</div>
@endsection
