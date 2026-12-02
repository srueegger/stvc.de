<?php

namespace App\Import;

use Illuminate\Database\Eloquent\Model;

final readonly class UpsertResult
{
    public function __construct(
        public UpsertStatus $status,
        public ?Model $model = null,
    ) {}
}
