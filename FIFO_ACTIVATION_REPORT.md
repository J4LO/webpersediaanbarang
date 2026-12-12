# FIFO Activation Report

**Status: FIFO ACTIVE — MANUAL VERIFICATION PENDING.**

Tanggal: 11 Desember 2026 (Asia/Bangkok). Cutover telah disetujui dan selesai. Pemeriksaan akhir: 2026-12-11T18:49:01+07:00. Status FIFO ACTIVE AND VERIFIED belum dipakai karena pengujian manual penting masih tertunda.

## 1. Executive summary

Keputusan terbaru pengguna menetapkan seluruh transaksi lama sebagai dummy. Rekonsiliasi faktur/kartu stok dihentikan dan tidak lagi menjadi syarat untuk initialization bersih. Database lama tetap diarsipkan tanpa koreksi, penghapusan transaksi, atau backfill.

Database aktif setelah cutover: `persediaanbarang_fifo`. Database arsip: `persediaanbarang`. Engine target: 10.4.24-MariaDB-log, InnoDB, isolation REPEATABLE-READ. QA end-to-end terakhir setelah cutover: `fifo_clone_clean_qa_20261211_114736_49eb`. Koneksi utama kini benar-benar menggunakan persediaanbarang_fifo berdasarkan SELECT DATABASE() melalui Laravel.

Seluruh 14 migration berhasil. Master asli disalin tanpa data contoh baru; transaksi, alokasi, reversal dan notifikasi dimulai kosong. FIFO readiness menggunakan guard existing: tidak ada saldo NULL/riwayat keluar yang belum diproses. Tidak ada readiness marker hardcoded atau penerimaan pembuka palsu.

Kondisi tersisa: browser manual dan login menggunakan password lama secara langsung belum dijalankan; smoke setelah pengalihan sudah lulus. Hash password/atribut akun identik; autentikasi akun existing melalui session diuji pada QA, tetapi tidak dianggap sebagai pengujian password.

## 2. Strategi clean initialization

Database baru dibuat memakai nama berbeda yang diperiksa terhadap information_schema. Script tidak memakai DROP DATABASE, TRUNCATE, atau migrate:fresh pada MariaDB. Jika nama persediaanbarang_fifo telah terpakai, script memilih suffix waktu/acak dan tidak menimpa database.

Migration historis yang membuat contoh role/barang/supplier mendapat guard internal inventory.importing_master. Guard diaktifkan hanya di proses persiapan, kembali false setelah migrate, dan tidak disimpan ke .env. Ini menghindari penambahan master contoh sekaligus menghindari penghapusan baris seeded. Migration normal mempertahankan perilaku defaultnya. Role, user, supplier dan barang kemudian diimpor berurutan dalam transaksi dengan FK tetap aktif.

## 3. Backup dan arsip

Backup DB: `storage/app/private/fifo-reconciliation/fifo_clone_20261211_112852_6d82a8.sql`.

SHA-256 DB: `63293d8b7ee552e9e09699a2c45f9fbab9ddabe1a614e529bcef3f4ab3b7c6f7`. Restore diverifikasi pada `fifo_clone_20261211_112852_6d82a8`: 19 tabel cocok nilainya, dua view legacy berhasil direstore. Backup sumber dibuat dari snapshot read-only; sumber tetap utuh.

Backup unggahan: `storage/app/private/fifo-activation/uploads_20261211_182953.zip`.

SHA-256 media: `855ED31D407C069858616D154007BCB88B276A750EB3FC12685150929AF1CFC9`. Seluruh 6 file cocok setelah ekstraksi ulang (lima unggahan dan .gitignore). Lokasi restore tersedia di media-backup.json. Bukti dummy tidak dihapus, walaupun transaksi dummy tidak disalin ke database baru.

Snapshot environment sebelum cutover: `storage/app/private/fifo-activation/environment.pre-cutover`; hash snapshot diverifikasi sebelum cutover, lalu hanya tujuan database .env diubah sesuai persetujuan. Arsip source baseline: `source-head-pre-fifo.zip`; snapshot source terkini: `source-current-*.zip`, pada folder privat yang sama. Backup tidak ditampilkan isinya dan diabaikan Git karena mengandung data akses. Baseline HEAD adalah kandidat source yang kompatibel skema lama, bukan bukti release deploy sebelumnya.

## 4. Migration yang dijalankan pada database baru

- `0001_01_01_000000_create_users_table`
- `0001_01_01_000001_create_cache_table`
- `0001_01_01_000002_create_jobs_table`
- `2026_04_22_190810_create_roles_table`
- `2026_04_22_195503_add_role_and_status_to_users_table`
- `2026_04_23_000001_create_barang_masuks_table`
- `2026_04_23_000002_create_barang_keluars_table`
- `2026_04_24_000003_bootstrap_role_management_data`
- `2026_04_24_000004_create_suppliers_and_barangs_tables`
- `2026_04_24_000005_add_laporan_permission_to_roles`
- `2026_04_24_000006_add_foreign_keys_to_transaksi_tables`
- `2026_12_11_000001_add_minimum_stock_to_barangs_table`
- `2026_12_11_000002_create_notifications_table`
- `2026_12_11_000003_add_fifo_inventory`

Semua exit 0. Tabel FIFO memiliki FK sumber batch/pengeluaran, unique pasangan alokasi, index urutan batch, CHECK saldo dan alokasi positif. Kompatibilitas MariaDB dan penolakan input yang melanggar FK/CHECK diuji pada QA yang memiliki struktur sama.

## 5. Master data yang dipertahankan

| Master | Sebelum | Sesudah | Verifikasi |
|---|---:|---:|---|
| roles | 3 | 3 | Nilai field dan ID cocok |
| users | 3 | 3 | Nilai field dan ID cocok |
| suppliers | 11 | 11 | Nilai field dan ID cocok |
| barangs | 12 | 12 | Nilai field dan ID cocok |

Kategori dan satuan merupakan atribut barangs, bukan tabel terpisah: 11 nilai kategori unik dan 2 nilai satuan unik dipertahankan bersama seluruh barang. Harga master tidak diubah. JSON permission, relasi role_id, status akun, email, password hash dan timestamp asli dipertahankan. Remember token dikosongkan sesuai kebijakan tidak membawa autentikasi sementara.

Database sumber tidak memiliki kolom minimum_stock; migration baru memberi default valid 0. Tidak ada nilai minimum stock sumber yang hilang. Tidak ditemukan tabel pengaturan aplikasi terpisah yang dipakai source aktif; pengaturan dalam config/.env dipertahankan.

Anomali BRG-009 category=Unit dan unit=Alat Ukur dipertahankan tanpa koreksi. Tidak ada perubahan permission untuk memudahkan pengujian akun existing; probe memilih akun yang sudah memiliki izin yang diperlukan.

## 6. Transaksi dan state yang tidak disalin

| Tabel/state | Jumlah database baru |
|---|---:|
| barang_masuks | 0 |
| barang_keluars | 0 |
| barang_keluar_alokasis | 0 |
| notifications | 0 |
| sessions | 0 |
| password_reset_tokens | 0 |

Jobs, failed_jobs, job_batches, cache, cache_locks dan token autentikasi sementara juga tidak diimpor. Tidak ada reversal/alokasi/HPP transaksi historis. Total masuk=0, keluar=0, saldo=0, nilai persediaan=Rp0; HPP transaksi belum ada karena belum ada transaksi. BRG-004 tidak diberi penerimaan palsu. Tidak ada backfill historis yang dijalankan pada database baru/aktif.

## 7. Legacy dan dependency

Tabel legacy barang, barang_masuk, barang_keluar, persediaan, user dan view_barang_keluar/view_laporan_persediaan tetap pada database lama dan backup. Tidak disalin ke database baru. Pemeriksaan model, controller, route, query DB, laporan dan Blade source aktif tidak menemukan penggunaan tabel legacy tersebut. Istilah persediaan pada nama route/view bukan referensi tabel DB. Model transaksi secara eksplisit menggunakan barang_masuks/barang_keluars; model master memakai barangs/suppliers/users/roles. Tidak ada mapping ID atau pencampuran saldo legacy.

## 8. Perubahan source pada pekerjaan ini

- `database/migrations/2026_04_24_000003_bootstrap_role_management_data.php`: guard agar import tidak membuat/menormalisasi role contoh.
- `database/migrations/2026_04_24_000004_create_suppliers_and_barangs_tables.php`: guard schema-only agar master contoh tidak dibuat saat import.
- `app/Services/InventoryNotificationService.php`: master yang belum memiliki penerimaan tidak memicu stok habis.
- `resources/views/barang-masuk/partials/form.blade.php`: harga awal dan preview mengikuti input biaya perolehan dengan dua desimal, bukan harga master.
- `resources/views/barang-keluar/index.blade.php`: koreksi simbol perkalian detail alokasi menjadi HTML times.
- `tests/Feature/FifoInventoryTest.php`: dua test tambahan untuk master kosong dan schema-only initialization.
- `tests/Support/FifoCleanInitialization.php`: persiapan DB baru dan import master dengan verifikasi identitas/isi.
- `tests/Support/FifoActivationVerification.php`: QA salinan terpisah dan pengujian HTTP/kernel end-to-end.
- `tests/Support/FifoActivationStatus.php`: preflight final DB utama, DB baru, master dan state kosong.
- `tests/Support/FifoMariaDbVerification.php`: opsi --database untuk probe pada QA pilihan serta perbandingan jumlah notifikasi terhadap baseline.

Tidak ada implementasi ulang FIFO, perubahan auth, password, desain sidebar/dashboard, logo atau tema. Perubahan sebelumnya yang belum di-commit tetap dipertahankan.

## 9. Harga beli dan HPP

Biaya perolehan penerimaan berasal dari input Harga Perolehan per Unit (field hpp existing), disalin oleh service ke harga_beli sebagai biaya batch. Total harga dihitung backend dari biaya aktual x kuantitas. Harga master tetap menjadi data master dan tidak digunakan menggantikan biaya batch. HPP keluar dan total HPP selalu dihitung service; request tidak dapat menimpa hasil costing. Perhitungan uang backend tetap integer sen. Preview form hanya tampilan; backend tetap otoritatif.

## 10. Pengujian FIFO end-to-end pada QA

| Hasil | Expected | Actual | Status |
|---|---|---|---|
| Batch A/B/C | 10 @100.000; 15 @120.000; 20 @150.000 | Cocok | PASS |
| Keluar 18 | Alokasi A=10, B=8, C=0 | [10,8] | PASS |
| Sisa A/B/C | 0/7/20 | [0,7,20] | PASS |
| Total stok | 27 | 27 | PASS |
| Total HPP | Rp1.960.000 | Rp1.960.000 | PASS |
| Nilai sisa | Rp3.840.000 | Rp3.840.000 | PASS |
| Detail transaksi | Alokasi dan total biaya benar | HTTP/HTML terverifikasi | PASS |
| Laporan/PDF | Nilai sisa benar, PDF valid | HTTP/HTML dan content-type terverifikasi | PASS |
| Dashboard | HTTP berhasil | State kosong dan bertransaksi tidak error | PASS |
| Reversal | Sumber batch dipulihkan | Route DELETE menyimpan reversal | PASS |

Skenario melalui route HTTP aplikasi pada QA. Akun dan permission existing digunakan; CSRF bypass khusus APP_ENV testing untuk probe bukan pengujian CSRF browser. Barang QA-SYNTHETIC hanya ada di QA. Assertion laporan menggunakan filter item karena pagination 10 baris; kegagalan awal pencarian nilai di halaman pertama diperbaiki pada probe, tanpa mengubah laporan aplikasi. Setelah QA, database persediaanbarang_fifo tetap tanpa transaksi/notifikasi.

## 11. Pengujian MariaDB dan regresi

| Pemeriksaan | Status |
|---|---|
| 14 migration initialization | PASS |
| Master field/ID/hash/permission comparison | PASS |
| Empty inventory, no notifications initialization | PASS |
| FK, index, CHECK, decimal precision | PASS pada MariaDB QA |
| FIFO multi-batch, costing, valuation | PASS |
| Concurrent allocation | PASS: satu commit, satu penolakan, saldo 3 |
| Deadlock retry | PASS: dua proses berhasil pada attempt 1 dan 2 |
| Transaction rollback dan reversal | PASS |
| Notifikasi tidak bertambah pada probe yang difake | PASS, dibanding baseline QA |
| Regression suite SQLite | PASS: 47 tests / 151 assertions |
| Frontend production build | PASS: npm.cmd run build |
| PHP syntax dan Pint scoped files | PASS |
| Git diff whitespace | PASS |

Build perlu dijalankan di luar sandbox karena esbuild gagal membaca direktori induk di sandbox; build setelah izin berhasil. Browserslist memberi peringatan data browser lama, tetapi build selesai. Tidak ada dependency ditambahkan atau konfigurasi sistem diubah. Tidak ada type-checker terpisah yang dikonfigurasi pada repo.

## 12. Notifikasi dan scheduler

PASS pada QA: stock_in, stock_out, low_stock, feed/unread, mark read dan mark all read. Suite regresi juga menguji stok habis, aging batch, batch habis tidak menghasilkan aging, deduplikasi, dan tidak ada notifikasi pada transaksi gagal. Master tanpa penerimaan tidak menghasilkan stok habis; import raw master tidak memanggil event transaksi dan tidak menimbulkan spam. Kegagalan notifikasi tetap dilaporkan tanpa merusak transaksi valid.

Scheduler existing routes/console.php mendefinisikan inventory:notify-aging harian dengan withoutOverlapping. Untuk menjalankannya, scheduler OS perlu memanggil php artisan schedule:run tiap menit pada workspace dan environment yang telah dialihkan. Tidak ada Windows Scheduled Task/system configuration yang dibuat pada tugas ini. Penjadwalan OS dan pengiriman harian aktual belum diverifikasi.

## 13. Browser testing dan login

Tidak tersedia browser testing connector atau Playwright lokal. Pengujian HTTP/kernel bukan pengujian browser. Checklist berikut harus diselesaikan pada QA; setiap item manual berstatus NOT TESTED meskipun beberapa route sudah lulus otomatis.

| Item browser | Status manual |
|---|---|
| Login dengan password akun lama dan logout | NOT TESTED |
| Dashboard/master barang/kategori/satuan | NOT TESTED |
| Supplier/pengguna/role/permission | NOT TESTED |
| Form masuk/keluar dan biaya perolehan/HPP | NOT TESTED |
| Detail alokasi FIFO dan reversal | NOT TESTED |
| Laporan masuk/keluar/persediaan/PDF | NOT TESTED |
| Notification bell/badge/dropdown/automatic updates | NOT TESTED |
| Notification center/mark read/mark all read | NOT TESTED |
| Responsive desktop/mobile | NOT TESTED |
| Browser console dan network errors | NOT TESTED |

Tidak diminta atau ditampilkan password pengguna. Menjaga hash yang sama memastikan material autentikasi tidak berubah; ini tidak diklaim sebagai bukti login password telah dicoba.

## 14. Verifikasi akhir koneksi dan state

Pengguna memberikan persetujuan eksplisit pada brief APPROVAL: FIFO Database Cutover & Final Verification, termasuk penerimaan batasan browser/login password lama yang belum diuji.

Database aktual melalui Laravel: **persediaanbarang_fifo**, MariaDB 10.4.24-MariaDB-log. Seluruh 14 migration tersedia, master tetap 12 barang/11 supplier/3 pengguna/3 role. Dashboard masuk/keluar/stok=0; grafik pengeluaran kosong dan grafik kategori berdasarkan master aktual. Feed notifikasi unread=0. Label FIFO tampil karena guard readiness lulus pada koneksi database baru.

Transaksi masuk/keluar/alokasi/notifikasi/session dari probe utama tetap 0. Smoke memakai session/cache array dalam proses CLI sehingga tidak membuat sesi uji pada DB utama. Database lama dibandingkan per fingerprint seluruh baris tabel terhadap baseline sebelum cutover dan hasilnya tidak berubah.

## 15. Pelaksanaan cutover

1. Preflight diulang: master/permission/hash akun cocok, state transaksi kosong, backup DB/media sesuai checksum verified restore.
2. Konfigurasi lama disimpan privat sebagai environment.cutover-old-*.env; environment.pre-cutover tetap tersedia. Fingerprint semua tabel sumber dan offset log direkam dalam cutover-baseline.json.
3. Pemeriksaan proses PHP proyek tidak menemukan queue worker/scheduler/server artisan aktif. Apache bersama tetap berjalan; tidak ada service sistem lain yang dihentikan.
4. Maintenance file diaktifkan melalui php artisan down --retry=60.
5. Hanya tujuan DB_DATABASE di .env dialihkan persediaanbarang menjadi persediaanbarang_fifo. Editor juga menangani DB_URL bila berisi tujuan DB; tidak mengubah credential atau konfigurasi lain.
6. php artisan config:clear berhasil. Tidak ada proses PHP proyek long-lived yang membutuhkan restart. Proses Laravel baru membuktikan koneksi aktual.
7. Smoke saat maintenance memakai exemption middleware hanya dalam proses CLI pemeriksaan; tidak membuka bypass pada aplikasi web. Seluruh route utama dan PDF lulus, guest ditolak ke login dan akun tanpa role mendapat 403.
8. FIFO E2E dilakukan pada QA terpisah setelah switch. Database utama tidak menerima transaksi uji. Probe MariaDB concurrency/deadlock/reversal/costing juga dijalankan ulang pada QA dan lulus.
9. Regression pertama menerima 503 karena berbagi file maintenance. Akar masalah adalah isolasi test, bukan perubahan algoritma. Suite dijalankan ulang dengan APP_MAINTENANCE_DRIVER=cache dan APP_MAINTENANCE_STORE=array hanya dalam proses test: 47 tests / 151 assertions PASS. Nilai tersebut tidak disimpan pada .env.
10. Frontend build PASS, syntax dan Pint scoped helper PASS. Tidak ada rule/test yang dinonaktifkan. Log sejak baseline tidak memuat error baru terkait smoke.
11. php artisan up berhasil. Smoke akhir menunjukkan maintenance_active=false, koneksi persediaanbarang_fifo, seluruh pemeriksaan lulus. Cutover selesai; aplikasi dibuka kembali.

Tidak ada migration, backfill, koreksi historis atau penghapusan data yang dijalankan pada database lama selama cutover. Tidak ada transaksi uji tersisa pada database utama baru.

## 16. Rollback

Jika failure sebelum transaksi baru: hentikan aplikasi, pertahankan kedua database, pulihkan environment dan source yang kompatibel dengan schema lama setelah persetujuan. Source FIFO terkini membutuhkan schema baru; mengembalikan DB_DATABASE saja ke database lama tidak aman karena migration FIFO/notifikasi belum ada di sana. Arsip baseline source dapat dipakai untuk pemeriksaan kompatibilitas, dengan dependensi lockfile dan aset yang sesuai.

Jika transaksi baru telah dibuat: jangan mengalihkan balik atau menghapus data. Bekukan writer, backup DB baru, identifikasi dampak dan rancang forward fix/replay dengan persetujuan. DB lama dan baru tetap dipertahankan. Backup/restore DB dan media sudah diuji; drill rollback aplikasi/environment secara live belum dilakukan. Cutover sudah disetujui; rollback tidak dijalankan karena smoke lulus. Saat verifikasi akhir belum ada transaksi baru, tetapi kondisi tersebut wajib diperiksa ulang sebelum rollback apa pun.

## 17. Risiko dan keterbatasan

- Browser, login password lama, dan scheduler OS masih NOT TESTED. Smoke setelah cutover telah PASS. Pengguna menerima batasan manual tersebut saat menyetujui pengalihan.
- Nilai minimum stock default 0 perlu disetel sesuai kebutuhan bisnis, tanpa memodifikasi harga master atau permission.
- Anomali kategori/satuan BRG-009 tetap ada; koreksi membutuhkan persetujuan tersendiri.
- Snapshot backup berisi data akses; simpan privat dan batasi akses. Backup environment bukan credential yang boleh dibagikan.
- Script persiapan adalah alat operator, bukan route publik. Jalankan hanya setelah memverifikasi koneksi. Pengulangan dapat membuat schema QA/preparation baru; jangan menghapus arsip tanpa persetujuan.
- Seluruh data transaksi lama dummy hanya diarsipkan; tidak masuk laporan transaksi database baru. Laporan rekonsiliasi lama tetap menjadi catatan hasil sebelumnya, bukan daftar blocker bisnis untuk strategi baru ini.

## 18. Status akhir

**FIFO ACTIVE — MANUAL VERIFICATION PENDING.** Koneksi utama sudah dialihkan dan diverifikasi, FIFO siap, notifikasi/laporan/dashboard tersedia, regression dan build lulus, maintenance sudah dinonaktifkan. Tidak dinyatakan FIFO ACTIVE AND VERIFIED sebelum login password lama, browser manual dan pengoperasian scheduler OS selesai.

## 19. Hasil smoke setelah cutover

| Pemeriksaan | Hasil |
|---|---|
| SELECT DATABASE() melalui aplikasi | PASS: persediaanbarang_fifo |
| Application health /up | PASS: 200 |
| Halaman login | PASS: 200 |
| Guest dashboard | PASS: 302 ke login |
| Akun existing melalui guard/session | PASS; tidak mengganti/menebak password |
| Authorization tanpa role | PASS: 403 |
| Dashboard/master/supplier/pengguna/role | PASS: 200 |
| Barang masuk/keluar dan form | PASS: 200 |
| Laporan masuk/keluar/persediaan | PASS: 200 |
| Tiga ekspor PDF | PASS: 200 application/pdf |
| Bell/dropdown markup | PASS rendering; interaksi visual NOT TESTED |
| Notification center/feed | PASS: 200, unread=0 |
| Scheduler aging command dan schedule:list | PASS: command sukses, jadwal terdaftar |
| Eksekusi scheduler OS periodik | NOT TESTED |
| Dashboard totals | PASS: 0/0/0 |
| Label FIFO | PASS: tampil pada database aktif yang siap |
| Histori dummy lama | PASS: fingerprint arsip tidak berubah |
| Data uji pada utama | PASS: tidak ada |
| Error log sejak baseline | PASS: tidak ada error SQL/missing table/missing column baru dari smoke |
| Maintenance akhir | PASS: tidak aktif |
| Login password lama dan browser manual | NOT TESTED |

Smoke utama adalah pemeriksaan HTTP/kernel Laravel, bukan browser visual ataupun pengujian koneksi melalui Apache dari browser. Tidak ada klaim bahwa layout responsive, JavaScript console, atau dropdown telah diklik.

## 20. Pengujian manual yang masih diperlukan

1. Buka URL aplikasi yang biasa dipakai dan login memakai akun/password lama. Jangan mengirim password ke chat; tidak perlu reset atau mengubahnya.
2. Pastikan dashboard masuk/keluar/persediaan 0, data master 12 barang/11 supplier/3 pengguna/3 role, serta label FIFO aktif.
3. Buka laporan dan PDF, periksa bell/badge/dropdown/notification center, lalu logout.
4. Periksa responsive layout dan browser console/network. Laporkan pesan error persis bila ada.
5. Transaksi skenario pengujian tetap dilakukan hanya di QA. Mark read/mark all read telah lulus pada QA; pada utama masih kosong sehingga interaksi dengan item notifikasi nyata menunggu transaksi yang sah.
6. Verifikasi scheduler OS menjalankan php artisan schedule:run tiap menit dengan environment database baru. Definisi aging harian sudah tersedia; tidak ada Scheduled Task sistem yang dibuat pada tugas ini.

Artefak privat final: cutover-baseline.json, cutover-smoke.json, environment.cutover-old-*.env, qa-result.json dan backup di storage/app/private/fifo-activation. Bukti MariaDB QA terdapat pada storage/app/private/fifo-reconciliation/mariadb-result.json. File tambahan source: tests/Support/FifoCutoverSmoke.php; FifoActivationVerification.php mendapat opsi --post-cutover untuk QA yang tetap terisolasi. Tidak ada perubahan algoritma FIFO atau UI pada cutover ini.
