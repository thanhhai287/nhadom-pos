<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('show_products')
            <a href="{{ route('products.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('access_products')
            <a href="{{ route('products.stock-card', $data->id) }}" class="dropdown-item">
                <i class="bi bi-card-list text-secondary"></i> Xem thẻ kho
            </a>
        @endcan
        @can('edit_products')
            <a href="{{ route('products.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Sửa sản phẩm
            </a>
        @endcan
        @can('delete_products')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa vĩnh viễn sản phẩm này?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa sản phẩm
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('products.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
