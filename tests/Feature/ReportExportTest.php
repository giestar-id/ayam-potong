<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_export_dashboard_and_sales_as_excel_and_pdf(): void
    {
        $user = User::factory()->create(['role' => 'owner']);

        $dashExcel = $this->actingAs($user)->get(route('reports.dashboard.export', ['format' => 'xlsx']));
        $dashExcel->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', (string) $dashExcel->headers->get('content-type'));

        $dashPdf = $this->actingAs($user)->get(route('reports.dashboard.export', ['format' => 'pdf']));
        $dashPdf->assertStatus(200)->assertSee('RINGKASAN DASHBOARD');

        $salesExcel = $this->actingAs($user)->get(route('reports.sales.export', ['format' => 'xlsx']));
        $salesExcel->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', (string) $salesExcel->headers->get('content-type'));

        $salesPdf = $this->actingAs($user)->get(route('reports.sales.export', ['format' => 'pdf']));
        $salesPdf->assertStatus(200)->assertSee('RINGKASAN RIWAYAT PENJUALAN');
    }

    public function test_mobile_api_generates_valid_signed_export_links(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $pegawai = User::factory()->create(['role' => 'pegawai']);

        $this->actingAs($pegawai, 'sanctum')
            ->getJson('/api/v1/reports/export-link?type=sales&format=pdf')
            ->assertStatus(403);
        $this->actingAs($pegawai, 'web')
            ->get(route('reports.dashboard.export', ['format' => 'pdf']))
            ->assertStatus(403);

        $res = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/export-link?type=sales&format=xlsx');
        $res->assertStatus(200)->assertJson(['success' => true]);

        $signedUrl = $res->json('url');
        $this->assertNotEmpty($signedUrl);

        $download = $this->get($signedUrl);
        $download->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', (string) $download->headers->get('content-type'));
    }

    public function test_owner_can_export_cash_income_and_expense_as_pdf(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $incomePdf = $this->actingAs($owner)->get(route('reports.cash.export', ['direction' => 'Pemasukan']));
        $incomePdf->assertStatus(200)->assertSee('LAPORAN PEMASUKAN KAS');
        $this->assertStringContainsString('Laporan_Pemasukan_', (string) $incomePdf->headers->get('content-disposition'));

        $expensePdf = $this->actingAs($owner)->get(route('reports.cash.export', ['direction' => 'Pengeluaran']));
        $expensePdf->assertStatus(200)->assertSee('LAPORAN PENGELUARAN KAS');
        $this->assertStringContainsString('Laporan_Pengeluaran_', (string) $expensePdf->headers->get('content-disposition'));
    }
}
