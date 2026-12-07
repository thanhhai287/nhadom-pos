@extends('layouts.app')

@section('title', 'Chi tiết sản phẩm')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Sản phẩm</a></li>
        <li class="breadcrumb-item active">Chi tiết</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mb-4">
        <div class="row mb-3">
            <div class="col-md-12 d-flex justify-content-end">
                @can('access_products')
                    <a href="{{ route('products.stock-card', $product->id) }}" class="btn btn-primary btn-sm mr-2">
                        <i class="bi bi-card-list"></i> Xem thẻ kho
                    </a>
                @endcan
                @can('edit_products')
                    <a href="{{ route('products.edit', $product->id) }}" class="btn btn-info btn-sm">
                        <i class="bi bi-pencil"></i> Sửa sản phẩm
                    </a>
                @endcan
            </div>
        </div>
        <div class="row">
            <div class="col-lg-9">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped mb-0">
                                <tr>
                                    <th>Mã sản phẩm</th>
                                    <td>{{ $product->product_code ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Mã vạch (Barcode)</th>
                                    <td>{{ $product->product_barcode ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Chuẩn mã vạch</th>
                                    <td>{{ $product->product_barcode_symbology ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <th>Tên sản phẩm</th>
                                    <td>{{ $product->product_name }}</td>
                                </tr>
                                <tr>
                                    <th>Danh mục</th>
                                    <td>{{ $product->category->category_name }}</td>
                                </tr>
                                @can('view_cost_and_profit')
                                    <tr>
                                        <th>Giá vốn</th>
                                        <td>{{ format_currency($product->product_cost) }}</td>
                                    </tr>
                                @endcan
                                <tr>
                                    <th>Giá bán</th>
                                    <td>{{ format_currency($product->product_price) }}</td>
                                </tr>
                                <tr>
                                    <th>Tồn kho hiện tại</th>
                                    <td>
                                        <strong>{{ $product->formatted_stock }}</strong>
                                        @if($product->units->count() > 1)
                                            <span class="text-muted ml-1">({{ number_format((int) $product->product_quantity) }} {{ $product->product_unit ?: 'Cái' }})</span>
                                        @endif
                                        @can('access_products')
                                            <a href="{{ route('products.stock-card', $product->id) }}" class="btn btn-outline-primary btn-sm ml-2">
                                                <i class="bi bi-card-list"></i> Thẻ kho
                                            </a>
                                        @endcan
                                    </td>
                                </tr>
                                @if($product->units->isNotEmpty())
                                <tr>
                                    <th>Đơn vị quy đổi</th>
                                    <td>
                                        <div class="d-flex flex-wrap">
                                            @foreach($product->units as $unitItem)
                                                <span class="badge badge-light border mr-2 mb-1 p-2">
                                                    <strong>{{ $unitItem->unit_name }}</strong>
                                                    (x{{ $unitItem->ratio }}) — {{ format_currency($unitItem->price) }}
                                                    @if($unitItem->barcode) · Barcode: {{ $unitItem->barcode }} @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                                @endif
                                @if($product->variants->isNotEmpty())
                                <tr>
                                    <th>Biến thể sản phẩm</th>
                                    <td>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered mb-0">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Biến thể</th>
                                                        <th>SKU</th>
                                                        <th>Barcode</th>
                                                        @can('view_cost_and_profit')
                                                            <th class="text-right">Giá vốn</th>
                                                        @endcan
                                                        <th class="text-right">Giá bán</th>
                                                        <th class="text-right">Tồn kho</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($product->variants as $vItem)
                                                        <tr>
                                                            <td>
                                                                <strong>{{ $vItem->variant_label }}</strong>
                                                                @if(!$vItem->is_active)
                                                                    <span class="badge badge-secondary ml-1">Ngừng bán</span>
                                                                @endif
                                                            </td>
                                                            <td>{{ $vItem->sku }}</td>
                                                            <td>{{ $vItem->barcode ?? '—' }}</td>
                                                            @can('view_cost_and_profit')
                                                                <td class="text-right">{{ format_currency($vItem->cost) }}</td>
                                                            @endcan
                                                            <td class="text-right">{{ format_currency($vItem->price) }}</td>
                                                            <td class="text-right font-weight-bold">{{ number_format((int) $vItem->quantity) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                                @endif
                                <tr>
                                    <th>Giá trị tồn kho</th>
                                    <td>
                                        @can('view_cost_and_profit')
                                            Theo giá vốn: <strong>{{ format_currency($product->product_cost * $product->product_quantity) }}</strong> ·
                                        @endcan
                                        Theo giá bán: <strong>{{ format_currency($product->product_price * $product->product_quantity) }}</strong>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Mức cảnh báo tồn</th>
                                    <td>{{ $product->product_stock_alert }}</td>
                                </tr>
                                <tr>
                                    <th>Ghi chú</th>
                                    <td>{{ $product->product_note ?? '—' }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-3">
                <div class="card h-100">
                    <div class="card-body">
                        @forelse($product->getMedia('images') as $media)
                            <img src="{{ $media->getUrl() }}" alt="Ảnh sản phẩm" class="img-fluid img-thumbnail mb-2">
                        @empty
                            <img src="{{ $product->getFirstMediaUrl('images') }}" alt="Ảnh sản phẩm" class="img-fluid img-thumbnail mb-2">
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection



