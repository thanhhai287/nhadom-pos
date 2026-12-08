<?php

namespace Modules\User\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\User\DataTables\RolesDataTable;
use Modules\User\Entities\Role;

class RolesController extends Controller
{
    private const SUPER_ADMIN_ROLE = 'Super Admin';

    public function index(RolesDataTable $dataTable)
    {
        abort_if(Gate::denies('access_user_management'), 403);

        return $dataTable->render('user::roles.index');
    }

    public function create()
    {
        abort_if(Gate::denies('access_user_management'), 403);

        return view('user::roles.create');
    }

    public function store(Request $request)
    {
        abort_if(Gate::denies('access_user_management'), 403);

        $request->validate($this->rules(), $this->messages());

        $role = DB::transaction(function () use ($request) {
            $role = Role::create([
                'name' => trim((string) $request->name),
                'guard_name' => 'web',
            ]);

            $role->givePermissionTo($request->permissions);

            return $role;
        });

        toast('Đã tạo vai trò và gán quyền thành công!', 'success');

        return redirect()->route('roles.index');
    }

    public function edit(Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);
        $this->ensureCanManageRole($role);

        $role->load('permissions');

        return view('user::roles.edit', compact('role'));
    }

    public function update(Request $request, Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);
        $this->ensureCanManageRole($role);

        $request->validate($this->rules($role), $this->messages());

        $newName = trim((string) $request->name);
        abort_if(
            $role->name === self::SUPER_ADMIN_ROLE && $newName !== self::SUPER_ADMIN_ROLE,
            403,
            'Không thể đổi tên vai trò Super Admin.'
        );

        DB::transaction(function () use ($request, $role, $newName) {
            $role->update([
                'name' => $newName,
            ]);

            $role->syncPermissions($request->permissions);
        });

        toast('Đã cập nhật vai trò và danh sách quyền!', 'success');

        return redirect()->route('roles.index');
    }

    public function destroy(Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);
        abort_if($role->name === self::SUPER_ADMIN_ROLE, 403, 'Không thể xóa vai trò Super Admin.');

        if ($role->users()->exists()) {
            toast('Vai trò đang được gán cho nhân viên nên không thể xóa. Hãy chuyển các nhân viên sang vai trò khác trước.', 'error');

            return redirect()->route('roles.index');
        }

        $role->delete();

        toast('Đã xóa vai trò!', 'success');

        return redirect()->route('roles.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Role $role = null): array
    {
        $uniqueName = Rule::unique('roles', 'name')->where('guard_name', 'web');
        if ($role !== null) {
            $uniqueName->ignore($role->id);
        }

        $nameRules = ['required', 'string', 'max:255', $uniqueName];
        if ($role === null || $role->name !== self::SUPER_ADMIN_ROLE) {
            // Không cho tạo/đổi tên vai trò khác thành "Super Admin" (vai trò được Gate::before bỏ qua kiểm tra quyền).
            $nameRules[] = Rule::notIn([self::SUPER_ADMIN_ROLE]);
        }

        return [
            'name' => $nameRules,
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.not_in' => 'Tên vai trò "Super Admin" được hệ thống dành riêng.',
            'permissions.required' => 'Vui lòng chọn ít nhất một quyền cho vai trò.',
            'permissions.*.exists' => 'Quyền ":input" không tồn tại.',
        ];
    }

    /**
     * Chỉ Super Admin mới được xem/sửa vai trò Super Admin.
     */
    private function ensureCanManageRole(Role $role): void
    {
        $actor = auth()->user();

        abort_if(
            $role->name === self::SUPER_ADMIN_ROLE && !($actor !== null && $actor->hasRole(self::SUPER_ADMIN_ROLE)),
            403,
            'Chỉ Super Admin mới được thay đổi vai trò Super Admin.'
        );
    }
}
