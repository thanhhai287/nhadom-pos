<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bộ đếm mã phiếu thu/chi (PT-xxxxx / PC-xxxxx) dùng chung cho mọi quỹ.
 *
 * Mỗi lần lập phiếu, CashbookService khóa (SELECT ... FOR UPDATE) đúng một dòng theo tiền tố nên
 * các giao dịch đồng thời trên những quỹ khác nhau không thể sinh trùng mã nữa.
 * Giá trị khởi tạo lấy từ số lớn nhất đang có trong cash_vouchers (kể cả phiếu đã hủy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_voucher_sequences')) {
            Schema::create('cash_voucher_sequences', function (Blueprint $table) {
                $table->string('prefix', 16)->primary();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        foreach (['PT', 'PC'] as $prefix) {
            $max = 0;

            if (Schema::hasTable('cash_vouchers')) {
                $codes = DB::table('cash_vouchers')
                    ->where('code', 'like', $prefix . '-%')
                    ->pluck('code');

                foreach ($codes as $code) {
                    if (preg_match('/^' . $prefix . '-(\d+)$/', (string) $code, $m)) {
                        $max = max($max, (int) $m[1]);
                    }
                }
            }

            $existing = DB::table('cash_voucher_sequences')->where('prefix', $prefix)->first();
            if ($existing === null) {
                DB::table('cash_voucher_sequences')->insert([
                    'prefix' => $prefix,
                    'last_number' => $max,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ((int) $existing->last_number < $max) {
                DB::table('cash_voucher_sequences')
                    ->where('prefix', $prefix)
                    ->update(['last_number' => $max, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_voucher_sequences');
    }
};
