<?php

namespace Database\Seeders;

use App\Auth\PermissionSync;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** The permission catalogue and built-in roles. Demo data arrives with the vendor and catalog phases. */
    public function run(PermissionSync $permissions): void
    {
        $permissions->sync();
    }
}
