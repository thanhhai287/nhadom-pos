<?php

namespace App\Http\Livewire\Reports;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Entities\Purchase;

class PurchasesReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $suppliers;
    public $start_date;
    public $end_date;
    public $supplier_id = '';
    public $purchase_status = '';
    public $payment_status = '';

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date' => 'required|date|after_or_equal:start_date',
    ];

    public function mount($suppliers = null): void
    {
        $this->suppliers = $suppliers ?? collect();
        $this->start_date = now()->startOfMonth()->format('Y-m-d');
        $this->end_date = now()->endOfMonth()->format('Y-m-d');
    }

    public function render()
    {
        $purchases = Purchase::query()
            ->whereDate('date', '>=', $this->start_date)
            ->whereDate('date', '<=', $this->end_date)
            ->when($this->supplier_id, fn ($query) => $query->where('supplier_id', $this->supplier_id))
            ->when($this->purchase_status, fn ($query) => $query->where('status', $this->purchase_status))
            ->when($this->payment_status, fn ($query) => $query->where('payment_status', $this->payment_status))
            ->orderBy('date', 'desc')
            ->paginate(10);

        return view('livewire.reports.purchases-report', [
            'purchases' => $purchases,
        ]);
    }

    public function generateReport(): void
    {
        $this->validate();
        $this->resetPage();
    }
}
