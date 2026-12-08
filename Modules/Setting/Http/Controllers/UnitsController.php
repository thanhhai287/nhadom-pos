<?php

namespace Modules\Setting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Setting\Entities\Unit;

class UnitsController extends Controller
{

    public function index() {
        abort_if(Gate::denies('access_units'), 403);

        $units = Unit::all();

        return view('setting::units.index', [
            'units' => $units
        ]);
    }

    public function create() {
        abort_if(Gate::denies('access_units'), 403);

        return view('setting::units.create');
    }

    public function store(Request $request) {
        abort_if(Gate::denies('access_units'), 403);

        $request->validate($this->rules(), $this->messages());

        Unit::create([
            'name'            => $request->name,
            'short_name'      => $request->short_name,
            'operator'        => $request->operator,
            'operation_value' => $request->operation_value,
        ]);

        toast('Đã thêm đơn vị tính mới!', 'success');

        return redirect()->route('units.index');
    }

    public function edit(Unit $unit) {
        abort_if(Gate::denies('access_units'), 403);

        return view('setting::units.edit', [
            'unit' => $unit
        ]);
    }

    public function update(Request $request, Unit $unit) {
        abort_if(Gate::denies('access_units'), 403);

        $request->validate($this->rules(), $this->messages());

        $unit->update([
            'name'            => $request->name,
            'short_name'      => $request->short_name,
            'operator'        => $request->operator,
            'operation_value' => $request->operation_value,
        ]);

        toast('Đã cập nhật đơn vị tính!', 'info');

        return redirect()->route('units.index');
    }

    public function destroy(Unit $unit) {
        abort_if(Gate::denies('access_units'), 403);

        $unit->delete();

        toast('Đã xóa đơn vị tính!', 'warning');

        return redirect()->route('units.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'name'            => 'required|string|max:255',
            'short_name'      => 'required|string|max:255',
            'operator'        => ['nullable', 'string', Rule::in(['*', '/'])],
            'operation_value' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'operator.in' => 'Phép tính quy đổi chỉ được là * (nhân) hoặc / (chia).',
            'operation_value.numeric' => 'Hệ số quy đổi phải là số.',
            'operation_value.gt' => 'Hệ số quy đổi phải lớn hơn 0.',
        ];
    }
}
