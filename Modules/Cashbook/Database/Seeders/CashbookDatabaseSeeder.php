<?php

namespace Modules\Cashbook\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucherType;

class CashbookDatabaseSeeder extends Seeder
{
    public static function defaultAccounts(): array
    {
        return [
            [
                'code' => CashAccount::CODE_CASH_MAIN,
                'name' => 'Quỹ tiền mặt',
                'type' => CashAccount::TYPE_CASH,
                'opening_balance' => 0,
                'is_default' => true,
                'is_active' => true,
                'note' => 'Quỹ tiền mặt chính tại cửa hàng',
            ],
            [
                'code' => CashAccount::CODE_BANK_MAIN,
                'name' => 'Tài khoản ngân hàng',
                'type' => CashAccount::TYPE_BANK,
                'opening_balance' => 0,
                'is_default' => true,
                'is_active' => true,
                'note' => 'Tài khoản ngân hàng nhận chuyển khoản & quẹt thẻ',
            ],
            [
                'code' => CashAccount::CODE_EWALLET_MAIN,
                'name' => 'Ví điện tử',
                'type' => CashAccount::TYPE_EWALLET,
                'opening_balance' => 0,
                'is_default' => true,
                'is_active' => true,
                'note' => 'Ví điện tử (MoMo, ZaloPay, VNPay...)',
            ],
        ];
    }

    public static function defaultVoucherTypes(): array
    {
        return [
            [
                'code' => CashVoucherType::CODE_SALE_RECEIPT,
                'name' => 'Thu bán hàng',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => true,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_CUSTOMER_DEBT_COLLECTION,
                'name' => 'Thu công nợ khách hàng',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => false,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_SUPPLIER_REFUND,
                'name' => 'Thu hoàn tiền nhà cung cấp',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => true,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_OTHER_INCOME,
                'name' => 'Thu nhập khác',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => true,
                'is_system' => false,
            ],
            [
                'code' => CashVoucherType::CODE_CAPITAL_CONTRIBUTION,
                'name' => 'Thu góp vốn / bổ sung quỹ',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => false,
                'is_system' => false,
            ],
            [
                'code' => CashVoucherType::CODE_INTERNAL_TRANSFER_IN,
                'name' => 'Chuyển quỹ nội bộ (Thu)',
                'kind' => CashVoucherType::KIND_RECEIPT,
                'affects_pnl' => false,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_PURCHASE_PAYMENT,
                'name' => 'Chi nhập hàng',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => true,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_SUPPLIER_DEBT_PAYMENT,
                'name' => 'Chi trả nợ nhà cung cấp',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => false,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_CUSTOMER_REFUND,
                'name' => 'Chi hoàn tiền khách trả hàng',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => true,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_OPERATING_EXPENSE,
                'name' => 'Chi phí vận hành / cửa hàng',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => true,
                'is_system' => true,
            ],
            [
                'code' => CashVoucherType::CODE_OTHER_EXPENSE,
                'name' => 'Chi khác',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => true,
                'is_system' => false,
            ],
            [
                'code' => CashVoucherType::CODE_INTERNAL_TRANSFER_OUT,
                'name' => 'Chuyển quỹ nội bộ (Chi)',
                'kind' => CashVoucherType::KIND_PAYMENT,
                'affects_pnl' => false,
                'is_system' => true,
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::defaultAccounts() as $accountData) {
            CashAccount::firstOrCreate(
                ['code' => $accountData['code']],
                $accountData
            );
        }

        foreach (self::defaultVoucherTypes() as $typeData) {
            CashVoucherType::updateOrCreate(
                ['code' => $typeData['code']],
                $typeData
            );
        }
    }
}
