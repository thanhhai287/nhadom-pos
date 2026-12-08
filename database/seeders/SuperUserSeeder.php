<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\User\Entities\Role;
use Spatie\Permission\PermissionRegistrar;

class SuperUserSeeder extends Seeder
{
    /**
     * Tạo tài khoản Super Admin mặc định. Chạy lại an toàn: không tạo trùng tài khoản/vai trò
     * và KHÔNG đặt lại mật khẩu của tài khoản đã tồn tại.
     *
     * @return void
     */
    public function run()
    {
        $user = User::firstOrCreate(
            ['email' => 'super.admin@test.com'],
            [
                'name' => 'Administrator',
                'password' => Hash::make('12345678'),
                'is_active' => 1,
            ]
        );

        $superAdmin = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        if (!$user->hasRole($superAdmin)) {
            $user->assignRole($superAdmin);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
