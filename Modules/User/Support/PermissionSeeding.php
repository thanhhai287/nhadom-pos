<?php

namespace Modules\User\Support;

use Modules\User\Entities\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed quyền và vai trò mẫu theo cách KHÔNG phá hủy (chạy lại bao nhiêu lần cũng an toàn).
 *
 * - Quyền: chỉ tạo quyền còn thiếu (firstOrCreate).
 * - Vai trò chưa tồn tại: tạo mới và gán đủ bộ quyền định nghĩa sẵn.
 * - Vai trò đã tồn tại: KHÔNG thu hồi quyền nào (giữ nguyên chỉnh sửa tay của chủ cửa hàng),
 *   chỉ cấp thêm những quyền MỚI được tạo trong lượt seed hiện tại và thuộc bộ quyền định nghĩa
 *   của vai trò đó. Quyền cũ mà quản trị viên đã chủ động gỡ sẽ không bị cấp lại.
 */
final class PermissionSeeding
{
    /**
     * Tên các quyền được tạo mới trong lượt seed hiện tại (của tiến trình PHP này).
     *
     * @var array<string, true>
     */
    private static array $createdInThisRun = [];

    /**
     * Bắt đầu một lượt seed mới. PermissionsTableSeeder luôn chạy đầu tiên (DatabaseSeeder,
     * UserDatabaseSeeder, TestCase) nên gọi hàm này để không mang danh sách cũ sang lượt sau.
     */
    public static function beginRun(): void
    {
        self::$createdInThisRun = [];
    }

    /**
     * @param array<int, string> $names
     */
    public static function ensurePermissions(array $names): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_unique($names) as $name) {
            $permission = Permission::firstOrCreate(['name' => $name]);
            if ($permission->wasRecentlyCreated) {
                self::$createdInThisRun[$name] = true;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Tạo vai trò nếu chưa có (gán đủ quyền) hoặc chỉ bổ sung quyền mới cho vai trò đã có.
     *
     * @param array<int, string> $definition
     */
    public static function seedRole(string $roleName, array $definition): Role
    {
        $definition = array_values(array_unique($definition));

        /** @var Role|null $role */
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

        if ($role === null) {
            $role = Role::create(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($definition);
        } else {
            $current = $role->permissions()->pluck('name')->all();
            $newlyIntroduced = array_values(array_diff(
                array_intersect($definition, array_keys(self::$createdInThisRun)),
                $current
            ));

            if ($newlyIntroduced !== []) {
                $role->givePermissionTo($newlyIntroduced);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }
}
