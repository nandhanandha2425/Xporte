<?php

namespace App\Models\Builders;

use App\Exceptions\RowNotWritable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent builder that fails loudly when saving or deleting one model changes no row (see RowNotWritable).
 * Only queries built for a single model's save or delete are checked; ordinary mass updates are unchanged.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class GuardedBuilder extends Builder
{
    private bool $expectsOneRow = false;

    /** @return $this */
    public function expectingOneRow(): static
    {
        $this->expectsOneRow = true;

        return $this;
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values)
    {
        $affected = parent::update($values);
        $this->assertOneRow('update', $affected);

        return $affected;
    }

    public function delete()
    {
        $affected = parent::delete();
        if (is_int($affected)) {
            $this->assertOneRow('delete', $affected);
        }

        return $affected;
    }

    private function assertOneRow(string $operation, int $affected): void
    {
        if ($this->expectsOneRow && $affected !== 1) {
            throw RowNotWritable::for($this->getModel()::class, $operation, $affected);
        }
    }
}
