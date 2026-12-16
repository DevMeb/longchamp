<?php

namespace App\Monitoring\Console;

use App\Monitoring\Actions\ReportFailure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Description('Envoie un e-mail d’essai à l’adresse des alertes techniques')]
#[Signature('technique:essai')]
class TestFailureMailCommand extends Command
{
    public function handle(ReportFailure $reportFailure): int
    {
        if (blank(config('site.alertes_techniques'))) {
            $this->error('TECH_ALERT_EMAIL est vide dans le .env.');

            return self::FAILURE;
        }
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->warn('MAIL_MAILER='.config('mail.default').' : aucun e-mail ne part vraiment.');
        }
        if (! $reportFailure->handle('essai '.Str::random(6).', tout va bien')) {
            $this->error('L’e-mail n’est pas parti : vérifier les lignes MAIL_* (dont MAIL_FROM_ADDRESS). Le détail est dans les journaux.');

            return self::FAILURE;
        }
        $this->info('E-mail d’essai envoyé.');

        return self::SUCCESS;
    }
}
