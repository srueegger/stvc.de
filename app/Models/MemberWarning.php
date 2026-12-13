<?php

namespace App\Models;

use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Database\Factories\MemberWarningFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Warning of a member (level 1–5). Visible to the member (account overview) and to admins
 * (backend) only. Legacy warnings come from stvc.users_delikte.
 */
class MemberWarning extends Model implements LegacyMapped
{
    /** @use HasFactory<MemberWarningFactory> */
    use HasFactory, HasLegacyId;

    public const MIN_LEVEL = 1;

    public const MAX_LEVEL = 5;

    protected $fillable = ['user_id', 'issued_by_id', 'issued_by_name', 'post_id', 'level', 'reason', 'is_active', 'issued_at'];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'is_active' => 'boolean',
            'issued_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'post_id');
    }

    /** Name of the moderator: account (also anonymized) or legacy name without account. */
    public function issuerLabel(): ?string
    {
        return $this->issuedBy?->displayName() ?? $this->issued_by_name;
    }
}
