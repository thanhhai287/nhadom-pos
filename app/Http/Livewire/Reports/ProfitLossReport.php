<?php

namespace App\Http\Livewire\Reports;

use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Reports\Services\ReportService;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class ProfitLossReport extends Component
{
    public $start_date;
    public $end_date;
    public $total_sales = 0;
    public $sales_amount = 0;
    public $total_purchases = 0;
    public $purchases_amount = 0;
    public $total_sale_returns = 0;
    public $sale_returns_amount = 0;
    public $total_purchase_returns = 0;
    public $purchase_returns_amount = 0;
    public $expenses_amount = 0;
    public $profit_amount = 0;
    public $payments_received_amount = 0;
    public $payments_sent_amount = 0;
    public $payments_net_amount = 0;

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date' => 'required|date|after_or_equal:start_date',
    ];

    public function mount(): void
    {
        abort_if(Gate::denies('access_profit_loss_report') || Gate::denies('view_cost_and_profit'), 403);

        $this->start_date = now()->startOfMonth()->format('Y-m-d');
        $this->end_date = now()->endOfMonth()->format('Y-m-d');
    }

    public function render()
    {
        abort_if(Gate::denies('access_profit_loss_report') || Gate::denies('view_cost_and_profit'), 403);

        $this->setValues();

        return view('livewire.reports.profit-loss-report');
    }

    public function generateReport(): void
    {
        $this->validate();
    }

    public function setValues(): void
    {
        $pnl = app(ReportService::class)->profitLossReport([
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
        ]);
        $st = $pnl['statement'];

        $this->total_sales = $st['sales_count'];
        $this->sales_amount = $st['gross_sales_revenue'];
        $this->total_sale_returns = $st['returns_count'];
        $this->sale_returns_amount = $st['sales_returns'];
        $this->expenses_amount = $st['operating_expenses_total'];
        $this->profit_amount = $st['net_profit'];

        $this->total_purchases = Purchase::completed()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->count();

        $this->purchases_amount = (int) round(Purchase::completed()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('total_amount') / 100);

        $this->total_purchase_returns = PurchaseReturn::completed()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->count();

        $this->purchase_returns_amount = (int) round(PurchaseReturn::completed()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('total_amount') / 100);

        $this->payments_received_amount = $this->calculatePaymentsReceived();
        $this->payments_sent_amount = $this->calculatePaymentsSent();
        $this->payments_net_amount = $this->payments_received_amount - $this->payments_sent_amount;
    }

    public function calculatePaymentsReceived(): int
    {
        $salePayments = SalePayment::query()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('amount') / 100;

        $purchaseReturnPayments = PurchaseReturnPayment::query()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('amount') / 100;

        return (int) round($salePayments + $purchaseReturnPayments);
    }

    public function calculatePaymentsSent(): int
    {
        $purchasePayments = PurchasePayment::query()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('amount') / 100;

        $saleReturnPayments = SaleReturnPayment::query()
            ->when($this->start_date, fn ($q) => $q->whereDate('date', '>=', $this->start_date))
            ->when($this->end_date, fn ($q) => $q->whereDate('date', '<=', $this->end_date))
            ->sum('amount') / 100;

        return (int) round($purchasePayments + $saleReturnPayments + $this->expenses_amount);
    }
}
