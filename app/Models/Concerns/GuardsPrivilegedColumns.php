<?php

namespace App\Models\Concerns;

use App\Enums\DbActor;
use App\Exceptions\RowNotWritable;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Stops non-privileged actors changing columns that only staff or the system may set.
 *
 * On PostgreSQL this is done by the `guard_privileged_columns` trigger installed through
 * RowLevelSecurity::guardColumns(): the trigger compares NEW against OLD through `to_jsonb(...)` and raises
 * `insufficient_privilege`. MySQL has no row triggers available to us on shared hosting, so the same rules are
 * checked here, before the UPDATE statement is built. The policies and the trigger stay in place for the PostgreSQL
 * deployment; this is the MySQL equivalent and a second line of defence everywhere else.
 *
 * Declare the rules in two arrays on the model:
 *
 *   protected array $guardedColumns = ['status', 'is_featured'];        // may never change outside staff/system
 *   protected array $guardedOnInsert = ['status' => 'draft'];           // must keep this value on create
 *
 * A vendor editing their own product therefore cannot publish it, feature it, or point it at a live revision; that
 * stays a staff decision on both databases.
 */
trait GuardsPrivilegedColumns
{
    public static function bootGuardsPrivilegedColumns(): void
    {
        static::saving(function (Model $model): void {
            $context = app(DatabaseContext::class);
            $actor = $context->actor();

            if ($actor === DbActor::Staff || $actor === DbActor::System || $actor === null) {
                return;
            }

            /** @var Model&static $model */
            $guarded = property_exists($model, 'guardedColumns') ? $model->guardedColumns : [];
            $onInsert = property_exists($model, 'guardedOnInsert') ? $model->guardedOnInsert : [];

            if ($model->exists) {
                foreach ($guarded as $column) {
                    if ($model->isDirty($column)) {
                        $model->rejectColumn($column, (string) $actor->value);
                    }
                }

                return;
            }

            foreach ($onInsert as $column => $expected) {
                if (! $model->matchesExpected($column, $expected)) {
                    $model->rejectColumn($column, (string) $actor->value);
                }
            }
        });
    }

    /**
     * Compare the raw stored value, so an enum cast or a "0"/false distinction cannot make a correct value look
     * like a violation.
     */
    private function matchesExpected(string $column, mixed $expected): bool
    {
        $actual = array_key_exists($column, $this->getAttributes())
            ? $this->getAttributes()[$column]
            : $this->getAttribute($column);

        if ($actual instanceof \BackedEnum) {
            $actual = $actual->value;
        }

        if ($expected instanceof \BackedEnum) {
            $expected = $expected->value;
        }

        if (is_bool($expected) || is_bool($actual)) {
            return filter_var($actual, FILTER_VALIDATE_BOOLEAN) === filter_var($expected, FILTER_VALIDATE_BOOLEAN);
        }

        return (string) $actual === (string) $expected;
    }

    private function rejectColumn(string $column, string $actor): void
    {
        throw new RowNotWritable(sprintf(
            '%s cannot change %s.%s; that is a staff decision.',
            ucfirst($actor),
            class_basename($this),
            $column,
        ));
    }
}
