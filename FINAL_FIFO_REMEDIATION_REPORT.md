# Laporan remediasi FIFO

**FIFO VERIFIED ON QA — DEPLOYMENT PENDING.** Pada 11 Desember 2026, F01–F10 selesai diimplementasikan dan diuji pada working tree `main` berbasis `482319c`. Enam skenario FIFO wajib lulus. Pembanding independen menghasilkan nol selisih dari 11.381 perbandingan. Dua migration baru telah diuji naik, rollback dan naik kembali pada MariaDB QA. Penerapan migration pada `persediaanbarang_fifo` dan deployment masih memerlukan persetujuan pengguna.

## 1. Hasil per temuan

| Finding | Expected | Aktual pada QA |
|---|---|---|
| **F01 · Idempotensi** | Satu maksud posting menghasilkan satu transaksi dan satu dampak stok. Retry memakai hasil pertama. | **PASS.** Untuk masing-masing endpoint masuk dan keluar, dua worker HTTP dengan actor/key/payload sama mendapat 302 dan kode transaksi yang sama. Tersimpan satu dokumen. Dengan payload berbeda, respons 302/409. Kunci lain memungkinkan transaksi sah kedua. Retry lama sesudah reversal mengembalikan kode asli. Retry lampiran identik menyisakan satu berkas, perubahan isi lampiran ditolak. |
| **F02 · Tanggal bisnis** | Tampilan DD-MM-YYYY, penyimpanan DATE YYYY-MM-DD, keputusan cutoff konsisten. | **PASS.** 29-02-2024 tersimpan sebagai 2024-02-29. Hari tidak sah, tanggal tidak lengkap, tanggal dengan jam/zona dan format garis miring ditolak. Batch lintas bulan/tahun teralokasi sesuai urutan. Sebelum cutoff ditolak, tanggal sama dan sesudahnya diterima, termasuk pengujian sesudah reversal. Tanggal pada tabel, modal, pencarian dan PDF teruji. |
| **F03 · Kesiapan dashboard** | Badge berubah mengikuti kesiapan. | **PASS.** Saldo batch NULL atau marker keluar kosong menghasilkan “FIFO Menunggu Rekonsiliasi”. Setelah siap kembali, tampil “Metode FIFO Aktif”. Kedua keadaan juga diperiksa lewat Chrome. |
| **F04 · Aging** | Setiap batch layak ditemukan terlepas dari urutan ID/tanggal. | **PASS.** Command QA menemukan 205 dari 205 batch, pengulangan tetap 205. Batch habis dan batal dikecualikan. Pest juga memeriksa 99, 100, 101 dan 205 batch. |
| **F05 · Episode notifikasi** | Satu peringatan per episode dan penerima yang berhak, berurutan sesuai commit. | **PASS.** Dua episode habis dengan restock menghasilkan dua peringatan. Pada uji dua proses, callback pertama ditahan sesudah commit sampai proses kedua selesai. Episode menipis lalu habis tercatat berurutan. Tiga penerima yang diperiksa masing-masing mendapat tepat satu per episode. Reversal, saldo awal kosong, pemindaian ulang dan minimum nol teruji. |
| **F06 · Valuasi agregat** | Akumulasi saldo dapat melampaui batas satu dokumen dengan presisi sen. | **PASS.** Dua batch Rp6 triliun menghasilkan Rp12.000.000.000.000 di service, halaman dan kedua PDF stok. Post penerimaan yang totalnya melampaui kapasitas satu dokumen mendapat 422 tanpa efek pada ledger. Tes nilai tepat di batas dokumen juga lulus. |
| **F07 · Pembulatan** | Rata-rata saldo half-up hingga dua desimal, total tetap berasal dari batch. | **PASS.** Rp2,03 untuk dua unit memberi Rp1,02 per unit dan total Rp2,03. Kasus rata-rata 1,0025 dan 1,00666… memberi Rp1 dan Rp1,01 pada pembacaan serta PDF. |
| **F08 · Aktor** | Pengguna sesi menjadi pencatat. | **PASS.** Sesi QA pengguna 1 mengirim ID 2, transaksi tetap mencatat pengguna 1. Form menampilkan nama login read-only. Identitas reversal berasal dari sesi. Data historis aktif diperiksa baca-saja. |
| **F10 · Rupiah** | Format yang sama pada transaksi, persediaan, laporan, modal dan PDF. | **PASS.** Teks PDF berisi antara lain Rp30.000, Rp31.666,67, Rp475.000 dan Rp575.000. Angka agregat besar dan pecahan juga dicocokkan pada kedua PDF stok. |
| **F09 · Pint** | Pemeriksaan gaya seluruh repositori lulus. | **PASS.** Pint diterapkan sebagai langkah tersendiri sesudah perubahan fungsional. Pemeriksaan akhir `php vendor/bin/pint --test --format=json` exit 0. |

## 2. Kontrak implementasi dan migration

### Posting dan retry

Form transaksi menghasilkan UUID per maksud posting, mempertahankannya setelah kesalahan validasi, dan menonaktifkan tombol selama pengiriman. Pada schema baru, kedua endpoint mewajibkan `idempotency_key`. Actor berasal dari sesi. Fingerprint menghitung barang, tanggal kanonik, jumlah, supplier/biaya untuk penerimaan, dan digest isi lampiran. Metadata tampilan yang dapat berubah seperti nama supplier dikeluarkan dari fingerprint.

Migration [inventory_posting_requests](database/migrations/2026_12_11_000004_create_inventory_posting_requests.php) membuat primary key gabungan actor, operasi dan UUID serta FK ke hasil masuk/keluar. Service mengklaim kunci, memeriksa fingerprint, memposting dan menyimpan referensi hasil dalam transaksi yang sama. Kegagalan melepaskan klaim melalui rollback. Respons redirect memuat kode hasil pada header `X-Transaction-Code`. Kunci berhasil tetap tersimpan selama histori dipertahankan. Pemanggil service internal yang mengulang satu maksud harus membawa UUID awal. Panggilan internal tanpa kunci merepresentasikan maksud baru. [Implementasi posting](app/Services/InventoryPostingRequest.php)

### Transisi stok dan penerima

Migration [inventory_stock_episodes](database/migrations/2026_12_11_000005_create_inventory_stock_episodes.php) menyimpan barang, tipe episode, saldo awal episode, waktu buka/tutup serta penanda pengiriman. Saat migrasi, kondisi saldo rendah/habis yang sudah ada pada batch aktif terukur diadopsi sebagai kondisi awal tanpa menyiarkan peringatan historis. Penerimaan dan pengeluaran lama tidak diperbarui.

Writer merekam perubahan episode dalam transaksi FIFO selagi memegang lock master barang. Pengiriman sesudah commit mengambil lock barang yang sama dan menguras episode tertunda menurut ID. Notifikasi kanal database dan penanda pengiriman disimpan dalam satu transaksi. Kelayakan penerima mengikuti akun aktif dan izin baca persediaan saat pengiriman. Kegagalan pengiriman menyisakan episode tertunda untuk pengiriman selanjutnya atau command aging. [Implementasi episode](app/Services/InventoryStockEpisodes.php)

### Kompatibilitas dan angka

- Sebelum migration, aplikasi mendeteksi ketersediaan masing-masing tabel metadata. Pada schema QA lama, form berhasil dibuka dan penerimaan berhasil diposting melalui jalur kompatibilitas. Jaminan retry persisten dan identitas episode baru mulai berlaku setelah tabel terkait tersedia. Form lama yang masih terbuka ketika migration selesai perlu dimuat ulang untuk memperoleh kunci.
- Form memakai input teks tanggal dengan pola DD-MM-YYYY agar tampilannya konsisten lintas locale browser. Controller dan service menggunakan parser kalender yang sama. API juga menerima YYYY-MM-DD tepat untuk pemanggil yang sudah memakai bentuk kanonik. Perbandingan cutoff memakai objek tanggal. Kolom tanggal bisnis existing tetap DATE pada MariaDB.
- Nilai per dokumen tetap dibatasi DECIMAL(15,2), maksimum **Rp9.999.999.999.999,99**. Valuasi per barang memakai `Brick\Math\BigDecimal` dengan skala dua dan pembulatan half-up hanya untuk rata-rata. Versi 0.14.8 sudah tersedia dari lockfile. Konversi Rupiah bekerja pada string desimal. Untuk SQLite, cast membaca kembali dua tempat desimal dari nilai NUMERIC yang dikembalikan driver sebagai REAL sebelum digunakan untuk aritmetika.
- Akumulator desimal memakai presisi arbitrer sesuai memori proses. Kuantitas keluaran per barang dikonversi secara eksak ke integer PHP. Pada runtime 64-bit yang diuji, batas kuantitas per barang adalah **9.223.372.036.854.775.807 unit**. Dengan batas biaya unit di atas, batas atas matematis valuasi dalam kontrak kuantitas itu adalah **Rp92.233.720.368.547.665.836.279.631.452.241,93**. Angka ini merupakan batas representasi. Pengujian aktual mencakup dua batch senilai total Rp12 triliun, bukan simulasi seluruh kapasitas kuantitas.

## 3. Hasil FIFO wajib dan rekonsiliasi

Data QA dimulai dari tiga batch masing-masing 10 unit dengan biaya Rp30.000, Rp35.000, Rp40.000, total Rp1.050.000. Seluruh angka pada kolom aktual dibaca kembali setelah operasi.

| Operasi | Expected | Aktual | Status |
|---|---|---|---|
| Keluar 15 | A10+B5, HPP Rp475.000, nilai sisa Rp575.000 | Saldo 0/5/10, HPP unit Rp31.666,67, HPP total dan nilai sisa cocok | PASS |
| Keluar lagi 8 | B5+C3, HPP Rp295.000, nilai sisa Rp280.000 | Saldo 0/0/7, HPP unit Rp36.875, HPP efektif kumulatif Rp770.000 | PASS |
| Keluar 8 dari sisa 7 | Tolak, efek nol | HTTP 422, ledger, saldo dan notifikasi tetap | PASS |
| Reversal pengeluaran kedua | 0/5/10, nilai Rp575.000 | Saldo pulih, dua alokasi historis tetap, HPP efektif Rp475.000 | PASS |
| Reversal pengeluaran pertama | 10/10/10, nilai Rp1.050.000 | 30 unit kembali, HPP efektif Rp0 | PASS |
| Keluar seluruh 30 | Semua batch habis, HPP Rp1.050.000 | Saldo dan nilai akhir nol, satu peringatan habis bagi penerima yang diperiksa | PASS |

Pembanding independen ber-seed **20261211** menjalankan 73 penerimaan, 58 pengeluaran, 18 reversal pengeluaran dan 11 reversal penerimaan pada empat barang. Ia menyusun alokasi dan biaya sendiri dari input. Hasil **160 operasi, 11.381 perbandingan, 0 selisih** terhadap alokasi, saldo batch, biaya keluar, stok dan nilai persediaan. [Bukti skenario](storage/app/private/fifo-remediation/mandatory.json) · [Bukti rekonsiliasi](storage/app/private/fifo-remediation/reference.json)

## 4. Matriks verifikasi

| Pengujian | Hasil aktual |
|---|---|
| MariaDB QA | MariaDB 10.4.24, InnoDB, REPEATABLE READ. Schema baru `fifo_clone_final_082e74ecb5` setara dengan metadata aktif yang diperiksa sebelum dua migration tambahan. |
| Migration dan rollback | Urutan naik → rollback kedua migration → naik kembali lulus. Keberadaan kedua tabel sesuai setiap tahap. Seluruh field penerimaan sentinel sebelum migration cocok pada ketiga tahap. QA akhir mempunyai 16 migration. |
| Pest penuh | **82 tes / 1.127 assertion lulus**. Seluruh 63 tes lama tetap dijalankan. Bertambah 19 tes dan 173 assertion dari baseline 63/954. Ekspektasi tampilan lama disesuaikan dengan kontrak tanggal dan mata uang baru. |
| Benturan HTTP | Dua koneksi independen berhasil diamati menunggu lock, interval permintaan saling beririsan. Replay masuk/keluar menghasilkan satu record. Percobaan kunci/payload bertentangan menyisakan satu record. |
| Tiga writer pada satu batch | 3 × 4 dari 10 unit memberi 2 commit, 1 ditolak, sisa 2. Masuk/keluar serentak dan reversal/keluar serentak menghasilkan urutan serial yang sah. |
| Deadlock dan rollback | Engine menyelesaikan dua permintaan pada attempt 1 dan 2. Satu pengeluaran, satu alokasi dan HPP Rp24,68 per barang. Kegagalan setelah alokasi kedua dan setelah pembaruan saldo kedua mengembalikan semua perubahan. |
| Probe existing | 13 pemeriksaan MariaDB lulus termasuk FK/CHECK, precision, concurrent allocation, deadlock dan backfill sintetis idempoten pada schema pendamping QA. SQLite dua proses juga lulus. |
| Episode | Urutan commit terjaga saat callback terbalik. Snapshot akhir QA menunjukkan 0 klaim tanpa hasil sah, 0 barang dengan beberapa episode terbuka, dan 0 episode tertunda. |
| Hak akses | User tanpa izin mendapat 403 pada POST, reversal dan pembacaan/ekspor terproteksi. CSRF aktif menolak request tanpa token dengan 419. Mark-read lintas pemilik menghasilkan 404. |
| Browser | **26 pemeriksaan lulus** pada Chrome headless melalui login akun sintetis dan server Laravel loopback. Lebar 1440 dan 390 piksel. Mencakup form tanggal, actor read-only, UUID dan tombol loading/disabled, readiness, modal detail, persediaan, laporan, badge, notification center dan logout. |
| PDF | Ketujuh endpoint menghasilkan PDF yang teksnya dibaca dengan Xpdf. Dibandingkan kode, tanggal, nilai dan footer sesuai tipe laporan. Ekspor sesudah reversal mempertahankan baris berstatus Dibatalkan. Blok summary tetap tidak tampil. Delapan ekspor stok tambahan memeriksa pembulatan dan agregat besar pada dua endpoint. |
| Syntax, lint, build | 105 berkas PHP lulus syntax check. Laravel Pint exit 0. `npm.cmd run build` berhasil dengan Vite 6.4.2, 60 modul. Browserslist memberi peringatan umur data browser. `git diff --check` lulus. |

Tujuh endpoint tersebut adalah `/barang-masuk/export`, `/barang-keluar/export`, `/persediaan/export`, `/laporan/export`, `/laporan/barang-masuk/export`, `/laporan/barang-keluar/export` dan `/laporan/stock/export`. [Bukti migration](storage/app/private/fifo-remediation/migration.json) · [HTTP serentak](storage/app/private/fifo-remediation/request-race.json) · [Episode serentak](storage/app/private/fifo-remediation/episode-race.json) · [Browser](storage/app/private/fifo-remediation/browser.json) · [PDF](storage/app/private/fifo-remediation/exports-checked.json)

## 5. Integritas database aktif

Dua snapshot konsisten baca-saja pada `persediaanbarang_fifo` menghasilkan data audit dan metadata schema yang identik sebelum dan sesudah pekerjaan. Ada 14 migration, 13 barang, 12 supplier, 3 pengguna, 1 penerimaan, 1 pengeluaran, 1 alokasi dan 4 notifikasi. Penerimaan efektif Rp300.000 dikurangi HPP Rp120.000 memberi nilai stok **Rp180.000**. BRG-013 menyimpan 6 unit dan kedua belas barang lainnya bersaldo nol.

Dua belas pemeriksaan integritas aktif memberi 0 pelanggaran, termasuk referensi, saldo negatif, total alokasi dan replay urutan FIFO. Pada snapshot akhir QA, 415 penerimaan, 157 pengeluaran dan 260 alokasi juga menghasilkan nol pelanggaran pada pemeriksaan yang sama. Semua bukti uji posting, rollback, aging dan browser menggunakan data terisolasi. [Snapshot aktif](storage/app/private/fifo-remediation/active-final.json) · [Snapshot QA](storage/app/private/fifo-remediation/qa-final.json) · [Integritas metadata baru](storage/app/private/fifo-remediation/invariants.json)

## 6. Berkas perubahan

Daftar ini memakai working tree sebelum remediasi sebagai pembanding. Source dan manifest pra-perubahan disimpan privat untuk melindungi perubahan lokal yang sudah ada. [Manifest lengkap per berkas dan tahap Pint](storage/app/private/fifo-remediation/changed-files.json)

| Kelompok | Berkas |
|---|---|
| Biaya, tanggal dan presentasi | `app/Casts/InventoryAmount.php`, `app/Support/InventoryDate.php`, `app/Support/InventoryDisplay.php`, `app/Services/InventoryStockService.php` |
| Posting dan notifikasi | `app/Services/FifoInventoryService.php`, `InventoryPostingRequest.php`, `InventoryStockEpisodes.php`, `InventoryNotificationService.php` dalam direktori service, serta `routes/console.php` |
| Controller dan PDF | `app/Http/Controllers/BarangMasukController.php`, `BarangKeluarController.php`, `DashboardController.php`, `LaporanController.php`, `PersediaanController.php` dan `Concerns/ExportsPdf.php` |
| Model | `app/Models/BarangMasuk.php`, `BarangKeluar.php`, `BarangKeluarAlokasi.php` |
| Schema | Dua berkas migration bertanggal 2026_12_11 nomor 000004 dan 000005, ditautkan pada bagian 2 |
| Blade | Untuk masing-masing direktori `resources/views/barang-masuk/` dan `barang-keluar/` berubah `create.blade.php`, `index.blade.php`, `partials/form.blade.php` dan `partials/detail-modal.blade.php`. Juga berubah `resources/views/dashboard.blade.php`, `laporan/stock.blade.php` dan `persediaan/index.blade.php`. |
| Tes dan dokumen | `tests/Feature/FifoInventoryTest.php`, `tests/Feature/FifoRemediationTest.php`, `tests/Support/FifoActivationVerification.php`, `FIFO_FIX_TASKS.md` dan laporan ini |

Berkas yang berubah **hanya karena Pint** meliputi controller Auth/AuthenticatedSession, Barang, Notification, Role, Supplier dan User, model Role dan User, InventoryNotification, bootstrap/app dan providers, config/auth, UserFactory, dua migration lama 000005/000006 bertanggal 2026_04_24, DatabaseSeeder, SuperAdminSeeder, routes/web dan tests/Support/FifoConcurrency. Daftar jalur persis ada pada atribut `format_only` di manifest. Tidak dibuat commit atau push.

## 7. Scheduler, risiko dan batas pembuktian

- `schedule:list` menampilkan `inventory:notify-aging` setiap hari pukul 00.00 menurut zona scheduler. Dua eksekusi manual command QA exit 0. Pemeriksaan baca-saja Windows Task Scheduler menemukan **0 task terlihat** dengan executable/argumen yang langsung menyebut `schedule:run` atau `schedule:work`. Runner lewat wrapper atau host eksternal masih mungkin. Eksekusi periodik oleh OS berstatus **belum terverifikasi**.
- Setelah ada persetujuan operasional, bila belum ada runner lain, gunakan satu task Windows setiap menit dengan program `C:\xampp\php\php.exe`, argumen `artisan schedule:run`, dan *Start in* direktori aplikasi yang dideploy. Gunakan akun layanan dengan izin aplikasi yang diperlukan. Periksa *Last Run Result*, log, serta hasil aging setelah melewati jadwal harian. Konfigurasi Windows belum diubah.
- Akun QA, ukuran layar emulasi dan fixture sintetis menjadi dasar pengujian. Password produksi, beban puncak berkepanjangan dan pemulihan disaster recovery produksi berada di luar hasil tersebut.
- Bila unggahan identik di-retry, salinan sementara yang dibuat percobaan ulang dibersihkan. Penyimpanan file tetap eksternal terhadap transaksi SQL. Kegagalan proses tepat di antara unggahan dan pembersihan dapat menyisakan file tanpa referensi.
- Pra-migration masih memakai perilaku lama untuk idempotensi dan alert stok. F01/F05 belum dapat dianggap aktif pada database target. Penulisan oleh release lama dan baru secara bersamaan saat cutover akan mengurangi jaminan tersebut.

## 8. Deployment dan rollback

**Pelaksanaan pada database aktif menunggu persetujuan tersendiri.** Langkah berikut disiapkan untuk jendela rilis yang disetujui.

1. Tetapkan release dari perubahan lokal yang telah ditinjau. Ambil backup konsisten DB serta unggahan, simpan release sebelumnya dan verifikasi restore di lingkungan terpisah. Catat stock/HPP/row count serta migration aktif untuk pembanding.
2. Tahan writer HTTP, job dan proses lain yang dapat memposting. Verifikasi koneksi fisik, engine dan target. Periksa daftar migration tertunda. Rilis ini memerlukan tepat dua migration baru yang disebutkan pada bagian 2.
3. Jalankan kedua migration pada target yang disetujui, verifikasi PK/FK dan adopsi kondisi episode awal. Aktifkan source/aset yang diuji, segarkan cache Laravel sesuai cara deploy aplikasi, dan muat ulang worker. Form transaksi yang dibuka sebelum perpindahan perlu dibuka kembali.
4. Lakukan smoke baca-saja pada target. Cocokkan stock/HPP, status dashboard, daftar transaksi dan PDF dengan baseline. Pantau konflik 409, error database dan episode tertunda. Gunakan transaksi operasional yang sah untuk verifikasi pascarilis, atau fixture pada QA. Buka writer setelah pemeriksaan diterima.
5. **Rollback sebelum ada posting baru** dapat memakai release sebelumnya dan dua migration `down` yang sudah diuji di QA. Pastikan tidak ada kunci hasil produksi atau episode baru yang akan hilang. Verifikasi kembali schema dan saldo sebelum membuka writer.
6. **Sesudah ada posting baru**, tahan writer dan pertahankan tabel request, histori episode serta transaksi. Jangan menjalankan `down` yang menghapus metadata replay. Utamakan perbaikan maju. Jika harus memulihkan release/data, gunakan restore terisolasi dan replay terkontrol dengan rekonsiliasi transaksi sejak backup serta persetujuan operasional baru.

Persetujuan berikutnya diperlukan untuk migration dan deployment aktif. Status target dapat dinilai kembali setelah kedua langkah tersebut dan verifikasi pascarilis selesai.
