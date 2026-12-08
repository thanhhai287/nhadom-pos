<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chỉ mục ngày cho các truy vấn báo cáo / bảng điều khiển / dọn nhật ký theo khoảng thời gian.
 * Mỗi chỉ mục chỉ được tạo khi bảng + cột tồn tại và chưa có chỉ mục cùng tên, nên an toàn khi
 * chạy trên CSDL thật đã có dữ liệu (ALTER TABLE ... ADD INDEX là thao tác online trên InnoDB).
 */
return new class extends Migration
{
    /**
     * @return array<int, array{table: string, name: string, columns: array<int, string>}>
     */
    private function definitions(): array
    {
        return [
            ['table' => 'sales', 'name' => 'sales_date_idx', 'columns' => ['date']],
            ['table' => 'sales', 'name' => 'sales_status_date_idx', 'columns' => ['status', 'date']],
            ['table' => 'sale_returns', 'name' => 'sale_returns_date_idx', 'columns' => ['date']],
            ['table' => 'sale_payments', 'name' => 'sale_payments_date_idx', 'columns' => ['date']],
            ['table' => 'purchases', 'name' => 'purchases_date_idx', 'columns' => ['date']],
            ['table' => 'purchase_returns', 'name' => 'purchase_returns_date_idx', 'columns' => ['date']],
            ['table' => 'purchase_payments', 'name' => 'purchase_payments_date_idx', 'columns' => ['date']],
            ['table' => 'expenses', 'name' => 'expenses_date_idx', 'columns' => ['date']],
            ['table' => 'stock_movements', 'name' => 'stock_movements_created_at_idx', 'columns' => ['created_at']],
            ['table' => 'activity_log', 'name' => 'activity_log_created_at_idx', 'columns' => ['created_at']],
        ];
    }

    public function up(): void
    {
        foreach ($this->definitions() as $def) {
            if (!$this->canIndex($def['table'], $def['columns']) || $this->indexExists($def['table'], $def['name'])) {
                continue;
            }

            Schema::table($def['table'], function (Blueprint $table) use ($def) {
                $table->index($def['columns'], $def['name']);
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->definitions()) as $def) {
            if (!Schema::hasTable($def['table']) || !$this->indexExists($def['table'], $def['name'])) {
                continue;
            }

            Schema::table($def['table'], function (Blueprint $table) use ($def) {
                $table->dropIndex($def['name']);
            });
        }
    }

    /**
     * @param array<int, string> $columns
     */
    private function canIndex(string $table, array $columns): bool
    {
        if (!Schema::hasTable($table)) {
            return false;
        }

        foreach ($columns as $column) {
            if (!Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }

    private function indexExists(string $table, string $name): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::connection()->getDatabaseName())
            ->where('table_name', DB::connection()->getTablePrefix() . $table)
            ->where('index_name', $name)
            ->exists();
    }
};
