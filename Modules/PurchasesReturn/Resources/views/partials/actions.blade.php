<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('access_purchase_return_payments')
            <a href="{{ route('purchase-return-payments.index', $data->id) }}" class="dropdown-item">
                <i class="bi bi-cash-coin text-warning"></i> Lịch sử thanh toán
            </a>
            @if($data->due_amount > 0)
                <a href="{{ route('purchase-return-payments.create', $data->id) }}" class="dropdown-item">
                    <i class="bi bi-plus-circle-dotted text-success"></i> Ghi nhận thanh toán
                </a>
            @endif
        @endcan
        @can('show_purchase_returns')
            <a href="{{ route('purchase-returns.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('edit_purchase_returns')
            <a href="{{ route('purchase-returns.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @can('delete_purchase_returns')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa phiếu trả hàng nhập này?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa phiếu trả
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('purchase-returns.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
