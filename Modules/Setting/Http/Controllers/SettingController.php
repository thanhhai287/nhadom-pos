<?php

namespace Modules\Setting\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;
use Modules\Setting\Http\Requests\StoreSettingsRequest;
use Modules\Setting\Http\Requests\StoreSmtpSettingsRequest;
use Modules\Setting\Http\Requests\UpdateCashbookSettingsRequest;
use Modules\Setting\Http\Requests\UpdateCreditLimitSettingsRequest;
use Modules\Setting\Http\Requests\UpdateEInvoiceSettingsRequest;
use Modules\Setting\Http\Requests\UpdateLoyaltySettingsRequest;
use Modules\Setting\Http\Requests\UpdatePosSettingsRequest;
use Modules\Setting\Http\Requests\UpdateReceiptSettingsRequest;
use Modules\Setting\Http\Requests\UpdateTaxSettingsRequest;
use Modules\Setting\Http\Requests\UpdateVietQrSettingsRequest;
use Modules\Setting\Services\TaxSettingService;
use Modules\Setting\Support\EnvFileWriter;
use Modules\Setting\Support\VietQrBankCatalog;

class SettingController extends Controller
{
    public function index()
    {
        abort_if(Gate::denies('access_settings'), 403);

        $settings = Setting::firstOrFail();
        $vietqrBanks = VietQrBankCatalog::all();
        app(\Modules\Cashbook\Services\CashbookService::class)->ensureDefaultCatalog();
        $cashAccounts = \Modules\Cashbook\Entities\CashAccount::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
        $taxIndustryGroups = Schema::hasTable('tax_industry_groups')
            ? TaxIndustryGroup::query()
                ->orderByDesc('is_default')
                ->orderBy('code')
                ->get()
            : collect();

        return view('setting::index', compact('settings', 'vietqrBanks', 'cashAccounts', 'taxIndustryGroups'));
    }

    public function update(StoreSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        Setting::firstOrFail()->update([
            'company_name' => $request->company_name,
            'company_email' => $request->company_email,
            'company_phone' => $request->company_phone,
            'notification_email' => $request->notification_email,
            'company_address' => $request->company_address,
            'default_currency_id' => $request->default_currency_id,
            'default_currency_position' => $request->default_currency_position,
        ]);

        cache()->forget('settings');

        toast('Đã lưu cài đặt cửa hàng!', 'info');

        return redirect()->route('settings.index');
    }

    public function updateVietQr(UpdateVietQrSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();
        $bankBin = !empty($validated['bank_bin']) ? trim((string) $validated['bank_bin']) : null;
        $matchedBank = VietQrBankCatalog::findByBin($bankBin);
        $bankShortName = $matchedBank ? (string) ($matchedBank['shortName'] ?? $matchedBank['code'] ?? '') : null;

        $cleanAccountNo = !empty($validated['bank_account_no'])
            ? (preg_replace('/[^A-Za-z0-9]/', '', (string) $validated['bank_account_no']) ?: null)
            : null;

        $normalizedAccountName = !empty($validated['bank_account_name'])
            ? (normalize_vietqr_account_name((string) $validated['bank_account_name']) ?: null)
            : null;

        Setting::firstOrFail()->update([
            'vietqr_enabled' => $request->boolean('vietqr_enabled'),
            'bank_bin' => $bankBin,
            'bank_short_name' => $bankShortName,
            'bank_account_no' => $cleanAccountNo,
            'bank_account_name' => $normalizedAccountName,
            'vietqr_template' => !empty($validated['vietqr_template']) ? (string) $validated['vietqr_template'] : 'compact2',
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật cài đặt tài khoản nhận tiền VietQR!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateReceipt(UpdateReceiptSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();
        $thankYou = isset($validated['receipt_thank_you_message'])
            ? trim((string) $validated['receipt_thank_you_message'])
            : '';

        Setting::firstOrFail()->update([
            'receipt_paper_size' => strtolower((string) $validated['receipt_paper_size']),
            'receipt_show_logo' => $request->boolean('receipt_show_logo'),
            'receipt_show_address' => $request->boolean('receipt_show_address'),
            'receipt_show_phone' => $request->boolean('receipt_show_phone'),
            'receipt_show_qr' => $request->boolean('receipt_show_qr'),
            'receipt_auto_print' => $request->boolean('receipt_auto_print'),
            'receipt_thank_you_message' => $thankYou !== '' ? $thankYou : null,
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật cài đặt mẫu in hóa đơn!', 'success');

        return redirect()->route('settings.index');
    }

    public function updatePos(UpdatePosSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $payload = [
            'require_shift' => $request->boolean('require_shift'),
            'allow_negative_stock' => $request->boolean('allow_negative_stock'),
        ];

        if ($request->filled('costing_method')) {
            $payload['costing_method'] = (string) $request->input('costing_method');
        }

        Setting::firstOrFail()->update($payload);

        cache()->forget('settings');

        toast('Đã cập nhật cài đặt vận hành POS, tồn kho & giá vốn!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateCashbook(UpdateCashbookSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();

        Setting::firstOrFail()->update([
            'cash_account_cash_id' => !empty($validated['cash_account_cash_id'])
                ? (int) $validated['cash_account_cash_id']
                : null,
            'cash_account_bank_transfer_id' => !empty($validated['cash_account_bank_transfer_id'])
                ? (int) $validated['cash_account_bank_transfer_id']
                : null,
            'cash_account_card_id' => !empty($validated['cash_account_card_id'])
                ? (int) $validated['cash_account_card_id']
                : null,
            'cash_account_ewallet_id' => !empty($validated['cash_account_ewallet_id'])
                ? (int) $validated['cash_account_ewallet_id']
                : null,
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật ánh xạ phương thức thanh toán vào Sổ quỹ!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateCreditLimit(UpdateCreditLimitSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings') && Gate::denies('manage_credit_limits'), 403);

        $validated = $request->validated();

        Setting::firstOrFail()->update([
            'default_credit_limit_amount' => isset($validated['default_credit_limit_amount']) && $validated['default_credit_limit_amount'] !== '' && $validated['default_credit_limit_amount'] !== null
                ? ((int) round((float) $validated['default_credit_limit_amount'])) * 100
                : null,
            'default_credit_limit_days' => isset($validated['default_credit_limit_days']) && $validated['default_credit_limit_days'] !== '' && $validated['default_credit_limit_days'] !== null
                ? (int) $validated['default_credit_limit_days']
                : null,
            'default_credit_limit_mode' => $validated['default_credit_limit_mode'],
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật hạn mức công nợ mặc định của cửa hàng!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateLoyalty(UpdateLoyaltySettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();

        Setting::firstOrFail()->update([
            'loyalty_enabled' => $request->boolean('loyalty_enabled'),
            'loyalty_earn_amount' => ((int) $validated['loyalty_earn_amount']) * 100,
            'loyalty_point_value' => ((int) $validated['loyalty_point_value']) * 100,
            'loyalty_allow_on_discounted_orders' => $request->boolean('loyalty_allow_on_discounted_orders'),
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật cài đặt tích điểm khách hàng thân thiết!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateTax(UpdateTaxSettingsRequest $request, TaxSettingService $taxSettingService)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $taxSettingService->updateTaxSettings($request->validated());

        toast('Đã cập nhật thông tin thuế và ngưỡng cảnh báo doanh thu!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateEInvoice(UpdateEInvoiceSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();

        Setting::firstOrFail()->update([
            'einvoice_issue_mode' => (string) $validated['einvoice_issue_mode'],
        ]);

        cache()->forget('settings');

        toast('Đã cập nhật chế độ phát hành hóa đơn điện tử!', 'success');

        return redirect()->route('settings.index');
    }

    public function updateSmtp(StoreSmtpSettingsRequest $request)
    {
        abort_if(Gate::denies('access_settings'), 403);

        $validated = $request->validated();

        $values = [
            'MAIL_MAILER' => (string) $validated['mail_mailer'],
            'MAIL_HOST' => (string) $validated['mail_host'],
            'MAIL_PORT' => (string) (int) $validated['mail_port'],
            'MAIL_USERNAME' => (string) ($validated['mail_username'] ?? '') !== '' ? (string) $validated['mail_username'] : 'null',
            'MAIL_ENCRYPTION' => (string) ($validated['mail_encryption'] ?? '') !== '' ? (string) $validated['mail_encryption'] : 'null',
            'MAIL_FROM_ADDRESS' => (string) ($validated['mail_from_address'] ?? '') !== '' ? (string) $validated['mail_from_address'] : 'null',
            'MAIL_FROM_NAME' => (string) $validated['mail_from_name'],
        ];

        // Mật khẩu không hiển thị lại trên form: để trống nghĩa là giữ nguyên mật khẩu hiện tại.
        if ((string) ($validated['mail_password'] ?? '') !== '') {
            $values['MAIL_PASSWORD'] = (string) $validated['mail_password'];
        }

        try {
            EnvFileWriter::put(app()->environmentFilePath(), $values);
            Artisan::call('cache:clear');

            toast('Đã cập nhật cấu hình gửi email!', 'info');
        } catch (\Exception $exception) {
            Log::error($exception);
            session()->flash('settings_smtp_message', 'Không thể cập nhật cấu hình gửi email!');
        }

        return redirect()->route('settings.index');
    }
}
