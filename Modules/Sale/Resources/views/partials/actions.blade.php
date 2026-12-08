<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        <a href="{{ route('sales.show', $data->id) }}" class="dropdown-item">
            <i class="bi bi-eye text-info"></i> Chi tiết đơn
        </a>
        <a href="{{ route('sales.receipt', ['sale' => $data->id, 'autoprint' => 1]) }}" target="_blank" rel="noopener" class="dropdown-item">
            <i class="bi bi-printer text-success"></i> In hóa đơn
        </a>
        @can('create_sale_returns')
            <a href="{{ route('sale-returns.create', ['sale_id' => $data->id]) }}" class="dropdown-item">
                <i class="bi bi-arrow-return-left text-warning"></i> Trả hàng theo đơn này
            </a>
        @endcan
        @if($data->hasIssuedEInvoice())
            <div class="dropdown-divider"></div>
            <span class="dropdown-item-text small text-muted" title="Đơn đã phát hành HĐĐT nên không thể sửa hoặc xóa">
                <i class="bi bi-lock-fill"></i> Đã xuất HĐĐT
            </span>
        @else
            @can('edit_sales')
                <a href="{{ route('sales.edit', $data->id) }}" class="dropdown-item">
                    <i class="bi bi-pencil text-primary"></i> Sửa ghi chú
                </a>
            @endcan
            @can('delete_sales')
                <button type="button" class="dropdown-item text-danger" onclick="
                    event.preventDefault();
                    if (confirm('Xóa vĩnh viễn đơn hàng này? Hệ thống sẽ hoàn kho, hoàn/thu hồi điểm tích lũy, hoàn lượt khuyến mãi/voucher và hủy phiếu thu liên quan.')) {
                        document.getElementById('destroy{{ $data->id }}').submit();
                    }">
                    <i class="bi bi-trash text-danger"></i> Xóa đơn
                </button>
                <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('sales.destroy', $data->id) }}" method="POST">
                    @csrf
                    @method('delete')
                </form>
            @endcan
        @endif
    </div>
</div>
