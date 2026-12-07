<?php

namespace Modules\Sale\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Sale\Entities\CashShift;
use Modules\Sale\Http\Requests\CloseCashShiftRequest;
use Modules\Sale\Http\Requests\OpenCashShiftRequest;
use Modules\Sale\Services\CashShiftService;

class CashShiftController extends Controller
{
    public function __construct(
        private readonly CashShiftService $cashShiftService
    ) {
    }

    public function index(Request $request)
    {
        abort_if(!Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']), 403);

        $canViewAll = Gate::allows('view_all_cash_shifts');
        $query = CashShift::query()->with('user')->latest('opened_at')->latest('id');

        if (!$canViewAll) {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }

        if ($request->filled('status') && in_array($request->query('status'), ['open', 'closed'], true)) {
            $query->where('status', $request->query('status'));
        }

        $shifts = $query->paginate(20)->withQueryString();
        $currentOpenShift = $this->cashShiftService->getOpenShiftForUser($request->user());
        $cashiers = $canViewAll ? User::query()->orderBy('name')->get(['id', 'name']) : collect();

        return view('sale::shifts.index', compact('shifts', 'currentOpenShift', 'canViewAll', 'cashiers'));
    }

    public function store(OpenCashShiftRequest $request)
    {
        abort_if(!Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']), 403);

        $validated = $request->validated();
        $shift = $this->cashShiftService->openShift(
            $request->user(),
            (int) $validated['opening_cash'],
            $validated['note'] ?? null
        );

        toast('Đã mở ca bán hàng mới!', 'success');

        return redirect()->route('cash-shifts.show', $shift->id);
    }

    public function show(Request $request, CashShift $shift)
    {
        $this->authorizeShiftAccess($shift, $request->user());

        $shift->load('user');
        $summary = $this->cashShiftService->summarizeShift($shift);
        $recentSales = $shift->sales()->latest('id')->limit(50)->get();

        return view('sale::shifts.show', compact('shift', 'summary', 'recentSales'));
    }

    public function close(CloseCashShiftRequest $request, CashShift $shift)
    {
        $this->authorizeShiftAccess($shift, $request->user());

        $validated = $request->validated();
        $this->cashShiftService->closeShift(
            $shift,
            (int) $validated['counted_cash'],
            $validated['note'] ?? null
        );

        toast('Đã kết ca và khóa phiếu bàn giao ca!', 'success');

        return redirect()->route('cash-shifts.show', $shift->id);
    }

    public function print(Request $request, CashShift $shift)
    {
        $this->authorizeShiftAccess($shift, $request->user());

        $requestedSize = strtolower((string) $request->query('size', 'k80'));
        $size = in_array($requestedSize, ['k80', 'a4'], true) ? $requestedSize : 'k80';
        $autoPrint = $request->boolean('autoprint');

        $shift->load('user');
        $summary = $this->cashShiftService->summarizeShift($shift);
        $setting = settings();

        return view('sale::shifts.print', compact('shift', 'summary', 'setting', 'size', 'autoPrint'));
    }

    public function currentJson(Request $request): JsonResponse
    {
        abort_if(!Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']), 403);

        $shift = $this->cashShiftService->getOpenShiftForUser($request->user());
        $summary = $shift ? $this->cashShiftService->summarizeShift($shift) : null;

        return response()->json([
            'require_shift' => (bool) (settings()->require_shift ?? false),
            'shift' => $shift ? $this->formatShiftPayload($shift) : null,
            'summary' => $summary,
        ]);
    }

    public function openJson(OpenCashShiftRequest $request): JsonResponse
    {
        abort_if(!Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']), 403);

        $validated = $request->validated();
        $shift = $this->cashShiftService->openShift(
            $request->user(),
            (int) $validated['opening_cash'],
            $validated['note'] ?? null
        );
        $shift->load('user');

        return response()->json([
            'shift' => $this->formatShiftPayload($shift),
            'summary' => $this->cashShiftService->summarizeShift($shift),
        ], 201);
    }

    public function closeJson(CloseCashShiftRequest $request, CashShift $shift): JsonResponse
    {
        $this->authorizeShiftAccess($shift, $request->user());

        $validated = $request->validated();
        $closed = $this->cashShiftService->closeShift(
            $shift,
            (int) $validated['counted_cash'],
            $validated['note'] ?? null
        );

        return response()->json([
            'shift' => $this->formatShiftPayload($closed),
            'summary' => $this->cashShiftService->summarizeShift($closed),
            'print_url' => route('cash-shifts.print', ['shift' => $closed->id, 'size' => 'k80']),
        ]);
    }

    private function authorizeShiftAccess(CashShift $shift, User $user): void
    {
        abort_if(!Gate::any(['manage_cash_shifts', 'create_pos_sales', 'view_all_cash_shifts']), 403);

        if ((int) $shift->user_id !== (int) $user->id) {
            abort_if(Gate::denies('view_all_cash_shifts'), 403);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function formatShiftPayload(CashShift $shift): array
    {
        return [
            'id' => $shift->id,
            'user_id' => $shift->user_id,
            'user_name' => $shift->user?->name ?? 'Thu ngân',
            'opened_at' => $shift->opened_at?->format('d/m/Y H:i'),
            'closed_at' => $shift->closed_at?->format('d/m/Y H:i'),
            'opening_cash' => (int) round($shift->opening_cash),
            'counted_cash' => $shift->counted_cash !== null ? (int) round($shift->counted_cash) : null,
            'expected_cash' => $shift->expected_cash !== null ? (int) round($shift->expected_cash) : null,
            'difference' => $shift->difference !== null ? (int) round($shift->difference) : null,
            'note' => $shift->note,
            'status' => $shift->status,
            'close_url' => route('app.pos.shift.close', ['shift' => $shift->id], false),
            'print_k80_url' => route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'k80'], false),
            'print_a4_url' => route('cash-shifts.print', ['shift' => $shift->id, 'size' => 'a4'], false),
        ];
    }
}
