# Laporan Standarisasi Filter, Pencarian, dan UI Tabel Seluruh Menu

Tanggal: 21 Desember 2026  
Proyek: `webpersediaanbarang` (Sistem Informasi Persediaan Barang Metode FIFO)  
Status Keseluruhan: **PASS** (`139 passed (2362 assertions)` pada suite Pest lengkap — 0 failed, 0 skipped; aset Vite dibangun ulang; rekonsiliasi saldo & nilai persediaan database live `persediaanbarang_fifo` cocok 100% yaitu `57` unit aktif / `Rp2.520.000,00`; verifikasi 8 screenshot desktop & mobile dengan Edge CDP bersih tanpa horizontal page overflow maupun JS exceptions)

---

## 1. Ringkasan Hasil Audit Awal

Audit seluruh view (`resources/views/**/*.blade.php`), controller, route, serta test menemukan ketidakkonsistenan berikut sebelum standarisasi:

1. **Toolbar Barang Masuk & Barang Keluar Belum Memiliki Filter**: [barang-masuk/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/index.blade.php) dan [barang-keluar/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/index.blade.php) hanya memiliki input pencarian sederhana (`placeholder="Cari"`) tanpa tombol Filter, rentang tanggal, maupun filter status/supplier.
2. **Placeholder Pencarian Tidak Kontekstual**: Menu Sidebar (`Search Menu`), Peran (`Cari`), Pengguna (`Cari`), Data Barang Masuk (`Cari`), Data Barang Keluar (`Cari`), Laporan Index (`Cari`), serta komponen [report-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/report-filters.blade.php) (`Cari barang...` untuk seluruh jenis laporan) masih menggunakan placeholder generik atau tidak sesuai konteks.
3. **Tombol Reset Menghapus Kata Pencarian**: Tombol `Reset` / `Reset Filter` di [report-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/report-filters.blade.php) dan [barang-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/barang-filters.blade.php) sebelumnya mengarah ke route bersih tanpa parameter `q`, sehingga pencarian aktif ikut terhapus saat filter di-reset.
4. **Ketidaksesuaian Pencarian Backend Data Supplier**: `SupplierController::supplierQuery()` baru mencari `id`, `name`, dan `contact_name`, belum mencakup `email` dan `phone` (`No. Telepon`).
5. **Label & Urutan Kolom Transaksi Belum Seragam**:
   - Pada **Data Barang Masuk**, kolom kuantitas masih bertajuk `Jumlah Barang` (seharusnya `Jumlah Masuk`), dan badge status memakai pill `rounded-full` inline.
   - Pada **Data Barang Keluar**, kolom `Pengguna` masih berada sebelum `ID Barang` dan `Nama Barang`, bukan setelah `Nama Barang` sebagaimana struktur **Data Barang Masuk**.
   - Method `export()` pada `BarangMasukController` dan `BarangKeluarController` belum membaca filter aktif dan masih menggabungkan ` (Dibatalkan)` pada kolom tanggal tanpa kolom `Status` tersendiri.

---

## 2. Daftar File yang Diubah dan Ditambahkan

### File yang Diubah
- [BarangMasukController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangMasukController.php) — Menambahkan `validateFilters()` (`q`, `start_date`, `end_date` berformat `DD-MM-YYYY`, `supplier_id` termasuk supplier nonaktif yang memiliki histori, serta `status` `all|active|cancelled`), memperbarui `index()`, `barangMasukQuery()`, dan `export()` agar seluruh filter tersinkronisasi dan export PDF menampilkan 9 kolom standar (`ID Barang Masuk`, `ID Barang`, `Nama Barang`, `Pengguna`, `Supplier`, `Jumlah Masuk`, `Tanggal Masuk`, `Total Harga`, `Status`) dengan format tanggal bersih `DD-MM-YYYY`.
- [BarangKeluarController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangKeluarController.php) — Menambahkan `validateFilters()` (`q`, `start_date`, `end_date`, `status` `all|active|corrected|cancelled` tanpa filter supplier/harga/kuantitas), memperbarui `index()`, `barangKeluarQuery()`, serta `export()` 9 kolom (`ID Barang Keluar`, `ID Barang`, `Nama Barang`, `Pengguna`, `Jumlah Keluar`, `Tanggal Keluar`, `HPP per Unit`, `Total HPP`, `Status`).
- [SupplierController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/SupplierController.php) — Menambahkan pencarian `email` dan `phone` ke dalam blok terkelompok `OR` pada `supplierQuery()` sehingga tetap menghormati filter `status` tanpa kebocoran filter.
- [report-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/report-filters.blade.php) — Disempurnakan menjadi komponen toolbar & popover filter terpadu untuk menu **Laporan** (`masuk`, `keluar`, `stock`) sekaligus menu **Transaksi** (`transaksi-masuk`, `transaksi-keluar`): placeholder spesifik per konteks, lebar input responsif (`md:w-80` untuk placeholder panjang, `md:w-72` untuk stok), badge jumlah filter aktif emas (`#d8a858`), tombol `Reset` yang mempertahankan parameter `q`, serta tombol `+ Tambah ...` dan `Export` selaras di sisi kanan.
- [barang-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/barang-filters.blade.php) — Menyamakan tombol `Reset` agar tetap mempertahankan parameter pencarian `q`, menyelaraskan lebar input `md:w-72`, dan menampilkan indikator jumlah filter aktif (`#d8a858`).
- [navigation.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/layouts/navigation.blade.php) — Mengubah placeholder pencarian menu sidebar menjadi `Cari menu...`.
- [roles/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/roles/index.blade.php) — Mengubah placeholder menjadi `Cari nama peran...` (`md:w-64`).
- [users/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/users/index.blade.php) — Mengubah placeholder menjadi `Cari nama atau email pengguna...` (`md:w-72`).
- [laporan/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/laporan/index.blade.php) — Mengubah placeholder menjadi `Cari ID transaksi, barang, atau supplier...` (`md:w-80`).
- [barang-masuk/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/index.blade.php) — Menggunakan `<x-report-filters kind="transaksi-masuk" />`, memperbarui label kolom menjadi `Jumlah Masuk`, menyeragamkan badge status lewat `<x-transaction-status-badge>`, dan menyempurnakan empty state hasil pencarian/filter.
- [barang-keluar/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/index.blade.php) — Menggunakan `<x-report-filters kind="transaksi-keluar" />`, memindahkan kolom `Pengguna` setelah `Nama Barang` (`No | ID Barang Keluar | ID Barang | Nama Barang | Pengguna | Jumlah Keluar | Tanggal Keluar | HPP per Unit | Total HPP | Status | Aksi`), menyeragamkan badge status lewat `<x-transaction-status-badge>`, dan menyempurnakan empty state.
- [detail-modal.blade.php (Barang Masuk)](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/partials/detail-modal.blade.php) & [detail-modal.blade.php (Barang Keluar)](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/partials/detail-modal.blade.php) — Menyeragamkan badge status di dalam modal detail menggunakan `<x-transaction-status-badge>`.
- [FifoInventoryTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/FifoInventoryTest.php) — Menyesuaikan indeks assertion kolom tabel Data Barang Keluar (`ID Barang` pada kolom ke-2, `Nama Barang` ke-3, `Pengguna` ke-4 setelah `No` dan `ID Barang Keluar`).

### File Baru
- [GlobalSearchFilterStandardizationTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/GlobalSearchFilterStandardizationTest.php) — Suite 7 skenario pengujian standarisasi placeholder seluruh menu, filter tanggal/supplier-nonaktif/status Barang Masuk & Keluar, urutan kolom `Pengguna`, perilaku tombol Reset mempertahankan `q`, sinkronisasi export PDF, pencarian Supplier/Pengguna/Peran/Persediaan, serta proteksi role & permission.

---

## 3. Matriks Placeholder Pencarian Seluruh Menu

| Menu | Placeholder Terpasang | Pencarian Backend yang Didukung |
|---|---|---|
| Sidebar | `Cari menu...` | Filter menu sidebar sisi klien |
| Peran | `Cari nama peran...` | `name`, `description` |
| Pengguna | `Cari nama atau email pengguna...` | `name`, `email`, `status`, `role.name` |
| Data Supplier | `Cari nama atau ID supplier...` | `id`, `name`, `contact_name`, `email`, `phone` |
| Data Barang | `Cari nama atau ID barang...` | `id`, `name`, `category`, `unit` |
| Data Persediaan | `Cari nama atau ID barang...` | `inventory_id`, `item_id`, `item_name` |
| Data Barang Masuk | `Cari ID transaksi, barang, atau supplier...` | `kode_barang_masuk`, `BM-xxx`, `barang_id`, `barang.name`, `supplier_id`, `supplier_name`, `supplier.name`, `pengguna.name`, `tanggal_masuk` |
| Data Barang Keluar | `Cari ID transaksi atau nama barang...` | `kode_barang_keluar`, `BK-xxx`, `barang_id`, `barang.name`, `pengguna.name`, `recipient_name`, `tanggal_keluar` |
| Laporan Barang Masuk | `Cari ID transaksi, barang, atau supplier...` | Idem `Data Barang Masuk` |
| Laporan Barang Keluar | `Cari ID transaksi atau nama barang...` | Idem `Data Barang Keluar` |
| Laporan Persediaan | `Cari nama atau ID barang...` | `inventory_id`, `item_id`, `item_name`, `stock`, `hpp` |

---

## 4. Hasil Pengujian & Verifikasi Integritas Data

1. **Suite Pengujian Pest Lengkap (`php -d extension=pdo_sqlite vendor/bin/pest`)**:
   - **139 test lulus (2.362 assertions)**, 0 failed, 0 skipped (durasi `28.86s`).
   - Mencakup seluruh test FIFO, HPP, edit/pembatalan/koreksi, preview bukti, master barang, master supplier, modal global, data persediaan, laporan, hak akses seluruh role, serta `GlobalSearchFilterStandardizationTest`.
2. **Build Aset Produksi Vite (`npm run build`)**:
   - Sukses tanpa warning/error CSS/JS (`vite v6.4.2`, 75 modul, `public/build` terbarui).
3. **Verifikasi Saldo Database Live (`persediaanbarang_fifo`)**:
   - Pemeriksaan langsung via query model `BarangMasuk` aktif (`whereNull('reversed_at')`) pada database live `persediaanbarang_fifo` setelah implementasi (tanpa migrasi baru maupun modifikasi saldo FIFO historis):
   - Total sisa kuantitas batch aktif live: **57** unit.
   - Total nilai persediaan aktif live: **`252000000` sen (`Rp2.520.000,00`)**.
4. **Verifikasi Visual & Responsivitas Browser Headless (Edge CDP)**:
   - Diperiksa langsung pada PNG hasil capture desktop (`1440x960`) dan mobile (`390x844`):
     - `global-barang-masuk-desktop.png`, `global-barang-masuk-filter.png`, `global-barang-masuk-mobile.png`
     - `global-barang-keluar-desktop.png`, `global-barang-keluar-filter.png`, `global-barang-keluar-mobile.png`
     - `global-users-desktop.png`, `global-laporan-masuk-filtered.png`
   - Terverifikasi 0 JavaScript runtime exception, popover Filter mengambang (`fixed z-40`) di atas card/tabel tanpa terpotong, container tabel mobile menggulir secara horizontal tanpa overflow halaman (`scrollWidth <= innerWidth`), serta tombol Reset mempertahankan parameter pencarian `q`.
