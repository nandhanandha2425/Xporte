<?php

namespace App\Models\Concerns;

use App\Models\Builders\GuardedBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Makes saving or deleting this model throw App\Exceptions\RowNotWritable when no row changed, instead of
 * reporting success after row-level security silently hid the row.
 */
trait GuardsHiddenRowWrites
{
    /** @return GuardedBuilder<static> */
    public function newEloquentBuilder($query): GuardedBuilder
    {
        /** @var GuardedBuilder<static> $builder */
        $builder = new GuardedBuilder($query);

        return $builder;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        /** @var Builder<static> $keyed */
        $keyed = parent::setKeysForSaveQuery($query);
        if ($keyed instanceof GuardedBuilder) {
            $keyed->expectingOneRow();
        }

        return $keyed;
    }
}
