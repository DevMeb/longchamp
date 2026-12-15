<?php

namespace Tests\Feature\Seo;

use App\Seo\Pages;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    public function test_le_plan_du_site_liste_les_pages_du_registre_avec_leur_date(): void
    {
        $reponse = $this->get('/sitemap.xml')->assertOk();

        $this->assertStringContainsString('application/xml', $reponse->headers->get('Content-Type'));
        foreach (Pages::META as $route => $meta) {
            $loc = '<loc>'.($route === 'home' ? url('/').'/' : route($route)).'</loc>';
            if ($meta['plan']) {
                $reponse->assertSeeHtml($loc.'<lastmod>'.$meta['modifie'].'</lastmod>');
            } else {
                $reponse->assertDontSeeHtml($loc);
            }
        }
        $reponse->assertDontSee('/login')->assertDontSee('/admin');
    }

    public function test_robots_txt_annonce_le_plan_du_site(): void
    {
        $this->assertMatchesRegularExpression('#^Sitemap: https://\S+/sitemap\.xml$#m', file_get_contents(public_path('robots.txt')));
    }
}
