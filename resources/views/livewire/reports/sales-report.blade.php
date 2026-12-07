<div>
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form wire:submit.prevent="generateReport">
                        <div class="form-row">
                            <div class="col-lg-4">
                                <div class="form-group">
                                    <label>Từ ngày <span class="text-danger">*</span></label>
                                    <input wire:model.defer="start_date" type="date" class="form-control" name="start_date">
                                    @error('start_date')
                                        <span class="text-danger mt-1">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="form-group">
                                    <label>Đến ngày <span class="text-danger">*</span></label>
                                    <input wire:model.defer="end_date" type="date" class="form-control" name="end_date">
                                    @error('end_date')
                                        <span class="text-danger mt-1">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="form-group">
                                    <label>Khách hàng</label>
                                    <select wire:model.defer="customer_id" class="form-control" name="customer_id">
                                        <option value="">-- Tất cả khách hàng --</option>
                                        @foreach($customers as $customer)
                                            <option value="{{ $customer->id }}">{{ $customer->customer_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Trạng thái đơn</label>
                                    <select wire:model.defer="sale_status" class="form-control" name="sale_status">
                                        <option value="">-- Tất cả trạng thái --</option>
                                        <option value="Pending">Đang xử lý</option>
                                        <option value="Shipped">Đang giao</option>
                                        <option value="Completed">Hoàn tất</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Trạng thái thanh toán</label>
                                    <select wire:model.defer="payment_status" class="form-control" name="payment_status">
                                        <option value="">-- Tất cả TT thanh toán --</option>
                                        <option value="Paid">Đã thanh toán</option>
                                        <option value="Unpaid">Chưa thanh toán</option>
                                        <option value="Partial">Thanh toán một phần</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="form-group mb-0">
                            <button type="submit" class="btn btn-primary">
                                <span wire:target="generateReport" wire:loading class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                <i wire:target="generateReport" wire:loading.remove class="bi bi-funnel"></i>
                                Lọc báo cáo
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <table class="table table-bordered table-striped text-center mb-0">
                        <thead>
                            <tr>
                                <th>Ngày giờ</th>
                                <th>Mã đơn</th>
                                <th>Khách hàng</th>
                                <th>Trạng thái</th>
                                <th>Tổng cộng</th>
                                <th>Đã trả</th>
                                <th>TT Thanh toán</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sales as $sale)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($sale->date)->format('d/m/Y H:i') }}</td>
                                    <td>{{ $sale->reference }}</td>
                                    <td>{{ $sale->customer_name }}</td>
                                    <td>
                                        @if ($sale->status === 'Pending')
                                            <span class="badge badge-info">Đang xử lý</span>
                                        @elseif ($sale->status === 'Shipped')
                                            <span class="badge badge-primary">Đang giao</span>
                                        @else
                                            <span class="badge badge-success">Hoàn tất</span>
                                        @endif
                                    </td>
                                    <td>{{ format_currency($sale->total_amount) }}</td>
                                    <td>{{ format_currency($sale->paid_amount) }}</td>
                                    <td>
                                        @if ($sale->payment_status === 'Partial')
                                            <span class="badge badge-warning">Một phần</span>
                                        @elseif ($sale->payment_status === 'Paid')
                                            <span class="badge badge-success">Đã thanh toán</span>
                                        @else
                                            <span class="badge badge-danger">Chưa thanh toán</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-muted py-3">Không có dữ liệu đơn bán hàng trong kỳ.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div @class(['mt-3' => $sales->hasPages()])>
                        {{ $sales->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
