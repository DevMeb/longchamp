<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('titre')</title>
    {{-- Maquettes : documents/DocFacture et DocRecu. DomPDF : mise en page par tableaux, pas de flexbox.
         DejaVu Sans prend le relais pour les lettres absentes d'Atkinson. --}}
    <style>
        @font-face { font-family: 'Atkinson'; font-weight: 400; src: url('file://{{ resource_path('fonts/AtkinsonHyperlegible-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Atkinson'; font-weight: 700; src: url('file://{{ resource_path('fonts/AtkinsonHyperlegible-Bold.ttf') }}') format('truetype'); }
        @page { margin: 15mm 19mm; }
        body { font-family: 'Atkinson', 'DejaVu Sans', sans-serif; font-size: 11.5pt; line-height: 1.05; color: #111111; }
        p { margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .droite { text-align: right; }
        .titre { font-size: 21pt; font-weight: bold; line-height: 1.1; }
        .entete { border-bottom: 3px solid #D7192A; margin-bottom: 16px; }
        .entete td { padding-bottom: 12px; }
        .entete img { height: 38px; margin-bottom: 6px; }
        .deux { margin-bottom: 16px; }
        .deux td { width: 50%; }
        .cases { margin-bottom: 16px; }
        .cases td, .cases th { border: 1px solid #8A8A8A; padding: 4px 10px 6px; }
        .cases th { background: #F0F0F0; }
        .montant { width: 130px; text-align: right; }
        .totaux { width: 72%; margin-left: 28%; }
        .totaux .fort { font-weight: bold; }
        .totaux .reste { font-size: 13.5pt; }
        .rib .iban { white-space: nowrap; }
        .photos td { width: 50%; padding: 0 8px 10px 0; }
        .photos tr { page-break-inside: avoid; }
        .photos img { max-width: 310px; max-height: 230px; }
        .annexe { page-break-before: always; }
        .articles h2 { font-size: 13pt; margin: 12px 0 3px; }
        .articles p { margin-bottom: 5px; }
        .serre { font-size: 10.5pt; line-height: 1; }
        .serre h2 { font-size: 11.5pt; margin: 8px 0 2px; }
        .serre p { margin-bottom: 3px; }
        .signature { margin-top: 6px; page-break-inside: avoid; }
        .signature .images { margin-top: 6px; }
        .signature img { max-height: 85px; max-width: 220px; }
    </style>
</head>
<body>
    <table class="entete">
        <tr>
            <td>
                <img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(resource_path('images/entete-hotel.png'))) }}" alt="Le Longchamp · Hôtel"><br>
                {{ $etablissement->legal_name }}<br>
                {{ $etablissement->address }}<br>
                @if ($etablissement->phone || $etablissement->email) {{ implode(' · ', array_filter([$etablissement->phone, $etablissement->email])) }}<br> @endif
                {{ $etablissement->registration() }}
            </td>
            <td class="droite" style="width: 34%">@yield('reference')</td>
        </tr>
    </table>

    @yield('contenu')

    @unless ($sans_signature ?? false)
    <table class="signature">
        <tr>
            <td style="width: 50%; padding-right: 16px">@yield('signature_gauche')</td>
            <td>
                <strong>Signature et cachet</strong>
                <div class="images">
                    @if ($signature) <img src="{{ $signature }}" alt=""><br> @endif
                    @if ($cachet) <img src="{{ $cachet }}" alt=""> @endif
                </div>
            </td>
        </tr>
    </table>
    @endunless
    @yield('apres_signature')
</body>
</html>
