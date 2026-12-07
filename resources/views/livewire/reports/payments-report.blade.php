<div>
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form wire:submit.prevent="generateReport">
                        <div class="form-row">
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Từ ngày <span class="text-danger">*</span></label>
                                    <input wire:model.defer="start_date" type="date" class="form-control" name="start_date">
                                    @error('start_date')
                                        <span class="text-danger mt-1">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Đến ngày <span class="text-danger">*</span></label>
                                    <input wire:model.defer="end_date" type="date" class="form-control" name="end_date">
                                    @error('end_date')
                                        <span class="text-danger mt-1">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Loại chứng từ</label>
                                    <select wire:model="payments" class="form-control" name="payments">
                                        <option value="sale">Thanh toán bán hàng</option>
                                        <option value="sale_return">Hoàn tiền trả hàng bán</option>
                                        <option value="purchase">Thanh toán nhập hàng</option>
                                        <option value="purchase_return">Thu hoàn trả hàng nhập</option>
                                    </select>
                                    @error('payments')
                                        <span class="text-danger mt-1">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label>Phương thức thanh toán</label>
                                    <select wire:model.defer="payment_method" class="form-control" name="payment_method">
                                        <option value="">-- Tất cả phương thức --</option>
                                        <option value="Cash">Tiền mặt</option>
                                        <option value="Bank Transfer">Chuyển khoản</option>
                                        <option value="Card">Thẻ</option>
                                        <option value="E-Wallet">Ví điện tử</option>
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

    @if($information->isNotEmpty())
        <div class="row">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <table class="table table-bordered table-striped text-center mb-0">
                            <thead>
                                <tr>
                                    <th>Ngày giờ</th>
                                    <th>Mã thanh toán</th>
                                    <th>Chứng từ gốc</th>
                                    <th>Số tiền</th>
                                    <th>Phương thức</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($information as $data)
                                    <tr>
                                        <td>{{ \Carbon\Carbon::parse($data->getRawOriginal('date') ?: $data->date)->format('d/m/Y H:i') }}</td>
                                        <td>{{ $data->reference }}</td>
                                        <td>
                                            @if($payments === 'sale')
                                                {{ $data->sale?->reference ?? '—' }}
                                            @elseif($payments === 'purchase')
                                                {{ $data->purchase?->reference ?? '—' }}
                                            @elseif($payments === 'sale_return')
                                                {{ $data->saleReturn?->reference ?? '—' }}
                                            @elseif($payments === 'purchase_return')
                                                {{ $data->purchaseReturn?->reference ?? '—' }}
                                            @endif
                                        </td>
                                        <td>{{ format_currency($data->amount) }}</td>
                                        <td>{{ $data->payment_method }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div @class(['mt-3' => $information->hasPages()])>
                            {{ $information->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="row">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="alert alert-light border text-muted mb-0">
                            Không có dữ liệu thanh toán trong khoảng ngày đã chọn.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
