<?php

namespace Modules\Cashbook\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Http\Requests\StoreCashTransferRequest;
use Modules\Cashbook\Http\Requests\StoreCashVoucherRequest;
use Modules\Cashbook\Http\Requests\VoidCashVoucherRequest;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Sale\Services\CashShiftService;

class CashbookController extends Controller
{
    public function __construct(
        private readonly CashbookService $cashbookService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_cashbook'), 403);

        $this->cashbookService->ensureDefaultCatalog();

        $validated = $request->validate([
            'cash_account_id' => ['nullable', 'integer'],
            'kind' => ['nullable', 'string'],
            'type_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:255'],
            'include_voided' => ['nullable', 'boolean'],
        ]);

        $startDate = $validated['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $validated['end_date'] ?? now()->format('Y-m-d');

        // Allow explicitly clearing date filters with empty query param
        if ($request->has('start_date') && trim((string) $request->query('start_date')) === '') {
            $startDate = null;
        }
        if ($request->has('end_date') && trim((string) $request->query('end_date')) === '') {
            $endDate = null;
        }

        $filters = [
            'cash_account_id' => !empty($validated['cash_account_id']) ? (int) $validated['cash_account_id'] : null,
            'kind' => !empty($validated['kind']) ? (string) $validated['kind'] : null,
            'type_id' => !empty($validated['type_id']) ? (int) $validated['type_id'] : null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'q' => isset($validated['q']) ? trim((string) $validated['q']) : '',
            'include_voided' => $request->boolean('include_voided'),
        ];

        $summary = $this->cashbookService->periodSummary($filters);
        $accountBalances = $this->cashbookService->accountBalances();

        $query = CashVoucher::query()
            ->with(['account', 'type', 'user', 'counterparty'])
            ->orderByDesc('voucher_date')
            ->orderByDesc('id');

        if ($filters['include_voided']) {
            $query->withTrashed();
        }

        if ($filters['cash_account_id'] !== null) {
            $query->where('cash_account_id', $filters['cash_account_id']);
        }

        if ($filters['kind'] !== null && in_array($filters['kind'], [CashVoucher::KIND_RECEIPT, CashVoucher::KIND_PAYMENT], true)) {
            $query->where('kind', $filters['kind']);
        }

        if ($filters['type_id'] !== null) {
            $query->where('type_id', $filters['type_id']);
        }

        if ($filters['start_date'] !== null) {
            $query->where('voucher_date', '>=', Carbon::parse($filters['start_date'])->startOfDay());
        }

        if ($filters['end_date'] !== null) {
            $query->where('voucher_date', '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }

        if ($filters['q'] !== '') {
            $kw = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
            $query->where(function ($sub) use ($kw) {
                $sub->where('code', 'like', $kw)
                    ->orWhere('note', 'like', $kw);
            });
        }

        $vouchers = $query->paginate(25)->withQueryString();

        $accounts = CashAccount::query()->orderBy('id')->get();
        $activeAccounts = $accounts->where('is_active', true)->values();
        $voucherTypes = CashVoucherType::query()->orderBy('kind')->orderBy('id')->get();
        $manualVoucherTypes = $voucherTypes
            ->filter(static fn (CashVoucherType $type): bool => $type->allowsManualVoucher())
            ->values();

        $customers = Customer::query()->orderBy('customer_name')->limit(200)->get(['id', 'customer_name', 'customer_phone']);
        $suppliers = Supplier::query()->orderBy('supplier_name')->limit(200)->get(['id', 'supplier_name', 'supplier_phone']);
        $openShift = $request->user()
            ? app(CashShiftService::class)->getOpenShiftForUser($request->user())
            : null;

        return view('cashbook::index', compact(
            'vouchers',
            'summary',
            'accounts',
            'activeAccounts',
            'accountBalances',
            'voucherTypes',
            'manualVoucherTypes',
            'customers',
            'suppliers',
            'openShift',
            'filters'
        ));
    }

    public function storeVoucher(StoreCashVoucherRequest $request)
    {
        abort_if(Gate::denies('create_cash_vouchers'), 403);

        $validated = $request->validated();

        $counterparty = null;
        $counterpartyKind = $validated['counterparty_kind'] ?? 'none';
        if ($counterpartyKind === 'customer' && !empty($validated['customer_id'])) {
            $counterparty = Customer::query()->find((int) $validated['customer_id']);
        } elseif ($counterpartyKind === 'supplier' && !empty($validated['supplier_id'])) {
            $counterparty = Supplier::query()->find((int) $validated['supplier_id']);
        }

        $payload = [
            'kind' => $validated['kind'],
            'type_id' => (int) $validated['type_id'],
            'cash_account_id' => (int) $validated['cash_account_id'],
            'amount' => (int) round((float) $validated['amount']),
            'voucher_date' => !empty($validated['voucher_date'])
                ? Carbon::parse($validated['voucher_date'])
                : now(),
            'counterparty' => $counterparty,
            'user_id' => $request->user()?->id,
            'note' => $validated['note'] ?? null,
        ];

        if ($request->has('affects_pnl')) {
            $payload['affects_pnl'] = $request->boolean('affects_pnl');
        }

        if ($request->has('attach_open_shift') && !$request->boolean('attach_open_shift')) {
            $payload['cash_shift_id'] = null;
        }

        $voucher = $this->cashbookService->record($payload);

        if ($request->expectsJson()) {
            return response()->json([
                'voucher_id' => $voucher->id,
                'code' => $voucher->code,
                'kind' => $voucher->kind,
                'amount' => (int) round($voucher->amount),
                'cash_account_id' => $voucher->cash_account_id,
                'cash_shift_id' => $voucher->cash_shift_id,
                'print_url' => route('cashbook.vouchers.print', $voucher->id),
            ], 201);
        }

        toast(sprintf('Đã lập %s %s thành công!', strtolower($voucher->kind_label), $voucher->code), 'success');

        return redirect()->route('cashbook.index');
    }

    public function storeTransfer(StoreCashTransferRequest $request)
    {
        abort_if(Gate::denies('create_cash_vouchers'), 403);

        $validated = $request->validated();

        $pair = $this->cashbookService->transfer([
            'from_account_id' => (int) $validated['from_account_id'],
            'to_account_id' => (int) $validated['to_account_id'],
            'amount' => (int) round((float) $validated['amount']),
            'voucher_date' => !empty($validated['voucher_date'])
                ? Carbon::parse($validated['voucher_date'])
                : now(),
            'note' => $validated['note'] ?? null,
            'user_id' => $request->user()?->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'out_voucher_id' => $pair['out']->id,
                'out_code' => $pair['out']->code,
                'in_voucher_id' => $pair['in']->id,
                'in_code' => $pair['in']->code,
                'amount' => (int) round($pair['out']->amount),
            ], 201);
        }

        toast(sprintf(
            'Đã chuyển quỹ thành công (%s → %s)!',
            $pair['out']->code,
            $pair['in']->code
        ), 'success');

        return redirect()->route('cashbook.index');
    }

    public function voidVoucher(VoidCashVoucherRequest $request, int $voucherId)
    {
        abort_if(Gate::denies('void_cash_vouchers'), 403);

        $voucher = CashVoucher::withTrashed()->findOrFail($voucherId);
        if ($voucher->trashed()) {
            throw ValidationException::withMessages([
                'voucher' => ['Phiếu thu/chi này đã được hủy trước đó.'],
            ]);
        }

        $this->ensureVoucherCanBeVoidedManually($voucher);

        $voided = $this->cashbookService->voidVoucher($voucher, $request->validated()['void_reason']);

        if ($request->expectsJson()) {
            return response()->json([
                'voucher_id' => $voided->id,
                'code' => $voided->code,
                'void_reason' => $voided->void_reason,
                'deleted_at' => $voided->deleted_at?->toIso8601String(),
            ]);
        }

        toast(sprintf('Đã hủy phiếu %s thành công.', $voided->code), 'warning');

        return redirect()->route('cashbook.index');
    }

    public function printVoucher(Request $request, int $voucherId)
    {
        abort_if(Gate::denies('access_cashbook'), 403);

        $voucher = CashVoucher::withTrashed()
            ->with(['account', 'type', 'user', 'counterparty', 'reference'])
            ->findOrFail($voucherId);

        $setting = settings();
        $amountVnd = (int) round($voucher->amount);
        $amountInWords = so_tien_bang_chu($amountVnd);
        $autoPrint = $request->boolean('autoprint');

        return view('cashbook::vouchers.print', compact(
            'voucher',
            'setting',
            'amountVnd',
            'amountInWords',
            'autoPrint'
        ));
    }

    /**
     * Phiếu sinh tự động từ chứng từ gốc còn tồn tại (thanh toán đơn bán/nhập, trả hàng, thu nợ,
     * vận đơn...) không được hủy trực tiếp trên Sổ quỹ — nếu không chứng từ gốc vẫn ghi nhận đã
     * thu/chi trong khi quỹ không còn phiếu. Phải hủy/sửa từ chứng từ gốc để hai bên luôn khớp.
     * Riêng phiếu chuyển từ module Chi phí cũ (Expense) vẫn được hủy tại đây vì module đó đã ngừng ghi.
     */
    private function ensureVoucherCanBeVoidedManually(CashVoucher $voucher): void
    {
        $referenceType = $voucher->reference_type;
        $referenceId = $voucher->reference_id;

        if ($referenceType === null || $referenceId === null) {
            return;
        }

        if ($referenceType === (new \Modules\Expense\Entities\Expense())->getMorphClass()) {
            return;
        }

        $modelClass = \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel($referenceType) ?? $referenceType;
        $referenceExists = class_exists($modelClass)
            && is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)
            && $modelClass::query()->whereKey($referenceId)->exists();

        if ($referenceExists) {
            throw ValidationException::withMessages([
                'voucher' => [sprintf(
                    'Phiếu %s được tạo tự động từ chứng từ gốc nên không thể hủy trực tiếp trên Sổ quỹ. Hãy hủy hoặc điều chỉnh chứng từ gốc (thanh toán, trả hàng, công nợ, vận đơn).',
                    $voucher->code
                )],
            ]);
        }
    }
}
