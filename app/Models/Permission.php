<?php

namespace App\Models;

use App\Models\Concerns\GuardsHiddenRowWrites;
use Spatie\Permission\Models\Permission as BasePermission;

/** A staff permission (App\Auth\Permissions). */
class Permission extends BasePermission
{
    use GuardsHiddenRowWrites;
}
