<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Les robots des réseaux sociaux n'exécutent pas le JavaScript :
 * description et Open Graph doivent être dans le HTML rendu par le serveur.
 */
class SeoMetaTest extends TestCase
{
    public function test_home_has_server_rendered_meta(): void
    {
        config(['site.name' => 'Site Test']);

        // Titre et description propres à chaque page : voir Seo\MetaPagesTest
        $this->get('/')->assertOk()->assertSeeHtml('property="og:title"')->assertSeeHtml('property="og:site_name" content="Site Test"')->assertSeeHtml('property="og:image"');
    }

    public function test_pages_declare_a_canonical_url_without_query_string(): void
    {
        $this->get(route('legal.mentions').'?utm_source=test')->assertSeeHtml('<link data-inertia="canonical" rel="canonical" href="'.route('legal.mentions').'">');
    }
}
