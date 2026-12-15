<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    private function accounts(?string $clientEmail = 'client@example.com', string $adminPassword = 'Mot-de-passe-admin-1'): void
    {
        $accounts = [['name' => 'Mehdi', 'email' => 'mehdi@example.com', 'password' => $adminPassword]];
        if ($clientEmail) {
            $accounts[] = ['name' => 'Client', 'email' => $clientEmail, 'password' => 'Mot-de-passe-client-1'];
        }
        config(['admin.accounts' => $accounts]);
    }

    public function test_creates_both_accounts_idempotently(): void
    {
        $this->accounts();
        $this->seed(AdminUserSeeder::class);
        $hash = User::where('email', 'mehdi@example.com')->value('password');
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(2, User::count());
        $this->assertSame($hash, User::where('email', 'mehdi@example.com')->value('password'));
        $this->assertTrue(Hash::check('Mot-de-passe-admin-1', $hash));
    }

    public function test_password_change_in_env_is_applied(): void
    {
        $this->accounts();
        $this->seed(AdminUserSeeder::class);

        config(['admin.accounts.1.password' => 'Nouveau-mot-de-passe-9']);
        $this->seed(AdminUserSeeder::class);

        $this->assertTrue(Hash::check('Nouveau-mot-de-passe-9', User::where('email', 'client@example.com')->value('password')));
    }

    public function test_removing_client_from_env_revokes_its_access(): void
    {
        $this->accounts();
        $this->seed(AdminUserSeeder::class);

        $this->accounts(clientEmail: null);
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(['mehdi@example.com'], User::pluck('email')->all());
    }

    public function test_short_password_refused_in_production(): void
    {
        $this->accounts(adminPassword: 'Azerty1234');
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_PASSWORD');
        $this->app->make(AdminUserSeeder::class)->run();
    }

    public function test_admin_check_command(): void
    {
        $this->accounts(adminPassword: 'changeme');
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('admin:check')->expectsOutputToContain('ADMIN_PASSWORD')->assertExitCode(1);

        $this->accounts(adminPassword: 'Un-vrai-mot-de-passe-long-42');
        $this->artisan('admin:check')->assertExitCode(0);
        $this->assertSame(0, User::count());
    }

    public function test_client_account_is_optional(): void
    {
        $this->accounts(clientEmail: null);
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(1, User::count());
    }

    public function test_refuses_weak_password_in_production(): void
    {
        $this->accounts(adminPassword: 'changeme');
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_PASSWORD');
        // Appel direct : en production, `db:seed` sans --force demanderait une confirmation
        $this->app->make(AdminUserSeeder::class)->run();
    }

    public function test_config_builds_accounts_from_env(): void
    {
        $config = $this->withEnv([
            'ADMIN_NAME' => 'Mehdi', 'ADMIN_EMAIL' => 'mehdi@example.com', 'ADMIN_PASSWORD' => 'a',
            'CLIENT_NAME' => '', 'CLIENT_EMAIL' => '', 'CLIENT_PASSWORD' => '',
        ], fn () => require base_path('config/admin.php'));

        $this->assertCount(1, $config['accounts']);
        $this->assertSame('mehdi@example.com', $config['accounts'][0]['email']);
    }

    /** @param  array<string, string|null>  $vars */
    private function withEnv(array $vars, callable $fn): mixed
    {
        $saved = [];
        foreach ($vars as $k => $v) {
            $saved[$k] = $_ENV[$k] ?? null;
            $_ENV[$k] = $_SERVER[$k] = $v;
            putenv("$k=$v");
        }
        try {
            return $fn();
        } finally {
            foreach ($saved as $k => $v) {
                if ($v === null) {
                    unset($_ENV[$k], $_SERVER[$k]);
                    putenv($k);
                } else {
                    $_ENV[$k] = $_SERVER[$k] = $v;
                    putenv("$k=$v");
                }
            }
        }
    }
}
