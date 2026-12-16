<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('titre')</title>
    {{-- Noir et blanc, lisible en photocopie. DomPDF : mise en page par tableaux, pas de flexbox. --}}
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; line-height: 1.45; color: #111111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .droite { text-align: right; }
        .marque { font-size: 15pt; font-weight: bold; letter-spacing: 1px; }
        .petit { font-size: 9pt; }
        .titre { font-size: 17pt; font-weight: bold; }
        .trait { border-bottom: 2px solid #111111; padding-bottom: 12px; margin-bottom: 18px; }
        .lignes th, .lignes td { border-bottom: 1px solid #999999; padding: 7px 4px; }
        .versements { margin-top: 16px; }
        .versements th, .versements td { padding: 3px 4px; font-size: 9.5pt; }
        .totaux { width: 66%; margin-left: 34%; margin-top: 12px; }
        .totaux td, .totaux th { padding: 5px 4px; }
        .reste td { border-top: 2px solid #111111; font-weight: bold; font-size: 12pt; }
        .signature { margin-top: 34px; }
        .signature img { max-height: 80px; max-width: 200px; }
    </style>
</head>
<body>
    <table class="trait">
        <tr>
            <td>
                <div class="marque">{{ mb_strtoupper($etablissement->name ?? '') }}</div>
                <div class="petit">
                    @if ($etablissement->legal_name !== $etablissement->name) {{ $etablissement->legal_name }}<br> @endif
                    {{ $etablissement->address }}<br>
                    {{ implode(' · ', array_filter([$etablissement->phone, $etablissement->email])) }}<br>
                    {{ implode(' · ', array_filter([$etablissement->siret ? 'SIRET '.$etablissement->siret : null, $etablissement->rcs ? 'RCS '.$etablissement->rcs : null])) }}
                </div>
            </td>
            <td class="droite">@yield('reference')</td>
        </tr>
    </table>

    @yield('contenu')

    <table class="signature">
        <tr>
            <td style="width: 50%"></td>
            <td>
                <div class="petit">Signature et cachet</div>
                @if ($signature) <img src="{{ $signature }}" alt=""> @endif
                @if ($cachet) <img src="{{ $cachet }}" alt=""> @endif
            </td>
        </tr>
    </table>
</body>
</html>
