<?php

namespace App\Services;

use App\Models\CashFlow;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionOutput;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProductionService
{
    public function generateBatchNumber(?string $date = null): string
    {
        $d = $date ? Carbon::parse($date) : now();
        $dayNames = [
            'Sunday' => 'Minggu',
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
        ];
        $dayName = $dayNames[$d->format('l')] ?? $d->format('l');
        $dateFormatted = $d->format('Y-m-d');
        $baseName = "{$dayName}, {$dateFormatted}";

        if (ProductionBatch::where('batch_number', $baseName)->exists()) {
            $count = ProductionBatch::where('batch_number', 'like', "{$baseName}%")->count() + 1;

            return "{$baseName} #{$count}";
        }

        return $baseName;
    }

    public function createBatch(array $data): ProductionBatch
    {
        $boughtWeight = (float) ($data['live_weight_kg'] ?? 0);
        if ($boughtWeight <= 0) {
            throw new InvalidArgumentException('Berat ayam hidup harus lebih besar dari 0 kg.');
        }

        $buyPrice = (float) ($data['buy_price_per_kg'] ?? 0);
        $boughtCost = (float) ($data['raw_material_cost'] ?? 0);

        // Harga beli per kg dihitung murni dari pembelian ayam hari itu (di luar sisa kemarin)
        if ($buyPrice > 0 && $boughtCost <= 0) {
            $boughtCost = round($boughtWeight * $buyPrice, 2);
        } elseif ($boughtCost > 0 && $buyPrice <= 0) {
            $buyPrice = round($boughtCost / $boughtWeight, 2);
        }

        $avgWeight = isset($data['average_weight_per_bird']) && (float) $data['average_weight_per_bird'] > 0
            ? (float) $data['average_weight_per_bird']
            : null;
        $carryoverBirds = max(0, (int) ($data['carryover_bird_count'] ?? 0));

        // Konversi sisa kemarin (ekor) ke kg & modal hanya jika berat rata-rata per ekor diisi
        $carryoverWeight = 0.0;
        $carryoverCost = 0.0;
        if ($avgWeight !== null && $avgWeight > 0 && $carryoverBirds > 0) {
            $carryoverWeight = round($carryoverBirds * $avgWeight, 2);
            $carryoverCost = $buyPrice > 0 ? round($carryoverWeight * $buyPrice, 2) : 0.0;
        }

        $totalLiveWeight = round($boughtWeight + $carryoverWeight, 2);
        $totalRawCost = round($boughtCost + $carryoverCost, 2);

        $remainingWeight = (float) ($data['remaining_weight_kg'] ?? 0);
        $date = ! empty($data['production_date'])
            ? Carbon::parse($data['production_date'])->toDateString()
            : now()->toDateString();

        $existingSameDay = ProductionBatch::whereDate('production_date', $date)->first();
        if ($existingSameDay) {
            throw new InvalidArgumentException(
                "Batch untuk tanggal {$date} sudah ada ({$existingSameDay->batch_number}). Dalam satu hari hanya diperbolehkan membuat 1 batch produksi."
            );
        }

        $rawBatchNumber = ! empty($data['batch_number']) ? trim($data['batch_number']) : null;
        $batchNumber = $rawBatchNumber ?: $this->generateBatchNumber($date);

        if (ProductionBatch::where('batch_number', $batchNumber)->exists()) {
            $count = ProductionBatch::where('batch_number', 'like', "{$batchNumber}%")->count() + 1;
            $batchNumber = "{$batchNumber} #{$count}";
        }

        $batch = DB::transaction(function () use (
            $batchNumber,
            $date,
            $totalLiveWeight,
            $buyPrice,
            $avgWeight,
            $carryoverBirds,
            $carryoverWeight,
            $carryoverCost,
            $data,
            $remainingWeight,
            $totalRawCost
        ) {
            $batch = ProductionBatch::create([
                'batch_number' => $batchNumber,
                'production_date' => $date,
                'status' => 'active',
                'live_weight_kg' => $totalLiveWeight,
                'buy_price_per_kg' => $buyPrice,
                'average_weight_per_bird' => $avgWeight,
                'remaining_weight_kg' => $remainingWeight,
                'live_bird_count' => $data['live_bird_count'] ?? null,
                'carryover_bird_count' => $carryoverBirds,
                'carryover_weight_kg' => $carryoverWeight,
                'carryover_cost' => $carryoverCost,
                'raw_material_cost' => $totalRawCost,
                'additional_cost' => $data['additional_cost'] ?? 0,
                'notes' => $data['notes'] ?? null,
            ]);

            // Sinkronisasi modal/pengeluaran kas batch hari ini (total modal dikurangi sisa ayam hidup)
            $this->syncBatchCashFlow($batch);

            return $batch;
        });

        $this->invalidateCache();

        return $batch;
    }

    public function updateBatch(ProductionBatch $batch, array $data): ProductionBatch
    {
        $liveWeight = (float) ($data['live_weight_kg'] ?? $batch->live_weight_kg);
        if ($liveWeight <= 0) {
            throw new InvalidArgumentException('Berat ayam hidup harus lebih besar dari 0 kg.');
        }

        $buyPrice = isset($data['buy_price_per_kg']) ? (float) $data['buy_price_per_kg'] : 0.0;
        $rawCost = isset($data['raw_material_cost']) ? (float) $data['raw_material_cost'] : (float) $batch->raw_material_cost;

        if ($rawCost > 0 && $buyPrice <= 0) {
            $buyPrice = round($rawCost / $liveWeight, 2);
        } elseif ($buyPrice > 0 && $rawCost <= 0) {
            $rawCost = round($liveWeight * $buyPrice, 2);
        } elseif ($rawCost > 0) {
            $buyPrice = round($rawCost / $liveWeight, 2);
        }

        $date = ! empty($data['production_date'])
            ? Carbon::parse($data['production_date'])->toDateString()
            : ($batch->production_date ? $batch->production_date->toDateString() : now()->toDateString());

        $existingSameDay = ProductionBatch::whereDate('production_date', $date)
            ->where('id', '!=', $batch->id)
            ->first();
        if ($existingSameDay) {
            throw new InvalidArgumentException(
                "Batch untuk tanggal {$date} sudah ada ({$existingSameDay->batch_number}). Dalam satu hari hanya diperbolehkan membuat 1 batch produksi."
            );
        }

        $rawBatchNumber = array_key_exists('batch_number', $data) && trim((string) $data['batch_number']) !== ''
            ? trim((string) $data['batch_number'])
            : null;
        $batchNumber = $rawBatchNumber ?: $this->generateBatchNumber($date);

        if (ProductionBatch::where('batch_number', $batchNumber)->where('id', '!=', $batch->id)->exists()) {
            $count = ProductionBatch::where('batch_number', 'like', "{$batchNumber}%")->where('id', '!=', $batch->id)->count() + 1;
            $batchNumber = "{$batchNumber} #{$count}";
        }

        $avgWeight = array_key_exists('average_weight_per_bird', $data)
            ? ((float) $data['average_weight_per_bird'] > 0 ? (float) $data['average_weight_per_bird'] : null)
            : $batch->average_weight_per_bird;

        $remBirds = (int) ($batch->remaining_bird_count ?? 0);
        $deadBirds = (int) ($batch->dead_bird_count ?? 0);
        $remWeight = (float) ($batch->remaining_weight_kg ?? 0.0);
        $deadWeight = (float) ($batch->dead_weight_kg ?? 0.0);

        if ($avgWeight !== null && $avgWeight > 0) {
            if ($remBirds > 0) {
                $remWeight = round($remBirds * $avgWeight, 2);
            }
            if ($deadBirds > 0) {
                $deadWeight = round($deadBirds * $avgWeight, 2);
            }
        }
        $deadCost = ($buyPrice > 0 && $deadWeight > 0) ? round($deadWeight * $buyPrice, 2) : 0.0;

        $updated = DB::transaction(function () use ($batch, $batchNumber, $date, $liveWeight, $buyPrice, $avgWeight, $rawCost, $remWeight, $deadWeight, $deadCost, $data) {
            $batch->update([
                'batch_number' => $batchNumber,
                'production_date' => $date,
                'live_weight_kg' => $liveWeight,
                'buy_price_per_kg' => $buyPrice,
                'average_weight_per_bird' => $avgWeight,
                'raw_material_cost' => $rawCost,
                'remaining_weight_kg' => $remWeight,
                'dead_weight_kg' => $deadWeight,
                'dead_cost' => $deadCost,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $batch->notes,
            ]);

            $this->syncBatchCashFlow($batch->fresh());

            $summary = $batch->fresh()->getPosSummary();
            $batch->update(['shrinkage_kg' => $summary['shrinkage_kg']]);

            return $batch->fresh('outputs.product');
        });

        $this->invalidateCache();

        return $updated;
    }

    public function updateRemaining(
        ProductionBatch $batch,
        ?float $remainingWeight = null,
        ?int $remainingBirds = null,
        ?int $deadBirds = null,
        ?float $deadWeight = null
    ): ProductionBatch {
        $avgWeight = $batch->average_weight_per_bird;
        $buyPrice = $batch->effective_buy_price_per_kg;

        if ($avgWeight !== null && $avgWeight > 0) {
            if ($remainingBirds !== null) {
                $remainingBirds = max(0, $remainingBirds);
                $remainingWeight = $remainingWeight !== null ? max(0.0, round($remainingWeight, 2)) : round($remainingBirds * $avgWeight, 2);
            } elseif ($remainingWeight !== null) {
                $remainingWeight = max(0.0, round($remainingWeight, 2));
                $remainingBirds = (int) round($remainingWeight / $avgWeight);
            } else {
                $remainingBirds = $batch->remaining_bird_count ?? 0;
                $remainingWeight = (float) ($batch->remaining_weight_kg ?? 0.0);
            }

            if ($deadBirds !== null) {
                $deadBirds = max(0, $deadBirds);
                $deadWeight = $deadWeight !== null ? max(0.0, round($deadWeight, 2)) : round($deadBirds * $avgWeight, 2);
            } elseif ($deadWeight !== null) {
                $deadWeight = max(0.0, round($deadWeight, 2));
                $deadBirds = (int) round($deadWeight / $avgWeight);
            } else {
                $deadBirds = $batch->dead_bird_count ?? 0;
                $deadWeight = (float) ($batch->dead_weight_kg ?? 0.0);
            }

            $deadCost = ($buyPrice > 0 && $deadWeight > 0) ? round($deadWeight * $buyPrice, 2) : 0.0;
        } else {
            // Owner did not input average weight per bird
            if ($remainingBirds !== null) {
                $remainingBirds = max(0, $remainingBirds);
                $remainingWeight = $remainingWeight !== null ? max(0.0, round($remainingWeight, 2)) : (float) ($batch->remaining_weight_kg ?? 0.0);
            } elseif ($remainingWeight !== null) {
                $remainingWeight = max(0.0, round($remainingWeight, 2));
                $remainingBirds = $batch->remaining_bird_count ?? 0;
            } else {
                $remainingBirds = $batch->remaining_bird_count ?? 0;
                $remainingWeight = (float) ($batch->remaining_weight_kg ?? 0.0);
            }

            if ($deadBirds !== null) {
                $deadBirds = max(0, $deadBirds);
                $deadWeight = $deadWeight !== null ? max(0.0, round($deadWeight, 2)) : (float) ($batch->dead_weight_kg ?? 0.0);
            } elseif ($deadWeight !== null) {
                $deadWeight = max(0.0, round($deadWeight, 2));
                $deadBirds = $batch->dead_bird_count ?? 0;
            } else {
                $deadBirds = $batch->dead_bird_count ?? 0;
                $deadWeight = (float) ($batch->dead_weight_kg ?? 0.0);
            }

            $deadCost = ($buyPrice > 0 && $deadWeight > 0) ? round($deadWeight * $buyPrice, 2) : 0.0;
        }

        $batch->update([
            'remaining_bird_count' => $remainingBirds,
            'remaining_weight_kg' => $remainingWeight,
            'dead_bird_count' => $deadBirds,
            'dead_weight_kg' => $deadWeight,
            'dead_cost' => $deadCost,
        ]);

        // Kurangi modal/pengeluaran kas hari ini sebesar nilai sisa ayam hidup
        $freshBatch = $batch->fresh();
        $this->syncBatchCashFlow($freshBatch);

        // Perbarui nilai penyusutan tersimpan (berat awal - (sisa + mati) - terjual POS)
        $summary = $freshBatch->getPosSummary();
        $batch->update(['shrinkage_kg' => $summary['shrinkage_kg']]);

        $this->invalidateCache();

        return $batch->fresh();
    }

    /**
     * Sinkronisasi catatan Pengeluaran Kas batch:
     * Modal hari ini = Total Modal Batch (Beli Baru + Carryover Kemarin) - Nilai Sisa Ayam Hidup.
     * Sehingga saat sisa ayam hidup diinput, modal/pengeluaran hari itu langsung berkurang,
     * dan nilai sisa tersebut otomatis menjadi beban modal di batch keesokan harinya.
     */
    protected function syncBatchCashFlow(ProductionBatch $batch): void
    {
        $date = $batch->production_date ? $batch->production_date->toDateString() : now()->toDateString();
        $rawCost = (float) ($batch->raw_material_cost ?? 0.0);
        $remainingCost = (float) ($batch->remaining_cost ?? 0.0);
        $netExpenseAmount = max(0.0, round($rawCost - $remainingCost, 2));

        $liveWeight = (float) ($batch->live_weight_kg ?? 0.0);
        $remWeight = (float) ($batch->remaining_weight_kg ?? 0.0);
        $effectiveWeight = max(0.0, round($liveWeight - $remWeight, 2));

        $desc = "Bahan baku ayam hidup: Batch {$batch->batch_number} ({$effectiveWeight} kg)";
        if ($remWeight > 0) {
            $desc .= " • sisa {$remWeight} kg";
        }

        $cashFlow = CashFlow::where('reference_type', ProductionBatch::class)
            ->where('reference_id', $batch->id)
            ->where('category', 'production_cost')
            ->where('description', 'like', 'Bahan baku ayam hidup:%')
            ->first();

        if ($netExpenseAmount > 0) {
            if ($cashFlow) {
                $cashFlow->update([
                    'transaction_date' => $date,
                    'amount' => $netExpenseAmount,
                    'description' => $desc,
                ]);
            } else {
                CashFlow::create([
                    'type' => 'expense',
                    'category' => 'production_cost',
                    'reference_type' => ProductionBatch::class,
                    'reference_id' => $batch->id,
                    'transaction_date' => $date,
                    'amount' => $netExpenseAmount,
                    'description' => $desc,
                ]);
            }
        } elseif ($cashFlow) {
            $cashFlow->delete();
        }
    }

    public function updateStage(ProductionBatch $batch, array $data): ProductionBatch
    {
        if ($batch->status !== 'active') {
            throw new InvalidArgumentException('Batch yang sudah selesai atau dibatalkan tidak dapat diubah.');
        }

        $batch->update([
            'additional_cost' => $data['additional_cost'] ?? $batch->additional_cost,
            'notes' => $data['notes'] ?? $batch->notes,
        ]);

        $this->invalidateCache();

        return $batch;
    }

    /**
     * Selesaikan batch produksi ayam potong (PRD 2.1, 2.2, 2.3, 3.2)
     * Output breakdown: array of ['product_id' => int, 'output_qty' => float]
     */
    public function completeBatch(ProductionBatch $batch, array $outputs): ProductionBatch
    {
        if ($batch->status !== 'active') {
            throw new InvalidArgumentException('Hanya batch berstatus aktif yang dapat diselesaikan.');
        }

        if (empty($outputs)) {
            throw new InvalidArgumentException('Rincian hasil timbangan potongan tidak boleh kosong.');
        }

        return DB::transaction(function () use ($batch, $outputs) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            $totalOutputWeight = 0.0;
            foreach ($outputs as $item) {
                $qty = (float) ($item['output_qty'] ?? 0);
                if ($qty <= 0) {
                    throw new InvalidArgumentException('Setiap hasil timbangan harus memiliki kuantitas > 0.');
                }
                $totalOutputWeight += $qty;
            }

            $liveWeight = (float) $batch->live_weight_kg;
            $shrinkageKg = max(0.0, round($liveWeight - $totalOutputWeight, 2));

            // PRD 2.2 Rumus HPP Produksi per Kg
            $totalBatchCost = (float) $batch->raw_material_cost + (float) $batch->additional_cost;
            $batchHppPerKg = $totalOutputWeight > 0 ? round($totalBatchCost / $totalOutputWeight, 2) : 0.0;

            // Update masing-masing produk ke stok & hitung modal rata-rata baru (PRD 2.3)
            foreach ($outputs as $item) {
                $productId = $item['product_id'];
                $outputQty = (float) $item['output_qty'];

                $product = Product::lockForUpdate()->findOrFail($productId);
                $currentStock = (float) $product->stock;
                $currentHpp = (float) $product->average_cost;

                $newStock = $currentStock + $outputQty;
                $incomingTotalCost = $outputQty * $batchHppPerKg;

                // Moving Weighted Average Cost
                if ($newStock > 0 && $currentStock > 0) {
                    $newHpp = round((($currentStock * $currentHpp) + $incomingTotalCost) / $newStock, 2);
                } else {
                    $newHpp = $batchHppPerKg;
                }

                $product->stock = $newStock;
                $product->average_cost = $newHpp;
                $product->save();

                ProductionOutput::create([
                    'production_batch_id' => $batch->id,
                    'product_id' => $productId,
                    'output_qty' => $outputQty,
                    'allocated_cost_per_unit' => $batchHppPerKg,
                ]);
            }

            // Selesaikan batch
            $batch->total_output_weight_kg = $totalOutputWeight;
            $batch->shrinkage_kg = $shrinkageKg;
            $batch->status = 'completed';
            $batch->save();

            // PRD 3.2 Sinkronisasi Otomatis ke Pengeluaran (CashFlow) tanpa duplikasi
            $date = $batch->production_date ? $batch->production_date->toDateString() : now()->toDateString();

            if ((float) $batch->raw_material_cost > 0) {
                $rawCostAlreadyRecorded = CashFlow::where('reference_type', ProductionBatch::class)
                    ->where('reference_id', $batch->id)
                    ->where('category', 'production_cost')
                    ->where('amount', $batch->raw_material_cost)
                    ->exists();

                if (! $rawCostAlreadyRecorded) {
                    CashFlow::create([
                        'type' => 'expense',
                        'category' => 'production_cost',
                        'reference_type' => ProductionBatch::class,
                        'reference_id' => $batch->id,
                        'transaction_date' => $date,
                        'amount' => $batch->raw_material_cost,
                        'description' => "Bahan baku ayam hidup: Batch {$batch->batch_number} ({$batch->live_weight_kg} kg)",
                    ]);
                }
            }

            if ((float) $batch->additional_cost > 0) {
                $addCostAlreadyRecorded = CashFlow::where('reference_type', ProductionBatch::class)
                    ->where('reference_id', $batch->id)
                    ->where('category', 'production_cost')
                    ->where('description', "Biaya operasional produksi: Batch {$batch->batch_number}")
                    ->exists();

                if (! $addCostAlreadyRecorded) {
                    CashFlow::create([
                        'type' => 'expense',
                        'category' => 'production_cost',
                        'reference_type' => ProductionBatch::class,
                        'reference_id' => $batch->id,
                        'transaction_date' => $date,
                        'amount' => $batch->additional_cost,
                        'description' => "Biaya operasional produksi: Batch {$batch->batch_number}",
                    ]);
                }
            }

            $this->invalidateCache();

            return $batch->fresh('outputs.product');
        });
    }

    public function deleteBatch(ProductionBatch $batch): bool
    {
        return DB::transaction(function () use ($batch) {
            CashFlow::where('reference_type', ProductionBatch::class)
                ->where('reference_id', $batch->id)
                ->delete();

            $batch->outputs()->delete();
            $deleted = $batch->delete();
            $this->invalidateCache();

            return (bool) $deleted;
        });
    }

    public function invalidateCache(): void
    {
        Cache::forget('products_catalog_active');
        Cache::forget('dashboard_metrics_'.now()->toDateString());
    }
}
