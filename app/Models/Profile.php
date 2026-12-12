<?php

namespace App\Models;

use App\Members\BirthdayDisplay;
use App\Members\Visibility;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'birthday', 'birthday_visibility', 'birthday_display',
        'location', 'location_visibility', 'hobbies', 'favorite_series',
        'favorite_film', 'favorite_character', 'favorite_music',
        'homepage_url', 'homepage_name', 'motto',
    ];

    protected $attributes = [
        'birthday_visibility' => 'private',
        'birthday_display' => 'age',
        'location_visibility' => 'private',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'birthday_visibility' => Visibility::class,
            'birthday_display' => BirthdayDisplay::class,
            'location_visibility' => Visibility::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
