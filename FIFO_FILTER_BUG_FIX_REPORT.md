# Laporan Perbaikan Bug Filter Tanggal & Validasi Historis FIFO

Tanggal: 21 Desember 2026  
Proyek: `webpersediaanbarang` (Sistem Informasi Persediaan Barang Metode FIFO)  
Status Akhir: **PASS**

---

## 1. Root Cause yang Ditemukan

Investigasi kode, alur HTTP/redirect, session flash, dan reproduksi langsung di browser headless pada `/barang-keluar` mengidentifikasi empat akar penyebab yang saling berkaitan:

1. **Pemicu Langsung di `FifoInventoryService::previewCorrection()` ([FifoInventoryService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/FifoInventoryService.php))**:
   - Ketika membuka halaman Edit (`GET /barang-keluar/{id}/edit`) pada transaksi keluar aktif yang lebih lama daripada transaksi keluar terbaru barang yang sama (contoh: `BK-000003` tanggal `09-12-2026` sementara `BK-000006` bertanggal `21-12-2026`, atau saat ada transaksi reversal lebih baru), `BarangKeluarController::edit()` memanggil `previewCorrection()` dengan nilai tidak berubah (`$fifoChanged === false`).
   - `previewCorrection()` tetap mengeksekusi `$this->checkDate($targetItem->id, $date, $entry->id);` tanpa memeriksa apakah field FIFO benar-benar berubah. Akibatnya route GET `/edit` melempar `ValidationException` (`"Tanggal sebelum pengeluaran terakhir memerlukan rekalkulasi historis terkontrol."`), me-redirect pengguna kembali ke `/barang-keluar` dengan error di session flash.
2. **Ekspansi Otomatis & Pencemaran Input di `<x-report-filters>` ([report-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/report-filters.blade.php))**:
   - Blade filter menggunakan `$expanded = $errors->any();` alih-alih mengecek hanya field milik filter (`q`, `start_date`, `end_date`, `status`, `supplier_id`, `barang_id`, `pengguna_id`, `category`, `stock_state`).
   - Akibatnya, error validasi transaksi apa pun (seperti key `barang_id` dari `checkDate()` atau `cancel_reason`) langsung membuka popup `Filter Data Barang Keluar` secara otomatis di atas tabel, seolah-olah filter tanggal yang menyebabkan error tersebut. Selain itu, input filter selalu membaca `old(...)` meski error bukan berasal dari form filter.
3. **Retensi Flash Tanpa Batas oleh Polling Notifikasi ([NotificationController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/NotificationController.php)) & Race Kondisi Preview**:
   - `NotificationController::feed()` memanggil `$request->session()->keep(['errors', '_old_input']);` pada setiap polling `/notifications/feed`, ditambah `<x-notification-bell />` memicu `init()` dua kali (`x-data="notificationBell()"` + `x-init="init()"`), sehingga flash error dan `_old_input` dari form gagal sebelumnya dapat terus dipertahankan melintasi navigasi dan filter antar-halaman/tab.
   - Sebaliknya, pada submit form `/barang-keluar/create` tepat setelah pengetikan input (`debounce 300ms`), `GET /barang-keluar/preview` dapat berjalan di tengah redirect `302 -> GET` dan mengonsumsi `_flash.old` sebelum halaman target sempat dirender jika form submit tidak membatalkan timer/fetch preview dan jika endpoint preview tidak menjaga pending redirect flash secara terbatas.
4. **Pesan Kesalahan Teknis & Banner Error Tidak Dapat Ditutup ([flash-messages.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/flash-messages.blade.php))**:
   - `FifoInventoryService::checkDate()` menampilkan teks teknis `"Tanggal sebelum pengeluaran terakhir memerlukan rekalkulasi historis terkontrol."` tanpa informasi tanggal pengeluaran terakhir.
   - Komponen `<x-flash-messages />` belum menyediakan tombol tutup (`X`).

Catatan: Query filter `GET` pada seluruh controller (`BarangKeluarController`, `BarangMasukController`, `LaporanController`, `DashboardController`, `BarangController`, `SupplierController`, `PersediaanController`, `NotificationController`) bersifat *read-only* dan tidak memanggil validasi perubahan tanggal FIFO.

---

## 2. Daftar File yang Diubah dan Ditambahkan

### File Baru
1. [FilterFlashGuard.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Support/FilterFlashGuard.php) — Helper terpusat untuk mengisolasi halaman index/filter read-only dari error validasi form transaksi asing tanpa menghapus sesi autentikasi atau histori notifikasi, serta membatasi retensi flash selama race redirect AJAX.
2. [FifoFilterBugFixTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/FifoFilterBugFixTest.php) — Suite pengujian khusus untuk seluruh skenario filter tanggal, status, reset, pagination, export, isolasi error transaksi gagal, edit metadata/bukti transaksi lama, penolakan backdate, dan audit 10 menu filter.

### File yang Diubah
1. [FifoInventoryService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/FifoInventoryService.php) — Memperbarui pesan `checkDate()` dengan tanggal pengeluaran terakhir `DD-MM-YYYY` yang informatif; serta menghindari `checkDate()` dan rekalkulasi pada `previewCorrection()` ketika `$fifoChanged === false` (mengembalikan alokasi & nilai tersimpan transaksi).
2. [NotificationController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/NotificationController.php) — Membatasi `keep(['errors', '_old_input'])` di `feed()` melalui `FilterFlashGuard::preservePendingRedirectFlash()` (maksimal 2 poll / 5 detik) dan mengisolasi flash di `index()`.
3. [BarangKeluarController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangKeluarController.php) — Mengisolasi flash di `index()` dan menjaga pending redirect flash di `preview()` / `previewCorrection()`.
4. [BarangMasukController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangMasukController.php), [LaporanController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/LaporanController.php), [BarangController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangController.php), [SupplierController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/SupplierController.php), [PersediaanController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/PersediaanController.php), [DashboardController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/DashboardController.php), [RoleController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/RoleController.php), [UserController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/UserController.php) — Menerapkan `FilterFlashGuard::isolate()` pada seluruh endpoint index/filter read-only.
5. [report-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/report-filters.blade.php), [barang-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/barang-filters.blade.php), [dashboard.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/dashboard.blade.php) — Membatasi ekspansi dropdown & penggunaan `old(...)` strictly ke error milik filter masing-masing komponen.
6. [flash-messages.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/flash-messages.blade.php) — Menambahkan tombol tutup (`X`, `aria-label="Tutup pesan"`) pada seluruh alert flash termasuk pesan error merah.
7. [notification-bell.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/notification-bell.blade.php) — Menghapus `x-init="init()"` ganda agar polling `init()` berjalan sekali per halaman.
8. [fifo-preview.js](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/js/fifo-preview.js) — Membatalkan timer & `AbortController` preview saat form disubmit (`npm run build`: `app-DDfGFoQG.js` & `app-CIK7B5Eb.css`).

---

## 3. Penjelasan Perbaikan

1. **Edit Metadata & Bukti Transaksi Lama Tanpa Mengganggu Proteksi Backdate**:
   - `FifoInventoryService::previewCorrection()` kini memeriksa `$fifoChanged` lebih dahulu. Saat `barang_id`, `jumlah_keluar`, dan `tanggal_keluar` tidak berubah (`false`), sistem mengembalikan alokasi FIFO tersimpan transaksi asli sehingga halaman `/barang-keluar/{id}/edit` untuk transaksi lama (seperti `BK-000003` tanggal `09-12-2026`) terbuka normal untuk pembaruan `recipient_name`, `keterangan`, dan `bukti_keluar`.
   - Saat penambahan transaksi, perubahan barang, perubahan jumlah, atau perubahan tanggal mundur lebih awal dari `MAX(tanggal_keluar)`, `checkDate()` tetap menolak transaksi untuk menjaga integritas FIFO dan HPP.
2. **Pesan Kesalahan Dinamis & Dapat Ditutup**:
   - `FifoInventoryService::checkDate()` kini mengembalikan pesan:
     > *"Transaksi tidak dapat disimpan karena tanggal yang dipilih lebih awal dari tanggal pengeluaran terakhir barang ini. Tanggal pengeluaran terakhir: [DD-MM-YYYY]. Perubahan tanggal dapat memengaruhi perhitungan stok dan HPP."*
   - Banner error berwarna merah di `<x-flash-messages />` dilengkapi tombol `X` (`aria-label="Tutup pesan"`) agar dapat ditutup oleh pengguna.
3. **Isolasi Filter Read-Only & Pencegahan Leak Session Flash**:
   - `<x-report-filters>` hanya membuka panel bila terdapat error pada key filter miliknya sendiri (`$errors->hasAny($filterErrorKeys)`).
   - `FilterFlashGuard::isolate()` memastikan error form transaksi (`barang_id`, `tanggal_keluar`, `tanggal_masuk`, dsb.) tidak pernah muncul pada halaman filter/index, search, reset, atau pagination tanpa menghapus session user maupun histori notifikasi.
   - `FilterFlashGuard::preservePendingRedirectFlash()` membatasi `keep()` pada polling `/notifications/feed` dan `/preview` maksimal `2` request dalam `5` detik sehingga hanya menjembatani race redirect sementara.

---

## 4. Screenshot Sebelum dan Sesudah

Seluruh tangkapan layar diverifikasi via headless Edge CDP dengan database SQLite uji terisolasi (tanpa mengubah database aktif `persediaanbarang_fifo`):

- **Sebelum Perbaikan (Reproduksi Bug pada `/barang-keluar`)**:
  - [filter-bug-before.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-before.png) — Banner error lama muncul di `/barang-keluar` bersamaan dengan terbukanya popup `Filter Data Barang Keluar`.
- **Sesudah Perbaikan**:
  - [filter-bug-after-edit-old.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-after-edit-old.png) — Membuka Edit transaksi keluar lama (`BK-000003`, `09-12-2026`) tampil normal tanpa error validasi.
  - [filter-bug-after-backdate-error.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-after-backdate-error.png) — Penolakan transaksi backdate menampilkan pesan baru dengan tanggal pengeluaran terakhir `21-12-2026` serta tombol tutup `X` di form terkait.
  - [filter-bug-after-drawer.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-after-drawer.png) — Kembali ke `/barang-keluar` dan membuka Filter Tanggal (`01-12-2026` s/d `15-12-2026`, Status `Aktif`) tanpa kebocoran pesan transaksi lama.
  - [filter-bug-after-desktop.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-after-desktop.png) — Hasil filter tanggal sebelum transaksi terakhir di desktop (`1440 × 960`) menampilkan 4 baris aktif yang sesuai tanpa error dan tanpa panel terbuka.
  - [filter-bug-after-mobile.png](file:///c:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/filter-bug-after-mobile.png) — Tampilan responsif mobile (`390 × 844`) rapi tanpa horizontal overflow.

---

## 5–6. Hasil Pengujian Filter & Bukti Integritas Saldo / HPP FIFO

Seluruh skenario pengujian wajib pada `FifoFilterBugFixTest.php` lulus (`5/5` test case):
- Filter tanggal sebelum (`01-12-2026` s/d `15-12-2026`) maupun sesudah transaksi keluar terakhir (`20-12-2026` s/d `31-12-2026`) berjalan dengan HTTP GET dan mengembalikan hasil sesuai tanggal bisnis tanpa memicu validasi historis FIFO.
- Validasi rentang tanggal (`start_date > end_date`) ditolak secara independen pada filter dengan `end_date` error.
- Filter status `Semua Status`, `Aktif` (mengecualikan `Dibatalkan`), dan `Dibatalkan` berjalan konsisten baik di Data Barang Masuk maupun Data Barang Keluar.
- Kombinasi pencarian + filter, Reset ke default, Pagination multi-halaman, dan Export PDF terfilter mempertahankan parameter filter tanpa menampilkan kembali error transaksi lama.
- Audit seluruh 10 menu (`Barang`, `Supplier`, `Persediaan`, `Barang Masuk`, `Barang Keluar`, `Laporan Barang Masuk`, `Laporan Barang Keluar`, `Laporan Persediaan`, `Dashboard`, `Notifikasi`) memverifikasi bahwa snapshot `barang_masuks`, `barang_keluars`, `barang_keluar_alokasis`, `barangs`, `suppliers`, `inventory_audit_trails`, serta `notifications` identik `100%` sebelum dan sesudah seluruh operasi filter.
- Database aktif MySQL `persediaanbarang_fifo` diverifikasi read-only tetap utuh (`11` barang, `5` barang masuk, `5` barang keluar, `57` unit stok tersisa).

---

## 7. Hasil Regression Test

- `npm run build` (`vite v6.4.2`): exit code `0`.
- Verifikasi headless Edge CDP: `ALL FILTER BUG FIX VISUAL CHECKS PASSED` (0 JS runtime exceptions, 0 horizontal overflow, alert dismissible terverifikasi).
- `php -d extension=pdo_sqlite vendor/bin/pest` (dijalankan setelah edit kode terakhir):
  - **Tests: `156 passed (2680 assertions)`**, `0` gagal, `0` dilewati dalam **`45.36s`**.
  - Mencakup `FifoFilterBugFixTest`, `FifoInventoryTest`, `FifoRemediationTest`, `FifoPreviewTest`, `TransactionEditAndReversalTest`, `TransactionEvidencePreviewTest`, `GlobalSearchFilterStandardizationTest`, `ReportFiltersTest`, `ReportStatusUiTest`, `DataPersediaanEnhancementTest`, `BarangMasterEnhancementTest`, `SupplierAndGlobalModalTest`, `NotificationSystemEnhancementTest`, `FifoDashboardOptimizationTest`, dan `RolePermissionTest`.

---

## 8. Status Akhir

**PASS**
