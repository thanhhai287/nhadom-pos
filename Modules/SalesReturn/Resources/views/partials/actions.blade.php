<div class="d-flex align-items-center justify-content-center">
    @can('show_sale_returns')
        <a href="{{ route('sale-returns.show', $data->id) }}" class="btn btn-sm btn-outline-info mr-1" title="Xem chi tiết">
            <i class="bi bi-eye"></i>
        </a>
    @endcan
    @can('delete_sale_returns')
        <button type="button" class="btn btn-sm btn-outline-danger" title="Xóa phiếu trả" onclick="
            event.preventDefault();
            if (confirm('Bạn có chắc chắn muốn xóa phiếu trả hàng này?')) {
                document.getElementById('destroy-return-{{ $data->id }}').submit();
            }">
            <i class="bi bi-trash"></i>
        </button>
        <form id="destroy-return-{{ $data->id }}" class="d-none" action="{{ route('sale-returns.destroy', $data->id) }}" method="POST">
            @csrf
            @method('delete')
        </form>
    @endcan
</div>
