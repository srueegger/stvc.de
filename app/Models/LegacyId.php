<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LegacyId extends Model
{
    protected $fillable = ['source', 'legacy_id', 'model_type', 'model_id'];

    public function model(): MorphTo
    {
        return $this->morphTo();
    }
}
