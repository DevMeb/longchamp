<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    public function test_public_pages_render_with_site_name(): void
    {
        config(['site.name' => 'Site Test']);

        foreach (['/' => 'Home', '/exemple' => 'Exemple'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('site.name', 'Site Test'));
        }
    }
}
