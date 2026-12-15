<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Vite;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les tests utilisent toujours le build (`npm run build`), même si le serveur Vite de dev
        // tourne (`make dev` écrit public/hot) : sinon Vite::isRunningHot() changerait leur
        // comportement (le rendu serveur est désactivé en mode hot : tests du SSR rouges).
        Vite::useHotFile(storage_path('framework/testing/vite-hot-absent'));
    }
}
