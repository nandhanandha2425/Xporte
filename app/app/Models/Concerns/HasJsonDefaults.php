<?php

namespace App\Models\Concerns;

/**
 * Supplies the JSON defaults that PostgreSQL stores as column defaults but MySQL cannot.
 *
 * PostgreSQL accepts `jsonb DEFAULT '[]'`, so an INSERT that omits the column still gets an empty array. MySQL's JSON
 * type accepts no literal default at all (and Laravel would emit one that the server rejects), so those columns are
 * created nullable and every insert must supply a value itself.
 *
 * Declaring the defaults here keeps the model behaviour identical on both engines: a new ProductRevision already has
 * `certifications` and `tags` as empty arrays before it is ever saved, exactly as it would on PostgreSQL.
 *
 * Usage: list `column => default` in `$jsonDefaults` on the model.
 */
trait HasJsonDefaults
{
    public static function bootHasJsonDefaults(): void
    {
        static::creating(function ($model): void {
            foreach ($model->jsonDefaults ?? [] as $column => $default) {
                if ($model->getAttribute($column) === null) {
                    $model->setAttribute($column, $default);
                }
            }
        });
    }
}
