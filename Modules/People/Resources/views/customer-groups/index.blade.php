@extends('layouts.app')

@section('title', 'Nhóm khách hàng')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Khách hàng</a></li>
        <li class="breadcrumb-item active">Nhóm khách hàng</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        @include('utils.alerts')

        <div class="row">
            @can('manage_customer_groups')
                <div class="col-lg-4 mb-3">
                    <div class="card">
                        <div class="card-header bg-primary text-white">
                            <strong>Thêm nhóm khách hàng mới</strong>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('customer-groups.store') }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label class="font-weight-bold">Tên nhóm khách <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" placeholder="VD: Khách VIP Vàng" required>
                                </div>
                                <div class="form-group">
                                    <label class="font-weight-bold">Mã nhóm <span class="text-danger">*</span></label>
                                    <input type="text" name="code" class="form-control text-uppercase" placeholder="VD: VIP_VANG" required>
                                </div>
                                <div class="form-row">
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="small font-weight-bold">% CK mặc định</label>
                                            <input type="number" name="default_discount_percent" min="0" max="100" value="0" class="form-control">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="small font-weight-bold">Chi tiêu tối thiểu (₫)</label>
                                            <input type="number" name="min_spend" min="0" value="0" class="form-control">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <input type="hidden" name="auto_upgrade" value="0">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="create_auto_upgrade" name="auto_upgrade" value="1" checked>
                                        <label class="custom-control-label" for="create_auto_upgrade">
                                            Tự động nâng hạng khi đạt chi tiêu tối thiểu
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="font-weight-bold">Mô tả</label>
                                    <textarea name="description" rows="2" class="form-control"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-block">
                                    <i class="bi bi-plus-circle"></i> Tạo nhóm khách
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endcan

            <div class="{{ Gate::allows('manage_customer_groups') ? 'col-lg-8' : 'col-lg-12' }}">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                        <strong>Danh sách nhóm khách hàng (xếp theo bậc chi tiêu)</strong>
                        <a href="{{ route('price-lists.index') }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-tags"></i> Quản lý Bảng giá sỉ
                        </a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Tên nhóm</th>
                                        <th>Mã nhóm</th>
                                        <th class="text-right">% CK mặc định</th>
                                        <th class="text-right">Chi tiêu tối thiểu</th>
                                        <th class="text-center">Tự động nâng hạng</th>
                                        <th class="text-right">Số khách</th>
                                        <th class="text-right">Số bảng giá</th>
                                        @can('manage_customer_groups')
                                            <th class="text-center">Thao tác</th>
                                        @endcan
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($groups as $group)
                                        <tr>
                                            <td class="font-weight-bold">
                                                {{ $group->name }}
                                                @if($group->description)
                                                    <div class="small text-muted font-weight-normal">{{ $group->description }}</div>
                                                @endif
                                            </td>
                                            <td><code>{{ $group->code }}</code></td>
                                            <td class="text-right">{{ $group->default_discount_percent }}%</td>
                                            <td class="text-right">{{ format_currency($group->min_spend) }}</td>
                                            <td class="text-center">
                                                @if(($group->auto_upgrade ?? true) && $group->min_spend > 0)
                                                    <span class="badge badge-success">Bật ({{ format_currency($group->min_spend) }})</span>
                                                @elseif($group->auto_upgrade ?? true)
                                                    <span class="badge badge-secondary">Chưa đặt mức chi tiêu</span>
                                                @else
                                                    <span class="badge badge-light border">Thủ công</span>
                                                @endif
                                            </td>
                                            <td class="text-right">{{ number_format($group->customers_count) }}</td>
                                            <td class="text-right">{{ number_format($group->price_lists_count) }}</td>
                                            @can('manage_customer_groups')
                                                <td class="text-center text-nowrap">
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-primary mr-1"
                                                        data-toggle="modal"
                                                        data-target="#editGroupModal-{{ $group->id }}"
                                                        title="Chỉnh sửa nhóm"
                                                    >
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <form action="{{ route('customer-groups.destroy', $group->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Xóa nhóm khách hàng này?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa nhóm"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                </td>
                                            @endcan
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">Chưa có nhóm khách hàng nào.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @can('manage_customer_groups')
        @foreach($groups as $group)
            <div class="modal fade" id="editGroupModal-{{ $group->id }}" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <form action="{{ route('customer-groups.update', $group->id) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PATCH')
                        <div class="modal-header">
                            <h5 class="modal-title">Cập nhật nhóm: {{ $group->name }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Đóng">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                <label class="font-weight-bold">Tên nhóm khách <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="{{ $group->name }}" required>
                            </div>
                            <div class="form-group">
                                <label class="font-weight-bold">Mã nhóm <span class="text-danger">*</span></label>
                                <input type="text" name="code" class="form-control text-uppercase" value="{{ $group->code }}" required>
                            </div>
                            <div class="form-row">
                                <div class="col-6">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">% CK mặc định</label>
                                        <input type="number" name="default_discount_percent" min="0" max="100" value="{{ $group->default_discount_percent }}" class="form-control">
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="form-group">
                                        <label class="small font-weight-bold">Chi tiêu tối thiểu (₫)</label>
                                        <input type="number" name="min_spend" min="0" value="{{ (int) round($group->min_spend) }}" class="form-control">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <input type="hidden" name="auto_upgrade" value="0">
                                <div class="custom-control custom-switch">
                                    <input
                                        type="checkbox"
                                        class="custom-control-input"
                                        id="edit_auto_upgrade_{{ $group->id }}"
                                        name="auto_upgrade"
                                        value="1"
                                        {{ ($group->auto_upgrade ?? true) ? 'checked' : '' }}
                                    >
                                    <label class="custom-control-label" for="edit_auto_upgrade_{{ $group->id }}">
                                        Tự động nâng hạng khi đạt chi tiêu tối thiểu
                                    </label>
                                </div>
                            </div>
                            <div class="form-group mb-0">
                                <label class="font-weight-bold">Mô tả</label>
                                <textarea name="description" rows="2" class="form-control">{{ $group->description }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endcan
@endsection
