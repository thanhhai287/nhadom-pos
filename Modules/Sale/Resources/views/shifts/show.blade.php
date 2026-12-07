@extends('layouts.app')

@section('title', 'Chi tiết Ca #' . $shift->id)

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('cash-shifts.index') }}">Ca bán hàng</a></li>
        <li class="breadcrumb-item active">Ca #{{ $shift->id }}</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        <div class="row">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <strong>Phiếu tổng hợp Ca #{{ $shift->id }}</strong>
                            @if($shift->status === 'open')
                                <span class="badge badge-success ml-2">Đang mở</span>
                            @else
                                <span class="badge badge-secondary ml-2">Đã đóng (Khóa)</span>
                            @endif
                        </div>
                        <div>
                            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'k80', 'autoprint' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-printer"></i> In K80
                            </a>
                            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'a4', 'autoprint' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-dark ml-1">
                                <i class="bi bi-printer"></i> In A4
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-sm-6">
                                <div><strong>Thu ngân:</strong> {{ $shift->user?->name ?? 'N/A' }}</div>
                                <div><strong>Giờ mở ca:</strong> {{ $shift->opened_at?->format('d/m/Y H:i') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div><strong>Giờ kết ca:</strong> {{ $shift->closed_at ? $shift->closed_at->format('d/m/Y H:i') : 'Đang hoạt động' }}</div>
                                <div><strong>Số đơn hoàn tất:</strong> {{ $summary['sales_count'] }} đơn</div>
                            </div>
                        </div>

                        <h6 class="font-weight-bold border-bottom pb-2">1. Tổng thực thu theo phương thức thanh toán</h6>
                        <table class="table table-sm table-bordered mb-3">
                            <tbody>
                                <tr>
                                    <td>Tiền mặt thực thu bán hàng</td>
                                    <td class="text-right font-weight-bold">{{ format_currency($summary['by_method']['Cash'] ?? 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Chuyển khoản ngân hàng</td>
                                    <td class="text-right font-weight-bold">{{ format_currency($summary['by_method']['Bank Transfer'] ?? 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Thẻ (POS ngân hàng)</td>
                                    <td class="text-right font-weight-bold">{{ format_currency($summary['by_method']['Card'] ?? 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Ví điện tử</td>
                                    <td class="text-right font-weight-bold">{{ format_currency($summary['by_method']['E-Wallet'] ?? 0) }}</td>
                                </tr>
                                <tr class="table-light">
                                    <td><strong>Tổng thực thu mọi phương thức</strong></td>
                                    <td class="text-right"><strong>{{ format_currency($summary['total_collected']) }}</strong></td>
                                </tr>
                            </tbody>
                        </table>

                        <h6 class="font-weight-bold border-bottom pb-2">2. Đối soát tiền mặt trong két</h6>
                        <table class="table table-sm table-bordered mb-0">
                            <tbody>
                                <tr>
                                    <td>Tiền mặt đầu ca (+)</td>
                                    <td class="text-right">{{ format_currency($summary['opening_cash']) }}</td>
                                </tr>
                                <tr>
                                    <td>Tiền mặt khách đưa (+)</td>
                                    <td class="text-right">{{ format_currency($summary['cash_tendered']) }}</td>
                                </tr>
                                <tr>
                                    <td>Tiền thừa trả lại khách (-)</td>
                                    <td class="text-right">-{{ format_currency($summary['change_given']) }}</td>
                                </tr>
                                <tr>
                                    <td>Tiền mặt hoàn trả hàng bán (-)</td>
                                    <td class="text-right">-{{ format_currency($summary['cash_refunds']) }}</td>
                                </tr>
                                @if(($summary['other_cash_in'] ?? 0) > 0)
                                    <tr>
                                        <td>Thu tiền mặt khác trong ca (Sổ quỹ +)</td>
                                        <td class="text-right">{{ format_currency($summary['other_cash_in']) }}</td>
                                    </tr>
                                @endif
                                @if(($summary['other_cash_out'] ?? 0) > 0)
                                    <tr>
                                        <td>Chi tiền mặt khác trong ca (Sổ quỹ -)</td>
                                        <td class="text-right">-{{ format_currency($summary['other_cash_out']) }}</td>
                                    </tr>
                                @endif
                                <tr class="table-info">
                                    <td><strong>Tiền mặt dự kiến cuối ca</strong></td>
                                    <td class="text-right"><strong>{{ format_currency($summary['expected_cash']) }}</strong></td>
                                </tr>
                                @if($shift->status === 'closed')
                                    <tr>
                                        <td><strong>Tiền mặt đếm thực tế</strong></td>
                                        <td class="text-right"><strong>{{ format_currency($summary['counted_cash']) }}</strong></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Chênh lệch (Thực tế - Dự kiến)</strong></td>
                                        <td class="text-right font-weight-bold {{ $summary['difference'] < 0 ? 'text-danger' : ($summary['difference'] > 0 ? 'text-primary' : 'text-success') }}">
                                            {{ $summary['difference'] > 0 ? '+' : '' }}{{ format_currency($summary['difference']) }}
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>

                        @if(!empty($shift->note))
                            <div class="mt-3 p-2 bg-light rounded">
                                <strong>Ghi chú ca:</strong> {{ $shift->note }}
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                @if($shift->status === 'open')
                    <div class="card border-warning">
                        <div class="card-header bg-warning text-dark">
                            <strong>Kết ca &amp; Kiểm đếm tiền mặt</strong>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('cash-shifts.close', $shift->id) }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label>Tiền mặt dự kiến trong két</label>
                                    <input type="text" class="form-control font-weight-bold" value="{{ format_currency($summary['expected_cash']) }}" readonly>
                                </div>
                                <div class="form-group">
                                    <label for="counted_cash">Tiền mặt đếm thực tế (₫) <span class="text-danger">*</span></label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="1000"
                                        class="form-control"
                                        id="counted_cash"
                                        name="counted_cash"
                                        value="{{ old('counted_cash', $summary['expected_cash']) }}"
                                        required
                                    >
                                </div>
                                <div class="form-group">
                                    <label for="close_note">Ghi chú bàn giao ca</label>
                                    <textarea class="form-control" id="close_note" name="note" rows="3" placeholder="Ghi chú chênh lệch hoặc bàn giao...">{{ old('note', $shift->note) }}</textarea>
                                </div>
                                <button type="submit" class="btn btn-warning btn-block font-weight-bold" onclick="return confirm('Xác nhận kết ca? Sau khi đóng ca sẽ không thể chỉnh sửa!')">
                                    <i class="bi bi-lock-fill"></i> Xác nhận kết ca &amp; Khóa sổ
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="card border-secondary">
                        <div class="card-header bg-secondary text-white">
                            <strong>Trạng thái khóa ca</strong>
                        </div>
                        <div class="card-body">
                            <p class="mb-2">Ca bán hàng này đã được đóng lúc <strong>{{ $shift->closed_at?->format('d/m/Y H:i') }}</strong> và đã khóa dữ liệu đối soát.</p>
                            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'k80', 'autoprint' => 1]) }}" target="_blank" class="btn btn-primary btn-block">
                                <i class="bi bi-printer"></i> In phiếu bàn giao K80
                            </a>
                            <a href="{{ route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'a4', 'autoprint' => 1]) }}" target="_blank" class="btn btn-outline-dark btn-block">
                                <i class="bi bi-file-earmark-text"></i> In biên bản bàn giao A4
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
