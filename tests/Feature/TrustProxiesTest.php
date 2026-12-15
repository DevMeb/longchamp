<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Derrière le reverse proxy du VPS, l'app reçoit du HTTP : sans trustProxies,
 * les URLs générées seraient en http:// (contenu mixte bloqué par le navigateur).
 */
class TrustProxiesTest extends TestCase
{
    public function test_forwarded_proto_produces_https_urls(): void
    {
        Route::get('/_test-url', fn () => url('/'));

        $this->get('/_test-url', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '10.0.0.1',
        ])->assertOk()->assertSeeHtml('https://');
    }

    public function test_forwarded_host_from_client_is_ignored(): void
    {
        Route::get('/_test-host', fn () => url('/'));

        $this->get('/_test-host', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '10.0.0.1',
            'X-Forwarded-Host' => 'pirate.test',
        ])->assertOk()->assertDontSeeHtml('pirate.test');
    }
}
