<?php

namespace App\Import;

use RuntimeException;

/**
 * Thrown from a fill/after callback to skip a record deliberately (not an error).
 */
class SkipRecord extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
