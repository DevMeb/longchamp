<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Le site est en français : sans APP_LOCALE dans le .env (ex. .env local de développement),
 * l'application doit rester en français (messages de validation compris).
 */
class DefaultLocaleTest extends TestCase
{
    public function test_locale_defaults_to_french_without_env(): void
    {
        $saved = [];
        foreach (['APP_LOCALE', 'APP_FALLBACK_LOCALE'] as $key) {
            $saved[$key] = getenv($key);
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        try {
            $config = require dirname(__DIR__, 2).'/config/app.php';
        } finally {
            foreach ($saved as $key => $value) {
                if ($value !== false) {
                    putenv("$key=$value");
                    $_ENV[$key] = $_SERVER[$key] = $value;
                }
            }
        }

        $this->assertSame('fr', $config['locale']);
        $this->assertSame('fr', $config['fallback_locale']);
    }
}
