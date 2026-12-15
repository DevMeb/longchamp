<?php

namespace Tests\Feature\Legal;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_legal_pages_render_with_company_details(): void
    {
        config(['company.name' => 'Entreprise Test', 'company.siret' => '12345678900011']);

        $this->get(route('legal.mentions'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Mentions')
            ->where('company.name', 'Entreprise Test')
            ->where('company.siret', '12345678900011')
            ->has('company.host.name'));

        $this->get(route('legal.privacy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Confidentialite')
            ->where('company.name', 'Entreprise Test'));
    }

    public function test_siret_is_not_in_home_html_but_is_on_legal_notice(): void
    {
        config(['company.siret' => '99988877700011', 'company.address' => '1 rue Fictive, 75000 Paris']);

        $this->get('/')->assertOk()->assertDontSeeHtml('99988877700011')->assertDontSeeHtml('1 rue Fictive');

        $this->get(route('legal.mentions'))->assertOk()->assertSeeHtml('99988877700011');
    }

    public function test_home_shares_only_email_and_phone(): void
    {
        config(['company.email' => 'contact@exemple.test', 'company.phone' => '01 00 00 00 00']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('company.email', 'contact@exemple.test')
            ->where('company.phone', '01 00 00 00 00')
            ->missing('company.siret')
            ->missing('company.host'));
    }

    public function test_individual_publisher_page_has_name_and_home_but_no_company_wording(): void
    {
        config([
            'company.individual_publisher' => true,
            'company.name' => 'Jeanne Exemple',
            'company.address' => '1 rue de l\'Exemple, 75000 Paris',
            'company.siret' => null,
        ]);

        $this->get(route('legal.mentions'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal/Mentions')
                ->where('company.individual_publisher', true)
                ->where('company.name', 'Jeanne Exemple'))
            ->assertSee('Jeanne Exemple')
            ->assertDontSee('SIRET', false)
            ->assertDontSee('Siège social', false);
    }

    public function test_host_defaults_to_ionos(): void
    {
        $this->assertStringContainsString('IONOS', config('company.host.name'));
    }
}
