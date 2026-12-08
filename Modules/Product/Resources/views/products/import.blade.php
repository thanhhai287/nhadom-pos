@extends('layouts.app')

@section('title', 'Nhập sản phẩm từ Excel')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Nhập từ Excel</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-5">
        @include('utils.alerts')

        <div class="card mb-3">
            <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-file-earmark-spreadsheet mr-1"></i> Bước 1: Tải file mẫu &amp; Chọn file Excel sản phẩm</h5>
                <a href="{{ route('products.import.template') }}" class="btn btn-light btn-sm font-weight-bold">
                    <i class="bi bi-download mr-1"></i> Tải file mẫu tiếng Việt (.xlsx)
                </a>
            </div>
            <div class="card-body">
                <form action="{{ route('products.import.preview') }}" method="POST" enctype="multipart/form-data" class="form-row align-items-end">
                    @csrf
                    <div class="col-md-8 mb-2 mb-md-0">
                        <label for="excel-file" class="font-weight-bold">Chọn file Excel (.xlsx, .xls, .csv) <span class="text-danger">*</span></label>
                        <input type="file" name="file" id="excel-file" accept=".xlsx,.xls,.csv" class="form-control-file border rounded p-2 bg-light" required>
                        <small class="text-muted">Hệ thống sẽ kiểm tra và cho xem trước toàn bộ dữ liệu, chưa ghi vào cơ sở dữ liệu ở bước này.</small>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary btn-block font-weight-bold" style="min-height: 44px;">
                            <i class="bi bi-search mr-1"></i> Kiểm tra &amp; Xem trước dữ liệu
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if(is_array($preview))
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <strong>Bước 2: Kết quả kiểm tra trước khi nhập ({{ $preview['total_rows'] }} dòng)</strong>
                    <div>
                        <span class="badge badge-success mr-1">Hợp lệ: {{ count($preview['valid_rows']) }}</span>
                        <span class="badge badge-warning mr-1">Trùng mã SP: {{ $preview['duplicate_count'] }}</span>
                        <span class="badge badge-danger">Lỗi: {{ count($preview['errors']) }}</span>
                    </div>
                </div>
                <div class="card-body">
                    @if(!empty($preview['errors']))
                        <div class="alert alert-danger">
                            <h6 class="font-weight-bold mb-2"><i class="bi bi-exclamation-octagon mr-1"></i> Phát hiện {{ count($preview['errors']) }} dòng lỗi trong file Excel:</h6>
                            <ul class="mb-0 pl-3">
                                @foreach($preview['errors'] as $err)
                                    <li>{{ $err['summary'] }}</li>
                                @endforeach
                            </ul>
                            <div class="mt-2 small font-weight-bold">Vui lòng sửa các dòng lỗi trong file Excel rồi tải lên lại để đảm bảo an toàn dữ liệu.</div>
                        </div>
                    @endif

                    @if(!empty($preview['cost_ignored']))
                        <div class="alert alert-info small">
                            <i class="bi bi-info-circle mr-1"></i> Cột "Giá vốn" trong file được bỏ qua vì tài khoản của bạn không có quyền xem giá vốn: sản phẩm mới có giá vốn 0, sản phẩm đã có giữ nguyên giá vốn hiện tại.
                        </div>
                    @endif

                    @if(!empty($preview['valid_rows']))
                        <div class="table-responsive mb-3" style="max-height: 420px; overflow: auto;">
                            <table class="table table-sm table-bordered table-hover mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Dòng</th>
                                        <th>Mã SP</th>
                                        <th>Mã vạch</th>
                                        <th>Tên sản phẩm</th>
                                        <th>Danh mục</th>
                                        <th>ĐVT</th>
                                        @if(empty($preview['cost_ignored']))
                                            <th class="text-right">Giá vốn</th>
                                        @endif
                                        <th class="text-right">Giá bán</th>
                                        <th class="text-right">Tồn đầu kỳ</th>
                                        <th>Trạng thái</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($preview['valid_rows'] as $row)
                                        <tr class="{{ $row['is_duplicate'] ? 'table-warning' : '' }}">
                                            <td>{{ $row['row'] }}</td>
                                            <td class="font-weight-bold">{{ $row['product_code'] }}</td>
                                            <td>{{ $row['product_barcode'] ?: '—' }}</td>
                                            <td>{{ $row['product_name'] }}</td>
                                            <td>
                                                {{ $row['category_name'] }}
                                                @if($row['is_new_category'])
                                                    <span class="badge badge-info">Tạo mới</span>
                                                @endif
                                            </td>
                                            <td>{{ $row['product_unit'] }}</td>
                                            @if(empty($preview['cost_ignored']))
                                                <td class="text-right">{{ format_currency($row['product_cost'] ?? 0) }}</td>
                                            @endif
                                            <td class="text-right">{{ format_currency($row['product_price']) }}</td>
                                            <td class="text-right">{{ number_format($row['opening_quantity']) }}</td>
                                            <td>
                                                @if($row['is_duplicate'])
                                                    <span class="badge badge-warning">Trùng mã với "{{ $row['existing_product_name'] }}"</span>
                                                @else
                                                    <span class="badge badge-success">Sản phẩm mới</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if(empty($preview['errors']))
                            <form action="{{ route('products.import.commit') }}" method="POST" class="border rounded p-3 bg-light">
                                @csrf
                                <input type="hidden" name="preview_token" value="{{ $preview['token'] }}">
                                <div class="form-row align-items-center">
                                    <div class="col-md-7 mb-2 mb-md-0">
                                        <label class="font-weight-bold mb-1">Khi gặp mã sản phẩm (<code>product_code</code>) đã tồn tại trên hệ thống:</label>
                                        <div>
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" id="dup-skip" name="duplicate_mode" value="skip" class="custom-control-input" checked>
                                                <label class="custom-control-label font-weight-bold" for="dup-skip">Bỏ qua mã trùng (giữ nguyên dữ liệu cũ)</label>
                                            </div>
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" id="dup-update" name="duplicate_mode" value="update" class="custom-control-input">
                                                <label class="custom-control-label font-weight-bold" for="dup-update">Cập nhật thông tin &amp; giá theo file Excel</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-5 text-md-right">
                                        <button type="submit" class="btn btn-success font-weight-bold px-4" style="min-height: 44px;">
                                            <i class="bi bi-check2-circle mr-1"></i> Xác nhận nhập {{ count($preview['valid_rows']) }} dòng sản phẩm
                                        </button>
                                    </div>
                                </div>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
