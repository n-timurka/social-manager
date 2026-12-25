<?php

namespace App\Models;

use Database\Factories\RepositoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $github_id
 * @property string $name
 * @property string $url
 * @property string|null $description
 * @property string|null $language
 * @property string|null $license
 * @property string|null $default_branch
 * @property array<int, string>|null $topics
 * @property string|null $avatar_url
 * @property string|null $homepage
 * @property bool $is_archived
 * @property int $stars_count
 * @property int $forks_count
 * @property int $issues_count
 * @property int $watchers_count
 * @property Carbon|null $pushed_at
 * @property Carbon|null $github_created_at
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $releases_count
 */
#[Fillable([
    'github_id',
    'name',
    'url',
    'description',
    'language',
    'license',
    'default_branch',
    'topics',
    'avatar_url',
    'homepage',
    'is_archived',
    'stars_count',
    'forks_count',
    'issues_count',
    'watchers_count',
    'pushed_at',
    'github_created_at',
    'synced_at',
])]
class Repository extends Model
{
    /** @use HasFactory<RepositoryFactory> */
    use HasFactory;

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'name';
    }

    /**
     * Get the users that track this repository.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Get the releases belonging to the repository.
     *
     * @return HasMany<Release, $this>
     */
    public function releases(): HasMany
    {
        return $this->hasMany(Release::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'github_id' => 'integer',
            'topics' => 'array',
            'is_archived' => 'boolean',
            'stars_count' => 'integer',
            'forks_count' => 'integer',
            'issues_count' => 'integer',
            'watchers_count' => 'integer',
            'pushed_at' => 'datetime',
            'github_created_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
