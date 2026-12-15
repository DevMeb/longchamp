<?php

namespace App\Admin\Console;

use App\Admin\AdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Appelée par deploy.sh avant la mise en ligne : refuse des comptes admin absents ou faibles.
 */
#[Description('Vérifie les comptes admin définis dans le .env (ADMIN_*, CLIENT_*)')]
#[Signature('admin:check')]
class CheckAdminCommand extends Command
{
    public function handle(): int
    {
        $problems = AdminAccounts::problems(app()->environment('production'));

        if ($problems === []) {
            $this->info('Comptes admin valides.');

            return self::SUCCESS;
        }

        $this->error('Comptes admin invalides :');
        foreach ($problems as $problem) {
            $this->line("  - {$problem}");
        }

        return self::FAILURE;
    }
}
