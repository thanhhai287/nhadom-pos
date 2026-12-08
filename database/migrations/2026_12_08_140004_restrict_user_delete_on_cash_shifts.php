<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * cash_shifts.user_id trước đây ON DELETE CASCADE: xóa một nhân viên sẽ xóa luôn toàn bộ lịch sử ca
 * (và qua nullOnDelete làm mất liên kết ca của đơn bán / phiếu thu chi). Đổi sang RESTRICT: không thể
 * xóa tài khoản đã có ca làm việc, chỉ được chuyển sang "Ngừng hoạt động".
 *
 * Chỉ đổi ràng buộc, không đụng dữ liệu, nên an toàn trên CSDL đang chạy.
 */
return new class extends Migration
{
    private const FK_NAME = 'cash_shifts_user_id_foreign';

    public function up(): void
    {
        $this->replaceUserForeignKey('restrict');
    }

    public function down(): void
    {
        $this->replaceUserForeignKey('cascade');
    }

    private function replaceUserForeignKey(string $onDelete): void
    {
        if (!Schema::hasTable('cash_shifts') || !Schema::hasColumn('cash_shifts', 'user_id')) {
            return;
        }

        foreach ($this->existingUserForeignKeys() as $constraintName) {
            Schema::table('cash_shifts', function (Blueprint $table) use ($constraintName) {
                $table->dropForeign($constraintName);
            });
        }

        Schema::table('cash_shifts', function (Blueprint $table) use ($onDelete) {
            $foreign = $table->foreign('user_id', self::FK_NAME)
                ->references('id')
                ->on('users');

            $onDelete === 'cascade' ? $foreign->cascadeOnDelete() : $foreign->restrictOnDelete();
        });
    }

    /**
     * @return array<int, string>
     */
    private function existingUserForeignKeys(): array
    {
        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', DB::connection()->getTablePrefix() . 'cash_shifts')
            ->where('COLUMN_NAME', 'user_id')
            ->where('REFERENCED_TABLE_NAME', DB::connection()->getTablePrefix() . 'users')
            ->pluck('CONSTRAINT_NAME')
            ->unique()
            ->values()
            ->all();
    }
};
