<?php

namespace App\Models;

use App\Enums\Market;
use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\EpisodeViewershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EpisodeViewership extends Model implements LegacyMapped
{
    /** @use HasFactory<EpisodeViewershipFactory> */
    use HasFactory, HasLegacyId;

    protected $fillable = [
        'episode_id', 'market', 'aired_on', 'viewers', 'share', 'viewers_14_49',
        'share_14_49', 'rating', 'rating_share', 'rank', 'overnight_rating',
        'overnight_share', 'note',
    ];

    protected function casts(): array
    {
        return [
            'market' => Market::class,
            'aired_on' => 'date',
            'viewers' => 'integer',
            'share' => 'decimal:2',
            'viewers_14_49' => 'integer',
            'share_14_49' => 'decimal:2',
            'rating' => 'decimal:2',
            'rating_share' => 'decimal:2',
            'rank' => 'integer',
            'overnight_rating' => 'decimal:2',
            'overnight_share' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Episode, $this> */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }
}
