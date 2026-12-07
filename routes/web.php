<?php

use App\Http\Controllers\AcademicCalendarController;
use App\Http\Controllers\Admin\ExternalLinkController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Controllers\Api\RentalConflictController;
use App\Http\Controllers\Api\ShippingController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Catalog\CatalogController;
use App\Http\Controllers\Customer\InvoiceController as CustomerInvoiceController;
use App\Http\Controllers\Customer\PengajuanController as CustomerPengajuanController;
use App\Http\Controllers\Customer\RiwayatController as CustomerRiwayatController;
use App\Http\Controllers\Customer\TenantProfileController as CustomerTenantProfileController;
use App\Http\Controllers\Direktur\DashboardController as DirekturDashboardController;
use App\Http\Controllers\Direktur\MonitoringPesananController;
use App\Http\Controllers\Direktur\PemantauanController as DirekturController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\P3M\DashboardController as P3MDashboardController;
use App\Http\Controllers\P3M\OpsiController as P3MOpsiController;
use App\Http\Controllers\P3M\ProdukUnggulanController;
use App\Http\Controllers\Pengelola\DashboardController as PengelolaDashboardController;
use App\Http\Controllers\Pengelola\PesananController;
use App\Http\Controllers\Pengelola\ProductController as PengelolaProductController;
use App\Http\Controllers\PickupPhotoController;
use App\Http\Controllers\Pimpinan\DashboardController as PimpinanDashboardController;
use App\Http\Controllers\Pimpinan\ProductCurationController as PimpinanProductCurationController;
use App\Http\Controllers\Pimpinan\VerifikasiAkunController;
use App\Http\Controllers\Pimpinan\VerifikasiController as PimpinanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Rtpu\DashboardController as RtpuDashboardController;
use App\Http\Controllers\Rtpu\InvoiceController as RtpuInvoiceController;
use App\Http\Controllers\Rtpu\LayananController as RtpuLayananController;
use App\Http\Controllers\Rtpu\MetodeController as RtpuMetodeController;
use App\Http\Controllers\Rtpu\OpsiController as RtpuOpsiController;
use App\Http\Controllers\Rtpu\ProductCurationController as RtpuProductCurationController;
use App\Http\Controllers\Rtpu\RiwayatController as RtpuRiwayatController;
use App\Http\Controllers\Rtpu\StatusController as RtpuStatusController;
use App\Http\Controllers\Rtpu\TenantVerificationController;
use App\Http\Controllers\Rtpu\VerifikasiController as RtpuVerifikasiController;
use App\Http\Controllers\SuperAdmin\CategoryController as SuperAdminCategoryController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\FiturController as SuperAdminFiturController;
use App\Http\Controllers\SuperAdmin\HakAksesController as SuperAdminHakController;
use App\Http\Controllers\SuperAdmin\PengelolaApplicationController as SuperAdminPengelolaApplicationController;
use App\Http\Controllers\SuperAdmin\UsersController as SuperAdminUsersController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::post('/api/shipping/calculate', [ShippingController::class, 'calculate'])->name('api.shipping.calculate');
Route::get('/api/shipping/cities', [ShippingController::class, 'cities'])->name('api.shipping.cities');
Route::post('/api/rental/check-conflict', RentalConflictController::class)->name('api.rental.check-conflict');

Route::get('/', [CatalogController::class, 'index'])->name('home')->middleware('fitur:katalog');
Route::get('/katalog', [CatalogController::class, 'browse'])->name('catalog.index')->middleware('fitur:katalog');
Route::get('/catalog/{product:slug}', [CatalogController::class, 'show'])->name('catalog.show')->middleware('fitur:katalog');

// Tombol "Masuk untuk Checkout" di katalog publik menuju sini dulu: simpan URL
// checkout tujuan sebagai intended URL, baru redirect ke halaman login. Tanpa ini,
// setelah login guest selalu jatuh ke dashboard karena tidak pernah menyentuh
// route customer.pengajuan.create (yang ditangkap PreserveIntendedUrl) sebelum login.
Route::get('/lanjut-checkout', function (Request $request) {
    $target = $request->query('redirect_to');

    if ($target) {
        $parsed = parse_url($target);
        $sameHost = ! isset($parsed['host']) || $parsed['host'] === $request->getHost();
        $isRelativeOrSameHost = $sameHost && ! str_starts_with($target, '//');

        if ($isRelativeOrSameHost) {
            // Normalisasi ke URL absolut di host saat ini agar konsisten dengan
            // yang dibaca AuthenticatedSessionController/RegisteredUserController.
            $path = ($parsed['path'] ?? '/').(isset($parsed['query']) ? '?'.$parsed['query'] : '');
            session(['_intended_url' => url($path)]);
        }
    }

    return redirect()->route('login');
})->middleware('guest')->name('checkout.redirect-login');

// DEV-ONLY: UI Kit playground for design system review.
if (app()->environment('local')) {
    Route::get('/dev/ui-kit', function () {
        return Inertia::render('Dev/UiKit');
    })->name('dev.uikit');
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/kalender', [AcademicCalendarController::class, 'index'])->name('calendar.master')->middleware('role:admin_rtpu,admin_pengelola,admin_jurusan');
    Route::post('/kalender/tanggal-merah', [AcademicCalendarController::class, 'storeClosedDate'])->name('calendar.closed.store')->middleware('role:admin_rtpu');
    Route::delete('/kalender/tanggal-merah/{academicCalendarDate}', [AcademicCalendarController::class, 'destroyClosedDate'])->name('calendar.closed.destroy')->middleware('role:admin_rtpu');
    Route::get('/pickup/{pengajuan}/photo', PickupPhotoController::class)->name('pickup.photo');
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');

    Route::get('/hasil-jasa/{pengajuan}/{index}', [FileController::class, 'hasilJasa'])
        ->whereNumber('index')->name('hasil-jasa.download');

    Route::get('/berkas/{kind}/{id}/{index}', [FileController::class, 'show'])
        ->whereNumber(['id', 'index'])
        ->whereIn('kind', ['pengajuan-dokumen', 'produk-dokumen', 'bukti', 'tenant-ktp'])
        ->name('berkas.show');

    // Profil sendiri (Sprint 4 #1). Selalu memakai Auth::user(), tanpa parameter id,
    // sehingga user tidak bisa membuka/mengubah profil orang lain. Hapus akun dinonaktifkan.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit')->middleware(['fitur:profil', 'permission:profil,Lihat']);
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update')->middleware(['fitur:profil', 'permission:profil,Ubah']);

    // ---- Use-case model: Customer ----
    Route::middleware('role:customer')->prefix('pengajuan')->name('customer.pengajuan.')->group(function () {
        Route::get('/', [CustomerPengajuanController::class, 'index'])->name('index')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::get('/create', [CustomerPengajuanController::class, 'create'])->name('create')->middleware(['fitur:pengajuan', 'permission:pengajuan,Tambah']);
        Route::post('/', [CustomerPengajuanController::class, 'store'])->name('store')->middleware(['fitur:pengajuan', 'permission:pengajuan,Tambah']);
        Route::post('/hitung', [CustomerPengajuanController::class, 'hitung'])->name('hitung')->middleware(['fitur:pengajuan', 'permission:pengajuan,Tambah']);
        Route::get('/{pengajuan}', [CustomerPengajuanController::class, 'show'])->name('show')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::get('/{pengajuan}/edit', [CustomerPengajuanController::class, 'edit'])->name('edit')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}', [CustomerPengajuanController::class, 'update'])->name('update')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}/cancel', [CustomerPengajuanController::class, 'cancel'])->name('cancel')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}/reschedule', [CustomerPengajuanController::class, 'reschedule'])->name('reschedule')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}/terima', [CustomerPengajuanController::class, 'confirmReceipt'])->name('confirm-receipt')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}/jasa/selesai', [CustomerPengajuanController::class, 'confirmJasa'])->name('jasa.confirm')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::patch('/{pengajuan}/jasa/revisi', [CustomerPengajuanController::class, 'requestRevision'])->name('jasa.revision')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::post('/{pengajuan}/jasa/rating', [CustomerPengajuanController::class, 'rateJasa'])->name('jasa.rate')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::get('/{pengajuan}/bayar', [CustomerPengajuanController::class, 'bayar'])->name('bayar')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::post('/{pengajuan}/pembayaran', [CustomerPengajuanController::class, 'createPayment'])->name('pembayaran.create')->middleware(['fitur:pembayaran', 'permission:pembayaran,Tambah']);
        Route::get('/{pengajuan}/status-pembayaran', [CustomerPengajuanController::class, 'paymentStatus'])->name('pembayaran.status')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::post('/{pengajuan}/bukti', [CustomerPengajuanController::class, 'proof'])->name('proof')->middleware(['fitur:pembayaran', 'permission:pembayaran,Tambah']);
        Route::get('/{pengajuan}/invoice', [CustomerInvoiceController::class, 'show'])->name('invoice');
        Route::get('/{pengajuan}/invoice/print', [CustomerInvoiceController::class, 'print'])->name('invoice.print');
    });
    Route::get('/riwayat', [CustomerRiwayatController::class, 'index'])->name('customer.riwayat')->middleware('role:customer', 'fitur:pengajuan', 'permission:pengajuan,Lihat');
    Route::middleware('role:customer')->group(function () {
        Route::get('/tenant-profile', [CustomerTenantProfileController::class, 'show'])->name('customer.tenant.show');
        Route::post('/tenant-profile', [CustomerTenantProfileController::class, 'store'])->name('customer.tenant.store');
        Route::post('/pdp-consent', [CustomerTenantProfileController::class, 'consentPdp'])->name('customer.pdp.consent');
        Route::match(['get', 'post'], '/pengelola-application', fn () => abort(410));
        Route::match(['get', 'post'], '/pengelola-register', fn () => abort(410));
    });

    // ---- Use-case model: Admin P3M ----
    Route::middleware('role:admin_p3m')->prefix('p3m/produk-unggulan')->name('p3m.produk.')->group(function () {
        Route::get('/', [ProdukUnggulanController::class, 'index'])->name('index')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::post('/', [ProdukUnggulanController::class, 'store'])->name('store')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Tambah']);
        Route::get('/{produk}', [ProdukUnggulanController::class, 'show'])->name('show')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/{produk}/edit', [ProdukUnggulanController::class, 'edit'])->name('edit')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Ubah']);
        Route::patch('/{produk}', [ProdukUnggulanController::class, 'update'])->name('update')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Ubah']);
        Route::patch('/{produk}/cancel', [ProdukUnggulanController::class, 'cancel'])->name('cancel')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Ubah']);
        Route::get('/{produk}/opsi', [P3MOpsiController::class, 'index'])->name('opsi.index')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::post('/{produk}/opsi', [P3MOpsiController::class, 'store'])->name('opsi.store')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Tambah']);
        Route::patch('/opsi/{opsi}', [P3MOpsiController::class, 'update'])->name('opsi.update')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Ubah']);
        Route::delete('/opsi/{opsi}', [P3MOpsiController::class, 'destroy'])->name('opsi.destroy')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Ubah']);
    });
    Route::get('/p3m/riwayat', [ProdukUnggulanController::class, 'riwayat'])->name('p3m.riwayat')->middleware('role:admin_p3m', 'fitur:produk-unggulan', 'permission:produk-unggulan,Lihat');
    Route::get('/p3m/dashboard', P3MDashboardController::class)->name('p3m.dashboard')->middleware(['role:admin_p3m', 'fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);

    // ---- Use-case model: Admin RTPU ----
    Route::middleware('role:admin_rtpu')->prefix('rtpu')->name('rtpu.')->group(function () {
        Route::get('/dashboard', RtpuDashboardController::class)->name('dashboard')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::get('/verifikasi-akun', [VerifikasiAkunController::class, 'index'])->name('verify.akun')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::patch('/verifikasi-akun/{user}/approve', [VerifikasiAkunController::class, 'approve'])->name('verify.akun.approve')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::patch('/verifikasi-akun/{user}/reject', [VerifikasiAkunController::class, 'reject'])->name('verify.akun.reject')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::get('/verifikasi/layanan', [RtpuVerifikasiController::class, 'layanan'])->name('verify.layanan')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::get('/verifikasi/layanan/{id}', [RtpuVerifikasiController::class, 'layanan'])->name('verify.layanan.show')->where('id', '(?:prod-)?[0-9]+')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::get('/verifikasi/layanan/{pengajuan}/shipping', [RtpuVerifikasiController::class, 'shippingRates'])->name('verify.layanan.shipping')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::patch('/verifikasi/layanan/{id}/approve', [RtpuVerifikasiController::class, 'approveLayanan'])->name('verify.layanan.approve')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::patch('/verifikasi/layanan/{id}/reject', [RtpuVerifikasiController::class, 'rejectLayanan'])->name('verify.layanan.reject')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::get('/verifikasi/pembayaran', [RtpuVerifikasiController::class, 'pembayaran'])->name('verify.bayar')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::patch('/verifikasi/pembayaran/{proof}/accept', [RtpuVerifikasiController::class, 'acceptBayar'])->name('verify.bayar.accept')->middleware(['fitur:pembayaran', 'permission:pembayaran,Verifikasi']);
        Route::patch('/verifikasi/pembayaran/{proof}/reject', [RtpuVerifikasiController::class, 'rejectBayar'])->name('verify.bayar.reject')->middleware(['fitur:pembayaran', 'permission:pembayaran,Verifikasi']);
        Route::post('/pengajuan/{pengajuan}/invoice', [RtpuInvoiceController::class, 'store'])->name('invoice.store')->middleware(['fitur:pembayaran', 'permission:pembayaran,Tambah']);
        Route::get('/invoices/{invoice}', [RtpuInvoiceController::class, 'show'])->name('invoice.show')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::get('/invoices/{invoice}/print', [RtpuInvoiceController::class, 'print'])->name('invoice.print')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::patch('/invoices/{invoice}/cancel', [RtpuInvoiceController::class, 'cancel'])->name('invoice.cancel')->middleware(['fitur:pembayaran', 'permission:pembayaran,Ubah']);
        Route::get('/verifikasi/produk', [RtpuProductCurationController::class, 'index'])->name('verify.produk')->middleware(['fitur:verifikasi', 'permission:verifikasi,Lihat']);
        Route::patch('/verifikasi/produk/{produk}/verify', [RtpuProductCurationController::class, 'verify'])->name('verify.produk.verify')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::patch('/verifikasi/produk/{produk}/reject', [RtpuProductCurationController::class, 'reject'])->name('verify.produk.reject')->middleware(['fitur:verifikasi', 'permission:verifikasi,Verifikasi']);
        Route::get('/status', [RtpuStatusController::class, 'index'])->name('status')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::patch('/status/{pengajuan}', [RtpuStatusController::class, 'update'])->name('status.update')->middleware(['fitur:pengajuan', 'permission:pengajuan,Ubah']);
        Route::get('/pesanan', [PesananController::class, 'index'])->name('pesanan.index')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::patch('/pesanan/{pengajuan}', [PesananController::class, 'update'])->name('pesanan.update')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::get('/layanan', [RtpuLayananController::class, 'index'])->name('layanan')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::get('/layanan/create', [RtpuLayananController::class, 'create'])->name('layanan.form')->middleware(['fitur:katalog', 'permission:katalog,Tambah']);
        Route::post('/layanan', [RtpuLayananController::class, 'store'])->name('layanan.store')->middleware(['fitur:katalog', 'permission:katalog,Tambah']);
        Route::get('/layanan/{product}/edit', [RtpuLayananController::class, 'edit'])->name('layanan.edit')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::patch('/layanan/{product}', [RtpuLayananController::class, 'update'])->name('layanan.update')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::delete('/layanan/{product}', [RtpuLayananController::class, 'destroy'])->name('layanan.destroy')->middleware(['fitur:katalog', 'permission:katalog,Hapus']);
        Route::get('/layanan/{product}/opsi', [RtpuOpsiController::class, 'index'])->name('opsi.index')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::post('/layanan/{product}/opsi', [RtpuOpsiController::class, 'store'])->name('opsi.store')->middleware(['fitur:katalog', 'permission:katalog,Tambah']);
        Route::patch('/opsi/{opsi}', [RtpuOpsiController::class, 'update'])->name('opsi.update')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::delete('/opsi/{opsi}', [RtpuOpsiController::class, 'destroy'])->name('opsi.destroy')->middleware(['fitur:katalog', 'permission:katalog,Hapus']);
        Route::get('/metode', [RtpuMetodeController::class, 'index'])->name('metode')->middleware(['fitur:pembayaran', 'permission:pembayaran,Lihat']);
        Route::post('/metode', [RtpuMetodeController::class, 'store'])->name('metode.store')->middleware(['fitur:pembayaran', 'permission:pembayaran,Tambah']);
        Route::patch('/metode/{metode}', [RtpuMetodeController::class, 'update'])->name('metode.update')->middleware(['fitur:pembayaran', 'permission:pembayaran,Ubah']);
        Route::delete('/metode/{metode}', [RtpuMetodeController::class, 'destroy'])->name('metode.destroy')->middleware(['fitur:pembayaran', 'permission:pembayaran,Hapus']);
        Route::get('/riwayat', [RtpuRiwayatController::class, 'index'])->name('riwayat')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::get('/tenants', [TenantVerificationController::class, 'index'])->name('tenants.index')->middleware(['fitur:tenant', 'permission:tenant,Lihat']);
        Route::patch('/tenants/{tenantProfile}/verify', [TenantVerificationController::class, 'verify'])->name('tenants.verify')->middleware(['fitur:tenant', 'permission:tenant,Verifikasi']);
        Route::get('/reports', [ReportController::class, 'index'])->name('reports')->middleware(['fitur:laporan', 'permission:laporan,Lihat']);
    });

    // ---- Use-case model: Pimpinan RTPU ----
    Route::middleware('role:pimpinan_rtpu')->prefix('pimpinan')->name('pimpinan.')->group(function () {
        Route::get('/dashboard', PimpinanDashboardController::class)->name('dashboard')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/verifikasi-akun', [VerifikasiAkunController::class, 'index'])->name('verify.akun')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::patch('/verifikasi-akun/{user}/approve', [VerifikasiAkunController::class, 'approve'])->name('verify.akun.approve')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        Route::patch('/verifikasi-akun/{user}/reject', [VerifikasiAkunController::class, 'reject'])->name('verify.akun.reject')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        Route::get('/verifikasi-produk', [PimpinanProductCurationController::class, 'index'])->name('verify.produk')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/verifikasi', [PimpinanController::class, 'index'])->name('verify')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        // Persetujuan final produk katalog (dari ProductCurationController, model Product).
        Route::patch('/verifikasi-produk/{product}/approve', [PimpinanProductCurationController::class, 'approve'])->name('verify.produk.approve')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        Route::patch('/verifikasi-produk/{product}/reject', [PimpinanProductCurationController::class, 'reject'])->name('verify.produk.reject')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        // Verifikasi Produk Unggulan P3M (dari VerifikasiController, model ProdukUnggulan).
        Route::patch('/verifikasi/{produk}/approve', [PimpinanController::class, 'approve'])->name('verify.approve')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        Route::patch('/verifikasi/{produk}/reject', [PimpinanController::class, 'reject'])->name('verify.reject')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Verifikasi']);
        Route::get('/pengajuan', [PimpinanController::class, 'pengajuan'])->name('pengajuan')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::patch('/pengajuan/{pengajuan}/approve', [PimpinanController::class, 'approvePengajuan'])->name('pengajuan.approve')->middleware(['fitur:pengajuan', 'permission:pengajuan,Verifikasi']);
        Route::patch('/pengajuan/{pengajuan}/reject', [PimpinanController::class, 'rejectPengajuan'])->name('pengajuan.reject')->middleware(['fitur:pengajuan', 'permission:pengajuan,Verifikasi']);
        Route::get('/pemantauan', [PimpinanController::class, 'monitor'])->name('monitor')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/riwayat', [PimpinanController::class, 'riwayat'])->name('riwayat')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/reports', [ReportController::class, 'index'])->name('reports')->middleware(['fitur:laporan', 'permission:laporan,Lihat']);
    });

    // ---- Use-case model: Direktur (read-only) ----
    Route::middleware('role:direktur')->prefix('direktur')->name('direktur.')->group(function () {
        Route::get('/dashboard', DirekturDashboardController::class)->name('dashboard')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/dashboard/ekspor', [DirekturDashboardController::class, 'export'])->name('dashboard.export')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat', 'throttle:20,1']);
        Route::get('/pemantauan', [DirekturController::class, 'monitor'])->name('monitor')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/monitoring-pesanan', [MonitoringPesananController::class, 'index'])->name('monitoring-pesanan')->middleware(['fitur:pengajuan', 'permission:pengajuan,Lihat']);
        Route::get('/riwayat', [DirekturController::class, 'riwayat'])->name('riwayat')->middleware(['fitur:produk-unggulan', 'permission:produk-unggulan,Lihat']);
        Route::get('/reports', [ReportController::class, 'index'])->name('reports')->middleware(['fitur:laporan', 'permission:laporan,Lihat']);
    });

    // ---- Use-case model: Super Admin ----
    Route::middleware('role:super_admin')->prefix('superadmin')->name('superadmin.')->group(function () {
        Route::get('/dashboard', SuperAdminDashboardController::class)->name('dashboard')->middleware('fitur:pengguna');
        Route::get('/users', [SuperAdminUsersController::class, 'index'])->name('users')->middleware('fitur:pengguna');
        Route::post('/users', [SuperAdminUsersController::class, 'store'])->name('users.store')->middleware('fitur:pengguna');
        Route::patch('/users/{user}', [SuperAdminUsersController::class, 'update'])->name('users.update')->middleware('fitur:pengguna');
        Route::delete('/users/{user}', [SuperAdminUsersController::class, 'destroy'])->name('users.destroy')->middleware('fitur:pengguna');
        Route::patch('/users/{user}/toggle', [SuperAdminUsersController::class, 'toggle'])->name('users.toggle')->middleware('fitur:pengguna');
        Route::get('/hak-akses', [SuperAdminHakController::class, 'index'])->name('hakakses')->middleware('fitur:hak-akses');
        Route::post('/hak-akses', [SuperAdminHakController::class, 'save'])->name('hakakses.save')->middleware('fitur:hak-akses');
        Route::get('/fitur', [SuperAdminFiturController::class, 'index'])->name('fitur')->middleware('fitur:fitur');
        Route::post('/fitur', [SuperAdminFiturController::class, 'store'])->name('fitur.store')->middleware('fitur:fitur');
        Route::patch('/fitur/{fitur}', [SuperAdminFiturController::class, 'update'])->name('fitur.update')->middleware('fitur:fitur');
        Route::delete('/fitur/{fitur}', [SuperAdminFiturController::class, 'destroy'])->name('fitur.destroy')->middleware('fitur:fitur');
        Route::get('/pengelola-applications', [SuperAdminPengelolaApplicationController::class, 'index'])->name('pengelola.index')->middleware('fitur:pengguna');
        Route::get('/pengelola-applications/{application}', [SuperAdminPengelolaApplicationController::class, 'show'])->name('pengelola.show')->middleware('fitur:pengguna');
        Route::patch('/pengelola-applications/{application}/approve', [SuperAdminPengelolaApplicationController::class, 'approve'])->name('pengelola.approve')->middleware('fitur:pengguna');
        Route::patch('/pengelola-applications/{application}/reject', [SuperAdminPengelolaApplicationController::class, 'reject'])->name('pengelola.reject')->middleware('fitur:pengguna');

        // Kelola sub-kategori produk
        Route::get('/kategori', [SuperAdminCategoryController::class, 'index'])->name('kategori.index')->middleware('fitur:pengguna');
        Route::post('/kategori', [SuperAdminCategoryController::class, 'store'])->name('kategori.store')->middleware('fitur:pengguna');
        Route::patch('/kategori/{category}', [SuperAdminCategoryController::class, 'update'])->name('kategori.update')->middleware('fitur:pengguna');
        Route::patch('/kategori/{category}/toggle', [SuperAdminCategoryController::class, 'toggle'])->name('kategori.toggle')->middleware('fitur:pengguna');
    });

    // ---- Use-case model: Admin Pengelola Unit ----
    Route::middleware('role:admin_pengelola,admin_jurusan')->prefix('pengelola')->name('pengelola.')->group(function () {
        Route::get('/dashboard', PengelolaDashboardController::class)->name('dashboard')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::get('/pesanan', [PesananController::class, 'index'])->name('pesanan.index')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::patch('/pesanan/{pengajuan}', [PesananController::class, 'update'])->name('pesanan.update')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::get('/produk', [PengelolaProductController::class, 'index'])->name('produk.index')->middleware(['fitur:katalog', 'permission:katalog,Lihat']);
        Route::get('/produk/create', [PengelolaProductController::class, 'create'])->name('produk.create')->middleware(['fitur:katalog', 'permission:katalog,Tambah']);
        Route::post('/produk', [PengelolaProductController::class, 'store'])->name('produk.store')->middleware(['fitur:katalog', 'permission:katalog,Tambah']);
        Route::get('/produk/{product}/edit', [PengelolaProductController::class, 'edit'])->name('produk.edit')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::match(['put', 'patch'], '/produk/{product}', [PengelolaProductController::class, 'update'])->name('produk.update')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
        Route::delete('/produk/{product}', [PengelolaProductController::class, 'destroy'])->name('produk.destroy')->middleware(['fitur:katalog', 'permission:katalog,Hapus']);
        Route::post('/produk/{product}/submit', [PengelolaProductController::class, 'submit'])->name('produk.submit')->middleware(['fitur:katalog', 'permission:katalog,Ubah']);
    });

    Route::middleware('role:admin_rtpu')->prefix('admin')->name('admin.')->group(function () {
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::patch('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::get('tax-rates', [TaxRateController::class, 'index'])->name('tax-rates.index')->middleware(['fitur:master-pajak', 'permission:master-pajak,Lihat']);
        Route::post('tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store')->middleware(['fitur:master-pajak', 'permission:master-pajak,Tambah']);
        Route::patch('tax-rates/{taxRate}', [TaxRateController::class, 'update'])->name('tax-rates.update')->middleware(['fitur:master-pajak', 'permission:master-pajak,Ubah']);
        Route::delete('tax-rates/{taxRate}', [TaxRateController::class, 'destroy'])->name('tax-rates.destroy')->middleware(['fitur:master-pajak', 'permission:master-pajak,Hapus']);
        Route::resource('external-links', ExternalLinkController::class)
            ->except(['show', 'create', 'edit'])
            ->names('external-links');
    });
});

// SSO PNJ — registered only when the flag is on, so both URIs 404 otherwise.
if (config('services.sso.enabled')) {
    Route::middleware('guest')->group(function () {
        Route::get('/sso/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
        Route::get('/sso/callback', [SsoController::class, 'callback'])->name('sso.callback');
    });
}

// Google OAuth 2.0 — registered only when credentials are configured.
if (config('services.google.client_id') && config('services.google.client_secret')) {
    Route::middleware('guest')->group(function () {
        Route::get('/auth/google/redirect', [SsoController::class, 'googleRedirect'])->name('google.redirect');
        Route::get('/auth/google/callback', [SsoController::class, 'googleCallback'])->name('google.callback');
    });
}

require __DIR__.'/auth.php';

Route::middleware('auth')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
});
