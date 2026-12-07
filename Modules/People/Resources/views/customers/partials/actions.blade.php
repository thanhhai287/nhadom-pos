<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('show_customers')
            <a href="{{ route('customers.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('edit_customers')
            <a href="{{ route('customers.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @if((int) $data->id !== 1)
            @can('delete_customers')
                <button type="button" class="dropdown-item text-danger" onclick="
                    event.preventDefault();
                    if (confirm('Bạn có chắc muốn xóa khách hàng này không?')) {
                        document.getElementById('destroy{{ $data->id }}').submit();
                    }">
                    <i class="bi bi-trash text-danger"></i> Xóa khách hàng
                </button>
                <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('customers.destroy', $data->id) }}" method="POST">
                    @csrf
                    @method('delete')
                </form>
            @endcan
        @endif
    </div>
</div>
