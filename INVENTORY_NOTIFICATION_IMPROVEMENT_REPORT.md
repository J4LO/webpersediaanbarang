# Laporan Audit & Penyempurnaan Sistem Notifikasi Persediaan FIFO

Tanggal: 21 Desember 2026  
Proyek: `webpersediaanbarang` (Sistem Informasi Persediaan Barang Metode FIFO)  
Status Kesiapan Aplikasi: **READY WITH CONDITIONS** *(Seluruh kode, migrasi non-destruktif, UI/UX, 145 test Pest / 2.449 assertions, build Vite, verifikasi 7 screenshot desktop/mobile, serta perintah scheduler `php artisan inventory:check-aging-stock` & jadwal `php artisan schedule:list` telah lulus dan terverifikasi penuh; aktivasi worker daemon scheduler di lingkungan OS/hosting `php artisan schedule:work` pada dev Windows maupun cron/Task Scheduler di production tetap perlu dijalankan sebagai background service terpisah agar jadwal harian `00:00 Asia/Jakarta` berjalan otomatis.)*

---

## 1. Hasil Audit Sistem Notifikasi Existing

Audit menyeluruh terhadap [NotificationController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/NotificationController.php), [InventoryNotificationService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryNotificationService.php), [InventoryStockEpisodes.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryStockEpisodes.php), [FifoInventoryService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/FifoInventoryService.php), [routes/console.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/console.php), dan Blade views menemukan kondisi awal berikut:

1. **Notifikasi Rutin Masih Aktif**: `FifoInventoryService::receive()` dan `issue()` memanggil `$this->notify('stock_in', ...)` / `$this->notify('stock_out', ...)`. Pada database live `persediaanbarang_fifo`, terdapat 22 baris notifikasi existing (10 `stock_in`, 10 `stock_out`, 2 `low_stock`).
2. **Fitur `aging_stock` Belum Sepenuhnya Siap Produksi**:
   - Baru terhubung ke command lama `inventory:notify-aging` dalam jadwal UTC default tanpa pengaturan UI/DB untuk toggle aktif/nonaktif maupun batas hari persediaan.
   - Menggunakan query tanggal kalender tanpa episode per batch sehingga membaca/mengubah konfigurasi tidak dapat membedakan episode yang sedang berlangsung vs yang sudah selesai (`closed_at`), dan belum menyimpan metadata historis lengkap (`kode_barang_masuk`, `tanggal_masuk`, `remaining_at_alert`, `age_days`, `threshold_days`, `barang_id`).
3. **Notifikasi Pembatalan Transaksi Belum Ada**: `cancelIncoming()` dan `cancelOutgoing()` hanya memperbarui stok/episode tanpa memberi notifikasi `transaction_cancelled` ke peran yang berwenang.
4. **Pesan `low_stock` Kurang Informatif**: Belum mencantumkan kode barang `({id})` serta batas `Stok minimum adalah X unit`.
5. **UI `/notifications`, Bell & Lokalisasi**:
   - Seluruh kategori ditampilkan berjajar sebagai tautan datar; format waktu masih bahasa Inggris (`diffForHumans()` pada `.env` `APP_LOCALE=en`); tidak ada modal detail notifikasi (klik baris langsung me-redirect ke index modul terkait).
   - Menu **Pengaturan** (`/profile`) belum memiliki bagian konfigurasi notifikasi persediaan lama.

---

## 2. Daftar Jenis Notifikasi Sebelum dan Sesudah

| Jenis / Identifier | Sebelum | Sesudah | Keterangan |
|---|---|---|---|
| **Persediaan Habis** (`out_of_stock`) | Aktif (copy umum) | **Dipertahankan** (Prioritas Tinggi, ikon `PackageX` merah `#FEE2E2/#B91C1C`) | Episode unik per barang aktif ketika stok berubah dari `> 0` menjadi `0`. |
| **Persediaan Menipis** (`low_stock`) | Aktif (tanpa ID & angka min.) | **Disempurnakan** (Prioritas Tinggi, ikon `TriangleAlert` kuning `#FEF3C7/#92400E`) | Menyertakan ID barang & angka `minimum_stock` (`minimum_stock > 0`). |
| **Persediaan Lama** (`aging_stock`) | Parsial (tanpa setting & episode batch) | **Diimplementasikan Penuh** (Prioritas Sedang, ikon `Clock` oranye `#FFEDD5/#C2410C`) | Dihitung dari `tanggal_masuk` batch FIFO aktif (`remaining_quantity > 0`), episode per `barang_masuk_id`. |
| **Transaksi Dibatalkan** (`transaction_cancelled`) | Tidak ada | **Baru** (Prioritas Sedang, ikon `Undo2` biru `#DBEAFE/#1D4ED8`) | Dikirim setelah `DB::afterCommit` pada pembatalan Barang Masuk / Barang Keluar ke peran berhak. |
| **Barang Masuk Berhasil** (`stock_in`) | Aktif di lonceng & daftar | **Dinonaktifkan** (diganti toast sukses `Barang masuk berhasil disimpan.`) | Histori lama **tidak dihapus**; diakses lewat filter kategori `Riwayat Aktivitas Lama`. |
| **Barang Keluar Berhasil** (`stock_out`) | Aktif di lonceng & daftar | **Dinonaktifkan** (diganti toast sukses `Barang keluar berhasil disimpan.`) | Histori lama **tidak dihapus**; diakses lewat filter kategori `Riwayat Aktivitas Lama`. |

---

## 3. Daftar File yang Diubah dan Ditambahkan

### Migrasi & Konfigurasi Baru/Diubah
- [2026_12_22_000001_enhance_notifications_episodes_and_settings.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/database/migrations/2026_12_22_000001_enhance_notifications_episodes_and_settings.php) — Migrasi non-destruktif menambahkan tabel `inventory_settings` (default `aging_stock_enabled = 1`, `aging_stock_days = 90`) serta kolom opsional `barang_masuk_id` (FK nullable ke `barang_masuks`), `threshold_days`, `age_days`, dan index episode per batch pada `inventory_stock_episodes`.
- [config/inventory.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/config/inventory.php) — Menambahkan `aging_enabled` (`true`) dan `timezone` bisnis (`Asia/Jakarta`).

### Backend, Service, & Command Baru/Diubah
- [CheckAgingStockCommand.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Console/Commands/CheckAgingStockCommand.php) — Artisan Command `php artisan inventory:check-aging-stock` dengan pencatatan hasil/error pada log aplikasi.
- [routes/console.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/console.php) — Menjadwalkan `inventory:check-aging-stock` setiap hari pukul `00:00` (`timezone('Asia/Jakarta')`, `withoutOverlapping()`), serta alias kompatibilitas `inventory:notify-aging`.
- [InventorySettingService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventorySettingService.php) — Penyimpanan & pembacaan konfigurasi persisten `inventory_settings` + pencatatan jejak audit (`InventoryAuditTrail`).
- [InventoryTime.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Support/InventoryTime.php) — Helper tanggal kalender bisnis WIB dan format waktu relatif Bahasa Indonesia (`Baru saja`, `X menit yang lalu`, `X jam yang lalu`, `X hari yang lalu`).
- [InventoryStockEpisodes.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryStockEpisodes.php) — Pemisahan scope episode stok (`low_stock`/`out_of_stock` dengan syarat `minimum_stock > 0`), penutupan seluruh episode saat barang dinonaktifkan, pengiriman pesan lengkap `low_stock`/`out_of_stock`, serta retry pengiriman episode stok maupun aging pending.
- [InventoryNotificationService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/InventoryNotificationService.php) — Penonaktifan `transaction()`, penyempurnaan copy `stockAlertCopy()`, penambahan `transactionCancelled()`, implementasi `agingBatches()`, `closeResolvedAgingEpisodes()`, `deliverPendingAgingEpisodes()`, dan `batchAgeDays()` dengan `chunkById(100)`, cache lock, dan transaction lock.
- [FifoInventoryService.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Services/FifoInventoryService.php) — Menghapus panggilan rutin `stock_in`/`stock_out`, memicu `transactionCancelled()` via `DB::afterCommit` pada `cancelIncoming()` dan `cancelOutgoing()`, menutup episode aging yang selesai segera saat stok keluar/koreksi/edit/batal, dan mengevaluasi ulang batch aging lama yang kembali memiliki stok positif karena reversal.
- [BarangController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangController.php) — Mengevaluasi ulang aging ketika barang diaktifkan kembali setelah commit.
- [BarangMasukController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangMasukController.php) & [BarangKeluarController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangKeluarController.php) — Pesan toast sukses standar: `Barang masuk berhasil disimpan.` dan `Barang keluar berhasil disimpan.`.
- [NotificationController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/NotificationController.php) — Feed lonceng selaras (`actionableScope`), halaman `/notifications` dengan tab status + filter kategori + `Tandai Semua Dibaca`, endpoint `show()` (`GET /notifications/{notification}`), otorisasi `403` lintas pengguna, dan penyajian metadata historis vs stok aktual real-time.
- [ProfileController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/ProfileController.php) & [routes/web.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/web.php) — Endpoint `PATCH /profile/inventory-notifications` (dilindungi `permission:pengaturan,update`) dengan validasi `aging_stock_days` `1..3650` dan re-evaluasi saat konfigurasi berubah.
- [AppServiceProvider.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Providers/AppServiceProvider.php) — Menetapkan locale `Carbon` ke `id`.

### Frontend Blade & Pengujian
- [notifications/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/notifications/index.blade.php) — Redesign halaman `/notifications`: header standar, 3 tab status (`Semua`, `Belum Dibaca`, `Sudah Dibaca`), popover `Filter` kategori (`Semua Kategori`, `Persediaan Habis`, `Persediaan Menipis`, `Persediaan Lama`, `Transaksi Dibatalkan`, `Riwayat Aktivitas Lama`), tombol `Tandai Semua Dibaca`, ikon kategori resmi, waktu Bahasa Indonesia, empty state, dan `<x-pagination-five>`.
- [notification-bell.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/notification-bell.blade.php) — Sinkronisasi ikon/warna, badge merah `99+` (sembunyi saat `0`), sinkronisasi real-time lewat event `notifications-synced`, serta membuka modal detail saat item diklik.
- [notification-detail-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/notification-detail-modal.blade.php) — Modal detail global centered `<x-modal>` menampilkan ID barang, nama barang, ID batch masuk, tanggal masuk (`DD-MM-YYYY`), sisa stok saat notifikasi dibuat vs stok saat ini, umur vs batas umur, status episode (`Aktif`/`Selesai`), alasan pembatalan sesuai hak akses, serta tombol `Lihat Persediaan` / `Lihat Transaksi`.
- [profile/edit.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/profile/edit.blade.php) & [update-inventory-notifications-form.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/profile/partials/update-inventory-notifications-form.blade.php) — Card konfigurasi toggle & batas umur persediaan (hari).
- [layouts/app.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/layouts/app.blade.php) — Menyertakan `<x-notification-detail-modal />` dan komponen toast sukses non-intrusif di kanan bawah viewport.
- [FifoInventoryTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/FifoInventoryTest.php) & [NotificationSystemEnhancementTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/NotificationSystemEnhancementTest.php) — Pembaruan test penghapusan notifikasi rutin + 5 suite pengujian end-to-end baru.

---

## 4. Penjelasan Mekanisme Persediaan Lama (`aging_stock`)

- Umur setiap batch aktif (`reversed_at IS NULL` dan `remaining_quantity > 0`) milik barang aktif (`barangs.is_active = true`) dihitung dari **tanggal bisnis penerimaan** (`barang_masuks.tanggal_masuk`) ke tanggal kalender bisnis saat ini pada timezone `Asia/Jakarta`:
  $$\text{Umur Persediaan} = \text{Tanggal Bisnis Saat Ini} - \text{Tanggal Masuk Batch}$$
- Batch memenuhi syarat apabila **Umur $\ge$ Batas Umur Terkonfigurasi** (default **90 hari**, rentang valid `1–3650` hari). Contoh: umur `89` hari tidak memicu peringatan; umur `90` hari dan `111` hari memicu peringatan; batch dengan sisa stok `0`, batch dibatalkan, atau barang nonaktif tidak menghasilkan notifikasi.
- Data notifikasi merekam snapshot historis (`remaining_at_alert`, `age_days`, `threshold_days`, `kode_barang_masuk`, `tanggal_masuk`) yang tidak ditimpa, sementara modal detail membaca ulang sisa stok batch aktual dan status episode secara terpisah.

---

## 5. Konfigurasi Scheduler

- Command utama: `App\Console\Commands\CheckAgingStockCommand` (`php artisan inventory:check-aging-stock`).
- Pendaftaran di [routes/console.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/console.php):
  ```php
  Schedule::command('inventory:check-aging-stock')
      ->dailyAt('00:00')
      ->timezone(config('inventory.timezone', 'Asia/Jakarta'))
      ->withoutOverlapping();
  ```
- Verifikasi `php artisan schedule:list` menampilkan `0 17 * * * php artisan inventory:check-aging-stock` (`17:00 UTC` = `00:00 WIB Asia/Jakarta`).
- Menggunakan chunking 100 baris per batch (`chunkById(100)`), eager-loading `barang`, dan logging info/error aplikasi tanpa pernah mengubah saldo stok maupun nilai HPP.

---

## 6. Mekanisme Pencegahan Duplikasi

- Setiap batch persediaan lama diidentifikasi berdasarkan kombinasi unik `alert_type = 'aging_stock'` + `barang_masuk_id` + kondisi episode terbuka (`closed_at IS NULL`) pada `inventory_stock_episodes`.
- Proses pembukaan episode menggunakan `Cache::lock('inventory-aging-episode:{batch_id}')` yang membungkus transaksi database dengan `lockForUpdate()` pada row `barang_masuks` maupun baris episode terbuka.
- Pengiriman notifikasi memakai pola **transactional outbox** (`delivered_at IS NULL` -> dikirim ke user aktif dengan `hasPermission('data_persediaan', 'read')` & deduped oleh `dedupe_key = "aging-episode:{id}"` -> stempel `delivered_at`).
- Membaca notifikasi (`read_at`), menutup halaman notifikasi, me-restart server, menyimpan konfigurasi tanpa perubahan, atau menjalankan scheduler berulang kali pada hari berbeda selama kondisi masih berlangsung **tidak** membuka episode atau mengirim notifikasi baru.

---

## 7. Mekanisme Penyelesaian Kondisi Peringatan

| Kondisi | Perilaku Implementasi |
|---|---|
| Umur $\ge$ batas dan sisa stok batch $> 0$ | Membuka 1 episode aktif & mengirim 1 notifikasi ke role berizin `data_persediaan:read`. |
| Sisa stok batch berkurang tetapi masih $> 0$ | Episode tetap aktif (`closed_at = NULL`), **tidak** mengirim ulang notifikasi. |
| Sisa stok batch menjadi `0` | Menandai episode selesai (`closed_at = now()`), status di modal detail berubah menjadi `Selesai`. |
| Batch dibatalkan / barang dinonaktifkan | Episode aging & stok item langsung diselesaikan (`closed_at = now()`). |
| Fitur persediaan lama dinonaktifkan | Episode aging aktif diselesaikan tanpa menghapus riwayat pada `notifications`. |
| Batas umur dinaikkan sehingga umur batch $<$ batas baru | Episode terkait langsung ditutup (`closed_at = now()`). |
| Batas umur diturunkan tanpa menghapus data | Hanya batch baru memenuhi syarat yang membuka episode; episode yang sudah aktif tetap dipertahankan tanpa duplikasi. |
| Pembatalan Barang Keluar mengembalikan stok batch lama $> 0$ | Jika batch pernah memiliki episode aging yang telah ditutup, sistem otomatis mengevaluasi ulang setelah commit dan membuka episode baru beserta notifikasi baru. |

---

## 8–13. Verifikasi Screenshot Visual (Edge Headless CDP)

Seluruh 7 tangkapan layar diverifikasi langsung pada viewport Desktop (`1440x960`) dan Mobile (`390x844`) tanpa JavaScript runtime exception maupun horizontal page overflow (`scrollWidth <= innerWidth`):

- **8. Halaman Notifikasi (`notif-index-desktop.png`)**: [notif-index-desktop.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-index-desktop.png) — 3 tab status (`Semua`, `Belum Dibaca 3`, `Sudah Dibaca`), ikon kategori biru/merah/kuning/oranye, waktu Indonesia (`12 jam yang lalu`, `16 jam yang lalu`, `1 hari yang lalu`, `2 hari yang lalu`), divider halus, dan empty/unread styling rapi.
- **9. Filter Kategori (`notif-filter-dropdown.png`)**: [notif-filter-dropdown.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-filter-dropdown.png) — Popover filter global mengambang bersih di bawah tombol `Filter`.
- **10. Dropdown Lonceng (`notif-bell-dropdown.png`)**: [notif-bell-dropdown.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-bell-dropdown.png) — Badge merah `3`, ikon kategori sinkron, pesan ringkas, waktu relatif Indonesia, dan tombol `Tandai semua dibaca` + `Lihat Semua Notifikasi`.
- **11. Modal Detail Notifikasi (`notif-detail-modal.png`)**: [notif-detail-modal.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-detail-modal.png) — Tepat di tengah viewport (`dx = 0px, dy = 0px`), menampilkan rincian Persediaan Lama (`BRG-012`, `Timbangan Kilo`, `BM-000001`, `01-09-2026`, sisa saat dibuat `5 Unit`, sisa batch saat ini `5 Unit`, `111 hari`, `90 hari`, status `Aktif (Masih Berlangsung)`).
- **12. Pengaturan Batas Umur Persediaan (`notif-settings-desktop.png`)**: [notif-settings-desktop.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-settings-desktop.png) — Form `Notifikasi Persediaan` dengan toggle switch, input `90` `hari`, helper text standar, dan tombol `Simpan Pengaturan`.
- **13. Tampilan Mobile (`notif-mobile.png` & `notif-modal-mobile.png`)**: [notif-mobile.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-mobile.png) & [notif-modal-mobile.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/notif-modal-mobile.png) — Tata letak responsif rapi (`dx = 0px, dy = 0px` modal centering pada mobile, nol horizontal overflow).

---

## 14–16. Hasil Pengujian Automated Test, Scheduler, & Regresi FIFO

1. **Automated Test Lengkap (`php -d extension=pdo_sqlite vendor/bin/pest`)**:
   - **145 test lulus (2.449 assertions)**, 0 failed, 0 skipped (`30.59s`).
   - Seluruh pengujian pada [NotificationSystemEnhancementTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/NotificationSystemEnhancementTest.php) mencakup batas waktu 89 vs 90 vs 111 hari, batch 0 / dibatalkan / barang nonaktif, multi-batch item sama, idempotensi scheduler berulang, penutupan episode saat stok habis, pembukaan episode baru setelah reversal, perubahan toggle/threshold di `/profile`, penolakan rutin `stock_in`/`stock_out`, toast sukses, pembatalan transaksi berizin & rollback commit, filter+tab+pagination, lokalisasi waktu Indonesia, otorisasi `403` lintas pengguna, dan inspeksi konfigurasi `Schedule::class`.
2. **Pengujian Database Clone & Database Live `persediaanbarang_fifo`**:
   - Backup penuh dibuat terlebih dahulu ke `scratch/persediaanbarang_fifo_backup_before_notif.sql`.
   - Migrasi `2026_12_22_000001_enhance_notifications_episodes_and_settings` berhasil diverifikasi terlebih dahulu pada database clone MySQL (`246.60ms`), lalu diterapkan secara non-destruktif pada database live (`384.29ms DONE`).
   - Eksekusi nyata `php artisan inventory:check-aging-stock` pada database live berjalan sukses (`status: aktif, batas: 90 hari, episode dibuka: 0, episode diselesaikan: 0, notifikasi baru: 0`) dengan saldo tetap **57 unit** (`252000000` sen = `Rp2.520.000,00`) dan seluruh 22 histori notifikasi sebelumnya (`10 stock_out`, `10 stock_in`, `2 low_stock`) utuh.
3. **Regression Test FIFO Lengkap**:
   - Seluruh suite [FifoInventoryTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/FifoInventoryTest.php), [FifoRemediationTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/FifoRemediationTest.php), `TransactionEditAndReversalTest`, `DataPersediaanEnhancementTest`, `ReportFiltersTest`, dan `ReportStatusUiTest` lulus 100%.

---

## 17. Kendala & Pengujian yang Belum Selesai

- **Aktivasi Scheduler Background OS**: Layanan scheduler berkelanjutan (`schedule:work` / OS cron / Windows Task Scheduler) tidak dijalankan sebagai daemon permanen selama sesi pengujian CLI ini, sehingga eksekusi otomatis tepat pada pergantian pukul `00:00 WIB` memerlukan aktivasi daemon worker OS pada langkah bagian 18 di bawah (itulah sebabnya status laporan dinyatakan **READY WITH CONDITIONS**).
- Simulasi waktu pergantian hari (`89 -> 90` hari) dan pemeriksaan jadwal telah divalidasi penuh melalui *automated time-travel tests* (`CarbonImmutable`) dan perintah manual langsung pada database live.

---

## 18. Panduan Aktivasi Scheduler (Development & Production)

### A. Development (Windows / XAMPP Lokal)
Untuk menjalankan jadwal pemeriksaan persediaan lama secara otomatis saat pengembangan:
```powershell
cd C:\Users\rizal\Downloads\icpmrcy\webpersediaanbarang
php artisan schedule:work
```
Perintah pendukung:
- Pemeriksaan manual seketika: `php artisan inventory:check-aging-stock`
- Memeriksa jadwal terdaftar: `php artisan schedule:list`

### B. Production (Linux Hosting / VPS Cron)
Tambahkan satu entri crontab sistem agar Laravel menjalankan scheduler setiap menit:
```cron
* * * * * cd /path/to/webpersediaanbarang && php artisan schedule:run >> /dev/null 2>&1
```

### C. Production (Windows Server Task Scheduler)
1. Buka **Task Scheduler** -> **Create Task**.
2. Trigger: Ulangi setiap `1 minute` (atau harian `00:00` langsung dengan argumen `inventory:check-aging-stock`).
3. Action **Start a program**:
   - Program/script: `C:\xampp\php\php.exe`
   - Arguments: `artisan schedule:run`
   - Start in: `C:\path\to\webpersediaanbarang`
4. Pastikan environment produksi menggunakan `INVENTORY_TIMEZONE=Asia/Jakarta`.
