<?php

namespace Tests\Feature;

use App\Livewire\Sales\Index as SalesIndex;
use App\Models\CashFlow;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class ManualSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_manual_backdated_sale_via_api(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $product = Product::create([
            'sku' => 'AYM-MAN-01',
            'name' => 'Ayam Utuh Segar',
            'unit' => 'kg',
            'stock' => 20,
            'min_stock' => 5,
            'selling_price' => 35000,
            'average_cost' => 25000,
            'is_active' => true,
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/sales', [
            'transaction_date' => '2026-12-01',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2.5, 'unit_price' => 36000],
            ],
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'paid_amount' => 85000,
            'notes' => 'Nota susulan WA',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.grand_total', '85000.00');

        $product->refresh();
        $this->assertEquals(17.5, (float) $product->stock);

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertStringStartsWith('INV-20261201-', $sale->invoice_number);
        $this->assertEquals('paid', $sale->payment_status);

        $cash = CashFlow::where('reference_type', Sale::class)->where('reference_id', $sale->id)->first();
        $this->assertNotNull($cash);
        $this->assertEquals('2026-12-01', $cash->transaction_date->toDateString());
        $this->assertEquals(85000.0, (float) $cash->amount);
    }

    public function test_pegawai_cannot_create_manual_sale_via_api(): void
    {
        User::factory()->create(['role' => 'owner']);
        $pegawai = User::factory()->create(['role' => 'pegawai']);
        $product = Product::create([
            'sku' => 'AYM-MAN-02',
            'name' => 'Fillet Dada',
            'unit' => 'kg',
            'stock' => 10,
            'min_stock' => 2,
            'selling_price' => 48000,
            'average_cost' => 36000,
            'is_active' => true,
        ]);

        Sanctum::actingAs($pegawai);

        $response = $this->postJson('/api/v1/sales', [
            'transaction_date' => '2026-12-01',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'paid_amount' => 48000,
        ]);

        $response->assertForbidden();
        $this->assertEquals(0, Sale::count());
    }

    public function test_owner_can_create_manual_tempo_sale_via_livewire_and_pegawai_is_blocked(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $pegawai = User::factory()->create(['role' => 'pegawai']);
        $customer = Customer::create([
            'name' => 'Warung Mbak Sari',
            'phone' => '08123456789',
            'discount_type' => 'none',
            'discount_value' => 0,
        ]);
        $product = Product::create([
            'sku' => 'AYM-MAN-03',
            'name' => 'Paha Bawah',
            'unit' => 'kg',
            'stock' => 15,
            'min_stock' => 3,
            'selling_price' => 40000,
            'average_cost' => 30000,
            'is_active' => true,
        ]);

        // Pegawai cannot open manual sale modal
        $this->actingAs($pegawai);
        Livewire::test(SalesIndex::class)
            ->call('openManualSaleModal')
            ->assertSet('showManualSaleModal', false);

        // Owner can open and save manual tempo sale
        $this->actingAs($owner);
        Livewire::test(SalesIndex::class)
            ->call('openManualSaleModal')
            ->assertSet('showManualSaleModal', true)
            ->set('manualDate', '2026-12-02')
            ->set('manualCustomerId', (string) $customer->id)
            ->set('manualItems.0.product_id', (string) $product->id)
            ->set('manualItems.0.quantity', '3')
            ->set('manualItems.0.unit_price', '40000')
            ->set('manualPaymentMethod', 'tempo')
            ->set('manualPaidAmount', '50000')
            ->set('manualDueDate', '2026-12-09')
            ->call('saveManualSale')
            ->assertHasNoErrors()
            ->assertSet('showManualSaleModal', false);

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertEquals('partial', $sale->payment_status);
        $this->assertEquals(70000.0, (float) $sale->remaining_debt);
        $this->assertEquals(12.0, (float) $product->fresh()->stock);
    }
}
