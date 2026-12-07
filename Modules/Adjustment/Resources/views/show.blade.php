@extends('layouts.app')

@section('title', 'Chi tiết phiếu điều chỉnh kho')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('adjustments.index') }}">Điều chỉnh kho</a></li>
        <li class="breadcrumb-item active">Chi tiết</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <tr>
                                    <th colspan="2">Ngày điều chỉnh</th>
                                    <th colspan="2">Mã phiếu</th>
                                </tr>
                                <tr>
                                    <td colspan="2">{{ \Carbon\Carbon::parse($adjustment->date)->format('d/m/Y') }}</td>
                                    <td colspan="2">{{ $adjustment->reference }}</td>
                                </tr>
                                <tr>
                                    <th>Tên sản phẩm</th>
                                    <th>Mã sản phẩm</th>
                                    <th>Số lượng</th>
                                    <th>Loại điều chỉnh</th>
                                </tr>
                                @foreach($adjustment->adjustedProducts as $adjustedProduct)
                                    <tr>
                                        <td>{{ $adjustedProduct->product->product_name }}</td>
                                        <td>{{ $adjustedProduct->product->product_code }}</td>
                                        <td>{{ $adjustedProduct->quantity }}</td>
                                        <td>
                                            @if($adjustedProduct->type == 'add')
                                                (+) Cộng tồn
                                            @else
                                                (-) Trừ tồn
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
