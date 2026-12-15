<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_pages_are_never_measured(): void
    {
        config(['analytics.script_url' => 'https://stats.example.com/assets/site.js', 'analytics.site_id' => 'abc']);

        $this->get('/login')->assertOk()->assertDontSeeHtml('data-website-id');
        $this->actingAs(User::factory()->create())
            ->get(route('admin.messages.index'))->assertOk()->assertDontSeeHtml('data-website-id');
    }
}
