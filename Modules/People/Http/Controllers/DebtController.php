<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\People\Http\Requests\AdjustDebtRequest;
use Modules\People\Http\Requests\CollectCustomerDebtRequest;
use Modules\People\Http\Requests\PaySupplierDebtRequest;
use Modules\People\Http\Requests\SendDebtReminderRequest;
use Modules\People\Services\DebtService;

class DebtController extends Controller
{
    public function __construct(
        private readonly DebtService $debtService,
        private readonly CashbookService $cashbookService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_debts'), 403);

        $this->cashbookService->ensureDefaultCatalog();

        $tab = (string) $request->query('tab', 'customers');
        if (!in_array($tab, ['customers', 'suppliers', 'reminders'], true)) {
            $tab = 'customers';
        }

        $keyword = trim((string) $request->query('q', ''));
        $filters = [
            'q' => $keyword,
            'due_reminder_only' => $tab === 'reminders' || $request->boolean('due_reminder_only'),
        ];

        $customerReport = $this->debtService->customerAgingReport([
            'q' => $keyword,
            'due_reminder_only' => $tab === 'reminders' || $request->boolean('due_reminder_only'),
        ]);

        $supplierReport = $this->debtService->supplierAgingReport([
            'q' => $keyword,
        ]);

        $dueReminderCustomers = Customer::query()
            ->where('id', '!=', 1)
            ->where('debt_amount', '>', 0)
            ->whereNotNull('next_reminder_at')
            ->where('next_reminder_at', '<=', now())
            ->orderBy('next_reminder_at', 'asc')
            ->get();

        $activeAccounts = CashAccount::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return view('people::debts.index', compact(
            'tab',
            'keyword',
            'filters',
            'customerReport',
            'supplierReport',
            'dueReminderCustomers',
            'activeAccounts'
        ));
    }

    public function showCustomer(Customer $customer)
    {
        abort_if(Gate::denies('access_debts'), 403);

        $this->cashbookService->ensureDefaultCatalog();
        $totalDebtVnd = $this->debtService->syncCustomerDebt((int) $customer->id);
        $customer->refresh();

        $unpaidSales = $customer->sales()
            ->where('status', '!=', 'Cancelled')
            ->where('due_amount', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $adjustments = $customer->debtAdjustments()
            ->with('user')
            ->orderByDesc('adjusted_at')
            ->orderByDesc('id')
            ->get();

        $creditEvaluation = $this->debtService->evaluateCreditLimit($customer, 0);
        $reminderPayload = $this->debtService->buildCustomerReminderPayload($customer);
        $activeAccounts = CashAccount::query()->where('is_active', true)->orderBy('id')->get();

        return view('people::debts.customer-show', compact(
            'customer',
            'totalDebtVnd',
            'unpaidSales',
            'adjustments',
            'creditEvaluation',
            'reminderPayload',
            'activeAccounts'
        ));
    }

    public function showSupplier(Supplier $supplier)
    {
        abort_if(Gate::denies('access_debts'), 403);

        $this->cashbookService->ensureDefaultCatalog();
        $totalDebtVnd = $this->debtService->syncSupplierDebt((int) $supplier->id);
        $supplier->refresh();

        $unpaidPurchases = $supplier->purchases()
            ->where('status', '!=', 'Cancelled')
            ->where('due_amount', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $adjustments = $supplier->debtAdjustments()
            ->with('user')
            ->orderByDesc('adjusted_at')
            ->orderByDesc('id')
            ->get();

        $activeAccounts = CashAccount::query()->where('is_active', true)->orderBy('id')->get();

        return view('people::debts.supplier-show', compact(
            'supplier',
            'totalDebtVnd',
            'unpaidPurchases',
            'adjustments',
            'activeAccounts'
        ));
    }

    public function collectCustomer(CollectCustomerDebtRequest $request, Customer $customer)
    {
        abort_if(Gate::denies('collect_customer_debt'), 403);

        $result = $this->debtService->collectCustomerDebt(
            $customer,
            $request->validated(),
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'customer_id' => $result['customer']->id,
                'collected_amount' => $result['collected_amount'],
                'remaining_debt' => $result['remaining_debt'],
                'allocations' => $result['allocations'],
                'voucher_codes' => collect($result['vouchers'])->pluck('code')->values()->all(),
            ]);
        }

        toast(sprintf(
            'Đã thu nợ %s từ khách hàng "%s" (còn nợ: %s)!',
            format_currency($result['collected_amount']),
            $customer->customer_name,
            format_currency($result['remaining_debt'])
        ), 'success');

        return redirect()->back();
    }

    public function paySupplier(PaySupplierDebtRequest $request, Supplier $supplier)
    {
        abort_if(Gate::denies('pay_supplier_debt'), 403);

        $result = $this->debtService->paySupplierDebt(
            $supplier,
            $request->validated(),
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'supplier_id' => $result['supplier']->id,
                'paid_amount' => $result['paid_amount'],
                'remaining_debt' => $result['remaining_debt'],
                'allocations' => $result['allocations'],
                'voucher_codes' => collect($result['vouchers'])->pluck('code')->values()->all(),
            ]);
        }

        toast(sprintf(
            'Đã thanh toán công nợ %s cho nhà cung cấp "%s" (còn nợ: %s)!',
            format_currency($result['paid_amount']),
            $supplier->supplier_name,
            format_currency($result['remaining_debt'])
        ), 'success');

        return redirect()->back();
    }

    public function adjustCustomer(AdjustDebtRequest $request, Customer $customer)
    {
        abort_if(Gate::denies('manage_credit_limits'), 403);

        $validated = $request->validated();
        $adjustment = $this->debtService->adjustDebt(
            $customer,
            (int) round((float) $validated['amount']),
            (string) $validated['note'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'adjustment_id' => $adjustment->id,
                'debt_amount' => (int) round($customer->fresh()->debt_amount),
            ], 201);
        }

        toast('Đã ghi nhận điều chỉnh công nợ khách hàng!', 'success');

        return redirect()->back();
    }

    public function adjustSupplier(AdjustDebtRequest $request, Supplier $supplier)
    {
        abort_if(Gate::denies('manage_credit_limits'), 403);

        $validated = $request->validated();
        $adjustment = $this->debtService->adjustDebt(
            $supplier,
            (int) round((float) $validated['amount']),
            (string) $validated['note'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'adjustment_id' => $adjustment->id,
                'debt_amount' => (int) round($supplier->fresh()->debt_amount),
            ], 201);
        }

        toast('Đã ghi nhận điều chỉnh công nợ nhà cung cấp!', 'success');

        return redirect()->back();
    }

    public function reminder(SendDebtReminderRequest $request, Customer $customer)
    {
        abort_if(!Gate::any(['access_debts', 'collect_customer_debt']), 403);

        $validated = $request->validated();
        if (array_key_exists('next_reminder_at', $validated)) {
            $customer->update([
                'next_reminder_at' => !empty($validated['next_reminder_at'])
                    ? Carbon::parse($validated['next_reminder_at'])
                    : null,
            ]);
        }

        $payload = $this->debtService->buildCustomerReminderPayload($customer->fresh());

        if ($request->expectsJson()) {
            return response()->json(array_merge($payload, [
                'customer_name' => $customer->customer_name,
                'next_reminder_at' => $customer->fresh()->next_reminder_at?->format('Y-m-d\TH:i'),
            ]));
        }

        session()->flash('debt_reminder_payload', array_merge($payload, [
            'customer_name' => $customer->customer_name,
        ]));

        toast('Đã tạo tin nhắn và đường link nhắc nợ hiệu lực 7 ngày!', 'success');

        return redirect()->back();
    }
}
