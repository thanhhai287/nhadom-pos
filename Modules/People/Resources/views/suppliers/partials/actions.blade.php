<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('show_suppliers')
            <a href="{{ route('suppliers.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('edit_suppliers')
            <a href="{{ route('suppliers.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @can('delete_suppliers')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc muốn xóa nhà cung cấp này không?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa nhà cung cấp
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('suppliers.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
