<?php

namespace App\Http\Livewire\Reports;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class PaymentsReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $start_date;
    public $end_date;
    public $payments = 'sale';
    public $payment_method = '';

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date' => 'required|date|after_or_equal:start_date',
        'payments' => 'required|string',
    ];

    protected $query;

    public function mount(): void
    {
        $this->start_date = now()->startOfMonth()->format('Y-m-d');
        $this->end_date = now()->endOfMonth()->format('Y-m-d');
        $this->query = null;
    }

    public function render()
    {
        $this->getQuery();

        return view('livewire.reports.payments-report', [
            'information' => $this->query ? $this->query->orderBy('date', 'desc')
                ->when($this->start_date, fn ($query) => $query->whereDate('date', '>=', $this->start_date))
                ->when($this->end_date, fn ($query) => $query->whereDate('date', '<=', $this->end_date))
                ->when($this->payment_method, fn ($query) => $query->where('payment_method', $this->payment_method))
                ->paginate(10) : collect(),
        ]);
    }

    public function generateReport(): void
    {
        $this->validate();
        $this->resetPage();
    }

    public function updatedPayments(): void
    {
        $this->resetPage();
    }

    public function getQuery(): void
    {
        if ($this->payments === 'sale') {
            $this->query = SalePayment::query()->with('sale');
        } elseif ($this->payments === 'sale_return') {
            $this->query = SaleReturnPayment::query()->with('saleReturn');
        } elseif ($this->payments === 'purchase') {
            $this->query = PurchasePayment::query()->with('purchase');
        } elseif ($this->payments === 'purchase_return') {
            $this->query = PurchaseReturnPayment::query()->with('purchaseReturn');
        } else {
            $this->query = null;
        }
    }
}
