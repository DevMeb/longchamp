<?php

namespace App\Monitoring\Console;

use App\Settings\Models\Establishment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Note une sauvegarde réussie (appelée par backup-longchamp.sh)')]
#[Signature('sauvegarde:noter')]
class NoteBackupCommand extends Command
{
    public function handle(): int
    {
        Establishment::current()->update(['last_backup_at' => now()]);
        $this->info('Sauvegarde notée.');

        return self::SUCCESS;
    }
}
