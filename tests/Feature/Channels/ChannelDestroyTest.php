<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $user->channels()->attach($channel);

        $response = $this->delete(route('youtube.channels.destroy', $channel));

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_remove_a_channel_from_their_list_without_deleting_the_channel(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $user->channels()->attach($channel);
        $otherUser->channels()->attach($channel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->delete(route('youtube.channels.destroy', $channel));

        $response->assertRedirect(route('youtube.index'));
        $this->assertDatabaseMissing('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($channel);
    }

    public function test_removing_a_channel_does_not_affect_another_users_connection(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $otherUser->channels()->attach($channel);
        $this->actingAs($user);

        $response = $this->from(route('youtube.index'))
            ->delete(route('youtube.channels.destroy', $channel));

        $response->assertRedirect(route('youtube.index'));
        $this->assertDatabaseMissing('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($channel);
    }
}
