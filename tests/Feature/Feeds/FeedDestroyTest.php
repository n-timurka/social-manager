<?php

namespace Tests\Feature\Feeds;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $user = User::factory()->create();
        $feed = Feed::factory()->create();
        $user->feeds()->attach($feed);

        $response = $this->delete(route('feeds.destroy', $feed));

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_remove_a_feed_from_their_list_without_deleting_the_feed(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $feed = Feed::factory()->create();
        $item = FeedItem::factory()->for($feed)->create();
        $user->feeds()->attach($feed);
        $otherUser->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->delete(route('feeds.destroy', $feed));

        $response->assertRedirect(route('feeds.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Feed removed.',
        ]);
        $this->assertDatabaseMissing('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($feed);
        $this->assertModelExists($item);
    }

    public function test_removing_a_feed_does_not_affect_another_users_connection(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $feed = Feed::factory()->create();
        $otherUser->feeds()->attach($feed);
        $this->actingAs($user);

        $response = $this->from(route('feeds.index'))
            ->delete(route('feeds.destroy', $feed));

        $response->assertRedirect(route('feeds.index'));
        $this->assertDatabaseMissing('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($feed);
    }
}
