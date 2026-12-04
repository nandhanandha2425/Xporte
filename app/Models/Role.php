<?php

namespace App\Models;

use App\Models\Concerns\GuardsHiddenRowWrites;
use Spatie\Permission\Models\Role as BaseRole;

/** A staff role (App\Auth\Roles). */
class Role extends BaseRole
{
    use GuardsHiddenRowWrites;
}
