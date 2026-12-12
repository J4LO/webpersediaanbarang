# Laporan remediasi dan retest end-to-end FIFO

**END-TO-END PASSED WITH CONDITIONS.** Perbaikan source E2E-01, E2E-02 dan E2E-03 telah diterapkan pada working tree. Database aktif tetap memiliki 14 migration. Pengujian menulis data pada MariaDB QA `fifo_clone_final_5a8b48058a` dengan 16 migration. Bukti pengujian tersimpan pada [direktori retest](storage/app/private/fifo-retest).

## Root cause dan perubahan

| Temuan | Penyebab | Perubahan | Hasil aktual |
|---|---|---|---|
| E2E-01 | Form master serta payload controller tidak memuat minimum_stock | Input numerik pada tambah/edit, default 5, integer 0–4294967295. Update mengambil lock barang dan merekam episode melalui service existing dalam transaksi, lalu mengirim setelah commit | Browser membuat barang dengan ambang 10. Pest memeriksa batas, pergantian 5 ke 10, simpan ulang, dan penutupan episode pada 0 |
| E2E-02 | Polling notification feed menggunakan session dan menghabiskan flash error/input. Pemeriksaan harness lama juga rentan membaca dokumen sebelum navigasi selesai | Feed mempertahankan errors dan _old_input. Session blocking dengan file lock menserialkan request satu sesi. Pesan stok kurang dipetakan ke jumlah_keluar dan menyebut saldo batch aktual pada tanggal transaksi | Chrome menampilkan pesan, pilihan barang, jumlah 999 dan UUID. Tombol kembali aktif. HTTP skenario 8 dari 7 tetap 422 dengan ledger identik |
| E2E-03 | Layout app dan guest menggunakan stylesheet Figtree dari fonts.bunny.net | Enam berkas WOFF2 Figtree dan lisensi OFL disimpan lokal. CSS masuk pipeline Vite. Referensi Bunny pada kedua layout dihapus | Browser pada DNS normal maupun DNS eksternal dibatasi menghasilkan networkFailures=true, yang berarti assertion nol kegagalan lulus |

Berkas aplikasi yang disentuh adalah `BarangController.php`, `FifoInventoryService.php`, `NotificationController.php`, `config/session.php`, view barang create/edit, layout app/guest, `resources/css/app.css`, `resources/css/fonts.css`, dan `resources/fonts/`. Dua tes tambahan berada pada `tests/Feature/FifoRemediationTest.php`. Assertion lama untuk key error barang_id disesuaikan menjadi jumlah_keluar mengikuti persyaratan pesan pada field jumlah. Tidak diperlukan migration baru.

Session lock memakai cache file sehingga request satu sesi dapat menunggu hingga batas Laravel. Pada deployment beberapa host, gunakan shared lock store yang didukung deployment. Metadata notifikasi dan perhitungan stok mengikuti service existing.

## Bukti retest

| Pemeriksaan | Actual | Bukti |
|---|---|---|
| Pest penuh | 84 tests, 1.146 assertions lulus. Seluruh 82 tes lama tetap berjalan | [Log Pest](storage/app/private/fifo-retest/pest-final.log) |
| Enam skenario FIFO dan HTTP | Penerimaan 30, keluar 15/8, shortage, reversal, habis dan restock cocok | [Mandatory](storage/app/private/fifo-retest/mandatory.json), [ledger browser](storage/app/private/fifo-retest/browser-ledger.json) |
| Rekonsiliasi independen | Seed 20261211, 160 operasi, 11.381 perbandingan, 0 selisih | [Reference](storage/app/private/fifo-retest/reference.json) |
| Idempotency HTTP, konflik, concurrency | Seluruh assertion fixture lulus | [Request race](storage/app/private/fifo-retest/request-race.json), [locking](storage/app/private/fifo-retest/locking.json) |
| Deadlock dan rollback | Retry dan rollback assertion lulus | [Retry](storage/app/private/fifo-retest/retry.json) |
| Episode dan aging | Urutan commit dan deduplikasi lulus. 205 batch ditemukan pada dua pemindaian | [Episode](storage/app/private/fifo-retest/episode-race.json), [aging](storage/app/private/fifo-retest/edges.json) |
| Browser replay setelah timeout dan double click | Satu hasil replay, satu baris tambahan pada klik ganda | [Browser](storage/app/private/fifo-retest/final-browser.json) |
| Browser 1440 / 768 / 390 | Form, modal, tabel, pagination, logout dan konsol lulus | [Responsive](storage/app/private/fifo-retest/responsive.json), [DNS normal](storage/app/private/fifo-retest/normal-network.json) |
| PDF | Tujuh endpoint menghasilkan PDF, teks diekstrak ulang. Biaya pecahan dan agregat besar diuji | [Mandatory](storage/app/private/fifo-retest/mandatory.json), [valuation](storage/app/private/fifo-retest/valuation-pdf.json) |
| Syntax | 103 berkas PHP valid | [Syntax](storage/app/private/fifo-retest/syntax.txt) |
| Pint dan build | Pint passed. Vite 60 modul berhasil termasuk font lokal. Peringatan umur Browserslist masih ada | [Pint](storage/app/private/fifo-retest/pint.json) |
| Integritas aktif | Snapshot audit dan schema identik. 12 pemeriksaan nol pelanggaran, 14 migration | [Snapshot akhir](storage/app/private/fifo-retest/active-final.json) |
| Integritas QA | 12 pemeriksaan nol pelanggaran. Klaim tanpa hasil, episode terbuka ganda dan episode tertunda nol pada pemeriksaan setelah operasi selesai | [Snapshot QA](storage/app/private/fifo-retest/qa-final.json), [invariants](storage/app/private/fifo-retest/invariants.json) |

Percobaan awal Pest gagal karena extension pdo_sqlite pada PHP CLI belum dimuat. Suite final menggunakan `php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/pest --compact`. Konfigurasi PHP sistem tidak perlu diubah.

Screenshot sebelum perbaikan berada di [bukti awal](storage/app/private/fifo-e2e-225153/feedback.png). Screenshot sesudah berada di [feedback](storage/app/private/fifo-retest/feedback.png) dan [minimum stok](storage/app/private/fifo-retest/master.png). Screenshot responsive berada di direktori retest dengan nama report-desktop, report-tablet dan report-mobile.

## Kondisi dan batas verifikasi

- QA-184 tetap NOT TESTED. schedule:list mendaftarkan aging harian dengan withoutOverlapping. Command manual QA berhasil dua kali. Inspeksi baca-saja Windows yang mendapat akses tidak menemukan task terlihat dengan PHP/Artisan/schedule:run/schedule:work pada action. Runner melalui wrapper atau host lain masih mungkin.
- Siapkan satu Windows task setiap menit dengan executable PHP aktual `C:\xampp\php\php.exe`, argumen `artisan schedule:run`, dan Start in direktori release. Akun layanan harus dapat menulis log, cache dan session. Periksa timezone aplikasi, Last Run Result, log serta hasil aging setelah melewati jadwal harian. Konfigurasi OS memerlukan persetujuan tersendiri.
- Rekaman awal 32 kegagalan DNS tidak memuat URL. Domain Bunny ditemukan dari source dan stylesheet aktual. Resource tersebut berupa font presentasi berlisensi OFL. Atribusi satu per satu atas seluruh 32 kejadian lama tetap tidak dapat dipulihkan. Harness retest menambahkan pencatatan URL, tipe resource dan initiator ketika ada kegagalan.
- Seluruh matriks baseline dirujuk dalam laporan pengujian dan fixture dijalankan ulang. Beberapa variasi validasi dinilai lewat HTTP/Pest. Screenshot tersendiri untuk setiap kombinasi input, browser edit threshold pada tiga ukuran, dan perbandingan piksel semua halaman PDF belum tersedia. Karena itu cakupan visual menyeluruh masih memiliki kondisi.
- Deployment source dan dua migration metadata F01/F05 pada database aktif masih memerlukan persetujuan. Verifikasi target setelah deployment diperlukan untuk status penuh.

Status akhir mempertimbangkan bukti QA dan batas pemeriksaan di atas.
