<?php

namespace App\Seo\Http\Controllers;

use App\Seo\Pages;
use Illuminate\Http\Response;

/** Plan du site pour les moteurs de recherche : pages de Pages::META marquées « plan ». */
class SitemapController
{
    public function __invoke(): Response
    {
        return response()
            ->view('seo.sitemap', ['pages' => Pages::plan()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
