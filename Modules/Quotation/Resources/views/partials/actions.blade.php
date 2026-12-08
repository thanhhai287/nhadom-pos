<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('create_quotation_sales')
            <a href="{{ route('quotation-sales.create', $data) }}" class="dropdown-item">
                <i class="bi bi-check2-circle text-success"></i> Tạo đơn bán hàng
            </a>
        @endcan
        @can('send_quotation_mails')
            <button type="button" class="dropdown-item" onclick="
                event.preventDefault();
                document.getElementById('send-email{{ $data->id }}').submit();">
                <i class="bi bi-cursor text-warning"></i> Gửi qua Email
            </button>
            <form id="send-email{{ $data->id }}" class="d-none" action="{{ route('quotation.email', $data) }}" method="POST">
                @csrf
            </form>
        @endcan
        @can('show_quotations')
            <a href="{{ route('quotations.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @can('edit_quotations')
            <a href="{{ route('quotations.edit', $data->id) }}" class="dropdown-item">
                <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
            </a>
        @endcan
        @can('delete_quotations')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa báo giá này?')) {
                    document.getElementById('destroy{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa báo giá
            </button>
            <form id="destroy{{ $data->id }}" class="d-none" action="{{ route('quotations.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
    </div>
</div>
