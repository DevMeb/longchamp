<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Garde-fou : les tests tournent toujours sur SQLite en mémoire, sans vrai mail ni vraie file.
 *
 * Le conteneur de dev (docker-compose.dev.yml) reçoit DB_CONNECTION=mysql et MAIL_MAILER=smtp
 * dans son environnement. Sans `force="true"` dans phpunit.xml, ces variables l'emporteraient :
 * RefreshDatabase viderait alors la base de développement et les tests enverraient des mails
 * à Mailpit. Si ce test échoue, ne pas l'affaiblir : rétablir `force="true"`.
 */
class EnvironnementDeTestTest extends TestCase
{
    public function test_la_base_de_test_est_sqlite_en_memoire(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_aucun_mail_ni_job_ne_sort_des_tests(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
    }
}
