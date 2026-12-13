<?php

namespace App\Models;

use Database\Factories\ForumCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForumCategory extends Model
{
    /** @use HasFactory<ForumCategoryFactory> */
    use HasFactory;

    protected $fillable = ['name', 'description', 'position', 'locally_modified_at', 'is_legacy'];

    protected $attributes = [
        'position' => 0,
        'is_legacy' => false,
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'locally_modified_at' => 'datetime',
            'is_legacy' => 'boolean',
        ];
    }

    /** @return HasMany<Forum, $this> */
    public function forums(): HasMany
    {
        return $this->hasMany(Forum::class, 'category_id');
    }
}
