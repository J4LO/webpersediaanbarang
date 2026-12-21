# Laporan Penyempurnaan Master Data Barang, Status Barang, dan Proteksi Integritas FIFO

Tanggal: 21 Desember 2026  
Proyek: `webpersediaanbarang` (Sistem Informasi Persediaan Barang Metode FIFO)  
Status Keseluruhan: **PASS** (124 test Pest / 2.077 assertions lulus 100%, 0 failures, aset Vite dibangun ulang, rekonsiliasi saldo & nilai persediaan database live `persediaanbarang_fifo` 100% cocok sebelum/sesudah perubahan, verifikasi 10 screenshot desktop/mobile + PDF export selesai tanpa error JS)

---

## 1. Ringkasan Hasil Audit Awal

Sebelum perubahan diterapkan, audit menyeluruh terhadap kode aplikasi dan database aktif `persediaanbarang_fifo` menemukan kondisi berikut:

1. **Tabel & Schema `barangs`**: Tabel `barangs` memiliki kolom `id`, `name`, `category`, `unit`, `price`, `minimum_stock`, `created_at`, `updated_at`, namun **belum memiliki kolom status** (`is_active`) maupun metadata penonaktifan/pengaktifan kembali (`deactivated_at`, `deactivated_by`, `deactivation_reason`, `reactivated_at`, `reactivated_by`, `reactivation_reason`).
2. **Kendala Penghapusan Barang**: Pada implementasi sebelumnya, penghapusan barang mengandalkan dialog browser `confirm()` sederhana dengan validasi relasi terbatas; tidak ada pemisahan jelas antara hard delete untuk barang bersih tanpa riwayat vs arsip (`Nonaktif`) untuk barang berriwayat dengan stok nol, maupun tooltip penjelas pada tombol nonaktif.
3. **Integrasi Transaksi & Notifikasi**: Belum ada filter status master barang (`Aktif`/`Nonaktif`) di dropdown `Barang Masuk`/`Barang Keluar` baru, penonaktifan di backend `FifoInventoryService`, penutupan episode stok pada barang nonaktif di `InventoryStockEpisodes`, maupun mekanisme re-aktivasi otomatis saat pembatalan/koreksi `Barang Keluar` mengembalikan stok positif pada barang nonaktif.
4. **Struktur Tabel & Export**: Tabel Data Barang hanya menampilkan 7 kolom (`No`, `Nama Barang`, `ID Barang`, `Kategori Barang`, `Satuan`, `Harga`, `Aksi`) tanpa kolom `Stok Minimum`, `Status`, filter `Status/Kategori`, menu aksi titik tiga (`Lihat Detail`, `Nonaktifkan Barang`, `Aktifkan Kembali`), maupun label akurat `Harga Referensi`.

Database aktif `persediaanbarang_fifo` dibackup terlebih dahulu sebelum migrasi non-destruktif ke:  
`C:\Users\rizal\.gemini\antigravity\brain\fe82dd42-457d-493d-9d61-52da89e69743\scratch\persediaanbarang_fifo_backup_before_barang_status.sql`

---

## 2. Daftar File yang Diubah dan Ditambahkan

### File & Komponen Baru
- [2026_12_21_000003_add_status_columns_to_barangs_table.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/database/migrations/2026_12_21_000003_add_status_columns_to_barangs_table.php) — Migration non-destruktif kolom status `is_active` (default `true`), metadata penonaktifan/pengaktifan kembali, serta foreign key `RESTRICT`/`SET NULL` yang aman.
- [barang-filters.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/barang-filters.blade.php) — Komponen pencarian nama/ID + popover Filter `Status Barang` & `Kategori Barang` + `Tambah Barang` & `Export`.
- [detail-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/partials/detail-modal.blade.php) — Modal read-only detail master barang lengkap dengan status, informasi penonaktifan/pengaktifan terakhir, dan riwayat audit trail.
- [delete-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/partials/delete-modal.blade.php) — Modal konfirmasi `Hapus Barang?` permanen dengan proteksi double submit.
- [deactivate-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/partials/deactivate-modal.blade.php) — Modal konfirmasi `Nonaktifkan Barang?` dengan ikon power aksen kuning, ringkasan stok tersedia, dan field wajib alasan penonaktifan.
- [activate-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/partials/activate-modal.blade.php) — Modal konfirmasi `Aktifkan Kembali Barang?` dengan field wajib alasan pengaktifan.
- [BarangMasterEnhancementTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/BarangMasterEnhancementTest.php) — Suite pengujian integrasi otomatis seluruh aturan master data barang, FIFO, keamanan role, audit trail, dan UI/export.

### File yang Diubah
- [Barang.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Models/Barang.php) — Fillable status/metadata, casting, `scopeActive()`, `statusLabel()`, `hasTransactionHistory()`, `hasBlockingDependencies()`, relasi `deactivatedByUser`, `reactivatedByUser`, dan `auditTrails`.
- [BarangController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangController.php) — Filter status & kategori, O(1) prefetch stok/episode tanpa N+1 query, penguncian satuan saat barang memiliki riwayat transaksi, penolakan manipulasi status langsung pada `update()`, hard delete locked & audit-logged, `deactivate()` & `activate()` transaksional dengan `lockForUpdate()`, dan export PDF 8 kolom.
- [FifoInventoryService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/FifoInventoryService.php) — `assertItemActive()` pada `receive()`, `issue()`, `previewIssue()`, serta perubahan barang pada `updateReceipt()`/`correctOutgoing()`/`previewCorrection()`, plus `autoReactivateIfPositive()` pada `cancelOutgoing()`, `correctOutgoing()`, dan `reverse()`.
- [BarangMasukController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangMasukController.php) & [BarangKeluarController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangKeluarController.php) — Dropdown form transaksi baru hanya memuat barang aktif (`itemOptions(true)`), form edit tetap menyertakan item historis nonaktif (`itemOptions(true, $entry->barang_id)`), dan pesan `info` saat reversal mengaktifkan barang nonaktif kembali secara otomatis.
- [InventoryAuditTrail.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Models/InventoryAuditTrail.php) — Label aksi manusiawi untuk `create_item`, `update_item`, `delete_item`, `deactivate_item`, `activate_item`, dan `auto_reactivate_item`.
- [InventoryStockEpisodes.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryStockEpisodes.php) & [InventoryNotificationService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryNotificationService.php) — Menutup episode terbuka saat barang dinonaktifkan, mencegah notifikasi stok minimum baru pada barang nonaktif, dan mengevaluasi ulang saat aktif kembali.
- [InventoryStockService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryStockService.php) & [PersediaanController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/PersediaanController.php) & [persediaan/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/persediaan/index.blade.php) — Menyertakan `is_active` & `minimum_stock`, menyembunyikan barang nonaktif bersaldo 0 dari tampilan default `Data Persediaan` tanpa menyembunyikan stok positif, serta tetap dapat dicari lewat `?q=`.
- [web.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/web.php) — Menambah route `PATCH /barang/{barangId}/deactivate` (`barang.deactivate`) dan `PATCH /barang/{barangId}/activate` (`barang.activate`) di bawah middleware `permission:data_barang,update`.
- [transaction-status-badge.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/transaction-status-badge.blade.php) & [pdf-table.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/exports/pdf-table.blade.php) — Standarisasi badge `Nonaktif` (`#F1F5F9` / `#64748B`) dan `Aktif` (`#DCFCE7` / `#166534`) di UI maupun PDF export.
- [barang/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/index.blade.php), [create.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/create.blade.php), [edit.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang/edit.blade.php) — Struktur tabel 9 kolom, 3 tombol aksi (`Pencil`, `Trash`, `⋮` fixed-positioned menu), modal integrasi, dan penyesuaian label `Harga Referensi` + `Stok Minimum`.
- [barang-masuk/partials/form.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/partials/form.blade.php) & [barang-keluar/partials/form.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/partials/form.blade.php) — Penanda `(Nonaktif)` pada opsi historis di form edit transaksi.

---

## 3. Daftar Migration Baru

1. [2026_12_21_000003_add_status_columns_to_barangs_table.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/database/migrations/2026_12_21_000003_add_status_columns_to_barangs_table.php)  
   - Kolom baru pada `barangs`: `is_active` (`boolean`, default `true`, indexed), `deactivated_at`, `deactivated_by`, `deactivation_reason`, `reactivated_at`, `reactivated_by`, `reactivation_reason`.
   - Seluruh data existing pada `persediaanbarang_fifo` (11 master barang) otomatis berstatus `Aktif` (`is_active = 1`) tanpa kehilangan satu pun baris atau mengubah `id`.
   - Sudah dijalankan pada clone SQLite terlebih dahulu maupun pada database MySQL live `persediaanbarang_fifo` (`Batch [4] Ran`).

---

## 4. Penjelasan Aturan Penghapusan Barang

Penghapusan permanen (*hard delete*) terhadap master barang hanya diizinkan oleh backend (`BarangController::destroy()` dengan `lockForUpdate()`) apabila seluruh syarat terpenuhi:
- Tidak memiliki baris pada `barang_masuks` (termasuk transaksi yang sudah dibatalkan/`reversed_at IS NOT NULL`).
- Tidak memiliki baris pada `barang_keluars` (termasuk yang sudah dibatalkan/dikoreksi).
- Tidak memiliki baris alokasi pada `barang_keluar_alokasis`.
- Tidak memiliki episode stok pada `inventory_stock_episodes`.
- Saldo stok aktif (`SUM(remaining_quantity)`) tepat `0`.
- Pengguna memiliki izin `data_barang.delete`.

Apabila barang memiliki riwayat transaksi (termasuk riwayat yang seluruhnya sudah dibatalkan), hard delete **ditolak** dengan pesan warning kuning `"Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi."` (HTTP 422 pada JSON request), tombol hapus pada UI tampil abu-abu nonaktif dengan tooltip yang sama, dan FK `RESTRICT ON DELETE` di level database tetap dipertahankan. Jejak audit `delete_item` disimpan sebelum record dihapus agar tetap dapat ditelusuri.

---

## 5. Penjelasan Aturan Aktif dan Nonaktif

- **Status `Aktif` (`is_active = true`)**: Barang tersedia pada pilihan transaksi `Barang Masuk` dan `Barang Keluar`, tampil normal pada `Data Persediaan`, dan dievaluasi secara berkala untuk notifikasi stok menipis/habis.
- **Status `Nonaktif` (`is_active = false`)**:
  - Hanya dapat diaktifkan status nonaktifnya bila saldo stok live = `0` (bila stok `> 0`, ditolak dengan pesan: `"Barang tidak dapat dinonaktifkan karena masih memiliki stok sebanyak X unit."`).
  - Wajib mengisi `deactivation_reason` (3–500 karakter); dicatat ke `barangs` dan `inventory_audit_trails`.
  - Menutup episode notifikasi stok minimum terbuka agar tidak menghasilkan notifikasi duplikat atau notifikasi baru.
  - Tetap tersimpan di database, tetap tampil pada `Data Barang` dan seluruh `Laporan` historis, disembunyikan secara default di `Data Persediaan` bila stok `0` (namun masih muncul saat dicari), dan **diblokir di backend FIFO** (`FifoInventoryService`) dari pembuatan transaksi baru.
- **Aktifkan Kembali & Auto-Reaktivasi saat Reversal**:
  - Pengguna berizin dapat mengaktifkan kembali melalui aksi `Aktifkan Kembali` dengan alasan wajib, yang langsung mengevaluasi ulang episode stok/notifikasi setelah commit.
  - Apabila pembatalan/koreksi transaksi `Barang Keluar` historis pada barang berstatus `Nonaktif` mengembalikan stok menjadi positif (`> 0`), `FifoInventoryService` **secara atomik mengaktifkan kembali barang tersebut (`auto_reactivate_item`) di dalam transaksi database yang sama** dan mengirim banner `info` kepada pengguna agar tidak pernah ada stok positif tersembunyi.

---

## 6. Hasil Pemeriksaan Fungsi Field `price` (`barangs.price`)

Audit kode di `FifoInventoryService`, `InventoryStockService`, `BarangMasukController`, `BarangKeluarController`, dan `LaporanController` membuktikan bahwa kolom `barangs.price` **tidak pernah digunakan** dalam perhitungan saldo FIFO, alokasi batch, `harga_beli` batch penerimaan, maupun `hpp` / `total_hpp` transaksi keluar atau valuasi `Data Persediaan`.  
Kolom ini berfungsi murni sebagai **Harga Referensi** master data. Label form, tabel, modal detail, dan PDF export telah diseragamkan menjadi **`Harga Referensi`** beserta catatan penjelasan bahwa perubahan nilainya tidak mengubah HPP maupun valuasi stok historis.

---

## 7. Hasil Investigasi Kategori dan Satuan `BRG-009`

Pemeriksaan pada database live `persediaanbarang_fifo` serta kode aplikasi menunjukkan:
- Data aktual baris `BRG-009` di tabel `barangs`:
  - `id`: `BRG-009`
  - `name`: `Timbangan Gantung Digital`
  - `category`: `Unit`
  - `unit`: `Alat Ukur`
  - `price`: `64000.00`
  - `created_at`: `2026-05-05 09:09:26`, `updated_at`: `2026-05-21 14:39:58`
- Hasil verifikasi kode (`BarangController::store/update`, `barang/create.blade.php`, `barang/edit.blade.php`, `barang/index.blade.php`, dan `BarangController::export()`): **tidak terdapat bug mapping field** di controller maupun Blade (`category` selalu dipetakan ke kolom `category`, dan `unit` selalu dipetakan ke kolom `unit`).
- **Kesimpulan**: Tertukarnya `Unit` dan `Alat Ukur` pada `BRG-009` merupakan **kesalahan input/edit data manual** pada database (`updated_at: 2026-05-21`). Sesuai ketentuan tugas, data `BRG-009` pada database live **tidak diubah secara otomatis** dan didokumentasikan agar operator melakukan koreksi manual melalui form `Edit Barang` yang sah (catatan: karena `BRG-009` memiliki 0 transaksi pada database live, field `Satuan` dapat langsung diedit tanpa terkunci).

---

## 8–17. Dokumentasi Screenshot Aktual

Seluruh screenshot diambil menggunakan headless Microsoft Edge melawan server terisolasi pada database demo SQLite (`1440×960` desktop dan `390×844` mobile) tanpa `Runtime.exceptionThrown`:

- **8. Halaman Data Barang (Desktop):** [barang-index.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-index.png)  
  ![Halaman Data Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-index.png)
- **9. Form Tambah Barang:** [barang-create.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-create.png)  
  ![Form Tambah Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-create.png)
- **10. Form Edit Barang (`BRG-001` dengan Satuan Terkunci):** [barang-edit.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-edit.png)  
  ![Form Edit Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-edit.png)
- **11. Popover Filter Status & Kategori:** [barang-filter.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-filter.png)  
  ![Filter Status dan Kategori](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-filter.png)
- **12. Menu Titik Tiga (`⋮`) Tindakan Tambahan:** [barang-menu-ellipsis.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-menu-ellipsis.png)  
  ![Menu Titik Tiga](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-menu-ellipsis.png)
- **13. Modal Konfirmasi Hapus Barang (`BRG-003`):** [barang-modal-hapus.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-hapus.png)  
  ![Modal Hapus Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-hapus.png)
- **14. Modal Konfirmasi Nonaktifkan Barang (`BRG-002`):** [barang-modal-nonaktif.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-nonaktif.png)  
  ![Modal Nonaktifkan Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-nonaktif.png)
- **15. Modal Konfirmasi Aktifkan Kembali (`BRG-004`):** [barang-modal-aktif.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-aktif.png)  
  ![Modal Aktifkan Kembali](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-modal-aktif.png)
- **16. Modal Detail Master Barang (`BRG-004`):** [barang-detail.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-detail.png)  
  ![Detail Master Barang](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-detail.png)
- **17. Tampilan Mobile (`390×844`):** [barang-mobile.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-mobile.png)  
  ![Tampilan Mobile](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/barang-mobile.png)

---

## 18. Hasil Pengujian Export Data Barang

- Export PDF (`GET /barang/export`) menghasilkan dokumen landscape **Laporan Data Barang** dengan **8 kolom** (`No | Nama Barang | ID Barang | Kategori Barang | Satuan | Harga Referensi | Stok Minimum | Status`) dan tanpa kolom `Aksi`.
- Badge status di PDF tampil konsisten (`Aktif` hijau lembut `#DCFCE7/#166534` dan `Nonaktif` abu-abu `#F1F5F9/#64748B`).
- Filter aktif (`q`, `status`, `category`) ikut diteruskan ke PDF export sehingga isi dokumen selalu cocok dengan tabel halaman.
- Terverifikasi secara visual dari hasil export (`886.734 bytes`, 1 halaman penuh tanpa tabel terpotong) dan otomatis melalui `BarangMasterEnhancementTest`.
- *(Catatan: aplikasi saat ini tidak memiliki fitur/library export Excel; sesuai instruksi, tidak ditambahkan modul export baru di luar cakupan).*

---

## 19. Hasil Pengujian Permission Seluruh Role

Diuji otomatis di [BarangMasterEnhancementTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/BarangMasterEnhancementTest.php):
- **Super Admin** (`fullPermissions`): Akses penuh halaman daftar, filter, export, detail, tambah, edit, nonaktifkan, aktifkan kembali, dan hapus barang tanpa histori.
- **Admin Gudang & Petugas Gudang** (`data_barang.read = true`, `create/update/delete = false`): Dapat melihat tabel Data Barang, modal Detail Master Barang, dan export PDF; mendapat **`403 Forbidden`** bila mengakses langsung route `/barang/create`, `POST /barang`, `GET /barang/{id}/edit`, `PATCH /barang/{id}/deactivate`, `PATCH /barang/{id}/activate`, maupun `DELETE /barang/{id}`.
- **Custom Update-Only & Read-Only Roles**: Tombol UI maupun otorisasi endpoint backend selaras; tamu tidak terautentikasi diarahkan ke `/login`.

---

## 20. Hasil Regression Test FIFO & Test Suite Keseluruhan

Perintah eksekusi terbaru: `php -d extension=pdo_sqlite vendor/bin/pest`
- **Total test suite**: **124 passed (2.077 assertions)**, **0 failed**, **0 skipped**, durasi `23.57s`.
- Seluruh test FIFO & regresi existing (`FifoInventoryTest`, `FifoPreviewTest`, `FifoRemediationTest`, `TransactionEditAndReversalTest`, `TransactionEvidencePreviewTest`, `ReportFiltersTest`, `ReportStatusUiTest`, `RolePermissionTest`, serta `BarangMasterEnhancementTest`) lulus seluruhnya.

---

## 21. Hasil Rekonsiliasi Persediaan Sebelum dan Sesudah Perubahan

Pemeriksaan langsung terhadap database MySQL aktif `persediaanbarang_fifo` melalui `InventoryStockService::rows()`:

| Item | ID Barang | Stok Sebelum | Stok Sesudah | HPP Rata-rata Saldo | Nilai Persediaan | Status | FIFO Ready |
| --- | --- | ---: | ---: | ---: | ---: | --- | --- |
| Timbangan Analitik Digital | `BRG-010` | 55 | 55 | Rp44.727,27 | Rp2.460.000,00 | Aktif | Ya |
| Timbangan Kilo | `BRG-013` | 2 | 2 | Rp30.000,00 | Rp60.000,00 | Aktif | Ya |
| 9 Item Lainnya (`BRG-001`..`BRG-012`) | lainnya | 0 | 0 | Rp0,00 | Rp0,00 | Aktif | Ya |
| **Total Aktif (`persediaanbarang_fifo`)** | **11 item** | **57 unit** | **57 unit** | — | **Rp2.520.000,00** | **11 Aktif** | **100%** |

Selisih kuantitas maupun nilai persediaan: **0 unit / Rp0,00**.

---

## 22. Daftar Kendala dan Risiko yang Belum Diselesaikan

1. **Data `BRG-009` (`Timbangan Gantung Digital`) pada database live `persediaanbarang_fifo`**: Nilai `category = "Unit"` dan `unit = "Alat Ukur"` masih tertukar dari hasil input/edit admin terdahulu (`2026-05-21`). Perlu persetujuan/eksekusi manual admin lewat form **Edit Barang** (`BRG-009`) karena perubahan data master live secara sepihak tanpa konfirmasi tidak dilakukan.
2. **Lingkungan PHP CLI default XAMPP**: Konfigurasi `php.ini` standar hanya mengaktifkan ekstensi MySQL (tidak mengaktifkan `pdo_sqlite`), sehingga menjalankan test suite Pest berbasis `:memory:` SQLite tetap memerlukan flag `-d extension=pdo_sqlite`. Aplikasi produksi dengan MySQL/MariaDB tetap berjalan normal tanpa penyesuaian tambahan.
