<?php

namespace Modules\Cashbook\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Http\Requests\StoreCashAccountRequest;
use Modules\Cashbook\Http\Requests\UpdateCashAccountRequest;
use Modules\Cashbook\Services\CashbookService;
use Modules\Setting\Support\VietQrBankCatalog;

class CashAccountController extends Controller
{
    public function __construct(
        private readonly CashbookService $cashbookService
    ) {
    }

    public function index()
    {
        abort_if(!Gate::any(['access_cashbook', 'manage_cash_accounts']), 403);

        $this->cashbookService->ensureDefaultCatalog();

        $accounts = CashAccount::query()->orderBy('id')->get();
        $balances = $this->cashbookService->accountBalances();
        $totalBalance = $this->cashbookService->balance();
        $vietqrBanks = VietQrBankCatalog::all();

        return view('cashbook::accounts.index', compact(
            'accounts',
            'balances',
            'totalBalance',
            'vietqrBanks'
        ));
    }

    public function store(StoreCashAccountRequest $request)
    {
        abort_if(Gate::denies('manage_cash_accounts'), 403);

        $validated = $request->validated();
        $openingVnd = (int) round((float) ($validated['opening_balance'] ?? 0));
        $isDefault = $request->boolean('is_default');

        $account = DB::transaction(function () use ($validated, $openingVnd, $isDefault, $request) {
            if ($isDefault) {
                CashAccount::query()
                    ->where('type', $validated['type'])
                    ->update(['is_default' => false]);
            }

            return CashAccount::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'type' => $validated['type'],
                'opening_balance' => $openingVnd * 100,
                'bank_bin' => !empty($validated['bank_bin']) ? trim($validated['bank_bin']) : null,
                'account_number' => !empty($validated['account_number']) ? trim($validated['account_number']) : null,
                'account_holder' => !empty($validated['account_holder'])
                    ? normalize_vietqr_account_name($validated['account_holder'])
                    : null,
                'is_default' => $isDefault,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'note' => !empty($validated['note']) ? trim($validated['note']) : null,
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'opening_balance' => (int) round($account->opening_balance),
            ], 201);
        }

        toast('Đã thêm quỹ / tài khoản mới thành công!', 'success');

        return redirect()->route('cashbook.accounts.index');
    }

    public function update(UpdateCashAccountRequest $request, CashAccount $account)
    {
        abort_if(Gate::denies('manage_cash_accounts'), 403);

        $validated = $request->validated();
        $openingVnd = (int) round((float) ($validated['opening_balance'] ?? 0));
        $isDefault = $request->boolean('is_default');

        DB::transaction(function () use ($account, $validated, $openingVnd, $isDefault, $request) {
            if ($isDefault) {
                CashAccount::query()
                    ->where('type', $validated['type'])
                    ->where('id', '!=', $account->id)
                    ->update(['is_default' => false]);
            }

            $account->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'type' => $validated['type'],
                'opening_balance' => $openingVnd * 100,
                'bank_bin' => !empty($validated['bank_bin']) ? trim($validated['bank_bin']) : null,
                'account_number' => !empty($validated['account_number']) ? trim($validated['account_number']) : null,
                'account_holder' => !empty($validated['account_holder'])
                    ? normalize_vietqr_account_name($validated['account_holder'])
                    : null,
                'is_default' => $isDefault,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $account->is_active,
                'note' => !empty($validated['note']) ? trim($validated['note']) : null,
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'opening_balance' => (int) round($account->fresh()->opening_balance),
            ]);
        }

        toast('Đã cập nhật thông tin quỹ / tài khoản!', 'info');

        return redirect()->route('cashbook.accounts.index');
    }
}
