<?php

namespace Tests\Feature\Seo;

use App\Seo\ServiceSsr;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ServiceSsrTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.url' => 'http://ssr.test:13714']);
    }

    public function test_avec_le_ssr_le_contenu_est_dans_le_html_et_les_meta_ne_sont_pas_doublees(): void
    {
        Http::fake(['ssr.test:13714/render' => Http::response([
            'head' => ['<title data-inertia>Exemple — Site</title>', '<meta name="description" content="Desc SSR" data-inertia="description">'],
            'body' => '<div id="app" data-server-rendered="true"><h1>Contenu rendu</h1></div>',
        ])]);

        $html = $this->get(route('exemple'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1>Contenu rendu</h1>', $html);
        $this->assertSame(1, substr_count($html, '<title'));
        $this->assertSame(1, substr_count($html, 'name="description"'));
        // Balises statiques et données structurées toujours rendues par le Blade
        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringContainsString('application/ld+json', $html);
    }

    public function test_service_injoignable_la_page_part_sans_pre_rendu_et_le_ssr_est_suspendu(): void
    {
        $appels = 0;
        Http::fake(['ssr.test:13714/*' => function () use (&$appels) {
            $appels++;
            throw new ConnectionException('injoignable');
        }]);

        $this->get(route('exemple'))->assertOk()->assertSeeHtml('<title inertia>Exemple — '.e(config('site.name')).'</title>')->assertSeeHtml('data-page="app"');
        $this->assertTrue(Cache::has(ServiceSsr::CLE_PAUSE));

        // Pendant la pause : plus aucun appel au service
        $this->get(route('contact.create'))->assertOk();
        $this->assertSame(1, $appels);
    }

    public function test_les_pages_reservees_aux_connectes_ne_passent_pas_par_le_ssr(): void
    {
        Http::fake();

        $this->get('/login');
        $this->get('/admin/messages');
        Http::assertNothingSent();
    }

    public function test_le_ssr_desactive_par_la_config_n_appelle_pas_le_service(): void
    {
        config(['inertia.ssr.enabled' => false]);
        Http::fake();

        $this->get('/')->assertOk();
        Http::assertNothingSent();
    }
}
