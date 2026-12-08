<?php

namespace Modules\Sale\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Milon\Barcode\Facades\DNS2DFacade;
use Modules\People\Entities\Customer;
use Modules\Sale\Entities\Sale;

class SaleReceiptController extends Controller
{
    private const ALLOWED_SIZES = ['k57', 'k80', 'a4'];

    private const PAYMENT_METHOD_LABELS = [
        'Cash' => 'Tiền mặt',
        'Bank Transfer' => 'Chuyển khoản',
        'Card' => 'Thẻ',
        'E-Wallet' => 'Ví điện tử',
        'Points' => 'Điểm tích lũy',
        'Multiple' => 'Nhiều phương thức',
        'Credit' => 'Ghi nợ',
    ];

    public function show(Request $request, Sale $sale)
    {
        $this->authorizeSaleDocument($request, $sale);

        $setting = settings();
        $defaultSize = strtolower((string) ($setting->receipt_paper_size ?: 'k80'));
        $requestedSize = strtolower((string) $request->query('size', $defaultSize));
        $size = in_array($requestedSize, self::ALLOWED_SIZES, true) ? $requestedSize : 'k80';
        $autoPrint = $request->boolean('autoprint');

        $sale->load(['saleDetails', 'salePayments', 'salePromotions', 'user']);
        $customer = $sale->customer_id ? Customer::find($sale->customer_id) : null;

        $itemsSubtotalVnd = (int) round(
            $sale->saleDetails->sum(fn ($d) => (float) $d->sub_total)
        );
        $totalVnd = (int) round($sale->total_amount);
        $discountVnd = (int) round($sale->discount_amount);
        $paidVnd = (int) round($sale->paid_amount);
        $changeVnd = (int) round($sale->change_amount ?? 0);
        $dueVnd = (int) round($sale->due_amount);

        $amountInWords = so_tien_bang_chu($totalVnd);

        $paymentLines = [];
        foreach ($sale->salePayments as $payment) {
            $label = self::PAYMENT_METHOD_LABELS[$payment->payment_method] ?? $payment->payment_method;
            $paymentLines[] = [
                'label' => $label,
                'method' => $payment->payment_method,
                'amount' => (int) round($payment->amount),
            ];
        }

        if (empty($paymentLines) && $paidVnd > 0) {
            $paymentLines[] = [
                'label' => self::PAYMENT_METHOD_LABELS[$sale->payment_method] ?? $sale->payment_method,
                'method' => $sale->payment_method,
                'amount' => max(0, $paidVnd - $changeVnd),
            ];
        }

        $qrImageUrl = null;
        $qrAmountVnd = 0;
        $qrAddInfo = (string) ($sale->payment_ref ?: $sale->reference);

        if ((bool) ($setting->receipt_show_qr ?? true) && (bool) ($setting->vietqr_enabled ?? true)) {
            // A payment QR only makes sense while money is still owed; a fully paid sale shows none.
            $qrAmountVnd = $dueVnd > 0 ? $dueVnd : 0;

            if ($qrAmountVnd > 0) {
                $qrImageUrl = vietqr_image_url($qrAmountVnd, $qrAddInfo);
            }
        }

        $cashierName = $sale->user?->name ?? 'Thu ngân';
        $pointsRedeemed = (int) ($sale->points_redeemed ?? 0);
        $pointsRedeemedAmountVnd = (int) round($sale->points_redeemed_amount ?? 0);
        $pointsEarned = (int) ($sale->points_earned ?? 0);
        $customerPointsBalance = ($customer && (int) $customer->id !== 1)
            ? (int) ($customer->points ?? 0)
            : null;

        $issuedEInvoice = Schema::hasTable('e_invoices')
            ? $sale->issuedEInvoice()->first()
            : null;

        $einvoiceQrSvg = null;
        if ($issuedEInvoice !== null) {
            $qrTarget = !empty($issuedEInvoice->lookup_url)
                ? (string) $issuedEInvoice->lookup_url
                : (!empty($issuedEInvoice->lookup_code) ? (string) $issuedEInvoice->lookup_code : null);

            if ($qrTarget !== null && $qrTarget !== '') {
                try {
                    $rawSvg = DNS2DFacade::getBarcodeSVG($qrTarget, 'QRCODE', 3, 3, 'black');
                    $einvoiceQrSvg = trim(preg_replace('/<\?xml[^>]*\?>/i', '', (string) $rawSvg) ?? (string) $rawSvg);
                } catch (\Throwable) {
                    $einvoiceQrSvg = null;
                }
            }
        }

        return view('sale::receipt', [
            'sale' => $sale,
            'customer' => $customer,
            'setting' => $setting,
            'size' => $size,
            'autoPrint' => $autoPrint,
            'cashierName' => $cashierName,
            'itemsSubtotalVnd' => $itemsSubtotalVnd,
            'totalVnd' => $totalVnd,
            'discountVnd' => $discountVnd,
            'paidVnd' => $paidVnd,
            'changeVnd' => $changeVnd,
            'dueVnd' => $dueVnd,
            'pointsRedeemed' => $pointsRedeemed,
            'pointsRedeemedAmountVnd' => $pointsRedeemedAmountVnd,
            'pointsEarned' => $pointsEarned,
            'customerPointsBalance' => $customerPointsBalance,
            'amountInWords' => $amountInWords,
            'paymentLines' => $paymentLines,
            'qrImageUrl' => $qrImageUrl,
            'qrAmountVnd' => $qrAmountVnd,
            'qrAddInfo' => sanitize_vietqr_add_info($qrAddInfo),
            'issuedEInvoice' => $issuedEInvoice,
            'einvoiceQrSvg' => $einvoiceQrSvg,
        ]);
    }

    /**
     * Legacy A4 PDF invoice (wkhtmltopdf).
     */
    public function pdf(Request $request, $id)
    {
        $sale = Sale::findOrFail($id);
        $this->authorizeSaleDocument($request, $sale);

        $customer = Customer::findOrFail($sale->customer_id);

        $pdf = \PDF::loadView('sale::print', [
            'sale' => $sale,
            'customer' => $customer,
        ])->setPaper('a4');

        return $pdf->stream('sale-' . $sale->reference . '.pdf');
    }

    /**
     * Legacy POS-size PDF receipt (wkhtmltopdf).
     */
    public function posPdf(Request $request, $id)
    {
        $sale = Sale::findOrFail($id);
        $this->authorizeSaleDocument($request, $sale);

        $pdf = \PDF::loadView('sale::print-pos', [
            'sale' => $sale,
        ])->setPaper('a7')
            ->setOption('margin-top', 8)
            ->setOption('margin-bottom', 8)
            ->setOption('margin-left', 5)
            ->setOption('margin-right', 5);

        return $pdf->stream('sale-' . $sale->reference . '.pdf');
    }

    /**
     * Sale documents require access_sales or create_pos_sales; users without `view_all_sales`
     * (e.g. cashiers) may only open documents of the sales they created.
     */
    private function authorizeSaleDocument(Request $request, Sale $sale): void
    {
        abort_if(!Gate::any(['access_sales', 'create_pos_sales']), 403);
        abort_if(!$sale->isVisibleTo($request->user()), 403);
    }
}
