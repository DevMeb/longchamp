<?php

namespace App\Seo;

use Illuminate\Http\Request;

/**
 * Source unique du titre et de la description de chaque page publique (clé = nom de route).
 * Rendus par le serveur dans le Blade et partagés à Vue (prop `meta`) : les robots qui n'exécutent
 * pas le JavaScript voient les mêmes valeurs que les visiteurs. Une page Vue ne définit jamais
 * son titre elle-même (sauf les pages d'erreur) ; tests/Feature/Seo/MetaPagesTest vérifie que
 * chaque route publique a son entrée ici.
 *
 * À ADAPTER : une entrée par page publique du projet.
 * - titre : sans le nom du site (ajouté ensuite) ; 60 caractères au plus avec lui. Pour l'accueil,
 *   le métier (et la zone si le client vise une clientèle locale : ne jamais l'inventer).
 * - description : 160 caractères au plus, propre à la page.
 * - plan : présente dans le sitemap (pages légales : non, elles n'apportent rien en recherche).
 * - modifie : date de la dernière modification notable du contenu (<lastmod> du sitemap).
 */
final class Pages
{
    public const array META = [
        'home' => [
            'titre' => 'Accueil',
            'description' => "Page d'accueil du squelette : présentez ici le métier et ce qui distingue l'entreprise.",
            'plan' => true,
            'modifie' => '2026-11-12',
        ],
        'exemple' => [
            'titre' => 'Exemple',
            'description' => "Page d'exemple du squelette.",
            'plan' => true,
            'modifie' => '2026-11-12',
        ],
        'contact.create' => [
            'titre' => 'Contact',
            'description' => 'Écrivez-nous : nous vous répondons rapidement.',
            'plan' => true,
            'modifie' => '2026-11-12',
        ],
        'legal.mentions' => [
            'titre' => 'Mentions légales',
            'description' => 'Mentions légales du site : éditeur, hébergeur, propriété intellectuelle.',
            'plan' => false,
            'modifie' => '2026-11-12',
        ],
        'legal.privacy' => [
            'titre' => 'Politique de confidentialité',
            'description' => 'Données collectées par le formulaire de contact, usage, durée de conservation et vos droits.',
            'plan' => false,
            'modifie' => '2026-11-12',
        ],
    ];

    /** @return array{title: string, description: string, url: string} */
    public static function meta(Request $request): array
    {
        $page = self::META[$request->route()?->getName()] ?? null;

        return $page ? [
            'title' => $page['titre'].' — '.config('site.name'),
            'description' => $page['description'],
            'url' => self::canonique($request),
        ] : self::parDefaut($request);
    }

    /**
     * Valeurs du site, pour une page hors registre ou une page d'erreur.
     *
     * @return array{title: string, description: string, url: string}
     */
    public static function parDefaut(Request $request): array
    {
        return ['title' => config('site.name'), 'description' => config('site.description'), 'url' => self::canonique($request)];
    }

    /** Adresse de référence, sans paramètres ; l'accueil avec sa barre finale (même forme que le sitemap). */
    public static function canonique(Request $request): string
    {
        return $request->path() === '/' ? url('/').'/' : url()->current();
    }

    /**
     * Pages du sitemap : [adresse, date de modification].
     *
     * @return list<array{loc: string, lastmod: string}>
     */
    public static function plan(): array
    {
        return collect(self::META)
            ->filter(fn (array $page) => $page['plan'])
            ->map(fn (array $page, string $route) => [
                'loc' => $route === 'home' ? url('/').'/' : route($route),
                'lastmod' => $page['modifie'],
            ])
            ->values()
            ->all();
    }
}
