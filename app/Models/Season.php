<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\SeasonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Season extends Model implements LegacyMapped
{
    /** @use HasFactory<SeasonFactory> */
    use HasFactory, HasLegacyId;

    protected $fillable = ['series_id', 'number', 'title', 'description'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'description' => SanitizedHtml::class,
        ];
    }

    /** @return BelongsTo<Series, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    /** @return HasMany<Episode, $this> */
    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }
}
