<?php

namespace Tests\Feature\Seo;

use App\Seo\Pages;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Titre, description, Open Graph et canonical doivent être dans le HTML envoyé par le serveur,
 * propres à chaque page : les robots (réseaux sociaux, IA, Bing) n'exécutent pas toujours le
 * JavaScript, et des titres identiques passent pour du contenu dupliqué.
 */
class MetaPagesTest extends TestCase
{
    /** Routes GET publiques hors registre par nature (pas des pages à référencer). */
    // login : page de connexion de la brique admin, hors moteurs de recherche (robots.txt)
    private const array HORS_REGISTRE = ['sitemap', 'login'];

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return array_map(fn (string $route) => [$route], array_combine(array_keys(Pages::META), array_keys(Pages::META)));
    }

    public function test_chaque_page_publique_est_dans_le_registre(): void
    {
        $manquantes = collect(Routes::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true)
                && in_array('web', $route->gatherMiddleware(), true)
                && ! array_intersect(['auth', 'guest'], $route->gatherMiddleware())
                && $route->getName() !== null
                && ! in_array($route->getName(), self::HORS_REGISTRE, true)
                && ! str_contains($route->uri(), '{'))
            ->map(fn (Route $route) => $route->getName())
            ->reject(fn (string $nom) => array_key_exists($nom, Pages::META))
            ->values()
            ->all();

        $this->assertSame([], $manquantes, 'Pages publiques sans titre ni description dans app/Seo/Pages.php');
    }

    #[DataProvider('pages')]
    public function test_chaque_page_a_ses_propres_meta_rendues_par_le_serveur(string $route): void
    {
        $meta = Pages::META[$route];
        $titre = e($meta['titre'].' — '.config('site.name'));
        $description = e($meta['description']);
        $url = $route === 'home' ? url('/').'/' : route($route);

        $this->get(route($route))->assertOk()->assertSeeHtml('<title inertia>'.$titre.'</title>')->assertSeeHtml('name="description" content="'.$description.'"')->assertSeeHtml('property="og:title" content="'.$titre.'"')->assertSeeHtml('property="og:description" content="'.$description.'"')->assertSeeHtml('property="og:url" content="'.$url.'"')->assertSeeHtml('name="twitter:title" content="'.$titre.'"')->assertSeeHtml('name="twitter:description" content="'.$description.'"')->assertSeeHtml('<link data-inertia="canonical" rel="canonical" href="'.$url.'">')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('meta.title', $meta['titre'].' — '.config('site.name'))
                ->where('meta.description', $meta['description'])
                ->where('meta.url', $url));
    }

    public function test_les_titres_et_descriptions_sont_tous_differents(): void
    {
        $this->assertSame(count(Pages::META), count(array_unique(array_column(Pages::META, 'titre'))));
        $this->assertSame(count(Pages::META), count(array_unique(array_column(Pages::META, 'description'))));
    }

    public function test_les_meta_restent_dans_les_longueurs_recommandees(): void
    {
        foreach (Pages::META as $route => $meta) {
            $this->assertLessThanOrEqual(60, mb_strlen($meta['titre'].' — '.config('site.name')), "Titre trop long : $route");
            $this->assertLessThanOrEqual(160, mb_strlen($meta['description']), "Description trop longue : $route");
        }
    }

    public function test_une_page_hors_registre_garde_les_valeurs_par_defaut(): void
    {
        config(['site.name' => 'Site Test', 'site.description' => 'Desc test']);

        $this->get('/page-qui-n-existe-pas')->assertNotFound()->assertSeeHtml('name="description" content="Desc test"');
    }

    public function test_les_balises_gerees_par_inertia_existent_dans_le_layout(): void
    {
        // Une balise data-inertia sans équivalent dans PublicLayout serait retirée par Inertia une fois Vue chargé
        $layout = file_get_contents(resource_path('js/layouts/PublicLayout.vue'));
        preg_match_all('/data-inertia="([^"]+)"/', file_get_contents(resource_path('views/app.blade.php')), $cles);
        foreach ($cles[1] as $cle) {
            $this->assertStringContainsString('head-key="'.$cle.'"', $layout, "Balise $cle sans head-key dans PublicLayout");
        }
    }

    public function test_l_accueil_declare_l_entreprise_en_donnees_structurees(): void
    {
        config(['company.email' => 'contact@exemple.test']);

        $json = $this->jsonLd($this->get('/')->getContent());

        $this->assertSame(config('site.name'), $json['name']);
        $this->assertSame(url('/').'/', $json['url']);
        $this->assertSame('contact@exemple.test', $json['email']);
        $this->assertArrayNotHasKey('telephone', $json);
    }

    /** @return array<string, mixed> */
    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m), 'JSON-LD absent');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
