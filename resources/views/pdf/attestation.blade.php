{{-- Maquette : DocAttestation. Texte validé le 30/12/2026 : App\Hotel\Services\ResidenceCertificate --}}
@extends('pdf.cadre')

@section('titre', 'Attestation de résidence')

@section('reference')
    Le {{ $date }}
@endsection

@section('contenu')
    <p class="titre" style="text-align: center; margin: 24px 0 28px">Attestation de résidence</p>

    <div style="font-size: 13pt; line-height: 1.3">
        <p>
            Je soussigné(e), <strong>{{ $signataire }}</strong>, {{ $qualite }} de {{ $etablissement->legal_name }}, exploitant
            «&nbsp;{{ $etablissement->name }}&nbsp;», {{ $etablissement->address }}, atteste que <strong>{{ $locataire }}</strong>
            réside dans l’établissement, chambre <strong>{{ $chambre }}</strong>, depuis le <strong>{{ $arrivee }}</strong>.
        </p>
        <p>{{ $sejour }}.</p>
        @if ($loyer) <p>Loyer mensuel : <strong>{{ $loyer }}</strong>.</p> @endif
        <p style="margin-bottom: 28px">Attestation délivrée à la demande de l’intéressé(e) pour servir et valoir ce que de droit.</p>
    </div>
@endsection

@section('signature_gauche')
    Fait {{ $etablissement->city() === '' ? '' : 'à '.$etablissement->city().', ' }}le {{ $date }}
@endsection
