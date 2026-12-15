<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Signature « Fait avec (cœur) par DevMeb » du pied de page, coupable par SITE_CREDIT=false. */
class SiteCreditTest extends TestCase
{
    public function test_footer_credits_devmeb_by_default(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('site.credit.nom', 'DevMeb')
            ->where('site.credit.url', 'https://devmeb.com'));
    }

    public function test_credit_can_be_turned_off(): void
    {
        config(['site.credit' => null]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.credit', null));
    }
}
