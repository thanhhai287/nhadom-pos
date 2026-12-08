<?php

namespace Modules\Quotation\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Quotation\Emails\QuotationMail;
use Modules\Quotation\Entities\Quotation;

class SendQuotationEmailController extends Controller
{
    public function __invoke(Quotation $quotation) {
        abort_if(Gate::denies('send_quotation_mails'), 403);

        $email = trim((string) ($quotation->customer?->customer_email ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            toast('Khách hàng của báo giá chưa có địa chỉ email hợp lệ!', 'error');

            return back();
        }

        try {
            Mail::to($email)->send(new QuotationMail($quotation));

            $quotation->update([
                'status' => 'Sent'
            ]);

            toast('Đã gửi báo giá tới "' . $email . '"!', 'success');

        } catch (\Exception $exception) {
            Log::error($exception);
            toast('Đã xảy ra lỗi khi gửi email báo giá!', 'error');
        }

        return back();
    }
}
