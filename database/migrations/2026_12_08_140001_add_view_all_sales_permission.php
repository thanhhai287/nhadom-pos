<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quyền mới `view_all_sales` (xem đơn bán của mọi nhân viên).
 *
 * Trước đây ai có `access_sales` đều xem được mọi đơn. Để không làm mất quyền xem của các vai trò
 * quản lý hiện có trên CSDL thật, cấp sẵn quyền mới cho các vai trò đang có `edit_sales` hoặc
 * `delete_sales` (Admin, Quản lý...). Vai trò thu ngân (chỉ có access/show) sẽ chỉ còn thấy đơn của mình.
 */
return new class extends Migration
{
    private const PERMISSION = 'view_all_sales';

    public function up(): void
    {
        $tables = config('permission.table_names');
        $permissionsTable = $tables['permissions'] ?? 'permissions';
        $roleHasPermissionsTable = $tables['role_has_permissions'] ?? 'role_has_permissions';

        if (!Schema::hasTable($permissionsTable) || !Schema::hasTable($roleHasPermissionsTable)) {
            return;
        }

        $permissionId = DB::table($permissionsTable)
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table($permissionsTable)->insertGetId([
                'name' => self::PERMISSION,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roleIds = DB::table($roleHasPermissionsTable . ' as rhp')
            ->join($permissionsTable . ' as p', 'p.id', '=', 'rhp.permission_id')
            ->whereIn('p.name', ['edit_sales', 'delete_sales'])
            ->where('p.guard_name', 'web')
            ->distinct()
            ->pluck('rhp.role_id');

        foreach ($roleIds as $roleId) {
            DB::table($roleHasPermissionsTable)->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $tables = config('permission.table_names');
        $permissionsTable = $tables['permissions'] ?? 'permissions';

        if (!Schema::hasTable($permissionsTable)) {
            return;
        }

        // role_has_permissions / model_has_permissions có FK cascade theo permission_id.
        DB::table($permissionsTable)
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
