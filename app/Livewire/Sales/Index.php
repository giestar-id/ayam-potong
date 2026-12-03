<?php

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\TransactionService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = ''; // 'paid', 'partial', 'unpaid'

    #[Url]
    public string $startDate = '';

    #[Url]
    public string $endDate = '';

    public int $perPage = 20;

    // Modal Pelunasan Piutang
    public ?int $selectedSaleId = null;

    public string $debtPayAmount = '';

    public string $debtPayNotes = '';

    // Modal Input Transaksi Penjualan Manual (Khusus Owner)
    public bool $showManualSaleModal = false;

    public string $manualDate = '';

    public string $manualCustomerId = '';

    /** @var array<int, array{product_id: string, quantity: string, unit_price: string}> */
    public array $manualItems = [];

    public string $manualDiscountType = 'none';

    public string $manualDiscountValue = '0';

    public string $manualPaymentMethod = 'cash'; // 'cash' | 'tempo'

    public string $manualPaidAmount = '0';

    public string $manualDueDate = '';

    public string $manualNotes = '';

    public function openManualSaleModal(): void
    {
        if (! auth()->user()?->isOwner()) {
            session()->flash('error', 'Hanya pemilik (Owner) yang dapat mencatat transaksi penjualan manual.');

            return;
        }

        $this->manualDate = now()->toDateString();
        $this->manualCustomerId = '';
        $this->manualItems = [
            ['product_id' => '', 'quantity' => '1', 'unit_price' => '0'],
        ];
        $this->manualDiscountType = 'none';
        $this->manualDiscountValue = '0';
        $this->manualPaymentMethod = 'cash';
        $this->manualPaidAmount = '0';
        $this->manualDueDate = now()->addDays(7)->toDateString();
        $this->manualNotes = '';
        $this->resetErrorBag();
        $this->showManualSaleModal = true;
    }

    public function closeManualSaleModal(): void
    {
        $this->showManualSaleModal = false;
        $this->resetErrorBag();
    }

    public function addManualItem(): void
    {
        $this->manualItems[] = ['product_id' => '', 'quantity' => '1', 'unit_price' => '0'];
    }

    public function removeManualItem(int $index): void
    {
        if (count($this->manualItems) <= 1) {
            return;
        }

        unset($this->manualItems[$index]);
        $this->manualItems = array_values($this->manualItems);
    }

    public function updatedManualItems(mixed $value, string $key): void
    {
        $parts = explode('.', $key);
        if (count($parts) === 2 && $parts[1] === 'product_id') {
            $index = (int) $parts[0];
            $product = Product::find($value);
            if ($product && isset($this->manualItems[$index])) {
                $this->manualItems[$index]['unit_price'] = (string) ((float) $product->selling_price);
            }
        }
    }

    public function updatedManualCustomerId(string $value): void
    {
        if ($value === '') {
            $this->manualDiscountType = 'none';
            $this->manualDiscountValue = '0';

            return;
        }

        $customer = Customer::find($value);
        if ($customer && $customer->discount_type && $customer->discount_type !== 'none') {
            $this->manualDiscountType = $customer->discount_type;
            $this->manualDiscountValue = (string) ((float) $customer->discount_value);
        }
    }

    /**
     * @return array{subtotal: float, discount_amount: float, grand_total: float}
     */
    public function getManualTotalsProperty(): array
    {
        $subtotal = 0.0;
        foreach ($this->manualItems as $item) {
            $qty = max(0.0, (float) ($item['quantity'] ?? 0));
            $price = max(0.0, (float) ($item['unit_price'] ?? 0));
            $subtotal += round($qty * $price);
        }

        $discVal = max(0.0, (float) ($this->manualDiscountValue ?: 0));
        $discountAmount = 0.0;
        if ($this->manualDiscountType === 'percent' && $discVal > 0) {
            $discountAmount = min($subtotal, round($subtotal * (min(100.0, $discVal) / 100), 2));
        } elseif ($this->manualDiscountType === 'fixed' && $discVal > 0) {
            $discountAmount = min($subtotal, round($discVal, 2));
        }

        $grandTotal = max(0.0, round($subtotal - $discountAmount));

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'grand_total' => $grandTotal,
        ];
    }

    public function saveManualSale(TransactionService $transactionService): void
    {
        if (! auth()->user()?->isOwner()) {
            session()->flash('error', 'Hanya pemilik (Owner) yang dapat mencatat transaksi penjualan manual.');
            $this->closeManualSaleModal();

            return;
        }

        $this->validate([
            'manualDate' => 'required|date',
            'manualCustomerId' => 'nullable|exists:customers,id',
            'manualItems' => 'required|array|min:1',
            'manualItems.*.product_id' => 'required|exists:products,id',
            'manualItems.*.quantity' => 'required|numeric|gt:0',
            'manualItems.*.unit_price' => 'required|numeric|min:0',
            'manualDiscountType' => 'required|in:none,percent,fixed',
            'manualDiscountValue' => 'nullable|numeric|min:0',
            'manualPaymentMethod' => 'required|in:cash,tempo',
            'manualPaidAmount' => 'nullable|numeric|min:0',
            'manualDueDate' => 'nullable|date',
            'manualNotes' => 'nullable|string|max:500',
        ], [
            'manualDate.required' => 'Tanggal transaksi wajib diisi.',
            'manualItems.min' => 'Minimal pilih 1 produk.',
            'manualItems.*.product_id.required' => 'Produk pada setiap baris wajib dipilih.',
            'manualItems.*.quantity.gt' => 'Qty/berat produk harus lebih dari 0.',
            'manualItems.*.unit_price.min' => 'Harga satuan tidak boleh negatif.',
        ]);

        if ($this->manualDiscountType === 'percent' && (float) $this->manualDiscountValue > 100) {
            $this->addError('manualDiscountValue', 'Diskon persen maksimal 100%.');

            return;
        }

        $totals = $this->manualTotals;

        if ($this->manualPaymentMethod === 'tempo') {
            if ($this->manualCustomerId === '') {
                $this->addError('manualCustomerId', 'Transaksi tempo/piutang wajib memilih pelanggan.');

                return;
            }
            if ($this->manualDueDate === '') {
                $this->addError('manualDueDate', 'Tanggal jatuh tempo wajib diisi untuk transaksi tempo.');

                return;
            }
            $paidAmount = max(0.0, (float) ($this->manualPaidAmount ?: 0));
            if ($paidAmount >= $totals['grand_total'] && $totals['grand_total'] > 0) {
                $this->addError('manualPaidAmount', 'Untuk tempo/piutang, DP harus lebih kecil dari total tagihan. Pilih Tunai jika lunas.');

                return;
            }
        } else {
            $paidAmount = $totals['grand_total'];
        }

        $formattedItems = [];
        foreach ($this->manualItems as $item) {
            $formattedItems[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => (float) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
            ];
        }

        try {
            $sale = $transactionService->createSale([
                'transaction_date' => $this->manualDate,
                'customer_id' => $this->manualCustomerId !== '' ? (int) $this->manualCustomerId : null,
                'items' => $formattedItems,
                'discount_type' => $this->manualDiscountType,
                'discount_value' => (float) ($this->manualDiscountValue ?: 0),
                'paid_amount' => $paidAmount,
                'due_date' => $this->manualPaymentMethod === 'tempo' ? $this->manualDueDate : null,
                'notes' => trim($this->manualNotes) !== '' ? trim($this->manualNotes) : 'Input manual Owner',
            ], auth()->user());

            session()->flash('success', "Transaksi manual {$sale->invoice_number} berhasil dicatat (stok & kas otomatis diperbarui).");
            $this->closeManualSaleModal();
        } catch (\Exception $e) {
            $this->addError('manualSaleGeneral', $e->getMessage());
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openDebtPayment(int $saleId): void
    {
        $sale = Sale::findOrFail($saleId);
        $this->selectedSaleId = $sale->id;
        $this->debtPayAmount = (string) $sale->remaining_debt;
        $this->debtPayNotes = '';
        $this->resetErrorBag();
    }

    public function closeDebtPayment(): void
    {
        $this->selectedSaleId = null;
    }

    public function saveDebtPayment(TransactionService $transactionService): void
    {
        $this->validate([
            'debtPayAmount' => 'required|numeric|gt:0',
            'debtPayNotes' => 'nullable|string',
        ], [
            'debtPayAmount.required' => 'Nominal pembayaran piutang wajib diisi.',
            'debtPayAmount.gt' => 'Nominal pembayaran harus lebih besar dari 0.',
        ]);

        $sale = Sale::findOrFail($this->selectedSaleId);

        try {
            $transactionService->payDebt(
                $sale,
                (float) $this->debtPayAmount,
                $this->debtPayNotes ?: null
            );

            session()->flash('success', "Pembayaran piutang nota {$sale->invoice_number} berhasil dicatat dan masuk ke Pemasukan kas.");
            $this->closeDebtPayment();
        } catch (\Exception $e) {
            $this->addError('debtPayAmount', $e->getMessage());
        }
    }

    public function deleteSale(int $saleId, TransactionService $transactionService): void
    {
        if (! auth()->user()?->isOwner()) {
            session()->flash('error', 'Hanya pemilik (Owner) yang memiliki hak akses untuk menghapus transaksi.');

            return;
        }

        $sale = Sale::findOrFail($saleId);
        $invoiceNumber = $sale->invoice_number;

        try {
            $transactionService->deleteSale($sale);
            session()->flash('success', "Transaksi nota {$invoiceNumber} berhasil dihapus. Stok produk dikembalikan dan kas diperbarui.");
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render(): View
    {
        $query = Sale::with(['customer', 'user', 'items.product', 'debtPayments']);

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('invoice_number', 'like', "%{$this->search}%")
                    ->orWhere('notes', 'like', "%{$this->search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$this->search}%"));
            });
        }

        if ($this->status !== '') {
            $query->where('payment_status', $this->status);
        }

        if ($this->startDate !== '' && $this->endDate !== '') {
            $query->whereBetween('transaction_date', [$this->startDate, $this->endDate]);
        }

        $sales = $query->latest('transaction_date')->latest('id')->paginate($this->perPage);

        // Kalkulasi Ringkasan Finansial Hari Ini
        $todayStr = now()->toDateString();
        $todaySales = Sale::whereDate('transaction_date', $todayStr)->get();
        $todayRevenue = (float) $todaySales->sum('grand_total');
        $todaySoldKg = (float) SaleItem::whereIn('sale_id', $todaySales->pluck('id'))
            ->where(function ($q) {
                $q->where('unit', 'kg')->orWhere('unit', 'KG')->orWhereNull('unit');
            })
            ->sum('quantity');

        $todayBatches = ProductionBatch::whereDate('production_date', $todayStr)->get();
        if ($todayBatches->isEmpty()) {
            $todayBatches = ProductionBatch::latest('production_date')->take(1)->get();
        }

        $usedBatchKg = 0.0;
        $usedBatchCost = 0.0;
        $remainingBatchKg = 0.0;
        $remainingBatchCost = 0.0;

        foreach ($todayBatches as $tb) {
            $usedBatchKg += $tb->used_weight_kg;
            $usedBatchCost += $tb->used_cost;
            $remainingBatchKg += (float) $tb->remaining_weight_kg;
            $remainingBatchCost += (float) ($tb->remaining_cost ?? 0);
        }

        $profitToday = round($todayRevenue - $usedBatchCost, 2);

        return view('livewire.sales.index', [
            'sales' => $sales,
            'activeProducts' => $this->showManualSaleModal
                ? Product::where('is_active', true)->orderBy('name')->get()
                : collect(),
            'allCustomers' => $this->showManualSaleModal
                ? Customer::orderBy('name')->get()
                : collect(),
            'manualTotals' => $this->showManualSaleModal ? $this->manualTotals : ['subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0],
            'totalSalesCount' => Sale::count(),
            'totalRevenue' => Sale::sum('grand_total'),
            'totalPaid' => Sale::sum('paid_amount'),
            'totalRemainingDebt' => (float) Sale::where('remaining_debt', '>', 0)->sum('remaining_debt'),
            'todayRevenue' => $todayRevenue,
            'todaySoldKg' => $todaySoldKg,
            'usedBatchKg' => $usedBatchKg,
            'usedBatchCost' => $usedBatchCost,
            'remainingBatchKg' => $remainingBatchKg,
            'remainingBatchCost' => $remainingBatchCost,
            'profitToday' => $profitToday,
        ]);
    }
}
