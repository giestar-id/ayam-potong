<div>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Operasional produksi</p>
            <h1 class="page-title">Batch produksi & stok ayam</h1>
        </div>
        <a href="{{ route('productions.form') }}" class="btn btn-primary"><x-icon name="plus"/>Buat batch baru</a>
    </div>
    <x-feedback/>

    <!-- Modal Update Sisa Ayam -->
    @if($selectedBatchId)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50 backdrop-blur-sm sm:backdrop-blur-md" x-data @keydown.escape.window="$wire.closeUpdateRemaining()">
            <section role="dialog" aria-modal="true" class="panel relative max-h-[90dvh] overflow-y-auto p-4 shadow-2xl" style="max-width: 380px; width: 100%;">
                <div class="mb-3 flex items-start justify-between gap-2 border-b border-brand-border pb-2">
                    <div>
                        <p class="eyebrow text-[10px]">Timbang Sisa Ayam</p>
                        <h2 class="text-sm font-bold truncate max-w-[240px]">Batch: {{ $selectedBatchNumber }}</h2>
                    </div>
                    <button type="button" wire:click="closeUpdateRemaining" class="btn text-xs p-1 text-slate-500 hover:text-slate-700">
                        <x-icon name="x" class="w-4 h-4"/>
                    </button>
                </div>

                <form wire:submit="saveRemaining" class="space-y-3">
                    <div class="rounded-lg bg-slate-50 p-2.5 border border-slate-200 text-xs space-y-1">
                        <div class="flex justify-between">
                            <span class="text-brand-textGray">Beli awal:</span>
                            <span class="font-semibold">{{ number_format($selectedBatchLiveWeight, 1, ',', '.') }} kg ({{ $selectedBatchLiveBirdCount > 0 ? $selectedBatchLiveBirdCount . ' ekor' : 'Tanpa hitung ekor' }})</span>
                        </div>
                        @if($selectedBatchAvgWeight && $selectedBatchAvgWeight > 0)
                        <div class="flex justify-between">
                            <span class="text-brand-textGray">Rata-rata bobot:</span>
                            <span class="font-semibold text-brand-primary">± {{ number_format($selectedBatchAvgWeight, 2, ',', '.') }} kg / ekor</span>
                        </div>
                        @endif
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="modal_remaining_birds" class="text-xs font-medium text-brand-textGray">
                                Sisa ayam hidup (ekor) <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    type="number"
                                    step="1"
                                    min="0"
                                    id="modal_remaining_birds"
                                    wire:model.live="selectedBatchRemaining"
                                    class="input pr-12 text-sm font-bold text-brand-primary tabular-nums @error('selectedBatchRemaining') border-red-500 @enderror"
                                    placeholder="0"
                                    required
                                    autofocus
                                />
                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-brand-textGray">ekor</span>
                            </div>
                            @error('selectedBatchRemaining')
                                <p class="text-xs text-red-500">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="modal_dead_birds" class="text-xs font-medium text-brand-textGray">
                                Ayam mati (ekor) <span class="font-normal text-slate-400">(Opsional)</span>
                            </label>
                            <div class="relative">
                                <input
                                    type="number"
                                    step="1"
                                    min="0"
                                    id="modal_dead_birds"
                                    wire:model.live="selectedBatchDead"
                                    class="input pr-12 text-sm font-bold text-red-600 tabular-nums @error('selectedBatchDead') border-red-500 @enderror"
                                    placeholder="0"
                                />
                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-red-500">ekor</span>
                            </div>
                            @error('selectedBatchDead')
                                <p class="text-xs text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    @if($selectedBatchAvgWeight && $selectedBatchAvgWeight > 0)
                        @php
                            $inputBirds = max(0, (int) ($selectedBatchRemaining ?: 0));
                            $estKg = round($inputBirds * $selectedBatchAvgWeight, 2);
                            $estCost = $selectedBatchBuyPrice > 0 ? round($estKg * $selectedBatchBuyPrice, 2) : null;

                            $deadBirds = max(0, (int) ($selectedBatchDead ?: 0));
                            $deadKg = round($deadBirds * $selectedBatchAvgWeight, 2);
                            $deadCost = ($selectedBatchBuyPrice > 0 && $deadKg > 0) ? round($deadKg * $selectedBatchBuyPrice, 2) : null;
                        @endphp
                        <div class="rounded-lg bg-blue-50/70 p-2.5 border border-blue-100 text-[11px] space-y-1.5">
                            <div class="flex items-center gap-1.5 font-semibold text-brand-primary">
                                <x-icon name="box" class="h-3.5 w-3.5"/>
                                <span>Estimasi Konversi:</span>
                            </div>
                            <p class="font-medium text-brand-textDark">
                                • Sisa Hidup: ± {{ number_format($estKg, 1, ',', '.') }} kg @if(auth()->user()?->isOwner() && $estCost !== null) · Nilai modal: Rp {{ number_format($estCost, 0, ',', '.') }} @endif
                            </p>
                            @if($deadBirds > 0)
                            <p class="font-medium text-red-600">
                                • Ayam Mati: ± {{ number_format($deadKg, 1, ',', '.') }} kg @if(auth()->user()?->isOwner()) @if($deadCost !== null) · Rugi modal: Rp {{ number_format($deadCost, 0, ',', '.') }} @else · Rugi modal: - @endif @endif
                            </p>
                            @endif
                            <p class="text-[10px] text-slate-500 pt-1 border-t border-blue-100">
                                * Catatan: Bobot kilogram di atas merupakan estimasi berdasarkan rata-rata bobot ({{ number_format($selectedBatchAvgWeight, 2, ',', '.') }} kg/ekor), bukan hasil timbangan pasti.
                            </p>
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-brand-border">
                        <button type="button" wire:click="closeUpdateRemaining" class="btn text-xs py-1.5 px-3">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-primary text-xs py-1.5 px-3">
                            Simpan Sisa
                        </button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    <!-- Stat Cards -->
    <div class="mb-6 grid gap-4 {{ auth()->user()?->isOwner() ? 'sm:grid-cols-2' : 'sm:grid-cols-1 max-w-md' }}">
        <x-stat label="Jumlah batch" :value="$totalBatches . ' batch'" :note="$activeBatches . ' batch berstatus aktif'" icon="box"/>
        @if(auth()->user()?->isOwner())
            <x-stat label="Keuntungan hari ini" :value="$todaySummary ? 'Rp ' . number_format($todaySummary['profit'], 0, ',', '.') : 'Rp 0'" :note="$todaySummary ? 'Susut: ' . number_format($todaySummary['shrinkage_kg'], 1, ',', '.') . ' kg (' . number_format($todaySummary['shrinkage_pct'], 1, ',', '.') . '%)' : 'Berdasarkan batch hari ini'" icon="wallet"/>
        @endif
    </div>

    <section class="panel overflow-hidden">
        <div class="filters">
            <label class="field">
                Status batch
                <select wire:model.live="status" class="input">
                    <option value="">Semua status</option>
                    <option value="active">Aktif</option>
                    <option value="completed">Selesai</option>
                    <option value="cancelled">Dibatalkan</option>
                </select>
            </label>
            <p class="ml-auto text-xs text-brand-textGray self-center">
                * Update sisa ayam (kg) untuk menghitung penyusutan dan keuntungan harian otomatis.
            </p>
        </div>

        <div class="overflow-x-auto">
            @php $isOwnerProd = auth()->user()?->isOwner() ?? false; @endphp
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nomor batch</th>
                        <th>Tanggal</th>
                        <th class="text-right">Kilo beli awal</th>
                        @if($isOwnerProd)
                            <th class="text-right">Harga beli / kg</th>
                            <th class="text-right">Total modal</th>
                        @endif
                        <th class="text-right">Sisa ayam (kg)</th>
                        @if($isOwnerProd)
                            <th class="text-right">Nilai sisa</th>
                        @endif
                        <th class="text-right">Ayam keluar</th>
                        <th class="text-right">Penjualan POS</th>
                        <th class="text-right">Susut (kg & %)</th>
                        @if($isOwnerProd)
                            <th class="text-right">Keuntungan</th>
                        @endif
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($batches as $batch)
                        @php $pos = $batch->getPosSummary(); @endphp
                        <tr wire:key="batch-{{ $batch->id }}">
                            <td class="font-semibold text-brand-primary">
                                <a href="{{ route('productions.show', $batch->id) }}">{{ $batch->batch_number }}</a>
                            </td>
                            <td class="whitespace-nowrap text-brand-textGray text-xs">
                                {{ $batch->production_date ? $batch->production_date->translatedFormat('d/m/Y') : '-' }}
                            </td>
                            <td class="whitespace-nowrap text-right font-medium text-xs">
                                {{ number_format($batch->live_weight_kg, 1, ',', '.') }} kg
                            </td>
                            @if($isOwnerProd)
                                <td class="whitespace-nowrap text-right text-brand-textGray text-xs">
                                    Rp {{ number_format($batch->effective_buy_price_per_kg, 0, ',', '.') }}
                                </td>
                                @php
                                    $netBatchModal = max(0, (float) $batch->raw_material_cost - (float) ($batch->remaining_cost ?? 0));
                                @endphp
                                <td class="whitespace-nowrap text-right font-semibold text-xs">
                                    Rp {{ number_format($netBatchModal, 0, ',', '.') }}
                                </td>
                            @endif
                            <td class="whitespace-nowrap text-right font-medium text-xs">
                                @php
                                    $remBirdDisplay = $batch->remaining_bird_count !== null
                                        ? (int) $batch->remaining_bird_count
                                        : ((float) ($batch->average_weight_per_bird ?? 0) > 0 ? (int) round((float) $batch->remaining_weight_kg / (float) $batch->average_weight_per_bird) : 0);
                                @endphp
                                {{ $remBirdDisplay }} ekor
                                <span class="block text-[10px] text-brand-textGray">±{{ number_format($batch->remaining_weight_kg, 1, ',', '.') }} kg</span>
                            </td>
                            @if($isOwnerProd)
                                <td class="whitespace-nowrap text-right text-xs text-brand-textGray">
                                    Rp {{ number_format($batch->remaining_cost, 0, ',', '.') }}
                                </td>
                            @endif
                            <td class="whitespace-nowrap text-right text-xs font-medium">
                                {{ number_format($batch->used_weight_kg, 1, ',', '.') }} kg
                                @if($isOwnerProd)
                                    <span class="block text-[10px] text-brand-textGray">Rp {{ number_format($batch->used_cost, 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right text-xs">
                                <span class="font-semibold text-brand-primary">{{ number_format($pos['sold_weight_kg'], 1, ',', '.') }} kg</span>
                                @if($isOwnerProd)
                                    <span class="block text-[10px] text-brand-textGray">Rp {{ number_format($pos['total_revenue'], 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right text-xs">
                                <span class="font-medium text-red-700">-{{ number_format($pos['shrinkage_kg'], 1, ',', '.') }} kg</span>
                                <span class="block text-[10px] text-brand-textGray">{{ $pos['shrinkage_pct'] }}%</span>
                            </td>
                            @if($isOwnerProd)
                                <td class="whitespace-nowrap text-right text-xs">
                                    <span class="font-bold {{ $pos['profit'] >= 0 ? 'text-emerald-700' : 'text-red-700' }}">
                                        Rp {{ number_format($pos['profit'], 0, ',', '.') }}
                                    </span>
                                </td>
                            @endif
                            <td class="text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button type="button" wire:click="openUpdateRemaining({{ $batch->id }})" class="btn text-xs py-1 px-2.5">
                                        Update sisa
                                    </button>
                                    <a href="{{ route('productions.show', $batch->id) }}" class="btn text-xs py-1 px-2.5 btn-primary">
                                        Detail batch
                                    </a>
                                    @if($isOwnerProd)
                                        <button type="button" wire:click="deleteBatch({{ $batch->id }})" wire:confirm="Hapus batch produksi {{ $batch->batch_number }}?" class="btn btn-danger text-xs py-1 px-2.5">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isOwnerProd ? 12 : 8 }}">
                                <div class="empty-state">Belum ada batch pemotongan ayam yang tercatat.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-[#eaeef2] p-5">
            {{ $batches->links() }}
        </div>
    </section>
</div>
