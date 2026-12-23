<?php

namespace App\Models;

use Database\Factories\VideoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $channel_id
 * @property string $youtube_id
 * @property string $url
 * @property string $title
 * @property string|null $description
 * @property string|null $thumbnail_url
 * @property string|null $duration
 * @property bool $is_embeddable
 * @property Carbon|null $published_at
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Channel $channel
 */
#[Fillable(['channel_id', 'youtube_id', 'url', 'title', 'description', 'thumbnail_url', 'duration', 'is_embeddable', 'published_at', 'synced_at'])]
class Video extends Model
{
    /** @use HasFactory<VideoFactory> */
    use HasFactory;

    /**
     * Get the channel that owns the video.
     *
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_embeddable' => 'boolean',
            'published_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
