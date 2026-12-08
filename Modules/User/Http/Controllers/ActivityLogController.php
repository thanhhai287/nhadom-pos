<?php

namespace Modules\User\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\User\Entities\Role;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as SpatieRole;

class ActivityLogController extends Controller
{
    /**
     * Map filter keys to model class names and Vietnamese labels.
     *
     * @return array<string, array{label: string, classes: array<int, string>}>
     */
    public static function subjectTypeMap(): array
    {
        return [
            'product' => [
                'label' => 'Sản phẩm',
                'classes' => [Product::class],
            ],
            'sale' => [
                'label' => 'Đơn bán hàng',
                'classes' => [Sale::class],
            ],
            'sale_payment' => [
                'label' => 'Thanh toán đơn bán',
                'classes' => [SalePayment::class],
            ],
            'cash_voucher' => [
                'label' => 'Phiếu thu / chi (Sổ quỹ)',
                'classes' => [\Modules\Cashbook\Entities\CashVoucher::class],
            ],
            'customer' => [
                'label' => 'Khách hàng',
                'classes' => [Customer::class],
            ],
            'user' => [
                'label' => 'Người dùng',
                'classes' => [User::class],
            ],
            'role' => [
                'label' => 'Vai trò',
                'classes' => [Role::class, SpatieRole::class],
            ],
        ];
    }

    public static function eventLabels(): array
    {
        return [
            'created' => 'Tạo mới',
            'updated' => 'Cập nhật',
            'deleted' => 'Xóa',
        ];
    }

    public static function attributeLabels(): array
    {
        return [
            'product_name' => 'Tên sản phẩm',
            'product_code' => 'Mã sản phẩm',
            'product_price' => 'Giá bán',
            'product_cost' => 'Giá vốn',
            'product_quantity' => 'Tồn kho',
            'product_unit' => 'Đơn vị tính',
            'product_stock_alert' => 'Cảnh báo tồn',
            'product_is_discount' => 'Bật giảm giá',
            'product_discount_percentage' => 'Giảm giá (%)',
            'product_discount_amount' => 'Giảm giá (₫)',
            'product_note' => 'Ghi chú SP',
            'category_id' => 'Mã danh mục',
            'reference' => 'Mã tham chiếu',
            'client_uuid' => 'Mã giao dịch',
            'date' => 'Ngày giờ',
            'customer_id' => 'Mã khách hàng',
            'customer_name' => 'Tên khách hàng',
            'customer_email' => 'Email khách',
            'customer_phone' => 'SĐT khách',
            'city' => 'Tỉnh/Thành phố',
            'country' => 'Quốc gia',
            'address' => 'Địa chỉ',
            'total_amount' => 'Tổng tiền',
            'paid_amount' => 'Khách trả',
            'due_amount' => 'Còn nợ',
            'shipping_amount' => 'Phí giao hàng',
            'tax_percentage' => 'Thuế (%)',
            'tax_amount' => 'Tiền thuế',
            'discount_percentage' => 'Chiết khấu (%)',
            'discount_amount' => 'Tiền chiết khấu',
            'amount' => 'Số tiền',
            'status' => 'Trạng thái',
            'payment_status' => 'TT thanh toán',
            'payment_method' => 'Phương thức TT',
            'sale_id' => 'Mã đơn bán',
            'code' => 'Mã phiếu',
            'kind' => 'Loại phiếu',
            'cash_account_id' => 'Mã quỹ',
            'void_reason' => 'Lý do hủy',
            'debt_amount' => 'Công nợ',
            'credit_limit_amount' => 'Hạn mức nợ',
            'credit_limit_days' => 'Hạn mức ngày nợ',
            'credit_limit_mode' => 'Chế độ hạn mức nợ',
            'note' => 'Ghi chú',
            'name' => 'Tên',
            'email' => 'Email',
            'is_active' => 'Hoạt động',
            'guard_name' => 'Guard',
        ];
    }

    /**
     * Monetary attribute names whose values are whole VND and should render via format_currency().
     *
     * @return array<int, string>
     */
    public static function monetaryAttributes(): array
    {
        return [
            'product_price',
            'product_cost',
            'product_discount_amount',
            'total_amount',
            'paid_amount',
            'due_amount',
            'shipping_amount',
            'tax_amount',
            'discount_amount',
            'amount',
            'debt_amount',
            'credit_limit_amount',
        ];
    }

    /**
     * Thuộc tính không bao giờ hiển thị trên nhật ký (mã bí mật trong link công khai, mật khẩu...),
     * cộng thêm các cột giá vốn khi người xem không có quyền view_cost_and_profit.
     *
     * @return array<int, string>
     */
    public static function hiddenAttributes(bool $canViewCost): array
    {
        $hidden = [
            'password',
            'remember_token',
            'token',
            'public_order_token',
            'public_debt_token',
        ];

        if (!$canViewCost) {
            array_push($hidden, 'product_cost', 'cost', 'cost_price', 'unit_cost', 'total_cost', 'cogs_amount', 'gross_profit');
        }

        return $hidden;
    }

    public function index(Request $request): View
    {
        abort_if(Gate::denies('access_activity_log'), 403);

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $subjectTypeMap = self::subjectTypeMap();

        $query = Activity::query()
            ->with('causer')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (!empty($validated['user_id'])) {
            $query->where('causer_type', User::class)
                ->where('causer_id', (int) $validated['user_id']);
        }

        if (!empty($validated['subject_type']) && isset($subjectTypeMap[$validated['subject_type']])) {
            $query->whereIn('subject_type', $subjectTypeMap[$validated['subject_type']]['classes']);
        }

        if (!empty($validated['start_date'])) {
            $query->whereDate('created_at', '>=', $validated['start_date']);
        }

        if (!empty($validated['end_date'])) {
            $query->whereDate('created_at', '<=', $validated['end_date']);
        }

        $activities = $query->paginate(25)->withQueryString();
        $users = User::without(['media'])->orderBy('name')->get(['id', 'name', 'email']);

        $classToLabel = [];
        foreach ($subjectTypeMap as $info) {
            foreach ($info['classes'] as $className) {
                $classToLabel[$className] = $info['label'];
            }
        }

        return view('user::activity-logs.index', [
            'activities' => $activities,
            'users' => $users,
            'subjectTypeMap' => $subjectTypeMap,
            'classToLabel' => $classToLabel,
            'eventLabels' => self::eventLabels(),
            'attributeLabels' => self::attributeLabels(),
            'monetaryAttributes' => self::monetaryAttributes(),
            'hiddenAttributes' => self::hiddenAttributes(Gate::allows('view_cost_and_profit')),
            'filters' => [
                'user_id' => $validated['user_id'] ?? '',
                'subject_type' => $validated['subject_type'] ?? '',
                'start_date' => $validated['start_date'] ?? '',
                'end_date' => $validated['end_date'] ?? '',
            ],
        ]);
    }
}
