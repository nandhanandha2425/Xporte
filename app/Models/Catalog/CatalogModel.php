<?php

namespace App\Models\Catalog;

use App\Models\Concerns\ReadOnlyModel;
use Illuminate\Database\Eloquent\Model;

/**
 * Read model for the public catalog (docs/plan.md §5 level 1). Uses the `catalog` connection, which signs in as the
 * read-only mp_catalog role: that role can read only the catalog copy and published content, so these models cannot
 * reach private tables even by mistake.
 */
abstract class CatalogModel extends Model
{
    use ReadOnlyModel;

    protected $connection = 'catalog';

    public $incrementing = false;

    public const ?string CREATED_AT = null;
}
