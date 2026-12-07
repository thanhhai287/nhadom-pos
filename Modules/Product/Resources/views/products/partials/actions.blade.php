@can('access_products')
<a href="{{ route('products.stock-card', $data->id) }}" class="btn btn-secondary btn-sm" title="Thẻ kho">
    <i class="bi bi-card-list"></i>
</a>
@endcan
@can('edit_products')
<a href="{{ route('products.edit', $data->id) }}" class="btn btn-info btn-sm" title="Sửa sản phẩm">
    <i class="bi bi-pencil"></i>
</a>
@endcan
@can('show_products')
<a href="{{ route('products.show', $data->id) }}" class="btn btn-primary btn-sm" title="Chi tiết">
    <i class="bi bi-eye"></i>
</a>
@endcan
@can('delete_products')
<button id="delete" class="btn btn-danger btn-sm" title="Xóa" onclick="
    event.preventDefault();
    if (confirm('Bạn có chắc chắn muốn xóa vĩnh viễn sản phẩm này?')) {
        document.getElementById('destroy{{ $data->id }}').submit()
    }
    ">
    <i class="bi bi-trash"></i>
    <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('products.destroy', $data->id) }}" method="POST">
        @csrf
        @method('delete')
    </form>
</button>
@endcan
