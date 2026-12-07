<?php

namespace Modules\User\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\User\DataTables\RolesDataTable;
use Modules\User\Entities\Role;

class RolesController extends Controller
{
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

        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
            'permissions' => 'required|array',
        ]);

        $role = Role::create([
            'name' => $request->name,
        ]);

        $role->givePermissionTo($request->permissions);

        toast('Đã tạo vai trò và gán quyền thành công!', 'success');

        return redirect()->route('roles.index');
    }

    public function edit(Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);

        $role->load('permissions');

        return view('user::roles.edit', compact('role'));
    }

    public function update(Request $request, Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);

        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,' . $role->id,
            'permissions' => 'required|array',
        ]);

        $role->update([
            'name' => $request->name,
        ]);

        $role->syncPermissions($request->permissions);

        toast('Đã cập nhật vai trò và danh sách quyền!', 'success');

        return redirect()->route('roles.index');
    }

    public function destroy(Role $role)
    {
        abort_if(Gate::denies('access_user_management'), 403);

        $role->delete();

        toast('Đã xóa vai trò!', 'success');

        return redirect()->route('roles.index');
    }
}
