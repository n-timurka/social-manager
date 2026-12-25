<?php

namespace App\Models;

use Database\Factories\ReleaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $repository_id
 * @property int $github_id
 * @property string $tag_name
 * @property string|null $name
 * @property string $url
 * @property string|null $body
 * @property string|null $author_login
 * @property string|null $author_avatar_url
 * @property bool $is_prerelease
 * @property bool $is_draft
 * @property int $assets_count
 * @property Carbon|null $published_at
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Repository $repository
 */
#[Fillable([
    'repository_id',
    'github_id',
    'tag_name',
    'name',
    'url',
    'body',
    'author_login',
    'author_avatar_url',
    'is_prerelease',
    'is_draft',
    'assets_count',
    'published_at',
    'synced_at',
])]
class Release extends Model
{
    /** @use HasFactory<ReleaseFactory> */
    use HasFactory;

    /**
     * Get the repository that owns the release.
     *
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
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
            'is_prerelease' => 'boolean',
            'is_draft' => 'boolean',
            'assets_count' => 'integer',
            'published_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
