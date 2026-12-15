<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'Bon-mot-de-passe-42']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/messages')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_valid_credentials_log_in(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Bon-mot-de-passe-42'])
            ->assertRedirect('/admin/messages');
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_wrong_password_shows_french_error(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'mauvais'])
            ->assertSessionHasErrors(['email' => 'Identifiants incorrects.']);
        $this->assertGuest();
    }

    public function test_sixth_attempt_in_a_minute_is_blocked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@example.com', 'password' => 'mauvais']);
        }

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Bon-mot-de-passe-42'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Trop de tentatives', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_logout(): void
    {
        $this->actingAs($this->user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
