<?php

use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SaleReceiptController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureOwner;
use App\Livewire\Auth\Login;
use App\Livewire\Cash\Index as CashIndex;
use App\Livewire\Customers\Index as CustomerIndex;
use App\Livewire\Dashboard;
use App\Livewire\Employees\Index as EmployeeIndex;
use App\Livewire\Payrolls\Index as PayrollIndex;
use App\Livewire\Productions\Form as ProductionForm;
use App\Livewire\Productions\Index as ProductionIndex;
use App\Livewire\Productions\Show as ProductionShow;
use App\Livewire\Products\Form as ProductForm;
use App\Livewire\Products\Index as ProductIndex;
use App\Livewire\Sales\Index as SaleIndex;
use App\Livewire\Sales\Pos;
use App\Livewire\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

// Authenticated Routes (Owner & Pegawai)
Route::middleware(['auth', 'auth.session', EnsureActiveUser::class])->group(function () {
    // Beranda / Dashboard
    Route::get('/', Dashboard::class)->name('dashboard');

    // Logout
    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/login');
    })->name('logout');

    // Produksi Ayam Hidup -> Potongan
    Route::get('/productions', ProductionIndex::class)->name('productions.index');
    Route::get('/productions/form', ProductionForm::class)->name('productions.form');
    Route::get('/productions/{id}', ProductionShow::class)->name('productions.show');

    // Kasir / POS & Nota
    Route::get('/sales/pos', Pos::class)->name('sales.pos');
    Route::get('/sales/{sale}/receipt', SaleReceiptController::class)->name('sales.receipt');

    // Penjualan
    Route::get('/sales', SaleIndex::class)->name('sales.index');

    // Produk & Stok (Daftar & Restok bisa diakses Pegawai; Form Tambah/Edit khusus Owner)
    Route::get('/products', ProductIndex::class)->name('products.index');

    // Pelanggan (Bisa diakses Owner & Pegawai)
    Route::get('/customers', CustomerIndex::class)->name('customers.index');

    // Khusus Owner (Diproteksi EnsureOwner)
    Route::middleware(EnsureOwner::class)->group(function () {
        // Tambah & Edit Produk (HPP/Harga/Foto)
        Route::get('/products/form/{id?}', ProductForm::class)->name('products.form');

        // Ekspor Laporan PDF (Khusus Owner)
        Route::get('/reports/dashboard/export', [ReportExportController::class, 'exportDashboard'])->name('reports.dashboard.export');
        Route::get('/reports/sales/export', [ReportExportController::class, 'exportSales'])->name('reports.sales.export');

        // Tim Pegawai & Penggajian
        Route::get('/employees', EmployeeIndex::class)->name('employees.index');
        Route::get('/payrolls', PayrollIndex::class)->name('payrolls.index');

        // Buku Kas (Pemasukan & Pengeluaran)
        Route::get('/cash', CashIndex::class)->name('cash.index');
        Route::get('/reports/cash/export', [ReportExportController::class, 'exportCash'])->name('reports.cash.export');

        // Pengaturan
        Route::get('/settings', Settings::class)->name('settings');
    });
});

// Signed Export Routes (untuk unduh Excel & cetak PDF dari aplikasi Mobile)
Route::middleware('signed')->group(function () {
    Route::get('/exports/dashboard', [ReportExportController::class, 'exportDashboard'])->name('reports.signed.dashboard');
    Route::get('/exports/sales', [ReportExportController::class, 'exportSales'])->name('reports.signed.sales');
    Route::get('/exports/cash', [ReportExportController::class, 'exportCash'])->name('reports.signed.cash');
});
