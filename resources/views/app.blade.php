<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title inertia>{{ config('site.name') }}</title>
    {{-- Application privée : jamais dans les moteurs de recherche --}}
    <meta name="robots" content="noindex, nofollow">
    {{-- ?v=N : à incrémenter à chaque changement d'icône (fichiers servis en cache 1 an) --}}
    <link rel="icon" href="/favicon.ico?v=1" sizes="32x32">
    <link rel="apple-touch-icon" href="/icones/apple-touch-icon.png?v=1">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#2B2B2B">
    <meta name="apple-mobile-web-app-title" content="{{ config('site.name') }}">
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
