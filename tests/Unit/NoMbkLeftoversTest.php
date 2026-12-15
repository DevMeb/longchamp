<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Le squelette est extrait de MBK ISOLATION : aucun nom, contenu ou élément de marque
 * de MBK ne doit y rester (les projets en partiraient avec l'identité d'un autre client).
 */
class NoMbkLeftoversTest extends TestCase
{
    private const array DIRS = ['app', 'bootstrap', 'config', 'database', 'deploy', 'docker', 'lang', 'public', 'resources', 'routes', 'scripts', 'tests'];

    private const string PATTERN = '/mbk|calorifuge|marine-|accent-|barlow/i';

    public function test_no_mbk_leftovers(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];

        foreach (self::DIRS as $dir) {
            if (! is_dir("$root/$dir")) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = $file->getPathname();
                // *.sqlite : base locale ignorée par Git (données de dev), jamais livrée dans un projet
                if (str_contains($path, '/build/') || $path === __FILE__ || ! $file->isFile() || $file->getSize() > 1_000_000
                    || str_ends_with($path, '.sqlite')) {
                    continue;
                }
                if (preg_match(self::PATTERN, file_get_contents($path))) {
                    $hits[] = str_replace("$root/", '', $path);
                }
            }
        }

        sort($hits);
        $this->assertSame([], $hits);
    }
}
