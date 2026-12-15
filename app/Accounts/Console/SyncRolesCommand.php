<?php

namespace App\Accounts\Console;

use App\Accounts\Actions\SyncRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Aligne les rôles et permissions sur config/roles.php (lancée par deploy.sh)')]
#[Signature('roles:synchroniser')]
class SyncRolesCommand extends Command
{
    public function handle(SyncRoles $syncRoles): int
    {
        $syncRoles->handle();
        $this->info('Rôles et permissions à jour.');

        return self::SUCCESS;
    }
}
