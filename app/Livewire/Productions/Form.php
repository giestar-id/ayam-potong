<?php

namespace App\Livewire\Productions;

use App\Services\ProductionService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Form extends Component
{
    public string $batch_number = '';

    public string $production_date = '';

    public string $live_weight_kg = '';

    public string $total_cost = '';

    public string $buy_price_per_kg = '';

    public string $average_weight_per_bird = '';

    public string $carryover_bird_count = '';

    public string $notes = '';

    public function mount(ProductionService $productionService): void
    {
        $this->production_date = now()->toDateString();
        $this->batch_number = '';
    }

    public function getDefaultBatchNameProperty(): string
    {
        return app(ProductionService::class)->generateBatchNumber($this->production_date ?: now()->toDateString());
    }

    public function updatedTotalCost(): void
    {
        $this->calculateBuyPricePerKg();
    }

    public function updatedLiveWeightKg(): void
    {
        $this->calculateBuyPricePerKg();
    }

    protected function calculateBuyPricePerKg(): void
    {
        $weight = (float) $this->live_weight_kg;
        $total = (float) $this->total_cost;

        if ($weight > 0 && $total > 0) {
            $this->buy_price_per_kg = (string) round($total / $weight, 2);
        } else {
            $this->buy_price_per_kg = '';
        }
    }

    public function getCalculatedBuyPricePerKgProperty(): float
    {
        $weight = (float) $this->live_weight_kg;
        $total = (float) $this->total_cost;

        if ($weight > 0 && $total > 0) {
            return round($total / $weight, 2);
        }

        return 0.0;
    }

    public function getEstimatedCostProperty(): float
    {
        return (float) $this->total_cost;
    }

    public function getCarryoverWeightKgProperty(): float
    {
        $avg = (float) $this->average_weight_per_bird;
        $birds = max(0, (int) $this->carryover_bird_count);

        return ($avg > 0 && $birds > 0) ? round($birds * $avg, 2) : 0.0;
    }

    public function getCarryoverCostProperty(): float
    {
        $carryW = $this->carryoverWeightKg;
        $price = $this->calculatedBuyPricePerKg;

        return ($carryW > 0 && $price > 0) ? round($carryW * $price, 2) : 0.0;
    }

    public function getTotalCombinedWeightKgProperty(): float
    {
        return round((float) $this->live_weight_kg + $this->carryoverWeightKg, 2);
    }

    public function getTotalCombinedCostProperty(): float
    {
        return round((float) $this->total_cost + $this->carryoverCost, 2);
    }

    public function save(ProductionService $productionService): mixed
    {
        $this->validate([
            'batch_number' => 'nullable|string|max:100',
            'production_date' => 'required|date',
            'live_weight_kg' => 'required|numeric|gt:0',
            'total_cost' => 'required|numeric|gt:0',
            'average_weight_per_bird' => 'nullable|numeric|gt:0',
            'carryover_bird_count' => 'nullable|integer|min:0',
            'notes' => 'nullable|string',
        ], [
            'production_date.required' => 'Tanggal produksi wajib diisi.',
            'production_date.date' => 'Format tanggal produksi tidak valid.',
            'live_weight_kg.required' => 'Jumlah kilo ayam wajib diisi.',
            'live_weight_kg.gt' => 'Jumlah kilo ayam harus lebih besar dari 0 kg.',
            'total_cost.required' => 'Total modal pembelian ayam wajib diisi.',
            'total_cost.gt' => 'Total modal pembelian ayam harus lebih besar dari Rp 0.',
            'average_weight_per_bird.gt' => 'Berat rata-rata per ekor harus lebih besar dari 0 kg.',
            'carryover_bird_count.integer' => 'Sisa ayam kemarin harus berupa angka bulat ekor.',
            'carryover_bird_count.min' => 'Sisa ayam kemarin tidak boleh negatif.',
        ]);

        $weight = (float) $this->live_weight_kg;
        $total = (float) $this->total_cost;
        $pricePerKg = round($total / $weight, 2);
        $avgWeight = (float) $this->average_weight_per_bird > 0 ? (float) $this->average_weight_per_bird : null;
        $carryoverBirds = max(0, (int) ($this->carryover_bird_count ?: 0));

        $customBatchNumber = trim($this->batch_number) !== '' ? trim($this->batch_number) : null;

        try {
            $batch = $productionService->createBatch([
                'batch_number' => $customBatchNumber,
                'production_date' => $this->production_date,
                'live_weight_kg' => $weight,
                'buy_price_per_kg' => $pricePerKg,
                'average_weight_per_bird' => $avgWeight,
                'carryover_bird_count' => $carryoverBirds,
                'raw_material_cost' => $total,
                'notes' => $this->notes ?: null,
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->addError('batch_number', $e->getMessage());
            session()->flash('error', $e->getMessage());

            return null;
        }

        session()->flash('success', "Batch produksi {$batch->batch_number} berhasil dibuat ({$batch->live_weight_kg} kg @ Rp ".number_format($batch->buy_price_per_kg, 0, ',', '.').'/kg).');

        return redirect()->route('productions.show', $batch->id);
    }

    public function render(): View
    {
        return view('livewire.productions.form');
    }
}
