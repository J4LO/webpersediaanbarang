# Implementasi FIFO

## Status

Engine FIFO telah diimplementasikan dan diuji pada SQLite terisolasi. Database aktif belum dimigrasi; FIFO belum diaktifkan pada data existing. Pengujian konkurensi MySQL/MariaDB dan verifikasi browser manual masih NOT TESTED. Ini belum merupakan pernyataan production-ready.

## Perubahan dan cakupan

File baru:
- `database/migrations/2026_12_11_000003_add_fifo_inventory.php`: saldo batch nullable untuk legacy, metadata reversal, snapshot HPP lama, indeks dan constraint, tabel alokasi.
- `app/Models/BarangKeluarAlokasi.php`: relasi sumber batch dan pengeluaran.
- `app/Services/FifoInventoryService.php`: receive, issue, reversal, locking, notifikasi after-commit.
- `app/Services/InventoryMoney.php`: konversi uang ke sen, batas nilai, perkalian integer.
- `app/Services/InventoryStockService.php`: sumber saldo dan valuasi laporan/dashboard.
- `app/Services/FifoHistoryAudit.php`: rekonstruksi read-only dan deteksi shortage/perbedaan harga.
- `app/Services/FifoHistoryBackfill.php`: backfill atomik, snapshot biaya lama, provenance reconstructed, tanpa notifikasi.
- `tests/Feature/FifoInventoryTest.php`: pengujian perilaku dan integritas.
- `tests/Support/FifoConcurrency.php`: pengujian dua proses dengan file SQLite temporer.

File existing yang disesuaikan:
- Controller BarangMasuk, BarangKeluar, Persediaan, Laporan, Dashboard.
- Model BarangMasuk dan BarangKeluar.
- InventoryNotificationService dan routes/console.php.
- Blade index/form barang masuk dan keluar, laporan stok, riwayat laporan, persediaan, dashboard.
- RolePermissionTest: kontrak content-type ekspor dikoreksi menjadi application/pdf, sesuai implementasi PDF existing.

Fitur auth, role, permission, bell, badge, dropdown dan notification center dipertahankan. Perubahan notifikasi yang sebelumnya belum di-commit tetap menjadi basis integrasi.

## ERD sebelum

```mermaid
erDiagram
    barangs ||--o{ barang_masuks : receives
    barangs ||--o{ barang_keluars : issues
```

Penerimaan dan pengeluaran tidak memiliki hubungan alokasi.

## ERD sesudah

```mermaid
erDiagram
    barangs ||--o{ barang_masuks : batches
    barangs ||--o{ barang_keluars : issues
    barang_masuks ||--o{ barang_keluar_alokasis : supplies
    barang_keluars ||--o{ barang_keluar_alokasis : consumes
    users ||--o{ barang_masuks : reverses
    users ||--o{ barang_keluars : reverses
```

Penerimaan menyimpan remaining_quantity. Alokasi menyimpan quantity, unit_cost, total_cost dan origin (recorded/reconstructed). Foreign key melindungi sumber alokasi dari penghapusan. Unique pasangan pengeluaran/penerimaan mencegah alokasi ganda untuk pasangan yang sama. Constraint/trigger menjaga saldo dalam rentang 0..jumlah_barang dan alokasi positif. MySQL memerlukan versi dengan CHECK yang ditegakkan; validasi migration pada clone DB target wajib dilakukan.

## Algoritma dan costing

Semua penulisan inventory melalui service mengunci baris master barang dalam transaksi. Pada SQLite, no-op UPDATE mengambil writer lock sebelum pembacaan saldo; pada MySQL/MariaDB dipakai SELECT FOR UPDATE. Batch dipilih hanya bila aktif, saldo positif, dan tanggal masuk <= tanggal keluar; urutan tanggal_masuk ASC lalu id ASC.

Seluruh stok divalidasi sebelum alokasi. Setiap alokasi mengurangi remaining_quantity dan menyimpan snapshot harga perolehan. Kegagalan membatalkan seluruh transaksi. HPP unit transaksi keluar adalah rata-rata biaya keluar yang dibulatkan ke sen; total_hpp berasal dari jumlah biaya alokasi dan merupakan nilai otoritatif (jangan mengalikannya ulang dari HPP unit yang dibulatkan).

Input `hpp` pada penerimaan sekarang berarti harga perolehan per unit dan disalin ke harga_beli. Perhitungan backend memakai integer sen dengan batas DECIMAL(15,2); format UI/PDF memakai angka terformat. Harga master tidak lagi menggantikan biaya batch. Contoh 10x100000 + 8x120000 menghasilkan total_hpp 1960000 dan saldo batch 0/7/20 dengan nilai 3840000.

Kode transaksi dihasilkan sebagai BM-/BK- + ULID, tetap dalam batas 30 karakter, sehingga tidak bergantung pada pembacaan nomor terakhir yang rawan race.

## Kebijakan perubahan transaksi yang disetujui

Transaksi terposting tidak bisa diedit. DELETE pada route existing melakukan reversal tercatat (reversed_at, reversed_by), bukan hard delete. Pengeluaran aktif terakhir per barang dapat dibatalkan; saldo dikembalikan ke sumber alokasi sebenarnya. Pembatalan berulang idempoten. Penerimaan yang pernah digunakan tidak dapat dibatalkan, termasuk jika pengeluaran sudah direversal. Bukti unggahan dan alokasi tetap tersimpan.

Tanggal baru sebelum pengeluaran terakhir barang ditolak, termasuk tanggal pengeluaran yang sudah direversal, agar riwayat tetap memiliki batas kronologis yang jelas. Koreksi historis memerlukan proses rekalkulasi terkontrol tersendiri; tidak dijalankan otomatis.

## Rekonsiliasi database existing: hasil read-only

Perintah `php artisan inventory:fifo-audit` dijalankan pada koneksi existing sebelum migration FIFO:

| Barang | Masuk | Keluar | Saldo agregat | Saldo rekonstruksi | Masalah |
|---|---:|---:|---:|---:|---|
| BRG-003 | 5 | 1 | 4 | 4 | harga_beli berbeda dari hpp, receipt 3 |
| BRG-004 | 0 | 1 | -1 | 0 | shortage historis, issue 4 |
| BRG-006 | 5 | 0 | 5 | 5 | perbedaan harga, receipt 5 |
| BRG-007 | 10 | 2 | 8 | 8 | perbedaan harga, receipt 4 |
| BRG-010 | 3 | 0 | 3 | 3 | perbedaan harga, receipt 7 |
| BRG-011 | 9 | 3 | 6 | 6 | perbedaan harga, receipt 1 dan 6 |

Barang lainnya memiliki saldo nol pada pemeriksaan ini. Total masuk 32, keluar 7, saldo agregat 25; simulasi menyisakan 26 karena satu pengeluaran tidak memiliki sumber penerimaan. Selisih tersebut adalah kegagalan rekonsiliasi, bukan stok tambahan.

Backfill menolak seluruh proses bila terdapat shortage atau perbedaan harga perolehan/HPP yang belum diklarifikasi. Jangan mengoreksi data diam-diam. Tanggal dan harga harus dibuktikan dari dokumen asli. Jika riwayat tidak cukup, lakukan stok opname dan gunakan opening balance pada tanggal cutover yang disepakati, bukan mengarang batch historis. Opening balance/cutover memerlukan rancangan dan persetujuan data tersendiri.

## Prosedur migrasi dan deployment (belum dijalankan)

1. Buat backup penuh DB, bukti unggahan, dan release kode; uji restore ke clone terisolasi. Simpan baseline laporan stok/HPP dan audit JSON pada lokasi terbatas.
2. Hentikan semua writer HTTP/queue/scheduler dan integrasi eksternal; jangan hanya menghentikan halaman web.
3. Uji migration pada clone DB target. Migration baru menambah struktur, tidak menginisialisasi saldo legacy dan tidak mengubah HPP historis.
4. Setelah persetujuan, jalankan `php artisan migrate` pada database tujuan. Jalankan kembali `php artisan inventory:fifo-audit` dan `php artisan inventory:fifo-backfill` (default dry-run).
5. Tinjau seluruh errors dan laporan. Setelah data direkonsiliasi, backup diverifikasi dan persetujuan repricing diberikan, jalankan `php artisan inventory:fifo-backfill --apply --approve-historical-repricing`, lalu jawab prompt konfirmasi. Jangan menjalankan opsi apply pada kondisi data saat ini.
6. Backfill mengunci barang dalam satu transaksi, hanya menggunakan penerimaan <= tanggal pengeluaran, menyimpan origin=reconstructed dan original_hpp/original_total_hpp. Rekonstruksi merupakan hasil perhitungan, bukan bukti pengeluaran fisik. Tidak ada notifikasi historis yang dikirim.
7. Bandingkan saldo agregat, jumlah remaining_quantity, jumlah alokasi, nilai biaya keluar dan saldo akhir per barang; simpan bukti persetujuan serta laporan sebelum/sesudah.
8. Aktifkan writer setelah uji smoke dan rekonsiliasi lolos. Gunakan cache bersama untuk lock deduplikasi notifikasi jika aplikasi berjalan pada beberapa instance.

Barang dengan data legacy belum direkonsiliasi diblokir dari transaksi baru. Laporan menampilkan saldo agregat dengan HPP/nilai belum diketahui, dan dashboard menampilkan status menunggu rekonsiliasi. Tidak ada klaim FIFO aktif untuk seluruh sistem jika masih ada legacy unresolved.

## Rollback

Sebelum cutover: pulihkan backup pada clone untuk memastikan prosedur tersedia. Jangan menjalankan migrate:rollback pada database penting tanpa persetujuan: down migration menghapus metadata/alokasi baru. Setelah transaksi FIFO baru terjadi, rollback kode saja akan mengembalikan penulis stok lama dan merusak konsistensi; hentikan writer dan gunakan forward fix atau restore DB+kode+bukti yang sepasang dengan replay transaksi yang telah direkonsiliasi. Snapshot HPP lama membantu investigasi, bukan pengganti backup. Tidak ada perintah rollback data otomatis yang dijalankan.

## Notifikasi

Notifikasi transaksi dikirim setelah commit; exception notifikasi dilaporkan tanpa membatalkan inventory yang valid. Stok menipis/habis dan aging menggunakan saldo batch terrekonsiliasi. Batch habis tidak memicu aging. Lock cache per pengguna/dedupe key melindungi pemeriksaan riwayat dan pengiriman dari duplikasi bersamaan. Kegagalan dicatat untuk investigasi/retry operasional; tidak ditambahkan worker retry otomatis. Riwayat notifikasi existing dipertahankan.

## Pengujian aktual

- PASS: 45 test, 140 assertions pada SQLite in-memory; termasuk 14 test FIFO dan regresi auth, role, permission, profil serta ekspor PDF.
- PASS: dua proses SQLite bersamaan, satu commit dan satu penolakan, saldo akhir 3 dari stok awal 10 dan dua permintaan 7.
- PASS: Vite production build (`npm.cmd run build`).
- PASS: PHP syntax check pada service/controller/migration yang diperiksa.
- NOT TESTED: migration/rollback, konkurensi dan constraint pada MySQL/MariaDB target; browser manual; restore backup; backfill database existing (sengaja belum dijalankan).
- Rekonsiliasi data existing: FAIL seperti tabel di atas; ini memblokir cutover, bukan kegagalan test database terisolasi.

Perintah verifikasi:

```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/pest --compact
php -d extension=pdo_sqlite -d extension=sqlite3 tests/Support/FifoConcurrency.php
npm.cmd run build
```

Ekstensi SQLite diaktifkan per proses karena PHP lokal belum mengaktifkannya default. Tidak ada perubahan php.ini. Type-check terpisah tidak dikonfigurasi pada repo ini. Test concurrent membuat dan menghapus hanya file SQLite temporer miliknya sendiri.

## Keterbatasan tersisa

Sumber stok laporan dimuat sebagai collection seluruh barang/batch; volume besar memerlukan agregasi/paginasi database lebih lanjut. Riwayat tanggal yang sama memakai ID deterministik, tidak membuktikan urutan fisik penerimaan. Constraint SQLite diimplementasikan dengan trigger; validasi engine target wajib sebelum deployment. Rekonstruksi tidak memperbaiki transaksi supplier/barang orphan akibat data legacy di luar scope yang tersedia. Backfill wajib dijalankan saat semua writer berhenti dan menolak dataset campuran yang perlu peninjauan khusus.

FIFO telah diterapkan pada kode dan diverifikasi pada environment pengujian. Aktivasi database existing tetap menunggu rekonsiliasi, pengujian target DB dan persetujuan migration/backfill.
