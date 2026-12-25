<?php

namespace Tests\Feature\Repositories;

use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepositoryDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $user = User::factory()->create();
        $repository = Repository::factory()->create();
        $user->repositories()->attach($repository);

        $response = $this->delete(route('repos.destroy', $repository));

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_remove_a_repository_from_their_list_without_deleting_the_repository(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $repository = Repository::factory()->create();
        $release = Release::factory()->for($repository)->create();
        $user->repositories()->attach($repository);
        $otherUser->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->delete(route('repos.destroy', $repository));

        $response->assertRedirect(route('repos.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Repository removed.',
        ]);
        $this->assertDatabaseMissing('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($repository);
        $this->assertModelExists($release);
    }

    public function test_removing_a_repository_does_not_affect_another_users_connection(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $repository = Repository::factory()->create();
        $otherUser->repositories()->attach($repository);
        $this->actingAs($user);

        $response = $this->from(route('repos.index'))
            ->delete(route('repos.destroy', $repository));

        $response->assertRedirect(route('repos.index'));
        $this->assertDatabaseMissing('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $otherUser->id,
        ]);
        $this->assertModelExists($repository);
    }
}
