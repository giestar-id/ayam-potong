<div>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Transaksi</p>
            <h1 class="page-title">Penjualan & Piutang</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(auth()->user()?->isOwner())
                <a href="{{ route('reports.sales.export', array_filter(['format' => 'pdf', 'start_date' => $startDate, 'end_date' => $endDate, 'status' => $status, 'search' => $search])) }}" target="_blank" class="btn"><x-icon name="print"/>Ekspor PDF</a>
                <button type="button" wire:click="openManualSaleModal" class="btn"><x-icon name="plus"/>Input transaksi manual</button>
            @endif
            <a href="{{ route('sales.pos') }}" class="btn btn-primary"><x-icon name="plus"/>Transaksi kasir baru</a>
        </div>
    </div>
    <x-feedback/>

    <!-- 4 Stat Cards Ringkasan Omzet, Modal Terpakai, Keuntungan & Sisa Modal (Khusus Owner) -->
    @if(auth()->user()?->isOwner())
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat label="Omzet kasir hari ini" :value="'Rp ' . number_format($todayRevenue, 0, ',', '.')" :note="number_format($todaySoldKg, 1, ',', '.') . ' kg terjual hari ini'" icon="sales"/>
            <x-stat label="Modal kotor terpakai" :value="'Rp ' . number_format($usedBatchCost, 0, ',', '.')" :note="number_format($usedBatchKg, 1, ',', '.') . ' kg ayam keluar (awal - sisa)'" icon="box"/>
            <x-stat label="Keuntungan hari ini" :value="'Rp ' . number_format($profitToday, 0, ',', '.')" note="Laba kotor = omzet - modal keluar" icon="wallet"/>
            <x-stat label="Sisa modal ayam" :value="'Rp ' . number_format($remainingBatchCost, 0, ',', '.')" :note="number_format($remainingBatchKg, 1, ',', '.') . ' kg sisa tersimpan'" icon="leaf"/>
        </div>
    @endif

    <!-- Modal Input Transaksi Penjualan Manual (Khusus Owner) -->
    @if($showManualSaleModal && auth()->user()?->isOwner())
        <div class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-950/50 backdrop-blur-sm sm:backdrop-blur-md" x-data @keydown.escape.window="$wire.closeManualSaleModal()">
            <section role="dialog" aria-modal="true" class="panel relative max-h-[92dvh] w-full max-w-2xl overflow-y-auto p-4 sm:p-6 shadow-2xl">
                <div class="mb-4 flex items-start justify-between gap-3 border-b border-brand-border pb-3">
                    <div>
                        <p class="eyebrow text-[10px]">Khusus Owner</p>
                        <h2 class="text-base sm:text-lg font-bold">Input Transaksi Penjualan Manual</h2>
                        <p class="mt-0.5 text-xs text-brand-textGray">Catat riwayat penjualan langsung (stok produk & arus kas otomatis disesuaikan).</p>
                    </div>
                    <button type="button" class="btn text-xs py-1.5 px-2.5" wire:click="closeManualSaleModal" aria-label="Tutup">
                        <x-icon name="close"/>
                    </button>
                </div>

                @error('manualSaleGeneral')
                    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs font-medium text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                <form wire:submit="saveManualSale" class="space-y-4">
                    <!-- Baris 1: Tanggal & Pelanggan -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="field text-xs">
                            Tanggal transaksi *
                            <input wire:model="manualDate" type="date" class="input text-xs" required>
                            @error('manualDate') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                        <label class="field text-xs">
                            Pelanggan {{ $manualPaymentMethod === 'tempo' ? '*' : '(opsional)' }}
                            <select wire:model.live="manualCustomerId" class="input text-xs">
                                <option value="">Pelanggan Umum (Walk-in)</option>
                                @foreach($allCustomers as $cust)
                                    <option value="{{ $cust->id }}">
                                        {{ $cust->name }}{{ $cust->discount_type !== 'none' && $cust->discount_value > 0 ? ' (Diskon ' . ($cust->discount_type === 'percent' ? $cust->discount_value . '%' : 'Rp ' . number_format($cust->discount_value, 0, ',', '.')) . ')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('manualCustomerId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    <!-- Baris 2: Daftar Item Produk Dinamis -->
                    <div class="rounded-xl border border-brand-border bg-brand-bgMain/60 p-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-brand-textDark">Daftar Produk Terjual *</span>
                            <button type="button" wire:click="addManualItem" class="btn text-xs py-1 px-2.5">
                                <x-icon name="plus"/>Tambah baris
                            </button>
                        </div>

                        <div class="space-y-2.5">
                            @foreach($manualItems as $idx => $item)
                                @php
                                    $rowSubtotal = round(max(0, (float)($item['quantity'] ?? 0)) * max(0, (float)($item['unit_price'] ?? 0)));
                                @endphp
                                <div wire:key="manual-item-{{ $idx }}" class="rounded-lg border border-brand-border bg-white p-2.5">
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-12 sm:items-end">
                                        <div class="sm:col-span-5">
                                            <label class="block text-[11px] font-medium text-brand-textGray mb-1">Produk</label>
                                            <select wire:model.live="manualItems.{{ $idx }}.product_id" class="input text-xs py-1.5" required>
                                                <option value="">-- Pilih Produk --</option>
                                                @foreach($activeProducts as $prod)
                                                    <option value="{{ $prod->id }}">
                                                        {{ $prod->name }} (Stok: {{ number_format((float)$prod->stock, 1, ',', '.') }} {{ $prod->unit }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error("manualItems.{$idx}.product_id") <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                                        </div>
                                        <div class="grid grid-cols-2 gap-2 sm:col-span-5">
                                            <div>
                                                <label class="block text-[11px] font-medium text-brand-textGray mb-1">Qty / Berat</label>
                                                <input wire:model.live="manualItems.{{ $idx }}.quantity" type="number" step="0.01" min="0.01" class="input text-xs py-1.5" placeholder="1" required>
                                                @error("manualItems.{$idx}.quantity") <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-medium text-brand-textGray mb-1">Harga Satuan (Rp)</label>
                                                <input wire:model.live="manualItems.{{ $idx }}.unit_price" type="number" step="100" min="0" class="input text-xs py-1.5" placeholder="0" required>
                                                @error("manualItems.{$idx}.unit_price") <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                                            </div>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 sm:col-span-2 sm:justify-end">
                                            <span class="text-xs font-bold text-brand-primary sm:hidden">
                                                Subtotal: Rp {{ number_format($rowSubtotal, 0, ',', '.') }}
                                            </span>
                                            @if(count($manualItems) > 1)
                                                <button type="button" wire:click="removeManualItem({{ $idx }})" class="btn btn-danger text-xs py-1.5 px-2" title="Hapus baris">
                                                    <x-icon name="trash"/>
                                                </button>
                                            @else
                                                <span class="hidden sm:inline text-xs font-semibold text-brand-textDark">Rp {{ number_format($rowSubtotal, 0, ',', '.') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    @if(count($manualItems) > 1)
                                        <div class="mt-1.5 hidden sm:flex justify-end text-[11px] text-brand-textGray">
                                            Subtotal baris: <strong class="ml-1 text-brand-textDark">Rp {{ number_format($rowSubtotal, 0, ',', '.') }}</strong>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- Baris 3: Diskon & Metode Pembayaran -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="grid grid-cols-2 gap-2">
                            <label class="field text-xs">
                                Diskon
                                <select wire:model.live="manualDiscountType" class="input text-xs">
                                    <option value="none">Tanpa diskon</option>
                                    <option value="percent">Persen (%)</option>
                                    <option value="fixed">Nominal (Rp)</option>
                                </select>
                            </label>
                            <label class="field text-xs">
                                Nilai diskon
                                <input wire:model.live="manualDiscountValue" type="number" step="any" min="0" class="input text-xs" @disabled($manualDiscountType === 'none')>
                                @error('manualDiscountValue') <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                            </label>
                        </div>

                        <div class="field text-xs">
                            <span>Metode pembayaran *</span>
                            <div class="mt-1 grid grid-cols-2 gap-2">
                                <button type="button" wire:click="$set('manualPaymentMethod', 'cash')" class="rounded-lg border px-3 py-2 text-xs font-semibold transition {{ $manualPaymentMethod === 'cash' ? 'border-brand-primary bg-brand-primary text-white' : 'border-brand-border bg-white text-brand-textGray hover:bg-slate-50' }}">
                                    Tunai / Lunas
                                </button>
                                <button type="button" wire:click="$set('manualPaymentMethod', 'tempo')" class="rounded-lg border px-3 py-2 text-xs font-semibold transition {{ $manualPaymentMethod === 'tempo' ? 'border-amber-600 bg-amber-600 text-white' : 'border-brand-border bg-white text-brand-textGray hover:bg-slate-50' }}">
                                    Tempo / Piutang
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Baris 4 (Jika Tempo): DP & Jatuh Tempo -->
                    @if($manualPaymentMethod === 'tempo')
                        <div class="grid grid-cols-1 gap-3 rounded-xl border border-amber-200 bg-amber-50/70 p-3 sm:grid-cols-2">
                            <label class="field text-xs">
                                Uang muka / DP diterima (Rp)
                                <input wire:model.live="manualPaidAmount" type="number" step="1000" min="0" class="input text-xs bg-white" placeholder="0 jika belum bayar">
                                @error('manualPaidAmount') <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                            </label>
                            <label class="field text-xs">
                                Tanggal jatuh tempo *
                                <input wire:model="manualDueDate" type="date" class="input text-xs bg-white" required>
                                @error('manualDueDate') <span class="text-[11px] text-red-600">{{ $message }}</span> @enderror
                            </label>
                        </div>
                    @endif

                    <!-- Baris 5: Catatan -->
                    <label class="field text-xs">
                        Catatan (opsional)
                        <input wire:model="manualNotes" type="text" class="input text-xs" placeholder="Misal: Pesanan WhatsApp / nota susulan">
                    </label>

                    <!-- Ringkasan Total Live -->
                    <div class="rounded-xl border border-brand-border bg-slate-50 p-3.5 text-xs space-y-1.5">
                        <div class="flex justify-between text-brand-textGray">
                            <span>Subtotal</span>
                            <span>Rp {{ number_format($manualTotals['subtotal'], 0, ',', '.') }}</span>
                        </div>
                        @if($manualTotals['discount_amount'] > 0)
                            <div class="flex justify-between text-emerald-700">
                                <span>Diskon</span>
                                <span>- Rp {{ number_format($manualTotals['discount_amount'], 0, ',', '.') }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between border-t border-brand-border pt-2 text-sm font-bold text-brand-textDark">
                            <span>Total Tagihan</span>
                            <span class="text-brand-primary">Rp {{ number_format($manualTotals['grand_total'], 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap justify-end gap-2 pt-2 border-t border-brand-border">
                        <button type="button" wire:click="closeManualSaleModal" class="btn text-xs py-2 px-4">Batal</button>
                        <button type="submit" class="btn btn-primary text-xs py-2 px-4" wire:loading.attr="disabled">
                            <x-icon name="check"/>
                            <span wire:loading.remove wire:target="saveManualSale">Simpan Transaksi</span>
                            <span wire:loading wire:target="saveManualSale">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    <!-- Modal Catat Pembayaran Piutang (PRD 3.5) -->
    @if($selectedSaleId)
        @php
            $selectedSale = \App\Models\Sale::with('customer')->find($selectedSaleId);
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50 backdrop-blur-sm sm:backdrop-blur-md" x-data @keydown.escape.window="$wire.closeDebtPayment()">
            <section role="dialog" aria-modal="true" class="panel relative max-h-[90dvh] overflow-y-auto p-4 shadow-2xl" style="max-width: 380px; width: 100%;">
                <div class="mb-2.5 flex items-start justify-between gap-2 border-b border-brand-border pb-2">
                    <div>
                        <p class="eyebrow text-[10px]">Pelunasan piutang</p>
                        <h2 class="text-sm font-bold truncate max-w-[220px]">Bayar piutang: {{ $selectedSale->invoice_number }}</h2>
                        <p class="mt-0.5 text-[11px] text-brand-textGray">{{ $selectedSale->customer?->name ?? 'Pelanggan umum' }}</p>
                    </div>
                    <button type="button" class="btn text-xs py-1 px-2" wire:click="closeDebtPayment" aria-label="Tutup"><x-icon name="close"/></button>
                </div>

                <div class="mb-2.5 grid grid-cols-2 gap-2 rounded-lg bg-brand-bgMain p-2.5 text-xs">
                    <div>
                        <p class="text-[10px] text-brand-textGray">Total tagihan</p>
                        <p class="mt-0.5 font-semibold">Rp {{ number_format($selectedSale->grand_total, 0, ',', '.') }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] text-brand-textGray">Sisa piutang</p>
                        <p class="mt-0.5 font-semibold text-amber-700">Rp {{ number_format($selectedSale->remaining_debt, 0, ',', '.') }}</p>
                    </div>
                </div>

                <form wire:submit="saveDebtPayment" class="space-y-2.5">
                    <label class="field text-xs">
                        Nominal bayar (Rp)
                        <input wire:model="debtPayAmount" type="number" step="1000" class="input text-xs font-semibold" required>
                    </label>
                    @error('debtPayAmount') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    <label class="field text-xs">
                        Catatan (opsional)
                        <input wire:model="debtPayNotes" type="text" class="input text-xs" placeholder="Misal: transfer / titip">
                    </label>

                    <p class="text-[10px] leading-tight text-brand-textGray">
                        Langsung mengurangi piutang & dicatat ke kas.
                    </p>

                    <div class="flex justify-end gap-2 pt-2 border-t border-brand-border">
                        <button type="button" wire:click="closeDebtPayment" class="btn text-xs py-1.5 px-3">Batal</button>
                        <button type="submit" class="btn btn-primary text-xs py-1.5 px-3" wire:loading.attr="disabled">
                            <x-icon name="check"/>Simpan
                        </button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    <!-- Data Table & Filters Panel -->
    <section class="panel overflow-hidden">
        <div class="filters">
            <label class="field flex-1 min-w-40">
                Cari nota / pelanggan
                <input wire:model.live.debounce.300ms="search" class="input" placeholder="Nomor nota atau nama pelanggan...">
            </label>
            <label class="field">
                Status pembayaran
                <select wire:model.live="status" class="input">
                    <option value="">Semua status</option>
                    <option value="paid">Lunas</option>
                    <option value="partial">Sebagian (DP)</option>
                    <option value="unpaid">Belum lunas (Piutang)</option>
                </select>
            </label>
            <label class="field">
                Dari tanggal
                <input wire:model.live="startDate" type="date" class="input">
            </label>
            <label class="field">
                Sampai tanggal
                <input wire:model.live="endDate" type="date" class="input">
            </label>
        </div>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nomor nota</th>
                        <th>Tanggal</th>
                        <th>Pelanggan</th>
                        <th class="text-right">Total tagihan</th>
                        <th class="text-right">Dibayar</th>
                        <th class="text-right">Sisa piutang</th>
                        <th>Jatuh tempo</th>
                        <th>Status</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sales as $sale)
                        <tr wire:key="sale-{{ $sale->id }}">
                            <td class="font-semibold text-brand-primary">
                                <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank">{{ $sale->invoice_number }}</a>
                            </td>
                            <td class="whitespace-nowrap text-brand-textGray">
                                {{ $sale->transaction_date ? $sale->transaction_date->translatedFormat('d/m/Y') : '-' }}
                            </td>
                            <td>
                                <div>{{ $sale->customer?->name ?? 'Pelanggan umum' }}</div>
                                <div class="text-[11px] text-brand-textGray">Kasir: {{ $sale->user?->name ?? 'Kasir' }}</div>
                            </td>
                            <td class="whitespace-nowrap text-right font-medium">Rp {{ number_format($sale->grand_total, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right text-brand-textGray">Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right font-semibold text-amber-700">
                                {{ (float) $sale->remaining_debt > 0 ? 'Rp ' . number_format($sale->remaining_debt, 0, ',', '.') : '-' }}
                            </td>
                            <td class="whitespace-nowrap text-brand-textGray">
                                @if($sale->due_date && $sale->payment_status !== 'paid')
                                    <span class="{{ $sale->due_date->isPast() ? 'text-red-700 font-semibold' : '' }}">
                                        {{ $sale->due_date->translatedFormat('d/m/Y') }}
                                        @if($sale->due_date->isPast())
                                            <span class="badge badge-danger ml-1">Terlambat</span>
                                        @endif
                                    </span>
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                @if($sale->payment_status === 'paid')
                                    <span class="badge">Lunas</span>
                                @elseif($sale->payment_status === 'partial')
                                    <span class="badge badge-warning">Sebagian (DP)</span>
                                @else
                                    <span class="badge badge-danger">Tempo</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    @if($sale->payment_status !== 'paid')
                                        <button type="button" wire:click="openDebtPayment({{ $sale->id }})" class="btn text-xs py-1 px-2.5">
                                            Bayar piutang
                                        </button>
                                    @endif
                                    <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank" class="btn text-xs py-1 px-2.5">
                                        Lihat nota
                                    </a>
                                    @if(auth()->user()?->isOwner())
                                        <button
                                            type="button"
                                            wire:click="deleteSale({{ $sale->id }})"
                                            wire:confirm="Yakin ingin menghapus transaksi {{ $sale->invoice_number }}? Stok produk akan dikembalikan dan pencatatan kas/piutang terkait akan dihapus."
                                            class="btn text-xs py-1 px-2.5 border-red-200 bg-red-50 text-red-700 hover:bg-red-100"
                                        >
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">Tidak ada transaksi penjualan yang sesuai dengan filter.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-[#eaeef2] p-5">
            {{ $sales->links() }}
        </div>
    </section>
</div>
