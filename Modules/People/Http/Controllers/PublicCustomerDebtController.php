<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Modules\Cashbook\Entities\CashAccount;
use Modules\People\Entities\Customer;
use Modules\People\Services\DebtService;

class PublicCustomerDebtController extends Controller
{
    public function __construct(
        private readonly DebtService $debtService
    ) {
    }

    public function show(Request $request, string $token)
    {
        // Reject any sequential numeric token or empty token immediately
        if ($token === '' || ctype_digit($token)) {
            abort(403);
        }

        $customer = Customer::query()
            ->where('public_debt_token', $token)
            ->first();

        if ($customer === null || (int) $customer->id === 1) {
            abort(403);
        }

        $totalDebtVnd = max(0, $this->debtService->syncCustomerDebt((int) $customer->id));

        $unpaidSales = $customer->sales()
            ->where('status', '!=', 'Cancelled')
            ->where('due_amount', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get(['reference', 'date', 'total_amount', 'paid_amount', 'change_amount', 'due_amount']);

        $setting = settings();
        $transferContent = 'CONG NO ' . ($customer->phone_normalized ?: $customer->customer_name);

        $vietqrUrl = null;
        if ($totalDebtVnd > 0) {
            $vietqrUrl = vietqr_image_url($totalDebtVnd, $transferContent);

            if ($vietqrUrl === null && Schema::hasTable('cash_accounts')) {
                $bankAcc = CashAccount::query()
                    ->where('type', CashAccount::TYPE_BANK)
                    ->where('is_active', true)
                    ->whereNotNull('bank_bin')
                    ->whereNotNull('account_number')
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->first();

                if ($bankAcc !== null) {
                    $vietqrUrl = vietqr_image_url($totalDebtVnd, $transferContent, [
                        'enabled' => true,
                        'bin' => $bankAcc->bank_bin,
                        'account_no' => $bankAcc->account_number,
                        'account_name' => $bankAcc->account_holder,
                    ]);
                }
            }
        }

        $safeTransferInfo = sanitize_vietqr_add_info($transferContent);

        return view('people::debts.public-statement', compact(
            'customer',
            'setting',
            'totalDebtVnd',
            'unpaidSales',
            'vietqrUrl',
            'safeTransferInfo'
        ));
    }
}
