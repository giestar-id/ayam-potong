<div>
    <div class="page-heading">
        <div>
            <div class="flex items-center gap-3">
                <span class="font-mono text-xl font-bold text-brand-primary">{{ $batch->batch_number }}</span>
                @if($batch->status === 'active')
                    <span class="badge badge-warning">Aktif</span>
                @elseif($batch->status === 'completed')
                    <span class="badge">Selesai</span>
                @else
                    <span class="badge badge-danger">Batal</span>
                @endif
            </div>
            <p class="text-xs text-brand-textGray mt-1">Tanggal produksi: {{ $batch->production_date ? $batch->production_date->translatedFormat('d F Y') : '-' }}</p>
            @if(!empty($batch->notes))
                <p class="text-xs text-slate-600 mt-1.5 bg-amber-50 border border-amber-200 rounded px-2.5 py-1 inline-block"><strong>Catatan:</strong> {{ $batch->notes }}</p>
            @endif
        </div>
        <div class="flex items-center gap-2">
            @if(auth()->user()?->isOwner())
                <button
                    type="button"
                    wire:click="deleteBatch"
                    wire:confirm="Yakin ingin menghapus batch {{ $batch->batch_number }}? Seluruh data kas modal dan alokasi terkait akan dihapus permanen."
                    class="btn btn-danger"
                >
                    Hapus Batch
                </button>
            @endif
            <a href="{{ route('productions.index') }}" class="btn">Kembali ke daftar batch</a>
        </div>
    </div>
    <x-feedback/>
    @php $isOwnerBatch = auth()->user()?->isOwner() ?? false; @endphp

    <!-- 4 Kartu Ringkasan Finansial & Timbangan Batch -->
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <!-- Card 1: Modal / Bobot Beli Awal -->
        <div class="panel p-5 min-w-0 overflow-hidden flex flex-col justify-between">
            <span class="text-xs font-semibold text-brand-textDark truncate">{{ $isOwnerBatch ? 'Modal Beli Awal' : 'Bobot Beli Awal' }}</span>
            <div class="my-2">
                @if($isOwnerBatch)
                    @php
                        $netBatchModal = max(0, (float) $batch->raw_material_cost - (float) ($batch->remaining_cost ?? 0));
                    @endphp
                    <p class="card-fit-value text-brand-textDark font-bold" title="Rp {{ number_format($netBatchModal, 0, ',', '.') }}">Rp {{ number_format($netBatchModal, 0, ',', '.') }}</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate" title="{{ number_format($batch->live_weight_kg, 1, ',', '.') }} kg">
                        {{ number_format($batch->live_weight_kg, 1, ',', '.') }} kg (Rp {{ number_format($batch->effective_buy_price_per_kg, 0, ',', '.') }}/kg)
                    </p>
                @else
                    <p class="card-fit-value text-brand-textDark font-bold">{{ number_format($batch->live_weight_kg, 1, ',', '.') }} kg</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate">{{ $batch->live_bird_count ? $batch->live_bird_count . ' ekor' : 'Ayam hidup awal' }}</p>
                @endif
            </div>
        </div>

        <!-- Card 2: Sisa Ayam & Mati -->
        <div class="panel p-5 min-w-0 overflow-hidden flex flex-col justify-between">
            <span class="text-xs font-semibold text-brand-textDark truncate">Sisa & Mati</span>
            <div class="my-2">
                @php
                    $sisaMatiCost = ($posSummary['remaining_cost'] ?? 0) + ($posSummary['dead_cost'] ?? 0);
                    $sisaMatiBirds = (int) ($batch->remaining_bird_count ?? 0) + (int) ($batch->dead_bird_count ?? 0);
                @endphp
                @if($isOwnerBatch)
                    <p class="card-fit-value text-brand-textDark font-bold" title="Rp {{ number_format($sisaMatiCost, 0, ',', '.') }}">Rp {{ number_format($sisaMatiCost, 0, ',', '.') }}</p>
                @else
                    <p class="card-fit-value text-brand-textDark font-bold">{{ $sisaMatiBirds }} ekor</p>
                @endif
                <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate">
                    Sisa: {{ (int) ($batch->remaining_bird_count ?? 0) }} ekor
                    @if((int) ($batch->dead_bird_count ?? 0) > 0)
                        · <span class="text-red-500 font-semibold">Mati: {{ (int) $batch->dead_bird_count }} ekor</span>
                    @endif
                </p>
            </div>
        </div>

        <!-- Card 3: Ayam Keluar -->
        <div class="panel p-5 min-w-0 overflow-hidden flex flex-col justify-between">
            <span class="text-xs font-semibold text-brand-textDark truncate">Ayam Keluar</span>
            <div class="my-2">
                @if($isOwnerBatch)
                    <p class="card-fit-value text-brand-textDark font-bold" title="Rp {{ number_format($posSummary['used_cost'], 0, ',', '.') }}">Rp {{ number_format($posSummary['used_cost'], 0, ',', '.') }}</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate" title="{{ number_format($posSummary['used_weight_kg'], 1, ',', '.') }} kg">
                        {{ number_format($posSummary['used_weight_kg'], 1, ',', '.') }} kg
                    </p>
                @else
                    <p class="card-fit-value text-brand-textDark font-bold">{{ number_format($posSummary['used_weight_kg'], 1, ',', '.') }} kg</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate">Total bobot keluar</p>
                @endif
            </div>
        </div>

        <!-- Card 4: Penjualan Kasir POS -->
        <div class="panel p-5 min-w-0 overflow-hidden flex flex-col justify-between">
            <span class="text-xs font-semibold text-brand-textDark truncate">Penjualan Kasir (POS)</span>
            <div class="my-2">
                @if($isOwnerBatch)
                    <p class="card-fit-value text-brand-textDark font-bold" title="Rp {{ number_format($posSummary['total_revenue'], 0, ',', '.') }}">Rp {{ number_format($posSummary['total_revenue'], 0, ',', '.') }}</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate" title="{{ number_format($posSummary['sold_weight_kg'], 1, ',', '.') }} kg">
                        {{ number_format($posSummary['sold_weight_kg'], 1, ',', '.') }} kg ({{ $posSummary['sales_count'] }} transaksi)
                    </p>
                @else
                    <p class="card-fit-value text-brand-textDark font-bold">{{ number_format($posSummary['sold_weight_kg'], 1, ',', '.') }} kg</p>
                    <p class="text-xs font-medium text-brand-textGray mt-0.5 truncate">{{ $posSummary['sales_count'] }} transaksi</p>
                @endif
            </div>
        </div>
    </div>

    <!-- 3 Highlight Cards: Susut Bobot, (HPP & Keuntungan Khusus Owner) -->
    <div class="mb-6 grid gap-4 {{ $isOwnerBatch ? 'lg:grid-cols-3' : 'lg:grid-cols-1 max-w-md' }}">
        <!-- Highlight 1: Penyusutan Bobot -->
        <section class="panel p-5 border-l-4 border-l-amber-500 min-w-0 overflow-hidden">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-brand-textDark truncate">Penyusutan Bobot</h2>
                <span class="rounded-lg bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800 shrink-0">
                    Susut {{ $posSummary['shrinkage_pct'] }}%
                </span>
            </div>
            <div class="my-3 flex items-baseline gap-2 min-w-0">
                <span class="card-fit-value-lg font-bold text-amber-700" title="-{{ number_format($posSummary['shrinkage_kg'], 1, ',', '.') }} kg">-{{ number_format($posSummary['shrinkage_kg'], 1, ',', '.') }} kg</span>
            </div>
            <div class="rounded-lg bg-[#f8fafc] p-3 text-xs space-y-1.5 border border-[#e2e8f0]">
                <div class="flex justify-between">
                    <span class="text-brand-textGray">Disembelih (awal - sisa - mati):</span>
                    <span class="font-medium text-brand-textDark">{{ number_format($posSummary['used_weight_kg'], 1, ',', '.') }} kg</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-brand-textGray">Daging terjual kasir:</span>
                    <span class="font-medium text-brand-textDark">{{ number_format($posSummary['sold_weight_kg'], 1, ',', '.') }} kg</span>
                </div>
            </div>
        </section>

        @if($isOwnerBatch)
            <!-- Highlight 2: HPP Daging Terjual -->
            <section class="panel p-5 border-l-4 border-l-blue-600 min-w-0 overflow-hidden">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-brand-textDark truncate">HPP Daging Terjual</h2>
                    <span class="rounded-lg bg-blue-100 px-2.5 py-0.5 text-xs font-bold text-blue-800 shrink-0">
                        Realistis
                    </span>
                </div>
                <div class="my-3 flex items-baseline gap-2 min-w-0">
                    <span class="card-fit-value-lg font-bold text-blue-700" title="{{ $posSummary['hpp_per_kg_sold'] > 0 ? 'Rp ' . number_format($posSummary['hpp_per_kg_sold'], 0, ',', '.') . ' / kg' : '-' }}">
                        {{ $posSummary['hpp_per_kg_sold'] > 0 ? 'Rp ' . number_format($posSummary['hpp_per_kg_sold'], 0, ',', '.') . ' / kg' : '-' }}
                    </span>
                </div>
                <div class="rounded-lg bg-[#f8fafc] p-3 text-xs space-y-1.5 border border-[#e2e8f0]">
                    <div class="flex justify-between">
                        <span class="text-brand-textGray">Modal ayam keluar:</span>
                        <span class="font-medium text-brand-textDark">Rp {{ number_format($posSummary['used_cost'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-brand-textGray">Rumus kalkulasi:</span>
                        <span class="font-medium text-brand-textDark">Modal keluar ÷ Daging terjual</span>
                    </div>
                </div>
            </section>

            <!-- Highlight 3: Keuntungan Hari Ini -->
            <section class="panel p-5 border-l-4 {{ $posSummary['profit'] >= 0 ? 'border-l-emerald-500' : 'border-l-red-500' }} min-w-0 overflow-hidden">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-brand-textDark truncate">Keuntungan Hari Ini</h2>
                    <span class="rounded-lg {{ $posSummary['profit'] >= 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }} px-2.5 py-0.5 text-xs font-bold shrink-0">
                        Margin {{ $posSummary['profit_margin'] }}%
                    </span>
                </div>
                <div class="my-3 flex items-baseline gap-2 min-w-0">
                    <span class="card-fit-value-lg font-bold {{ $posSummary['profit'] >= 0 ? 'text-emerald-700' : 'text-red-700' }}" title="Rp {{ number_format($posSummary['profit'], 0, ',', '.') }}">
                        Rp {{ number_format($posSummary['profit'], 0, ',', '.') }}
                    </span>
                </div>
                <div class="rounded-lg bg-[#f8fafc] p-3 text-xs space-y-1.5 border border-[#e2e8f0]">
                    <div class="flex justify-between">
                        <span class="text-brand-textGray">Omzet penjualan kasir:</span>
                        <span class="font-medium text-brand-textDark">Rp {{ number_format($posSummary['total_revenue'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-brand-textGray">Modal kotor ayam keluar:</span>
                        <span class="font-medium text-brand-textDark">-Rp {{ number_format($posSummary['used_cost'], 0, ',', '.') }}</span>
                    </div>
                </div>
            </section>
        @endif
    </div>

    <!-- Section Form Update Sisa Ayam & Ayam Mati -->
    <section class="panel p-6 bg-[#fbfcfe] border border-blue-200 max-w-xl">
        <div class="mb-4">
            <h2 class="text-sm font-bold text-brand-primary">Update Sisa & Ayam Mati</h2>
            <p class="mt-0.5 text-xs text-brand-textGray">Masukkan jumlah ayam hidup tersisa dan ayam mati (jika ada).</p>
        </div>
        <form wire:submit="updateRemaining" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="show_remaining_birds" class="text-xs font-medium text-brand-textGray">
                        Sisa ayam hidup (ekor) <span class="text-red-500">*</span>
                    </label>
                    <div class="relative">
                        <input
                            id="show_remaining_birds"
                            wire:model.live="remaining_birds"
                            type="number"
                            step="1"
                            min="0"
                            class="input pr-14 font-bold text-base text-brand-primary tabular-nums"
                            placeholder="0"
                            required
                        >
                        <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-brand-textGray">ekor</span>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="show_dead_birds" class="text-xs font-medium text-brand-textGray">
                        Ayam mati (ekor) <span class="font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <div class="relative">
                        <input
                            id="show_dead_birds"
                            wire:model.live="dead_birds"
                            type="number"
                            step="1"
                            min="0"
                            class="input pr-14 font-bold text-base text-red-600 tabular-nums"
                            placeholder="0"
                        >
                        <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-red-500">ekor</span>
                    </div>
                </div>
            </div>

            @if($batch->average_weight_per_bird && $batch->average_weight_per_bird > 0)
                @php
                    $inputBirds = max(0, (int) ($remaining_birds ?: 0));
                    $estKg = round($inputBirds * $batch->average_weight_per_bird, 2);
                    $estCost = $batch->effective_buy_price_per_kg > 0 ? round($estKg * $batch->effective_buy_price_per_kg, 2) : null;

                    $inputDead = max(0, (int) ($dead_birds ?: 0));
                    $deadKg = round($inputDead * $batch->average_weight_per_bird, 2);
                    $deadCost = ($batch->effective_buy_price_per_kg > 0 && $deadKg > 0) ? round($deadKg * $batch->effective_buy_price_per_kg, 2) : null;
                @endphp
                <div class="rounded-lg bg-blue-50/70 p-3 border border-blue-100 text-xs space-y-1.5">
                    <div class="flex items-center gap-1.5 font-semibold text-brand-primary">
                        <x-icon name="box" class="h-4 w-4"/>
                        <span>Estimasi Konversi:</span>
                    </div>
                    <p class="font-medium text-brand-textDark">
                        • Sisa Hidup: ± {{ number_format($estKg, 1, ',', '.') }} kg @if($isOwnerBatch && $estCost !== null) · Nilai modal: Rp {{ number_format($estCost, 0, ',', '.') }} @endif
                    </p>
                    @if($inputDead > 0)
                    <p class="font-medium text-red-600">
                        • Ayam Mati: ± {{ number_format($deadKg, 1, ',', '.') }} kg @if($isOwnerBatch) @if($deadCost !== null) · Rugi modal: Rp {{ number_format($deadCost, 0, ',', '.') }} @else · Rugi modal: - @endif @endif
                    </p>
                    @endif
                    <p class="text-[11px] text-slate-500 pt-1 border-t border-blue-100">
                        * Catatan: Angka kilogram di atas merupakan estimasi berdasarkan rata-rata bobot per ekor saat batch datang ({{ number_format($batch->average_weight_per_bird, 2, ',', '.') }} kg/ekor), bukan hasil timbangan pasti.
                    </p>
                </div>
            @endif

            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                <x-icon name="check"/>Simpan Perubahan
            </button>
        </form>
    </section>
</div>
