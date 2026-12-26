<?php

namespace App\Models;

use Database\Factories\FeedItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $feed_id
 * @property string $guid
 * @property string|null $title
 * @property string|null $url
 * @property string|null $summary
 * @property string|null $author
 * @property string|null $image_url
 * @property Carbon|null $published_at
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Feed $feed
 */
#[Fillable([
    'feed_id',
    'guid',
    'title',
    'url',
    'summary',
    'author',
    'image_url',
    'published_at',
    'synced_at',
])]
class FeedItem extends Model
{
    /** @use HasFactory<FeedItemFactory> */
    use HasFactory;

    /**
     * Get the feed that owns the item.
     *
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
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
            'synced_at' => 'datetime',
        ];
    }
}
