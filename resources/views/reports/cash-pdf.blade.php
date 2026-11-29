<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
        .data-table tfoot td { background: #f1f5f9; font-weight: 800; }
        .num { text-align: right !important; font-variant-numeric: tabular-nums; }
        .center { text-align: center !important; }
        .sub { display: block; font-size: 9.5px; color: #64748b; margin-top: 2px; font-family: monospace; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 9.5px; font-weight: 700; }
        .badge-auto { background: #dcfce7; color: #166534; }
        .badge-manual { background: #fef3c7; color: #92400e; }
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
                <td style="width: 55%;">
                    <h1 class="brand">{{ $biz->business_name ?? 'Tion Broiler' }}</h1>
                    <div class="meta">{{ $biz->address ?? '-' }}</div>
                    <div class="meta">Telp/WA: {{ $biz->phone ?? '-' }}</div>
                </td>
                <td style="width: 45%; text-align: right;">
                    <div style="font-size: 14px; font-weight: 800; color: #0f172a;">{{ $reportTitle }}</div>
                    <div class="meta">Periode: {{ $periodLabel }}</div>
                    @if($categoryLabel)
                        <div class="meta">Kategori: {{ $categoryLabel }}</div>
                    @endif
                    <div class="meta">Dicetak: {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>

        <table class="kpi-table">
            <tr>
                <td class="kpi-cell">
                    <div class="kpi-label">Jumlah Catatan</div>
                    <div class="kpi-val">{{ number_format($totals['count'], 0, ',', '.') }} transaksi</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Total {{ $directionLabel }}</div>
                    <div class="kpi-val" style="color: {{ $isExpense ? '#b91c1c' : '#00478a' }};">
                        Rp {{ number_format($totals['total'], 0, ',', '.') }}
                    </div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Dari Sistem (Otomatis)</div>
                    <div class="kpi-val" style="color:#047857;">Rp {{ number_format($totals['automatic'], 0, ',', '.') }}</div>
                </td>
                <td class="kpi-cell">
                    <div class="kpi-label">Catatan Manual</div>
                    <div class="kpi-val" style="color:#92400e;">Rp {{ number_format($totals['manual'], 0, ',', '.') }}</div>
                </td>
            </tr>
        </table>

        <table class="data-table">
            <colgroup>
                <col style="width: 13%;">
                <col style="width: 39%;">
                <col style="width: 17%;">
                <col style="width: 11%;">
                <col style="width: 20%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th>Kategori</th>
                    <th class="center">Sumber</th>
                    <th class="num">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @forelse($flows as $cf)
                    <tr>
                        <td>{{ $cf->transaction_date ? $cf->transaction_date->format('d/m/Y') : '-' }}</td>
                        <td>
                            <span style="font-weight: 600;">{{ $cf->description }}</span>
                            @if($cf->reference_number)
                                <span class="sub">Ref: {{ $cf->reference_number }}</span>
                            @endif
                        </td>
                        <td>{{ $catLabels[$cf->category] ?? ucfirst((string) $cf->category) }}</td>
                        <td class="center">
                            <span class="badge {{ $cf->reference_type ? 'badge-auto' : 'badge-manual' }}">
                                {{ $cf->reference_type ? 'Otomatis' : 'Manual' }}
                            </span>
                        </td>
                        <td class="num" style="font-weight: 700; color: {{ $cf->type === 'income' ? '#00478a' : '#b91c1c' }};">
                            {{ $cf->type === 'income' ? '+' : '-' }}Rp {{ number_format((float) $cf->amount, 0, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; color:#64748b; padding:16px;">Belum ada catatan kas pada filter ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($flows->count() > 0)
                <tfoot>
                    <tr>
                        <td colspan="4" class="num">TOTAL {{ strtoupper($directionLabel) }}</td>
                        <td class="num" style="color: {{ $isExpense ? '#b91c1c' : '#00478a' }};">
                            {{ $isExpense ? '-' : '+' }}Rp {{ number_format($totals['total'], 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</body>
</html>
