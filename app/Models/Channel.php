<?php

namespace App\Models;

use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $youtube_id
 * @property string $url
 * @property string $title
 * @property string|null $description
 * @property string|null $custom_url
 * @property string|null $thumbnail_url
 * @property string|null $banner_url
 * @property Carbon|null $published_at
 * @property int|null $video_count
 * @property int|null $view_count
 * @property int|null $subscribers_count
 * @property int|null $comment_count
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $videos_count
 */
#[Fillable([
    'youtube_id',
    'url',
    'title',
    'description',
    'custom_url',
    'thumbnail_url',
    'banner_url',
    'published_at',
    'video_count',
    'view_count',
    'subscribers_count',
    'comment_count',
    'synced_at',
])]
class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    /**
     * Get the users that have added this channel.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Get the videos belonging to the channel.
     *
     * @return HasMany<Video, $this>
     */
    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'video_count' => 'integer',
            'view_count' => 'integer',
            'subscribers_count' => 'integer',
            'comment_count' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
