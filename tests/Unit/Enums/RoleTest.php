<?php

namespace Tests\Unit\Enums;

use App\Enums\Permission;
use App\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    /**
     * @return array<string, array{Role, array<int, Permission>}>
     */
    public static function rolePermissions(): array
    {
        return [
            'admin' => [Role::Admin, [Permission::ViewUsers, Permission::EditContent]],
            'editor' => [Role::Editor, [Permission::EditContent]],
            'user' => [Role::User, []],
        ];
    }

    /**
     * @param  array<int, Permission>  $expected
     */
    #[DataProvider('rolePermissions')]
    public function test_role_grants_the_expected_permissions(Role $role, array $expected): void
    {
        $this->assertSame($expected, $role->permissions());

        foreach (Permission::cases() as $permission) {
            $this->assertSame(
                in_array($permission, $expected, true),
                $role->hasPermission($permission),
            );
        }
    }

    public function test_role_values_match_the_database_values(): void
    {
        $this->assertSame(
            ['admin', 'editor', 'user'],
            array_map(fn (Role $role): string => $role->value, Role::cases()),
        );
    }
}
