<?php

namespace App\Http\Livewire\Reports;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\SalesReturn\Entities\SaleReturn;

class SalesReturnReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $customers;
    public $start_date;
    public $end_date;
    public $customer_id = '';
    public $sale_return_status = '';
    public $payment_status = '';

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date' => 'required|date|after_or_equal:start_date',
    ];

    public function mount($customers = null): void
    {
        $this->customers = $customers ?? collect();
        $this->start_date = now()->startOfMonth()->format('Y-m-d');
        $this->end_date = now()->endOfMonth()->format('Y-m-d');
    }

    public function render()
    {
        $sale_returns = SaleReturn::query()
            ->whereDate('date', '>=', $this->start_date)
            ->whereDate('date', '<=', $this->end_date)
            ->when($this->customer_id, fn ($query) => $query->where('customer_id', $this->customer_id))
            ->when($this->sale_return_status, fn ($query) => $query->where('status', $this->sale_return_status))
            ->when($this->payment_status, fn ($query) => $query->where('payment_status', $this->payment_status))
            ->orderBy('date', 'desc')
            ->paginate(10);

        return view('livewire.reports.sales-return-report', [
            'sale_returns' => $sale_returns,
        ]);
    }

    public function generateReport(): void
    {
        $this->validate();
        $this->resetPage();
    }
}
