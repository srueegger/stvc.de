<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasLegacyId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Season extends Model
{
    use HasFactory, HasLegacyId;

    protected $fillable = ['series_id', 'number', 'title', 'description'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'description' => SanitizedHtml::class,
        ];
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }
}
