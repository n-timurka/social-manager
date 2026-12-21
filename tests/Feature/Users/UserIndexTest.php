<?php

namespace Tests\Feature\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('users.index'));

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'editor' => [Role::Editor],
            'user' => [Role::User],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_users_cannot_visit_the_users_page(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();

        $response = $this->actingAs($user)->get(route('users.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_view_the_list_of_users(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Alice Admin',
            'email' => 'alice@example.com',
        ]);
        $editor = User::factory()->editor()->create([
            'name' => 'Bob Editor',
            'email' => 'bob@example.com',
        ]);
        $user = User::factory()->create([
            'name' => 'Charlie User',
            'email' => 'charlie@example.com',
        ]);

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('users/Index')
            ->has('users', 3)
            ->where('users.0.id', $admin->id)
            ->where('users.0.name', 'Alice Admin')
            ->where('users.0.email', 'alice@example.com')
            ->where('users.0.role', 'admin')
            ->where('users.1.id', $editor->id)
            ->where('users.1.name', 'Bob Editor')
            ->where('users.1.email', 'bob@example.com')
            ->where('users.1.role', 'editor')
            ->where('users.2.id', $user->id)
            ->where('users.2.name', 'Charlie User')
            ->where('users.2.email', 'charlie@example.com')
            ->where('users.2.role', 'user')
        );
    }
}
