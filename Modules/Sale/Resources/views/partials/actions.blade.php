<div class="d-flex align-items-center">
    <a href="{{ route('sales.show', $data->id) }}" class="dropdown-item" title="Chi tiết đơn" style="padding: 0 4px !important;">
        <i class="bi bi-eye text-info" style="line-height: 1;"></i>
    </a>
    <a href="{{ route('sales.receipt', ['sale' => $data->id, 'autoprint' => 1]) }}" target="_blank" rel="noopener" class="dropdown-item" title="In hóa đơn" style="padding: 0 4px !important;">
        <i class="bi bi-printer text-success" style="line-height: 1;"></i>
    </a>
    @can('create_sale_returns')
        <a href="{{ route('sale-returns.create', ['sale_id' => $data->id]) }}" class="dropdown-item" title="Trả hàng theo hóa đơn này" style="padding: 0 4px !important;">
            <i class="bi bi-arrow-return-left text-warning" style="line-height: 1;"></i>
        </a>
    @endcan
    @if($data->hasIssuedEInvoice())
        <span class="badge badge-secondary ml-1" title="Đơn đã phát hành HĐĐT nên không thể sửa hoặc xóa">
            <i class="bi bi-lock-fill"></i> Đã xuất HĐĐT
        </span>
    @else
        @can('edit_sales')
            <a href="{{ route('sales.edit', $data->id) }}" class="dropdown-item" title="Sửa đơn" style="padding: 0 4px !important;">
                <i class="bi bi-pencil text-primary" style="line-height: 1;"></i>
            </a>
        @endcan
        @can('delete_sales')
            <button id="delete" class="dropdown-item" title="Xóa đơn" style="padding: 0 4px !important;" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa vĩnh viễn đơn hàng này?')) {
                document.getElementById('destroy{{ $data->id }}').submit()
                }">
                <i class="bi bi-trash text-danger" style="line-height: 1;"></i>
                <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('sales.destroy', $data->id) }}" method="POST">
                    @csrf
                    @method('delete')
                </form>
            </button>
        @endcan
    @endif
</div>
