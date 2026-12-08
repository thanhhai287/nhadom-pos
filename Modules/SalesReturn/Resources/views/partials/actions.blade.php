<div class="btn-group dropleft nd-actions-dropdown">
    <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-right">
        @can('show_sale_returns')
            <a href="{{ route('sale-returns.show', $data->id) }}" class="dropdown-item">
                <i class="bi bi-eye text-info"></i> Xem chi tiết
            </a>
        @endcan
        @if($data->status !== 'Completed')
        @can('delete_sale_returns')
            <button type="button" class="dropdown-item text-danger" onclick="
                event.preventDefault();
                if (confirm('Bạn có chắc chắn muốn xóa phiếu trả hàng này?')) {
                    document.getElementById('destroy-return-{{ $data->id }}').submit();
                }">
                <i class="bi bi-trash text-danger"></i> Xóa phiếu trả
            </button>
            <form id="destroy-return-{{ $data->id }}" class="d-none" action="{{ route('sale-returns.destroy', $data->id) }}" method="POST">
                @csrf
                @method('delete')
            </form>
        @endcan
        @endif
    </div>
</div>
