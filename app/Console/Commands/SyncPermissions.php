<?php

namespace App\Console\Commands;

use App\Auth\PermissionSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:sync-permissions {--reset-roles : Reset the built-in roles to their default permissions}')]
#[Description('Write the permission catalogue and the built-in staff roles to the database')]
class SyncPermissions extends Command
{
    public function handle(PermissionSync $sync): int
    {
        $result = $sync->sync((bool) $this->option('reset-roles'));

        $this->components->info(sprintf(
            'Permissions synced: %d created, %d removed%s.',
            $result['created'],
            $result['removed'],
            $this->option('reset-roles') ? ', built-in roles reset' : '',
        ));

        return self::SUCCESS;
    }
}
