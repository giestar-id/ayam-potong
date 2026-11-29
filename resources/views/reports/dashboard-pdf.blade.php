<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $safeStore = preg_replace('/[^A-Za-z0-9]+/', '_', trim($biz->business_name ?? 'Tion Broiler'));
        $safeStore = trim((string) $safeStore, '_') ?: 'Tion_Broiler';
        $pdfFileName = ($startDate === $endDate)
            ? "Ringkasan_Dashboard_{$safeStore}_{$startDate}"
            : "Ringkasan_Dashboard_{$safeStore}_{$startDate}_sd_{$endDate}";
    @endphp
    <title>{{ $pdfFileName }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 16px; background: #f1f5f9; font-size: 12px; line-height: 1.4; }
        .toolbar { max-width: 780px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; cursor: pointer; }
        .btn-primary { background: #00478a; border-color: #00478a; color: #fff; }
        .sheet { max-width: 780px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 10px; box-shadow: 0 2px 10px rgba(15,23,42,0.08); }
        .header-table { width: 100%; border-collapse: collapse; border-bottom: 2px solid #00478a; margin-bottom: 16px; }
        .header-table td { border: none; padding: 0 0 12px 0; vertical-align: top; }
        .brand { font-size: 19px; font-weight: 800; color: #00478a; margin: 0; }
        .meta { font-size: 11px; color: #475569; margin-top: 3px; }
        .kpi-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px 18px -8px; }
        .kpi-cell { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; background: #f8fafc; vertical-align: top; }
        .kpi-label { font-size: 10px; color: #64748b; text-transform: uppercase; font-weight: 700; letter-spacing: 0.3px; }
        .kpi-val { font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 4px; word-break: break-word; }
        h2 { font-size: 12.5px; color: #00478a; margin: 18px 0 8px; text-transform: uppercase; letter-spacing: 0.4px; }
        .data-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 11.5px; margin-bottom: 14px; }
        .data-table thead { display: table-header-group; }
        .data-table tr { break-inside: avoid; page-break-inside: avoid; }
        .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
        .data-table th { background: #eff6ff; color: #00478a; font-weight: 700; font-size: 11px; }
        .data-table tbody tr:nth-child(even) { background: #f8fafc; }
        .num { text-align: right !important; font-variant-numeric: tabular-nums; }
        .muted { color: #64748b; font-size: 10.5px; }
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
                <td style="width: 58%;">
                    <h1 class="brand">{{ $biz->business_name ?? 'Tion Broiler' }}</h1>
                    <div class="meta">{{ $biz->address ?? '-' }}</div>
                    <div class="meta">Telp/WA: {{ $biz->phone ?? '-' }}</div>
                </td>
                <td style="width: 42%; text-align: right;">
                    <div style="font-size: 14px; font-weight: 800; color: #0f172a;">RINGKASAN DASHBOARD</div>
                    <div class="meta">Periode: {{ $startDate }} s/d {{ $endDate }}</div>
                    <div class="meta">Dicetak: {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>

        <table class="kpi-table">
            <tr>
                <td class="kpi-cell">
                    <div class="kpi-label">Uang Masuk</div>
                    <div class="kpi-val" style="color:#047857;">Rp {{ number_format((float) ($summary['total_income'] ?? 0), 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Uang Keluar</div>
                    <div class="kpi-val" style="color:#b91c1c;">Rp {{ number_format((float) ($summary['total_expense'] ?? 0), 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Arus Kas Bersih</div>
                    <div class="kpi-val" style="color:#00478a;">Rp {{ number_format((float) ($summary['net_cash'] ?? 0), 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Piutang Aktif</div>
                    <div class="kpi-val" style="color:#b45309;">Rp {{ number_format((float) ($summary['total_debt'] ?? 0), 0, ',', '.') }}</div>
                </td>
            </tr>
        </table>

        <h2>Tren Arus Kas 7 Hari Terakhir</h2>
        <table class="data-table">
            <colgroup>
                <col style="width: 28%;">
                <col style="width: 24%;">
                <col style="width: 24%;">
                <col style="width: 24%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th class="num">Pemasukan</th>
                    <th class="num">Pengeluaran</th>
                    <th class="num">Selisih Kas</th>
                </tr>
            </thead>
            <tbody>
                @forelse($chart['days'] ?? [] as $day)
                    @php
                        $in = (float) ($day['in'] ?? 0);
                        $out = (float) ($day['out'] ?? 0);
                        $diff = $in - $out;
                    @endphp
                    <tr>
                        <td>{{ $day['date'] ?? $day['label'] ?? '-' }}</td>
                        <td class="num">Rp {{ number_format($in, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($out, 0, ',', '.') }}</td>
                        <td class="num" style="font-weight:700; color:{{ $diff < 0 ? '#b91c1c' : '#047857' }};">
                            {{ $diff < 0 ? '-Rp ' : 'Rp ' }}{{ number_format(abs($diff), 0, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="text-align:center; color:#64748b;">Belum ada data arus kas.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2>Produk Terlaris</h2>
        <table class="data-table">
            <colgroup>
                <col style="width: 50%;">
                <col style="width: 22%;">
                <col style="width: 28%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Nama Produk</th>
                    <th class="num">Total Terjual</th>
                    <th class="num">Total Omzet</th>
                </tr>
            </thead>
            <tbody>
                @forelse($topProducts ?? [] as $prod)
                    <tr>
                        <td style="font-weight:600;">{{ $prod['name'] ?? '-' }}</td>
                        <td class="num">{{ number_format((float) ($prod['total_qty'] ?? 0), 2, ',', '.') }} {{ $prod['unit'] ?? 'kg' }}</td>
                        <td class="num" style="font-weight:700;">Rp {{ number_format((float) ($prod['total_sales'] ?? 0), 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center; color:#64748b;">Belum ada data penjualan produk.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
