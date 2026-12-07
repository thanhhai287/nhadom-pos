@extends('layouts.app')

@section('title', 'Bảng giá & Giá sỉ')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Bảng giá &amp; Giá sỉ</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <div class="row">
            <div class="col-lg-8 mb-4">
                <div class="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0 font-weight-bold">Danh sách bảng giá / giá sỉ</h5>
                            <div class="small text-muted">Tự động áp dụng trên POS và khi thanh toán theo nhóm khách hàng &amp; thời hạn hiệu lực</div>
                        </div>
                        @can('manage_price_lists')
                            <a href="{{ route('price-lists.create') }}" class="btn btn-primary mt-2 mt-md-0">
                                <i class="bi bi-plus-circle"></i> Tạo bảng giá mới
                            </a>
                        @endcan
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Tên bảng giá</th>
                                        <th>Nhóm khách áp dụng</th>
                                        <th>Thời gian hiệu lực</th>
                                        <th class="text-center">Ưu tiên</th>
                                        <th class="text-right">Số dòng giá</th>
                                        <th class="text-center">Trạng thái</th>
                                        <th class="text-center">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($priceLists as $pl)
                                        <tr>
                                            <td class="font-weight-bold">
                                                {{ $pl->name }}
                                                @if($pl->note)
                                                    <div class="small text-muted font-weight-normal">{{ $pl->note }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @if($pl->customerGroup)
                                                    <span class="badge badge-info">{{ $pl->customerGroup->name }} ({{ $pl->customerGroup->code }})</span>
                                                @else
                                                    <span class="badge badge-secondary">Mọi nhóm khách sỉ</span>
                                                @endif
                                            </td>
                                            <td class="small text-nowrap">
                                                <div>Từ: {{ $pl->starts_at ? $pl->starts_at->format('d/m/Y H:i') : 'Không giới hạn' }}</div>
                                                <div>Đến: {{ $pl->ends_at ? $pl->ends_at->format('d/m/Y H:i') : 'Không giới hạn' }}</div>
                                            </td>
                                            <td class="text-center">{{ $pl->priority }}</td>
                                            <td class="text-right font-weight-bold">{{ number_format($pl->items_count) }}</td>
                                            <td class="text-center">
                                                @if($pl->isCurrentlyEffective())
                                                    <span class="badge badge-success">Đang hiệu lực</span>
                                                @elseif(!$pl->is_active)
                                                    <span class="badge badge-secondary">Tạm tắt</span>
                                                @else
                                                    <span class="badge badge-warning">Ngoài thời hạn</span>
                                                @endif
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <a href="{{ route('price-lists.edit', $pl->id) }}" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-pencil"></i> Sửa
                                                </a>
                                                @can('manage_price_lists')
                                                    <form action="{{ route('price-lists.destroy', $pl->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Xóa bảng giá này?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                @endcan
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Chưa có bảng giá nào.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($priceLists->hasPages())
                        <div class="card-footer">
                            {{ $priceLists->links() }}
                        </div>
                    @endif
                </div>
            </div>

            {{-- Quản lý nhanh Nhóm khách hàng ngay bên cạnh --}}
            <div class="col-lg-4 mb-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>Nhóm khách hàng</strong>
                        <a href="{{ route('customer-groups.index') }}" class="small">Quản lý chi tiết</a>
                    </div>
                    <div class="card-body">
                        @can('manage_customer_groups')
                            <form action="{{ route('customer-groups.store') }}" method="POST" class="mb-3">
                                @csrf
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold mb-1">Tên nhóm khách mới <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control form-control-sm" placeholder="VD: Khách sỉ / Đại lý cấp 1" required>
                                </div>
                                <div class="form-row">
                                    <div class="col-7">
                                        <input type="text" name="code" class="form-control form-control-sm text-uppercase" placeholder="Mã nhóm (VD: DAI_LY)" required>
                                    </div>
                                    <div class="col-5">
                                        <button type="submit" class="btn btn-sm btn-outline-primary btn-block">
                                            <i class="bi bi-plus"></i> Thêm nhóm
                                        </button>
                                    </div>
                                </div>
                            </form>
                        @endcan

                        <ul class="list-group list-group-flush border-top">
                            @forelse($customerGroups as $cg)
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="font-weight-bold">{{ $cg->name }}</div>
                                        <div class="small text-muted">Mã: <code>{{ $cg->code }}</code></div>
                                    </div>
                                    <span class="badge badge-primary badge-pill">{{ $cg->customers_count }} khách</span>
                                </li>
                            @empty
                                <li class="list-group-item px-0 text-muted small">Chưa có nhóm khách hàng nào.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
