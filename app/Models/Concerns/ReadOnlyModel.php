<?php

namespace App\Models\Concerns;

use LogicException;

/** Read models for the public catalog copy and views: any attempt to write throws. */
trait ReadOnlyModel
{
    public static function bootReadOnlyModel(): void
    {
        $refuse = fn () => throw new LogicException(static::class.' is read-only.');

        static::saving($refuse);
        static::deleting($refuse);
    }
}
