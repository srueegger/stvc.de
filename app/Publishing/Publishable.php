<?php

namespace App\Publishing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A model with publication columns, implemented via the HasPublication trait
 * (episodes, characters, articles, archive pages).
 *
 * @phpstan-require-extends Model
 *
 * @property PublicationStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $submitted_at
 * @property int|null $reviewed_by
 * @property int|null $created_by
 */
interface Publishable {}
