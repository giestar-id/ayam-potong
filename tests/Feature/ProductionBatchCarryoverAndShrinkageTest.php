<?php

namespace Tests\Feature;

use App\Models\CashFlow;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\ProductionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionBatchCarryoverAndShrinkageTest extends TestCase
{
    use RefreshDatabase;

    public function test_carryover_adds_weight_and_cost_when_average_weight_is_given_and_cashflow_tracks_net_modal(): void
    {
        $service = app(ProductionService::class);

        $batch = $service->createBatch([
            'production_date' => '2026-11-30',
            'live_weight_kg' => 100,
            'raw_material_cost' => 2200000, // Rp 22.000/kg
            'average_weight_per_bird' => 1.8,
            'carryover_bird_count' => 10, // +18 kg, +Rp 396.000
        ]);

        $this->assertEquals(22000.0, (float) $batch->buy_price_per_kg);
        $this->assertEquals(10, (int) $batch->carryover_bird_count);
        $this->assertEquals(18.0, (float) $batch->carryover_weight_kg);
        $this->assertEquals(396000.0, (float) $batch->carryover_cost);
        $this->assertEquals(118.0, (float) $batch->live_weight_kg);
        $this->assertEquals(2596000.0, (float) $batch->raw_material_cost);

        // CashFlow hari itu mencatat modal penuh batch hari itu (beli baru + carryover)
        // karena modal sisa kemarin sudah dikurangi dari CashFlow hari kemarin.
        $cf = CashFlow::where('reference_id', $batch->id)->first();
        $this->assertNotNull($cf);
        $this->assertEquals(2596000.0, (float) $cf->amount);
    }

    public function test_carryover_does_not_convert_when_average_weight_is_omitted(): void
    {
        $service = app(ProductionService::class);

        $batch = $service->createBatch([
            'production_date' => '2026-12-01',
            'live_weight_kg' => 100,
            'raw_material_cost' => 2200000,
            'average_weight_per_bird' => null,
            'carryover_bird_count' => 10,
        ]);

        $this->assertEquals(100.0, (float) $batch->live_weight_kg);
        $this->assertEquals(2200000.0, (float) $batch->raw_material_cost);
        $this->assertEquals(0.0, (float) $batch->carryover_weight_kg);
        $this->assertEquals(0.0, (float) $batch->carryover_cost);
    }

    public function test_shrinkage_updates_to_initial_minus_remaining_plus_dead_minus_sold(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::create([
            'name' => 'Ayam Utuh',
            'unit' => 'kg',
            'stock' => 200,
            'min_stock' => 5,
            'average_cost' => 25000,
            'selling_price' => 35000,
            'is_active' => true,
        ]);

        $service = app(ProductionService::class);
        $batch = $service->createBatch([
            'production_date' => '2026-12-02',
            'live_weight_kg' => 100,
            'raw_material_cost' => 2200000,
            'average_weight_per_bird' => 2.0,
        ]);

        // Penjualan hari itu: 60 kg
        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-001',
            'user_id' => $owner->id,
            'transaction_date' => '2026-12-02',
            'subtotal' => 2100000,
            'discount_type' => 'none',
            'discount_amount' => 0,
            'grand_total' => 2100000,
            'paid_amount' => 2100000,
            'remaining_debt' => 0,
            'payment_status' => 'paid',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 60,
            'unit' => 'kg',
            'unit_price' => 35000,
            'subtotal' => 2100000,
        ]);

        // Input sisa 10 ekor (20 kg) + mati 2 ekor (4 kg) => disembelih = 100 - (20 + 4) = 76 kg
        // Penyusutan = 76 - 60 = 16 kg
        $updated = $service->updateRemaining($batch, null, 10, 2);
        $summary = $updated->getPosSummary();

        $this->assertEquals(20.0, (float) $updated->remaining_weight_kg);
        $this->assertEquals(4.0, (float) $updated->dead_weight_kg);
        $this->assertEquals(76.0, (float) $summary['used_weight_kg']);
        $this->assertEquals(16.0, (float) $summary['shrinkage_kg']);
        $this->assertEquals(16.0, (float) $updated->shrinkage_kg);

        // Saat sisa ayam hidup (20 kg @ Rp 22.000 = Rp 440.000) diinput,
        // modal/pengeluaran kas hari itu otomatis berkurang: Rp 2.200.000 - Rp 440.000 = Rp 1.760.000
        $cf = CashFlow::where('reference_id', $updated->id)->first();
        $this->assertNotNull($cf);
        $this->assertEquals(1760000.0, (float) $cf->amount);
    }
}
