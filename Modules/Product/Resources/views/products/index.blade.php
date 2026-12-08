@extends('layouts.app')

@section('title', 'Danh sách sản phẩm')

@section('third_party_stylesheets')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/dataTables.bootstrap4.min.css">
@endsection

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Sản phẩm</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 8px;">
                            <div class="d-flex flex-wrap" style="gap: 8px;">
                                @can('create_products')
                                    <a href="{{ route('products.create') }}" class="btn btn-primary">
                                        <i class="bi bi-plus-lg"></i> Thêm sản phẩm
                                    </a>
                                    <a href="{{ route('products.import.index') }}" class="btn btn-outline-primary">
                                        <i class="bi bi-file-earmark-arrow-up"></i> Nhập Excel
                                    </a>
                                @endcan
                                <a href="{{ route('products.export', request()->only(['category_id', 'stock_filter', 'q'])) }}" class="btn btn-outline-success">
                                    <i class="bi bi-file-earmark-excel"></i> Xuất Excel
                                </a>
                                @can('print_barcodes')
                                    <a href="{{ route('barcode.print') }}" class="btn btn-outline-dark">
                                        <i class="bi bi-upc-scan"></i> In tem mã vạch
                                    </a>
                                @endcan
                            </div>

                            @php($activeStockFilter = (string) request('stock_filter', 'all'))
                            <div class="btn-group" role="group" aria-label="Bộ lọc nhanh cảnh báo tồn kho">
                                <a
                                    href="{{ route('products.index', array_filter(['category_id' => request('category_id'), 'q' => request('q')])) }}"
                                    class="btn btn-sm {{ !in_array($activeStockFilter, ['low', 'out'], true) ? 'btn-dark font-weight-bold' : 'btn-outline-dark' }}"
                                >
                                    Tất cả ({{ number_format($stockCounts['all'] ?? 0) }})
                                </a>
                                <a
                                    href="{{ route('products.index', array_filter(['stock_filter' => 'low', 'category_id' => request('category_id'), 'q' => request('q')])) }}"
                                    class="btn btn-sm {{ $activeStockFilter === 'low' ? 'btn-warning font-weight-bold' : 'btn-outline-warning text-dark' }}"
                                >
                                    <i class="bi bi-exclamation-triangle"></i> Sắp hết ({{ number_format($stockCounts['low'] ?? 0) }})
                                </a>
                                <a
                                    href="{{ route('products.index', array_filter(['stock_filter' => 'out', 'category_id' => request('category_id'), 'q' => request('q')])) }}"
                                    class="btn btn-sm {{ $activeStockFilter === 'out' ? 'btn-danger font-weight-bold' : 'btn-outline-danger' }}"
                                >
                                    <i class="bi bi-x-octagon"></i> Hết hàng ({{ number_format($stockCounts['out'] ?? 0) }})
                                </a>
                            </div>
                        </div>

                        <div class="nd-filter-bar mb-3">
                            <form action="{{ route('products.index') }}" method="GET" class="form-row align-items-end">
                                @if(request()->filled('stock_filter'))
                                    <input type="hidden" name="stock_filter" value="{{ request('stock_filter') }}">
                                @endif
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="prod-filter-cat" class="small font-weight-bold">Danh mục</label>
                                    <select name="category_id" id="prod-filter-cat" class="form-control">
                                        <option value="">-- Tất cả danh mục --</option>
                                        @foreach($categories ?? [] as $cat)
                                            <option value="{{ $cat->id }}" {{ (string) request('category_id') === (string) $cat->id ? 'selected' : '' }}>
                                                {{ $cat->category_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="prod-filter-online" class="small font-weight-bold">Kênh bán online (/shop)</label>
                                    <select name="online_filter" id="prod-filter-online" class="form-control">
                                        <option value="">-- Tất cả sản phẩm --</option>
                                        <option value="online" {{ request('online_filter') === 'online' ? 'selected' : '' }}>Đang bán trên /shop</option>
                                        <option value="offline" {{ request('online_filter') === 'offline' ? 'selected' : '' }}>Chưa bán trên /shop</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="prod-filter-q" class="small font-weight-bold">Từ khóa (Tên / Mã SP / Mã vạch)</label>
                                    <input type="text" name="q" id="prod-filter-q" value="{{ request('q') }}" class="form-control" placeholder="Nhập tên hoặc mã sản phẩm...">
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-primary mr-1">
                                        <i class="bi bi-funnel"></i> Lọc
                                    </button>
                                    <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Đặt lại</a>
                                </div>
                            </form>
                        </div>

                        @if(($stockCounts['all'] ?? 0) === 0)
                            <x-empty-state
                                data-testid="empty-state-products"
                                icon="bi bi-box-seam"
                                title="Chưa có sản phẩm nào trong cửa hàng"
                                description="Hãy thêm sản phẩm đầu tiên hoặc nhập danh sách hàng hóa từ file Excel để bắt đầu quản lý tồn kho và bán hàng tại quầy."
                            >
                                @can('create_products')
                                    <a href="{{ route('products.create') }}" class="btn btn-primary mr-2">
                                        <i class="bi bi-plus-lg mr-1" aria-hidden="true"></i> Thêm sản phẩm đầu tiên
                                    </a>
                                    <a href="{{ route('products.import.index') }}" class="btn btn-outline-primary">
                                        <i class="bi bi-file-earmark-arrow-up mr-1" aria-hidden="true"></i> Nhập từ Excel
                                    </a>
                                @endcan
                            </x-empty-state>
                        @endif

                        <div class="table-responsive {{ ($stockCounts['all'] ?? 0) === 0 ? 'd-none' : '' }}" style="height: 100%; overflow: auto">
                            {!! $dataTable->table() !!}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    {!! $dataTable->scripts() !!}
@endpush
