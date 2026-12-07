<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('access_purchase_payments')
            <a href="{{ route('purchase-payments.index', $data->id) }}" class="dropdown-item">
                <i class="bi bi-cash-coin text-warning"></i> Lịch sử thanh toán
            </a>
            @if($data->due_amount > 0)
                <a href="{{ route('purchase-payments.create', $data->id) }}" class="dropdown-item">
                    <i class="bi bi-plus-circle-dotted text-success"></i> Ghi nhận thanh toán
                </a>
            @endif
        @endcan
        @can('show_purchases')
            <a href="{{ route('purchases.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('edit_purchases')
            <a href="{{ route('purchases.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @can('delete_purchases')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa phiếu nhập hàng này?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa phiếu nhập
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('purchases.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
