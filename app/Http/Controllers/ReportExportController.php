<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Models\CashFlow;
use App\Models\Sale;
use App\Services\CashFlowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportExportController extends Controller
{
    public function __construct(
        protected CashFlowService $cashFlowService
    ) {}

    public function generateSignedLink(Request $request): JsonResponse
    {
        if (! $request->user()?->isOwner()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pemilik (Owner) yang memiliki hak akses untuk mengekspor laporan.',
            ], 403);
        }

        $validated = $request->validate([
            'type' => 'required|in:dashboard,sales,cash',
            'format' => 'required|in:xlsx,pdf',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'status' => 'nullable|string|max:20',
            'direction' => 'nullable|string|max:20',
            'category' => 'nullable|string|max:50',
            'search' => 'nullable|string|max:100',
        ]);

        $routeName = match ($validated['type']) {
            'dashboard' => 'reports.signed.dashboard',
            'cash' => 'reports.signed.cash',
            default => 'reports.signed.sales',
        };

        $params = array_filter([
            'format' => $validated['format'],
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'status' => $validated['status'] ?? null,
            'direction' => $validated['direction'] ?? null,
            'category' => $validated['category'] ?? null,
            'search' => $validated['search'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $url = URL::temporarySignedRoute($routeName, now()->addMinutes(10), $params);

        return response()->json([
            'success' => true,
            'url' => $url,
        ]);
    }

    public function exportDashboard(Request $request): BinaryFileResponse|Response
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));
        $startDate = $request->query('start_date') ?: now()->toDateString();
        $endDate = $request->query('end_date') ?: now()->toDateString();

        $biz = BusinessSetting::current();
        $data = $this->cashFlowService->getDashboardSummary($startDate, $endDate);

        if ($format === 'pdf') {
            $safeStore = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', trim($biz->business_name ?? 'Tion Broiler')), '_') ?: 'Tion_Broiler';
            $pdfName = ($startDate === $endDate)
                ? "Ringkasan_Dashboard_{$safeStore}_{$startDate}.pdf"
                : "Ringkasan_Dashboard_{$safeStore}_{$startDate}_sd_{$endDate}.pdf";

            return response()->view('reports.dashboard-pdf', [
                'biz' => $biz,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'summary' => $data['summary'],
                'chart' => $data['chart'],
                'topProducts' => $data['top_products'],
                'activeProductions' => $data['active_productions'],
                'generatedAt' => now()->translatedFormat('d F Y H:i'),
            ])->header('Content-Disposition', 'inline; filename="'.$pdfName.'"');
        }

        $fileName = "ringkasan-dashboard-{$startDate}-sd-{$endDate}.xlsx";
        $tempPath = tempnam(sys_get_temp_dir(), 'dash_xlsx_').'.xlsx';

        $writer = new Writer;
        $writer->openToFile($tempPath);

        $writer->addRow(Row::fromValues([$biz->business_name ?? 'Tion Broiler', 'Ringkasan Laporan Dashboard']));
        $writer->addRow(Row::fromValues(['Periode', "{$startDate} s/d {$endDate}"]));
        $writer->addRow(Row::fromValues(['Dicetak pada', now()->format('Y-m-d H:i')]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['RINGKASAN KEUANGAN', 'NOMINAL (Rp)']));
        $writer->addRow(Row::fromValues(['Total Pemasukan (Uang Masuk)', (float) ($data['summary']['total_income'] ?? 0)]));
        $writer->addRow(Row::fromValues(['Total Pengeluaran (Uang Keluar)', (float) ($data['summary']['total_expense'] ?? 0)]));
        $writer->addRow(Row::fromValues(['Arus Kas Bersih', (float) ($data['summary']['net_cash'] ?? 0)]));
        $writer->addRow(Row::fromValues(['Piutang Aktif (Sisa Bon)', (float) ($data['summary']['total_debt'] ?? 0)]));
        $writer->addRow(Row::fromValues(['Jumlah Transaksi', (int) ($data['summary']['sales_count'] ?? 0)]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['TREN ARUS KAS 7 HARI TERAKHIR', 'Pemasukan (Rp)', 'Pengeluaran (Rp)', 'Selisih (Rp)']));
        foreach ($data['chart']['days'] ?? [] as $day) {
            $in = (float) ($day['in'] ?? 0);
            $out = (float) ($day['out'] ?? 0);
            $writer->addRow(Row::fromValues([$day['date'] ?? $day['label'] ?? '-', $in, $out, $in - $out]));
        }
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['PRODUK TERLARIS', 'Satuan', 'Total Terjual', 'Total Omzet (Rp)']));
        foreach ($data['top_products'] ?? [] as $prod) {
            $writer->addRow(Row::fromValues([
                $prod['name'] ?? '-',
                $prod['unit'] ?? 'kg',
                (float) ($prod['total_qty'] ?? 0),
                (float) ($prod['total_sales'] ?? 0),
            ]));
        }

        $writer->close();

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function exportSales(Request $request): BinaryFileResponse|Response
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $status = $request->query('status');
        $search = trim((string) $request->query('search', ''));

        $biz = BusinessSetting::current();

        $query = Sale::with(['customer', 'user', 'items.product'])
            ->latest('transaction_date')
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($status === 'debt') {
            $query->where('remaining_debt', '>', 0);
        } elseif (in_array($status, ['paid', 'partial', 'unpaid'], true)) {
            $query->where('payment_status', $status);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('transaction_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->whereDate('transaction_date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('transaction_date', '<=', $endDate);
        }

        $sales = $query->limit(1000)->get();

        $totals = [
            'count' => $sales->count(),
            'subtotal' => (float) $sales->sum('subtotal'),
            'discount' => (float) $sales->sum('discount_amount'),
            'grand_total' => (float) $sales->sum('grand_total'),
            'paid' => (float) $sales->sum('paid_amount'),
            'debt' => (float) $sales->sum('remaining_debt'),
        ];

        $periodLabel = ($startDate || $endDate)
            ? (($startDate ?: 'Awal').' s/d '.($endDate ?: 'Sekarang'))
            : 'Semua Periode';

        if ($format === 'pdf') {
            $safeStore = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', trim($biz->business_name ?? 'Tion Broiler')), '_') ?: 'Tion_Broiler';
            $pdfName = "Riwayat_Penjualan_{$safeStore}_".now()->format('Y-m-d').'.pdf';

            return response()->view('reports.sales-pdf', [
                'biz' => $biz,
                'sales' => $sales,
                'totals' => $totals,
                'periodLabel' => $periodLabel,
                'status' => $status,
                'search' => $search,
                'generatedAt' => now()->translatedFormat('d F Y H:i'),
            ])->header('Content-Disposition', 'inline; filename="'.$pdfName.'"');
        }

        $stamp = now()->format('Ymd-His');
        $fileName = "riwayat-penjualan-{$stamp}.xlsx";
        $tempPath = tempnam(sys_get_temp_dir(), 'sales_xlsx_').'.xlsx';

        $writer = new Writer;
        $writer->openToFile($tempPath);

        $writer->addRow(Row::fromValues([$biz->business_name ?? 'Tion Broiler', 'Ringkasan Riwayat Penjualan']));
        $writer->addRow(Row::fromValues(['Periode', $periodLabel]));
        $writer->addRow(Row::fromValues(['Dicetak pada', now()->format('Y-m-d H:i')]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['RINGKASAN PENJUALAN', 'NILAI']));
        $writer->addRow(Row::fromValues(['Jumlah Transaksi', $totals['count']]));
        $writer->addRow(Row::fromValues(['Total Omzet (Grand Total Rp)', $totals['grand_total']]));
        $writer->addRow(Row::fromValues(['Total Diskon (Rp)', $totals['discount']]));
        $writer->addRow(Row::fromValues(['Total Terbayar (Rp)', $totals['paid']]));
        $writer->addRow(Row::fromValues(['Total Sisa Piutang (Rp)', $totals['debt']]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues([
            'No Nota',
            'Tanggal',
            'Pelanggan',
            'Kasir',
            'Rincian Item',
            'Subtotal (Rp)',
            'Diskon (Rp)',
            'Total (Rp)',
            'Dibayar (Rp)',
            'Sisa Bon (Rp)',
            'Status',
        ]));

        foreach ($sales as $sale) {
            $itemSummary = $sale->items
                ->map(fn ($it) => ($it->product?->name ?? 'Produk').' ('.(float) $it->quantity.' '.($it->unit ?? 'kg').')')
                ->implode(', ');

            $statusLabel = match ($sale->payment_status) {
                'paid' => 'Lunas',
                'partial' => 'Sebagian (DP)',
                default => 'Tempo',
            };

            $writer->addRow(Row::fromValues([
                $sale->invoice_number,
                $sale->transaction_date ? $sale->transaction_date->format('Y-m-d') : '-',
                $sale->customer?->name ?? 'Pelanggan Umum',
                $sale->user?->name ?? 'Kasir',
                $itemSummary ?: '-',
                (float) $sale->subtotal,
                (float) $sale->discount_amount,
                (float) $sale->grand_total,
                (float) $sale->paid_amount,
                (float) $sale->remaining_debt,
                $statusLabel,
            ]));
        }

        $writer->close();

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function exportCash(Request $request): Response
    {
        $direction = (string) $request->query('direction', 'Pemasukan');
        $isExpense = strtolower($direction) === 'pengeluaran' || strtolower($direction) === 'expense';
        $type = $isExpense ? 'expense' : 'income';
        $directionLabel = $isExpense ? 'Pengeluaran' : 'Pemasukan';

        $category = trim((string) $request->query('category', ''));
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $search = trim((string) $request->query('search', ''));

        $biz = BusinessSetting::current();

        $query = CashFlow::where('type', $type)
            ->latest('transaction_date')
            ->latest('id');

        if (! $isExpense) {
            $query->whereNull('reference_type');
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        if ($startDate && $endDate) {
            $query->whereBetween('transaction_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->whereDate('transaction_date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('transaction_date', '<=', $endDate);
        }

        $flows = $query->limit(1000)->get();

        $catLabels = [
            'sales' => 'Penjualan POS',
            'debt_payment' => 'Pelunasan piutang',
            'stock_purchase' => 'Belanja stok',
            'production_cost' => 'Produksi ayam',
            'payroll' => 'Gaji karyawan',
            'operational_utility' => 'Operasional rutin',
            'other' => 'Lain-lain',
        ];

        $totals = [
            'count' => $flows->count(),
            'total' => (float) $flows->sum('amount'),
            'automatic' => (float) $flows->filter(fn ($cf) => ! empty($cf->reference_type))->sum('amount'),
            'manual' => (float) $flows->filter(fn ($cf) => empty($cf->reference_type))->sum('amount'),
        ];

        $periodLabel = ($startDate || $endDate)
            ? (($startDate ?: 'Awal').' s/d '.($endDate ?: 'Sekarang'))
            : 'Semua Periode';

        $safeStore = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', trim($biz->business_name ?? 'Tion Broiler')), '_') ?: 'Tion_Broiler';
        $pdfBaseName = "Laporan_{$directionLabel}_{$safeStore}_".now()->format('Y-m-d');

        return response()->view('reports.cash-pdf', [
            'biz' => $biz,
            'flows' => $flows,
            'totals' => $totals,
            'isExpense' => $isExpense,
            'directionLabel' => $directionLabel,
            'reportTitle' => 'LAPORAN '.strtoupper($directionLabel).' KAS',
            'periodLabel' => $periodLabel,
            'categoryLabel' => $category !== '' ? ($catLabels[$category] ?? ucfirst($category)) : null,
            'catLabels' => $catLabels,
            'generatedAt' => now()->translatedFormat('d F Y H:i'),
            'pdfFileName' => $pdfBaseName,
        ])->header('Content-Disposition', 'inline; filename="'.$pdfBaseName.'.pdf"');
    }
}
