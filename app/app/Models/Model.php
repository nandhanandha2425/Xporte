<?php

namespace App\Models;

use App\Models\Concerns\GuardsHiddenRowWrites;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/** Base model for application tables, all of which use row-level security. */
abstract class Model extends EloquentModel
{
    use GuardsHiddenRowWrites;
}
