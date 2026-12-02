<?php

namespace App\Models;

use App\Enums\ReviewSubjectType;
use Database\Factories\ReviewSubjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewSubject extends Model
{
    /** @use HasFactory<ReviewSubjectFactory> */
    use HasFactory;

    protected $fillable = ['article_id', 'type', 'title', 'details', 'scores', 'overall_score'];

    protected function casts(): array
    {
        return [
            'type' => ReviewSubjectType::class,
            'details' => 'array',
            'scores' => 'array',
            'overall_score' => 'decimal:1',
        ];
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
