@extends('layouts.app')

@section('title', 'Quỹ & Tài khoản')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item"><a href="{{ route('cashbook.index') }}">Sổ quỹ</a></li>
        <li class="breadcrumb-item active">Quỹ &amp; Tài khoản</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @include('utils.alerts')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <div>
                <h4 class="mb-0 font-weight-bold">Quỹ tiền mặt, Ngân hàng &amp; Ví điện tử</h4>
                <small class="text-muted">Tổng số dư tất cả các quỹ hiện tại: <strong class="text-primary">{{ format_currency($totalBalance) }}</strong></small>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ route('cashbook.index') }}" class="btn btn-outline-secondary mr-1">
                    <i class="bi bi-arrow-left"></i> Về Sổ quỹ
                </a>
                @can('manage_cash_accounts')
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#createAccountModal">
                        <i class="bi bi-plus-circle"></i> Thêm quỹ / tài khoản
                    </button>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mã quỹ</th>
                                <th>Tên quỹ / Tài khoản</th>
                                <th>Phân loại</th>
                                <th>Số TK / Chủ TK</th>
                                <th class="text-right">Số dư đầu kỳ</th>
                                <th class="text-right">Tổng thu</th>
                                <th class="text-right">Tổng chi</th>
                                <th class="text-right">Số dư hiện tại</th>
                                <th>Trạng thái</th>
                                @can('manage_cash_accounts')
                                    <th class="text-right">Thao tác</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($accounts as $account)
                                @php($bal = $balances[$account->id] ?? ['opening_balance' => 0, 'receipts' => 0, 'payments' => 0, 'current_balance' => 0])
                                <tr>
                                    <td class="font-weight-bold">{{ $account->code }}</td>
                                    <td>
                                        <strong>{{ $account->name }}</strong>
                                        @if($account->is_default)
                                            <span class="badge badge-info ml-1">Mặc định</span>
                                        @endif
                                        @if($account->note)
                                            <div class="small text-muted">{{ $account->note }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $account->type_label }}</td>
                                    <td class="small">
                                        @if($account->account_number)
                                            <div><strong>{{ $account->account_number }}</strong></div>
                                            <div class="text-muted">{{ $account->account_holder }}</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-right">{{ format_currency($bal['opening_balance']) }}</td>
                                    <td class="text-right text-success">+{{ format_currency($bal['receipts']) }}</td>
                                    <td class="text-right text-danger">-{{ format_currency($bal['payments']) }}</td>
                                    <td class="text-right font-weight-bold text-primary">{{ format_currency($bal['current_balance']) }}</td>
                                    <td>
                                        @if($account->is_active)
                                            <span class="badge badge-success">Đang hoạt động</span>
                                        @else
                                            <span class="badge badge-secondary">Ngừng dùng</span>
                                        @endif
                                    </td>
                                    @can('manage_cash_accounts')
                                        <td class="text-right">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary js-edit-account"
                                                data-url="{{ route('cashbook.accounts.update', $account->id) }}"
                                                data-code="{{ $account->code }}"
                                                data-name="{{ $account->name }}"
                                                data-type="{{ $account->type }}"
                                                data-opening="{{ (int) round($account->opening_balance) }}"
                                                data-bank-bin="{{ $account->bank_bin }}"
                                                data-account-number="{{ $account->account_number }}"
                                                data-account-holder="{{ $account->account_holder }}"
                                                data-is-default="{{ $account->is_default ? '1' : '0' }}"
                                                data-is-active="{{ $account->is_active ? '1' : '0' }}"
                                                data-note="{{ $account->note }}"
                                            >
                                                <i class="bi bi-pencil"></i> Sửa
                                            </button>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('manage_cash_accounts')
        {{-- Modal Tạo Quỹ --}}
        <div class="modal fade" id="createAccountModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form action="{{ route('cashbook.accounts.store') }}" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">Thêm quỹ / tài khoản mới</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Mã quỹ <span class="text-danger">*</span></label>
                                <input type="text" name="code" class="form-control text-uppercase" placeholder="VD: TK_VCB" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Tên quỹ / Tài khoản <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" placeholder="VD: Vietcombank Cửa hàng" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Phân loại <span class="text-danger">*</span></label>
                                <select name="type" class="form-control" required>
                                    <option value="cash">Tiền mặt</option>
                                    <option value="bank">Tài khoản ngân hàng</option>
                                    <option value="ewallet">Ví điện tử</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Số dư đầu kỳ (₫)</label>
                                <input type="text" data-money-input name="opening_balance" class="form-control" value="0">
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Ngân hàng (BIN)</label>
                                <select name="bank_bin" class="form-control">
                                    <option value="">-- Không chọn --</option>
                                    @foreach($vietqrBanks as $bank)
                                        <option value="{{ $bank['bin'] }}">{{ $bank['shortName'] }} ({{ $bank['bin'] }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Số tài khoản / Ví</label>
                                <input type="text" name="account_number" class="form-control" placeholder="VD: 0123456789">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Tên chủ tài khoản</label>
                                <input type="text" name="account_holder" class="form-control text-uppercase" placeholder="VD: NGUYEN VAN A">
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Ghi chú</label>
                                <input type="text" name="note" class="form-control">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6">
                                <input type="hidden" name="is_default" value="0">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="create_is_default" name="is_default" value="1">
                                    <label class="custom-control-label" for="create_is_default">Đặt làm quỹ mặc định của loại này</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <input type="hidden" name="is_active" value="0">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="create_is_active" name="is_active" value="1" checked>
                                    <label class="custom-control-label" for="create_is_active">Đang hoạt động</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-primary font-weight-bold">Lưu quỹ / tài khoản</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Sửa Quỹ --}}
        <div class="modal fade" id="editAccountModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <form id="editAccountForm" method="POST" class="modal-content">
                    @csrf
                    @method('patch')
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title">Cập nhật quỹ / tài khoản</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Đóng">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Mã quỹ <span class="text-danger">*</span></label>
                                <input type="text" name="code" id="edit_acc_code" class="form-control text-uppercase" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Tên quỹ / Tài khoản <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="edit_acc_name" class="form-control" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Phân loại <span class="text-danger">*</span></label>
                                <select name="type" id="edit_acc_type" class="form-control" required>
                                    <option value="cash">Tiền mặt</option>
                                    <option value="bank">Tài khoản ngân hàng</option>
                                    <option value="ewallet">Ví điện tử</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Số dư đầu kỳ (₫)</label>
                                <input type="text" data-money-input name="opening_balance" id="edit_acc_opening" class="form-control">
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Ngân hàng (BIN)</label>
                                <select name="bank_bin" id="edit_acc_bank_bin" class="form-control">
                                    <option value="">-- Không chọn --</option>
                                    @foreach($vietqrBanks as $bank)
                                        <option value="{{ $bank['bin'] }}">{{ $bank['shortName'] }} ({{ $bank['bin'] }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Số tài khoản / Ví</label>
                                <input type="text" name="account_number" id="edit_acc_number" class="form-control">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Tên chủ tài khoản</label>
                                <input type="text" name="account_holder" id="edit_acc_holder" class="form-control text-uppercase">
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="font-weight-bold">Ghi chú</label>
                                <input type="text" name="note" id="edit_acc_note" class="form-control">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6">
                                <input type="hidden" name="is_default" value="0">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="edit_is_default" name="is_default" value="1">
                                    <label class="custom-control-label" for="edit_is_default">Đặt làm quỹ mặc định của loại này</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <input type="hidden" name="is_active" value="0">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="edit_is_active" name="is_active" value="1">
                                    <label class="custom-control-label" for="edit_is_active">Đang hoạt động</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-dark font-weight-bold">Cập nhật</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection

@push('page_scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-edit-account').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = document.getElementById('editAccountForm');
                if (!form) return;
                form.setAttribute('action', btn.getAttribute('data-url'));
                document.getElementById('edit_acc_code').value = btn.getAttribute('data-code') || '';
                document.getElementById('edit_acc_name').value = btn.getAttribute('data-name') || '';
                document.getElementById('edit_acc_type').value = btn.getAttribute('data-type') || 'cash';
                var openingVal = btn.getAttribute('data-opening') || '0';
                var openingEl = document.getElementById('edit_acc_opening');
                if (window.ndSetMoneyInputValue) {
                    window.ndSetMoneyInputValue(openingEl, openingVal);
                } else {
                    openingEl.value = openingVal;
                }
                document.getElementById('edit_acc_bank_bin').value = btn.getAttribute('data-bank-bin') || '';
                document.getElementById('edit_acc_number').value = btn.getAttribute('data-account-number') || '';
                document.getElementById('edit_acc_holder').value = btn.getAttribute('data-account-holder') || '';
                document.getElementById('edit_acc_note').value = btn.getAttribute('data-note') || '';
                document.getElementById('edit_is_default').checked = btn.getAttribute('data-is-default') === '1';
                document.getElementById('edit_is_active').checked = btn.getAttribute('data-is-active') === '1';

                if (window.jQuery) {
                    window.jQuery('#editAccountModal').modal('show');
                }
            });
        });
    });
</script>
@endpush
