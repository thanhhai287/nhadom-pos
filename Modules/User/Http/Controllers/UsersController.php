<?php

namespace Modules\User\Http\Controllers;

use Modules\User\DataTables\UsersDataTable;
use App\Models\User;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Upload\Entities\Upload;

class UsersController extends Controller
{
    private const SUPER_ADMIN_ROLE = 'Super Admin';
    public function index(UsersDataTable $dataTable) {
        abort_if(Gate::denies('access_user_management'), 403);

        return $dataTable->render('user::users.index');
    }


    public function create() {
        abort_if(Gate::denies('access_user_management'), 403);

        return view('user::users.create');
    }


    public function store(Request $request) {
        abort_if(Gate::denies('access_user_management'), 403);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:255|confirmed',
            'role'     => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'is_active' => ['required', Rule::in(['1', '2', 1, 2])],
        ], [
            'role.required' => 'Vui lòng chọn vai trò cho nhân viên.',
            'role.exists' => 'Vai trò đã chọn không tồn tại.',
            'is_active.in' => 'Trạng thái tài khoản không hợp lệ.',
        ]);

        $this->ensureCanAssignRole((string) $request->role);

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'is_active' => $request->is_active
        ]);

        $user->assignRole($request->role);

        if ($request->has('image')) {
            $tempFile = Upload::where('folder', $request->image)->first();

            if ($tempFile) {
                $user->addMedia(Storage::path('public/temp/' . $request->image . '/' . $tempFile->filename))->toMediaCollection('avatars');

                Storage::deleteDirectory('public/temp/' . $request->image);
                $tempFile->delete();
            }
        }

        toast("Đã tạo nhân viên và gán vai trò '$request->role'!", 'success');

        return redirect()->route('users.index');
    }


    public function edit(User $user) {
        abort_if(Gate::denies('access_user_management'), 403);
        $this->ensureCanManageUser($user);

        return view('user::users.edit', compact('user'));
    }


    public function update(Request $request, User $user) {
        abort_if(Gate::denies('access_user_management'), 403);
        $this->ensureCanManageUser($user);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email,'.$user->id,
            'role'     => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'is_active' => ['required', Rule::in(['1', '2', 1, 2])],
        ], [
            'role.required' => 'Vui lòng chọn vai trò cho nhân viên.',
            'role.exists' => 'Vai trò đã chọn không tồn tại.',
            'is_active.in' => 'Trạng thái tài khoản không hợp lệ.',
        ]);

        $this->ensureCanAssignRole((string) $request->role);

        if ((int) $user->id === (int) auth()->id()) {
            if ((int) $request->is_active !== 1) {
                throw ValidationException::withMessages([
                    'is_active' => ['Bạn không thể tự ngừng hoạt động tài khoản đang đăng nhập.'],
                ]);
            }

            if (!$user->hasRole($request->role)) {
                throw ValidationException::withMessages([
                    'role' => ['Bạn không thể tự đổi vai trò của tài khoản đang đăng nhập.'],
                ]);
            }
        }

        $user->update([
            'name'     => $request->name,
            'email'    => $request->email,
            'is_active' => $request->is_active
        ]);

        $user->syncRoles($request->role);

        if ($request->has('image')) {
            $tempFile = Upload::where('folder', $request->image)->first();

            if ($user->getFirstMedia('avatars')) {
                $user->getFirstMedia('avatars')->delete();
            }

            if ($tempFile) {
                $user->addMedia(Storage::path('public/temp/' . $request->image . '/' . $tempFile->filename))->toMediaCollection('avatars');

                Storage::deleteDirectory('public/temp/' . $request->image);
                $tempFile->delete();
            }
        }

        toast("Đã cập nhật nhân viên và gán vai trò '$request->role'!", 'info');

        return redirect()->route('users.index');
    }


    public function destroy(User $user) {
        abort_if(Gate::denies('access_user_management'), 403);
        $this->ensureCanManageUser($user);

        if ((int) $user->id === (int) auth()->id()) {
            toast('Bạn không thể tự xóa tài khoản đang đăng nhập.', 'error');

            return redirect()->route('users.index');
        }

        if ($this->hasBusinessHistory($user)) {
            toast('Nhân viên đã có lịch sử bán hàng, ca làm hoặc chứng từ nên không thể xóa. Hãy chuyển trạng thái sang "Ngừng hoạt động".', 'error');

            return redirect()->route('users.index');
        }

        $user->delete();

        toast('Đã xóa tài khoản nhân viên!', 'warning');

        return redirect()->route('users.index');
    }

    /**
     * Chỉ Super Admin mới được xem/sửa/xóa tài khoản Super Admin.
     */
    private function ensureCanManageUser(User $target): void
    {
        abort_if(
            $target->hasRole(self::SUPER_ADMIN_ROLE) && !$this->actorIsSuperAdmin(),
            403,
            'Chỉ Super Admin mới được thay đổi tài khoản Super Admin.'
        );
    }

    /**
     * Chỉ Super Admin mới được gán vai trò Super Admin cho tài khoản khác.
     */
    private function ensureCanAssignRole(string $roleName): void
    {
        abort_if(
            $roleName === self::SUPER_ADMIN_ROLE && !$this->actorIsSuperAdmin(),
            403,
            'Chỉ Super Admin mới được gán vai trò Super Admin.'
        );
    }

    private function actorIsSuperAdmin(): bool
    {
        $actor = auth()->user();

        return $actor !== null && $actor->hasRole(self::SUPER_ADMIN_ROLE);
    }

    /**
     * Nhân viên đã phát sinh dữ liệu nghiệp vụ thì không xóa cứng (sẽ mất/cắt lịch sử), chỉ cho ngừng hoạt động.
     */
    private function hasBusinessHistory(User $user): bool
    {
        $tables = [
            'sales',
            'sale_returns',
            'cash_shifts',
            'cash_vouchers',
            'stock_movements',
            'debt_adjustments',
            'loyalty_transactions',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)
                && Schema::hasColumn($table, 'user_id')
                && DB::table($table)->where('user_id', $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
