<?php

namespace App\Seo;

/**
 * Données structurées schema.org (JSON-LD) rendues par le serveur, par page.
 *
 * À ADAPTER :
 * - le type de l'entreprise (LocalBusiness, ou plus précis : Plumber, Bakery, HVACBusiness…,
 *   voir schema.org ; ProfessionalService pour un prestataire à distance) ;
 * - areaServed : la zone réellement servie (ville, département, pays), jamais inventée ;
 * - une adresse (`address`) seulement si le client reçoit sa clientèle et accepte qu'elle soit
 *   publiée ; jamais le téléphone par défaut (il ne figure que dans les mentions légales) ;
 * - une entrée par page qui le justifie (Offer pour des tarifs, BreadcrumbList pour une page
 *   de second niveau).
 */
final class DonneesStructurees
{
    /** @return array<string, mixed>|null */
    public static function pour(?string $route): ?array
    {
        return match ($route) {
            'home' => self::entreprise(),
            'exemple' => self::filAriane(Pages::META['exemple']['titre'], route('exemple')),
            default => null,
        };
    }

    /**
     * Encodage sûr dans une balise <script> (pas de « </script> » possible).
     *
     * @param  array<string, mixed>  $donnees
     */
    public static function encoder(array $donnees): string
    {
        return json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private static function entreprise(): array
    {
        // array_filter : pas de champ vide (e-mail non renseigné en local)
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => config('site.name'),
            'url' => url('/').'/',
            'description' => Pages::META['home']['description'],
            'email' => config('company.email'),
            'image' => url('/images/og-default.png'),
        ]);
    }

    /** @return array<string, mixed> */
    private static function filAriane(string $nom, string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => url('/').'/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $nom, 'item' => $url],
            ],
        ];
    }
}
