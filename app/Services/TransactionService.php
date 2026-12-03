<?php

namespace App\Services;

use App\Models\CashFlow;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransactionService
{
    public function generateInvoiceNumber(?string $transactionDate = null): string
    {
        $dateObj = $transactionDate ? Carbon::parse($transactionDate) : now();
        $dateStr = $dateObj->format('Ymd');
        $prefix = 'INV-'.$dateStr.'-';

        $seq = Sale::where('invoice_number', 'like', $prefix.'%')->count() + 1;
        $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (Sale::where('invoice_number', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Aturan pembulatan ke ribuan terdekat:
     * - Ratusan < 500 (misal: 32.100, 32.300) dibulatkan ke bawah menjadi 32.000
     * - Ratusan >= 500 (misal: 32.500, 32.800) dibulatkan ke atas menjadi 33.000
     * - Minimal 1.000 jika nominal > 0 agar barang tidak gratis (Rp 0)
     */
    public static function roundToNearestThousand(float $amount): float
    {
        if ($amount <= 0) {
            return 0.0;
        }

        $rounded = round($amount, -3);

        return $rounded <= 0 ? 1000.0 : (float) $rounded;
    }

    /**
     * Checkout Transaksi Kasir POS (PRD 3.4 & 1.2 ACID / Locking)
     */
    public function createSale(array $data, ?User $user = null): Sale
    {
        if (empty($data['items'])) {
            throw new InvalidArgumentException('Keranjang belanja tidak boleh kosong.');
        }

        return DB::transaction(function () use ($data, $user) {
            $transactionDate = $data['transaction_date'] ?? now()->toDateString();
            $invoiceNumber = $data['invoice_number'] ?? $this->generateInvoiceNumber($transactionDate);
            $customerId = $data['customer_id'] ?? null;
            $customer = $customerId ? Customer::find($customerId) : null;

            // 1. Validasi stok dengan Pessimistic Locking
            $lineItems = [];
            $subtotal = 0.0;

            foreach ($data['items'] as $item) {
                $productId = $item['product_id'];
                $requestedQty = (float) $item['quantity'];

                if ($requestedQty <= 0) {
                    throw new InvalidArgumentException('Kuantitas produk harus lebih besar dari 0.');
                }

                $product = Product::lockForUpdate()->findOrFail($productId);

                if ((float) $product->stock < $requestedQty) {
                    throw new InvalidArgumentException(
                        "Stok {$product->name} tidak mencukupi (tersedia: {$product->stock} {$product->unit}, diminta: {$requestedQty} {$product->unit})."
                    );
                }

                $unitPrice = isset($item['unit_price']) && (float) $item['unit_price'] >= 0
                    ? (float) $item['unit_price']
                    : (float) $product->selling_price;

                $lineSubtotal = round($requestedQty * $unitPrice);
                $subtotal += $lineSubtotal;

                $lineItems[] = [
                    'product' => $product,
                    'quantity' => $requestedQty,
                    'unit' => $item['unit'] ?? $product->unit,
                    'unit_price' => $unitPrice,
                    'cost_price_at_sale' => (float) $product->average_cost,
                    'subtotal' => $lineSubtotal,
                    'notes' => $item['notes'] ?? null,
                ];
            }

            // 2. Kalkulasi Diskon Otomatis Pelanggan atau Diskon Manual (PRD 3.4)
            $discountType = $data['discount_type'] ?? null;
            $discountValue = (float) ($data['discount_value'] ?? 0);

            // Jika tidak ada diskon manual dan ada pelanggan dengan diskon default
            if ((! $discountType || $discountType === 'none') && $customer && $customer->discount_type !== 'none') {
                $discountType = $customer->discount_type;
                $discountValue = (float) $customer->discount_value;
            }

            $discountAmount = 0.0;
            if ($discountType === 'percent' && $discountValue > 0) {
                $cappedPercent = min(100.0, max(0.0, $discountValue));
                $discountAmount = min($subtotal, round($subtotal * ($cappedPercent / 100), 2));
            } elseif ($discountType === 'fixed' && $discountValue > 0) {
                $discountAmount = min($subtotal, round($discountValue, 2));
            }

            $roundingAdjustment = isset($data['rounding_adjustment']) ? (float) $data['rounding_adjustment'] : 0.0;
            $grandTotal = max(0.0, round($subtotal - $discountAmount + $roundingAdjustment));
            $paidAmount = max(0.0, (float) ($data['paid_amount'] ?? 0));

            // 3. Evaluasi Status Pembayaran (Lunas vs Piutang)
            $dueDate = $data['due_date'] ?? null;
            if ($paidAmount >= $grandTotal) {
                $paymentStatus = 'paid';
                $remainingDebt = 0.0;
            } else {
                // Kurang bayar = Piutang (Wajib pilih pelanggan & jatuh tempo)
                if (! $customerId) {
                    throw new InvalidArgumentException('Transaksi piutang wajib memilih pelanggan.');
                }
                if (! $dueDate) {
                    throw new InvalidArgumentException('Transaksi piutang wajib mengisi tanggal jatuh tempo.');
                }

                $remainingDebt = max(0.0, round($grandTotal - $paidAmount));
                $paymentStatus = $paidAmount > 0 ? 'partial' : 'unpaid';
            }

            // 4. Buat Record Penjualan
            $sale = Sale::create([
                'invoice_number' => $invoiceNumber,
                'customer_id' => $customerId,
                'user_id' => $user?->id ?? auth()->id(),
                'transaction_date' => $transactionDate,
                'subtotal' => $subtotal,
                'discount_type' => $discountType,
                'discount_amount' => $discountAmount,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'remaining_debt' => $remainingDebt,
                'payment_status' => $paymentStatus,
                'due_date' => $dueDate,
                'notes' => $data['notes'] ?? null,
            ]);

            // 5. Potong Stok & Buat Sale Items
            foreach ($lineItems as $item) {
                $product = $item['product'];
                $product->stock = (float) $product->stock - $item['quantity'];
                $product->save();

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'cost_price_at_sale' => $item['cost_price_at_sale'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['subtotal'],
                    'notes' => $item['notes'],
                ]);
            }

            // 6. Catat Kas Masuk (Pemasukan)
            $actualReceived = min($paidAmount, $grandTotal);
            if ($actualReceived > 0) {
                CashFlow::create([
                    'type' => 'income',
                    'category' => 'sales',
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'transaction_date' => $transactionDate,
                    'amount' => $actualReceived,
                    'description' => ($paymentStatus === 'paid' ? 'Penjualan tunai lunas nota ' : 'DP penjualan piutang nota ').$sale->invoice_number,
                ]);
            }

            $this->invalidateCache();

            return $sale->load(['items.product', 'customer', 'user']);
        });
    }

    /**
     * Catat Pembayaran / Pelunasan Piutang (PRD 3.5)
     */
    public function payDebt(
        Sale $sale,
        float $amount,
        ?string $notes = null,
        ?string $paymentDate = null
    ): DebtPayment {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal pembayaran piutang harus lebih besar dari 0.');
        }

        if ($sale->payment_status === 'paid' || (float) $sale->remaining_debt <= 0) {
            throw new InvalidArgumentException('Nota penjualan ini sudah berstatus lunas.');
        }

        if ($amount > (float) $sale->remaining_debt) {
            throw new InvalidArgumentException('Nominal pembayaran melebihi sisa piutang (Sisa: Rp '.number_format($sale->remaining_debt, 0, ',', '.').').');
        }

        return DB::transaction(function () use ($sale, $amount, $notes, $paymentDate) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);

            $date = $paymentDate ? date('Y-m-d', strtotime($paymentDate)) : now()->toDateString();

            $payment = DebtPayment::create([
                'sale_id' => $sale->id,
                'payment_date' => $date,
                'amount' => $amount,
                'notes' => $notes,
            ]);

            $newRemaining = max(0.0, round((float) $sale->remaining_debt - $amount, 2));
            $sale->remaining_debt = $newRemaining;
            $sale->paid_amount = (float) $sale->paid_amount + $amount;

            if ($newRemaining <= 0) {
                $sale->payment_status = 'paid';
            } else {
                $sale->payment_status = 'partial';
            }
            $sale->save();

            // PRD 3.5: Nominal pembayaran otomatis tercatat di menu Pemasukan
            CashFlow::create([
                'type' => 'income',
                'category' => 'debt_payment',
                'reference_type' => DebtPayment::class,
                'reference_id' => $payment->id,
                'transaction_date' => $date,
                'amount' => $amount,
                'description' => "Pelunasan/Cicilan piutang nota {$sale->invoice_number}".($sale->customer ? " ({$sale->customer->name})" : ''),
            ]);

            $this->invalidateCache();

            return $payment;
        });
    }

    public function deleteSale(Sale $sale): bool
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::with(['items', 'debtPayments'])->lockForUpdate()->findOrFail($sale->id);

            foreach ($sale->items as $item) {
                if ($item->product_id && (float) $item->quantity > 0) {
                    $product = Product::lockForUpdate()->find($item->product_id);
                    if ($product) {
                        $product->increment('stock', (float) $item->quantity);
                    }
                }
            }

            $debtPaymentIds = $sale->debtPayments->pluck('id')->all();
            if (! empty($debtPaymentIds)) {
                CashFlow::where('reference_type', DebtPayment::class)
                    ->whereIn('reference_id', $debtPaymentIds)
                    ->delete();
            }

            CashFlow::where('reference_type', Sale::class)
                ->where('reference_id', $sale->id)
                ->delete();

            $sale->debtPayments()->delete();
            $sale->items()->delete();
            $deleted = (bool) $sale->delete();

            $this->invalidateCache();

            return $deleted;
        });
    }

    public function invalidateCache(): void
    {
        Cache::flush();
    }
}
