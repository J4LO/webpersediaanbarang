<?php

use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangKeluarController;
use App\Http\Controllers\BarangMasukController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PersediaanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'permission:dashboard,read'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [NotificationController::class, 'show'])->name('notifications.show');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->middleware('permission:pengaturan,read')
        ->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])
        ->middleware('permission:pengaturan,update')
        ->name('profile.update');
    Route::patch('/profile/inventory-notifications', [ProfileController::class, 'updateInventoryNotifications'])
        ->middleware('permission:pengaturan,update')
        ->name('profile.inventory-notifications.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->middleware('permission:pengaturan,delete')
        ->name('profile.destroy');

    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])
            ->middleware('permission:peran,read')
            ->name('index');
        Route::get('/export', [RoleController::class, 'export'])
            ->middleware('permission:peran,read')
            ->name('export');
        Route::get('/create', [RoleController::class, 'create'])
            ->middleware('permission:peran,create')
            ->name('create');
        Route::post('/', [RoleController::class, 'store'])
            ->middleware('permission:peran,create')
            ->name('store');
        Route::get('/{role}/edit', [RoleController::class, 'edit'])
            ->middleware('permission:peran,update')
            ->name('edit');
        Route::match(['put', 'patch'], '/{role}', [RoleController::class, 'update'])
            ->middleware('permission:peran,update')
            ->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:peran,delete')
            ->name('destroy');
    });

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])
            ->middleware('permission:pengguna,read')
            ->name('index');
        Route::get('/export', [UserController::class, 'export'])
            ->middleware('permission:pengguna,read')
            ->name('export');
        Route::get('/create', [UserController::class, 'create'])
            ->middleware('permission:pengguna,create')
            ->name('create');
        Route::post('/', [UserController::class, 'store'])
            ->middleware('permission:pengguna,create')
            ->name('store');
        Route::get('/{user}/edit', [UserController::class, 'edit'])
            ->middleware('permission:pengguna,update')
            ->name('edit');
        Route::match(['put', 'patch'], '/{user}', [UserController::class, 'update'])
            ->middleware('permission:pengguna,update')
            ->name('update');
        Route::delete('/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:pengguna,delete')
            ->name('destroy');
    });

    Route::prefix('barang-masuk')->name('barang-masuk.')->group(function () {
        Route::get('/', [BarangMasukController::class, 'index'])
            ->middleware('permission:barang_masuk,read')
            ->name('index');
        Route::get('/export', [BarangMasukController::class, 'export'])
            ->middleware('permission:barang_masuk,read')
            ->name('export');
        Route::get('/create', [BarangMasukController::class, 'create'])
            ->middleware('permission:barang_masuk,create')
            ->name('create');
        Route::post('/', [BarangMasukController::class, 'store'])
            ->middleware('permission:barang_masuk,create')
            ->name('store');
        Route::get('/{barangMasuk}/edit', [BarangMasukController::class, 'edit'])
            ->middleware('permission:barang_masuk,update')
            ->name('edit');
        Route::get('/{barangMasuk}/bukti', [BarangMasukController::class, 'showEvidence'])
            ->name('bukti');
        Route::match(['put', 'patch'], '/{barangMasuk}', [BarangMasukController::class, 'update'])
            ->middleware('permission:barang_masuk,update')
            ->name('update');
        Route::patch('/{barangMasuk}/note', [BarangMasukController::class, 'updateNote'])
            ->middleware('permission:barang_masuk,update')
            ->name('note');
        Route::delete('/{barangMasuk}', [BarangMasukController::class, 'destroy'])
            ->middleware('permission:barang_masuk,delete')
            ->name('destroy');
    });

    Route::prefix('barang-keluar')->name('barang-keluar.')->group(function () {
        Route::get('/preview', [BarangKeluarController::class, 'preview'])
            ->middleware('permission:barang_keluar,create')
            ->name('preview');
        Route::get('/{barangKeluar}/preview', [BarangKeluarController::class, 'previewCorrection'])
            ->middleware('permission:barang_keluar,update')
            ->name('preview-correction');
        Route::get('/{barangKeluar}/bukti', [BarangKeluarController::class, 'showEvidence'])
            ->name('bukti');
        Route::get('/', [BarangKeluarController::class, 'index'])
            ->middleware('permission:barang_keluar,read')
            ->name('index');
        Route::get('/export', [BarangKeluarController::class, 'export'])
            ->middleware('permission:barang_keluar,read')
            ->name('export');
        Route::get('/create', [BarangKeluarController::class, 'create'])
            ->middleware('permission:barang_keluar,create')
            ->name('create');
        Route::post('/', [BarangKeluarController::class, 'store'])
            ->middleware('permission:barang_keluar,create')
            ->name('store');
        Route::get('/{barangKeluar}/edit', [BarangKeluarController::class, 'edit'])
            ->middleware('permission:barang_keluar,update')
            ->name('edit');
        Route::match(['put', 'patch'], '/{barangKeluar}', [BarangKeluarController::class, 'update'])
            ->middleware('permission:barang_keluar,update')
            ->name('update');
        Route::delete('/{barangKeluar}', [BarangKeluarController::class, 'destroy'])
            ->middleware('permission:barang_keluar,delete')
            ->name('destroy');
    });

    Route::get('/suppliers/create', [SupplierController::class, 'create'])
        ->middleware('permission:data_supplier,create')
        ->name('suppliers.create');
    Route::get('/suppliers/export', [SupplierController::class, 'export'])
        ->middleware('permission:data_supplier,read')
        ->name('suppliers.export');
    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:data_supplier,create')
        ->name('suppliers.store');
    Route::get('/suppliers/{supplierId}/edit', [SupplierController::class, 'edit'])
        ->middleware('permission:data_supplier,update')
        ->name('suppliers.edit');
    Route::match(['put', 'patch'], '/suppliers/{supplierId}', [SupplierController::class, 'update'])
        ->middleware('permission:data_supplier,update')
        ->name('suppliers.update');
    Route::patch('/suppliers/{supplierId}/deactivate', [SupplierController::class, 'deactivate'])
        ->middleware('permission:data_supplier,update')
        ->name('suppliers.deactivate');
    Route::patch('/suppliers/{supplierId}/activate', [SupplierController::class, 'activate'])
        ->middleware('permission:data_supplier,update')
        ->name('suppliers.activate');
    Route::delete('/suppliers/{supplierId}', [SupplierController::class, 'destroy'])
        ->middleware('permission:data_supplier,delete')
        ->name('suppliers.destroy');
    Route::get('/suppliers/{supplierId}', [SupplierController::class, 'show'])
        ->middleware('permission:data_supplier,read')
        ->name('suppliers.show');
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:data_supplier,read')
        ->name('suppliers.index');
    Route::get('/barang/create', [BarangController::class, 'create'])
        ->middleware('permission:data_barang,create')
        ->name('barang.create');
    Route::get('/barang/export', [BarangController::class, 'export'])
        ->middleware('permission:data_barang,read')
        ->name('barang.export');
    Route::post('/barang', [BarangController::class, 'store'])
        ->middleware('permission:data_barang,create')
        ->name('barang.store');
    Route::get('/barang/{barangId}/edit', [BarangController::class, 'edit'])
        ->middleware('permission:data_barang,update')
        ->name('barang.edit');
    Route::match(['put', 'patch'], '/barang/{barangId}', [BarangController::class, 'update'])
        ->middleware('permission:data_barang,update')
        ->name('barang.update');
    Route::patch('/barang/{barangId}/deactivate', [BarangController::class, 'deactivate'])
        ->middleware('permission:data_barang,update')
        ->name('barang.deactivate');
    Route::patch('/barang/{barangId}/activate', [BarangController::class, 'activate'])
        ->middleware('permission:data_barang,update')
        ->name('barang.activate');
    Route::delete('/barang/{barangId}', [BarangController::class, 'destroy'])
        ->middleware('permission:data_barang,delete')
        ->name('barang.destroy');
    Route::get('/barang', [BarangController::class, 'index'])
        ->middleware('permission:data_barang,read')
        ->name('barang.index');
    Route::get('/persediaan', [PersediaanController::class, 'index'])
        ->middleware('permission:data_persediaan,read')
        ->name('persediaan.index');
    Route::get('/persediaan/export', [PersediaanController::class, 'export'])
        ->middleware('permission:data_persediaan,read')
        ->name('persediaan.export');
    Route::get('/persediaan/{itemId}/detail', [PersediaanController::class, 'show'])
        ->middleware('permission:data_persediaan,read')
        ->name('persediaan.show');
    Route::prefix('laporan')->name('laporan.')->middleware('permission:laporan,read')->group(function () {
        Route::get('/', [LaporanController::class, 'index'])->name('index');
        Route::get('/export', [LaporanController::class, 'export'])->name('export');
        Route::get('/barang-masuk', [LaporanController::class, 'barangMasukIndex'])->name('barang-masuk.index');
        Route::get('/barang-masuk/export', [LaporanController::class, 'exportBarangMasuk'])->name('barang-masuk.export');
        Route::get('/barang-keluar', [LaporanController::class, 'barangKeluarIndex'])->name('barang-keluar.index');
        Route::get('/barang-keluar/export', [LaporanController::class, 'exportBarangKeluar'])->name('barang-keluar.export');
        Route::get('/stock', [LaporanController::class, 'stockIndex'])->name('stock.index');
        Route::get('/stock/export', [LaporanController::class, 'exportStock'])->name('stock.export');
    });
});

require __DIR__.'/auth.php';
