<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $safeStore = preg_replace('/[^A-Za-z0-9]+/', '_', trim($biz->business_name ?? 'Tion Broiler'));
        $safeStore = trim((string) $safeStore, '_') ?: 'Tion_Broiler';
        $dateStamp = now()->format('Y-m-d');
        $pdfFileName = "Riwayat_Penjualan_{$safeStore}_{$dateStamp}";
    @endphp
    <title>{{ $pdfFileName }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 16px; background: #f1f5f9; font-size: 11.5px; line-height: 1.38; }
        .toolbar { max-width: 780px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; cursor: pointer; }
        .btn-primary { background: #00478a; border-color: #00478a; color: #fff; }
        .sheet { max-width: 780px; margin: 0 auto; background: #fff; padding: 22px; border-radius: 10px; box-shadow: 0 2px 10px rgba(15,23,42,0.08); }
        .header-table { width: 100%; border-collapse: collapse; border-bottom: 2px solid #00478a; margin-bottom: 14px; }
        .header-table td { border: none; padding: 0 0 10px 0; vertical-align: top; }
        .brand { font-size: 19px; font-weight: 800; color: #00478a; margin: 0; }
        .meta { font-size: 11px; color: #475569; margin-top: 3px; }
        .kpi-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px 16px -8px; }
        .kpi-cell { border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 10px; background: #f8fafc; vertical-align: top; }
        .kpi-label { font-size: 10px; color: #64748b; text-transform: uppercase; font-weight: 700; }
        .kpi-val { font-size: 13.5px; font-weight: 800; color: #0f172a; margin-top: 3px; word-break: break-word; }
        .data-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 10.5px; }
        .data-table thead { display: table-header-group; }
        .data-table tr { break-inside: avoid; page-break-inside: avoid; }
        .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 6px 7px; text-align: left; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
        .data-table th { background: #eff6ff; color: #00478a; font-weight: 700; font-size: 10.5px; }
        .data-table tbody tr:nth-child(even) { background: #f8fafc; }
        .num { text-align: right !important; font-variant-numeric: tabular-nums; }
        .center { text-align: center !important; }
        .sub { display: block; font-size: 9.5px; color: #64748b; margin-top: 2px; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 9.5px; font-weight: 700; }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-dp { background: #fef3c7; color: #92400e; }
        .badge-tempo { background: #fee2e2; color: #991b1b; }
        .item-line { display: block; margin-bottom: 2px; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; padding: 0; max-width: 100%; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button class="btn btn-primary" onclick="document.title='{{ $pdfFileName }}'; window.print();">Simpan / Cetak PDF</button>
    </div>

    <div class="sheet">
        <table class="header-table">
            <tr>
                <td style="width: 56%;">
                    <h1 class="brand">{{ $biz->business_name ?? 'Tion Broiler' }}</h1>
                    <div class="meta">{{ $biz->address ?? '-' }}</div>
                    <div class="meta">Telp/WA: {{ $biz->phone ?? '-' }}</div>
                </td>
                <td style="width: 44%; text-align: right;">
                    <div style="font-size: 14px; font-weight: 800; color: #0f172a;">RINGKASAN RIWAYAT PENJUALAN</div>
                    <div class="meta">Periode: {{ $periodLabel }}</div>
                    <div class="meta">Dicetak: {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>

        <table class="kpi-table">
            <tr>
                <td class="kpi-cell">
                    <div class="kpi-label">Jumlah Nota</div>
                    <div class="kpi-val">{{ number_format($totals['count'], 0, ',', '.') }} nota</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Total Omzet</div>
                    <div class="kpi-val" style="color:#00478a;">Rp {{ number_format($totals['grand_total'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Total Terbayar</div>
                    <div class="kpi-val" style="color:#047857;">Rp {{ number_format($totals['paid'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Sisa Piutang</div>
                    <div class="kpi-val" style="color:#b91c1c;">Rp {{ number_format($totals['debt'], 0, ',', '.') }}</div>
                </td>
            </tr>
        </table>

        <table class="data-table">
            <colgroup>
                <col style="width: 19%;">
                <col style="width: 16%;">
                <col style="width: 28%;">
                <col style="width: 13%;">
                <col style="width: 15%;">
                <col style="width: 9%;">
            </colgroup>
            <thead>
                <tr>
                    <th>No Nota &amp; Tgl</th>
                    <th>Pelanggan</th>
                    <th>Rincian Item</th>
                    <th class="num">Total</th>
                    <th class="num">Bayar / Bon</th>
                    <th class="center">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sales as $sale)
                    @php
                        $badgeClass = match ($sale->payment_status) {
                            'paid' => 'badge-paid',
                            'partial' => 'badge-dp',
                            default => 'badge-tempo',
                        };
                        $statusLabel = match ($sale->payment_status) {
                            'paid' => 'Lunas',
                            'partial' => 'DP',
                            default => 'Tempo',
                        };
                    @endphp
                    <tr>
                        <td>
                            <span style="font-family:monospace;font-weight:700;font-size:10px;">{{ $sale->invoice_number }}</span>
                            <span class="sub">{{ $sale->transaction_date ? $sale->transaction_date->format('d/m/Y') : '-' }}</span>
                        </td>
                        <td>
                            <span style="font-weight:600;">{{ $sale->customer?->name ?? 'Pelanggan Umum' }}</span>
                            <span class="sub">Kasir: {{ $sale->user?->name ?? 'Kasir' }}</span>
                        </td>
                        <td>
                            @forelse($sale->items as $it)
                                <span class="item-line">&bull; {{ $it->product?->name ?? 'Produk' }} ({{ (float) $it->quantity }} {{ $it->unit ?? 'kg' }})</span>
                            @empty
                                <span class="sub">-</span>
                            @endforelse
                        </td>
                        <td class="num" style="font-weight:700;">
                            Rp {{ number_format((float) $sale->grand_total, 0, ',', '.') }}
                            @if((float) $sale->discount_amount > 0)
                                <span class="sub" style="color:#047857;">Disc -{{ number_format((float) $sale->discount_amount, 0, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="num">
                            <span>Rp {{ number_format((float) $sale->paid_amount, 0, ',', '.') }}</span>
                            @if((float) $sale->remaining_debt > 0)
                                <span class="sub" style="color:#b91c1c;font-weight:700;">Bon: Rp {{ number_format((float) $sale->remaining_debt, 0, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="center">
                            <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center; color:#64748b; padding:16px;">Tidak ada transaksi pada filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
