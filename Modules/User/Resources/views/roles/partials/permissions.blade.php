@foreach($data->getPermissionNames() as $permission)
    <span class="badge badge-primary mr-1 mb-1" title="{{ $permission }}">
        {{ \Modules\User\Support\PermissionCatalog::label($permission) }}
    </span>
@endforeach
<a class="text-primary font-weight-bold ml-1" href="{{ route('roles.edit', $data->id) }}" title="Xem toàn bộ quyền">...</a>
