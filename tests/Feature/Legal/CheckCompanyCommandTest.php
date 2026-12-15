<?php

namespace Tests\Feature\Legal;

use App\Legal\Console\CheckCompanyCommand;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CheckCompanyCommandTest extends TestCase
{
    /** Société au RCS complète. */
    private function fillCompany(): void
    {
        foreach (CheckCompanyCommand::REQUIRED as $key) {
            config(["company.$key" => 'valeur']);
        }
        config(['company.legal_form' => 'SAS', 'company.rcs' => 'RCS Paris 123 456 789', 'company.capital' => '1 000 €']);
    }

    public function test_fails_listing_missing_fields(): void
    {
        $this->fillCompany();
        config(['company.siret' => null, 'company.publication_director' => '']);

        $this->artisan('company:check')
            ->expectsOutputToContain('siret')
            ->expectsOutputToContain('publication_director')
            ->assertExitCode(1);
    }

    public function test_passes_when_complete(): void
    {
        $this->fillCompany();

        $this->artisan('company:check')->assertExitCode(0);
    }

    public function test_editor_and_host_phones_are_required(): void
    {
        $this->fillCompany();
        config(['company.phone' => '', 'company.host.phone' => '']);

        $this->assertSame(1, Artisan::call('company:check'));
        $output = Artisan::output();
        $this->assertStringContainsString('  - phone', $output);
        $this->assertStringContainsString('  - host.phone', $output);
    }

    public function test_company_needs_rcs_and_capital(): void
    {
        $this->fillCompany();
        config(['company.rcs' => '', 'company.capital' => '']);

        $this->artisan('company:check')
            ->expectsOutputToContain('rcs')
            ->expectsOutputToContain('capital')
            ->assertExitCode(1);
    }

    public function test_sole_trader_needs_neither_rcs_nor_capital(): void
    {
        $this->fillCompany();
        config(['company.legal_form' => 'Entrepreneur individuel (micro-entreprise)', 'company.rcs' => '', 'company.capital' => '']);

        $this->artisan('company:check')->assertExitCode(0);
    }

    /** Éditeur en nom propre complet, sans SIRET, forme juridique, RCS ni capital. */
    private function fillIndividual(): void
    {
        config([
            'company.individual_publisher' => true,
            'company.name' => 'Jeanne Exemple',
            'company.address' => '1 rue de l\'Exemple, 75000 Paris',
            'company.publication_director' => 'Jeanne Exemple',
            'company.email' => 'contact@exemple.test',
            'company.phone' => '01 00 00 00 00',
            'company.legal_form' => null,
            'company.siret' => null,
            'company.rcs' => null,
            'company.capital' => null,
            'company.host.name' => 'Hébergeur Exemple',
            'company.host.address' => '2 rue de l\'Hôte, 75000 Paris',
            'company.host.phone' => '01 00 00 00 01',
        ]);
    }

    public function test_individual_publisher_passes_without_siret(): void
    {
        $this->fillIndividual();

        $this->artisan('company:check')->assertExitCode(0);
    }

    public function test_individual_publisher_needs_address(): void
    {
        $this->fillIndividual();
        config(['company.address' => '']);

        $this->artisan('company:check')->expectsOutputToContain('address')->assertExitCode(1);
    }

    public function test_individual_publisher_needs_phone(): void
    {
        $this->fillIndividual();
        config(['company.phone' => '']);

        $this->artisan('company:check')->expectsOutputToContain('phone')->assertExitCode(1);
    }

    public function test_normal_mode_still_requires_siret(): void
    {
        $this->fillIndividual();
        config(['company.individual_publisher' => false]);

        $this->artisan('company:check')->expectsOutputToContain('siret')->assertExitCode(1);
    }
}
