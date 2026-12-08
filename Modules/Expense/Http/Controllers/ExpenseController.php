<?php

namespace Modules\Expense\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Expense\DataTables\ExpensesDataTable;

/**
 * Danh sách chi phí cũ (chỉ đọc). Tạo / sửa / xóa chi phí đã chuyển sang Phiếu chi trên Sổ quỹ.
 */
class ExpenseController extends Controller
{
    public function index(ExpensesDataTable $dataTable)
    {
        abort_if(Gate::denies('access_expenses'), 403);

        return $dataTable->render('expense::expenses.index');
    }
}
