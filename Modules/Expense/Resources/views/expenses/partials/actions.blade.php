<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('edit_expenses')
            <a href="{{ route('expenses.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @can('delete_expenses')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa khoản chi phí này?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('expenses.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
