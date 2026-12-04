<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A model save or delete changed no row. Under row-level security an UPDATE or DELETE of a row the current context
 * may not see silently affects nothing, so the write is reported instead of being treated as a success.
 */
class RowNotWritable extends RuntimeException
{
    public static function for(string $model, string $operation, int $affected): self
    {
        return new self(sprintf(
            '%s %s affected %d rows instead of 1: the row no longer exists or the current user may not change it.',
            class_basename($model),
            $operation,
            $affected,
        ));
    }
}
