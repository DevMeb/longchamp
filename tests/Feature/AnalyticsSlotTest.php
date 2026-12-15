<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnalyticsSlotTest extends TestCase
{
    public function test_no_tracking_by_default(): void
    {
        config(['analytics.script_url' => null, 'analytics.site_id' => null]);

        $this->get('/')->assertDontSeeHtml('data-website-id')
            ->assertInertia(fn (Assert $page) => $page->where('analytics.enabled', false));
    }

    public function test_script_injected_and_privacy_section_enabled_when_configured(): void
    {
        config(['app.url' => 'https://client.example', 'analytics.script_url' => 'https://stats.example.com/assets/site.js', 'analytics.site_id' => 'abc']);

        $this->get('/')->assertSeeHtml('<script defer src="https://stats.example.com/assets/site.js" data-website-id="abc" data-host-url="https://stats.example.com" data-domains="client.example"></script>')
            ->assertInertia(fn (Assert $page) => $page->where('analytics.enabled', true));

        $this->get(route('legal.privacy'))
            ->assertInertia(fn (Assert $page) => $page->where('analytics.enabled', true));
    }

    public function test_half_configured_slot_stays_disabled(): void
    {
        config(['analytics.script_url' => 'https://stats.example.com/script.js', 'analytics.site_id' => '']);

        $this->get('/')->assertDontSeeHtml('data-website-id')
            ->assertInertia(fn (Assert $page) => $page->where('analytics.enabled', false));
    }
}
