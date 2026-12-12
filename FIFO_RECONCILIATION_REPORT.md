# FIFO Reconciliation Report

**Status: NOT READY FOR CUTOVER.**

Tanggal pemeriksaan: 11 Desember 2026 (Asia/Bangkok). Keputusan pengguna: verifikasi faktur dan kartu stok terlebih dahulu. Tidak ada persetujuan koreksi historis, migration, backfill, atau aktivasi pada database aktif.

## 1. Executive summary

MariaDB 10.4.24-MariaDB-log, isolation REPEATABLE-READ, tersedia lokal. Backup seluruh 19 tabel InnoDB dan dua view berhasil direstore dan isi tabel dibandingkan tepat dengan snapshot. Migration pada clone, roundtrip struktur FIFO, pengujian konkurensi, deadlock retry, reversal, constraint, dan costing lulus. Kelulusan ini berlaku pada engine lokal tersebut, bukan bukti pengujian server deployment lain.

Data bisnis belum siap: BRG-004 bersaldo -1 dan enam penerimaan memiliki dua nilai biaya berbeda. Tidak ada dokumen pembelian/kartu stok yang diberikan untuk menetapkan koreksi. Database aktif masih belum memiliki migration notifikasi, minimum_stock, dan FIFO. Browser manual belum diuji.

## 2. Investigasi BRG-004

Nama: **Timbangan Digital Komersial**. Master price saat pemeriksaan Rp85.000. Tidak ada barang masuk di tabel barang_masuks untuk BRG-004. Seluruh pengeluarannya adalah satu baris berikut.

| Tanggal | ID Transaksi | Jenis | Masuk | Keluar | Saldo Berjalan | Keterangan |
|---|---|---|---:|---:|---:|---|
| 2026-07-21 | ID 4 / BK-0004 | Keluar | 0 | 1 | -1 | Transaksi pertama yang menyebabkan saldo negatif |

BK-0004 dibuat 2026-05-21 12:57:27, updated_at sama dengan created_at; HPP unit dan total Rp190.000. Tanggal bisnis berada sesudah tanggal pembuatan record. Ini perlu verifikasi apakah transaksi terjadwal, salah tanggal, atau input historis; timestamp saja tidak membuktikan penyebab.

Akar ketidakseimbangan yang terbukti: terdapat pengeluaran 1 unit tanpa sumber penerimaan tersimpan. Penyebab operasional belum dapat dipastikan. ID penerimaan 2 dan ID pengeluaran 1 tidak ada, tetapi gap ID tidak membuktikan penghapusan. Skema lama tidak memiliki reversal/soft delete/audit trail yang dapat memulihkan nilai sebelumnya. BM-0001 dan BM-0005 memiliki updated_at lebih baru dari created_at; perubahan kolomnya tidak dapat diketahui dari timestamp.

Logika stok lama menghitung SUM masuk - SUM keluar per barang. Pada data sekarang hasil -1 memang benar secara aritmetika; bukan kesalahan SUM. Controller lama mengizinkan update/hard delete penerimaan tanpa validasi saldo historis. Itu jalur risiko yang dapat menjelaskan kehilangan sumber stok, tetapi bukan bukti bahwa jalur tersebut pernah dipakai untuk BRG-004.

## 3. Enam perbedaan harga_beli dan HPP

Selisih di bawah = HPP - harga_beli per unit. Semua angka dalam rupiah.

| ID Transaksi | Kode Barang | Nama Barang | Tanggal | Qty | Harga Beli | HPP | Selisih | Penyebab |
|---|---|---|---|---:|---:|---:|---:|---|
| 1 / BM-0001 | BRG-011 | Timbangan Digital Portable | 2026-05-06 | 5 | 132.000,00 | 190.000,00 | 58.000,00 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |
| 3 / BM-0003 | BRG-003 | Timbangan Digital Laboratorium | 2026-05-21 | 5 | 145.000,00 | 483.333,00 | 338.333,00 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |
| 4 / BM-0004 | BRG-007 | Timbangan Digital Hewan | 2026-01-05 | 10 | 98.000,00 | 881.999,99 | 783.999,99 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |
| 5 / BM-0005 | BRG-006 | Timbangan Digital Cemilan | 2026-05-26 | 5 | 78.000,00 | 100.000,00 | 22.000,00 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |
| 6 / BM-0006 | BRG-011 | Timbangan Digital Portable | 2026-05-13 | 4 | 132.000,00 | 135.000,00 | 3.000,00 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |
| 7 / BM-0007 | BRG-010 | Timbangan Analitik Digital | 2026-05-02 | 3 | 385.000,00 | 387.999,98 | 2.999,98 | Penyimpanan lama memakai harga master dan input HPP terpisah; penyebab bisnis belum terbukti |

Bukti kode lama: `git show HEAD:app/Http/Controllers/BarangMasukController.php`, method computedValues mengambil barangs.price untuk harga_beli dan menghitung total_harga = jumlah ? harga_beli; store/update menyimpan hpp dari request. Jadi kedua kolom merupakan nilai unit terpisah, bukan satu nilai unit dan satu nilai total. Semua total_harga existing cocok dengan qty ? harga_beli. Keenam harga_beli juga sama dengan harga master saat pemeriksaan; kesamaan saat ini tidak membuktikan harga faktur saat penerimaan.

Tidak ditemukan komponen freight, pajak, diskon, konversi satuan, atau formula biaya tambahan pada business logic lama. Perbedaan Rp2.999,98 hingga Rp783.999,99 tidak dapat dinyatakan sebagai pembulatan dua desimal. Tidak ada bukti yang cukup untuk menyatakan HPP salah input atau harga master sebagai harga perolehan yang benar. Bukti unggahan tercatat hanya pada BM-0001. File PNG telah diperiksa secara visual: isinya tangkapan desain halaman login/dashboard, bukan faktur atau bukti pembelian, sehingga tidak dapat memverifikasi harga/kuantitas penerimaan. Lima penerimaan lain tidak memiliki path bukti.

**Keputusan biaya ditunda.** Faktur, biaya tambahan yang sah, satuan, dan kuantitas harus diperiksa per penerimaan; hasilnya bisa harga_beli, hpp, atau nilai lain yang terbukti. Engine baru memakai harga_beli sebagai biaya batch, sehingga backfill saat ini dengan sengaja menolak mismatch. Jangan menyamakan kolom otomatis untuk melewati guard.

## 4. Audit historis menyeluruh

| Severity | Temuan | Hasil/Batasan |
|---|---|---|
| Critical | BRG-004 kekurangan sumber 1 unit | Memblokir rekonstruksi seluruh histori |
| High | Enam biaya perolehan belum disepakati | Memblokir repricing FIFO |
| High | Dua sistem tabel inventory hidup berdampingan | Tabel legacy tidak dipakai model Laravel saat ini; belum ada mapping identitas yang sah |
| High | Saldo tabel legacy persediaan tidak sama dengan riwayat legacy | Butuh verifikasi opening balance dan kartu stok; jangan digabungkan otomatis |
| High | Migration minimum_stock/notifikasi/FIFO belum ada pada aktif | Kode baru tidak boleh dijalankan seolah struktur telah aktif |
| Medium | Tanggal bisnis dapat mendahului/melampaui created_at | BM-0004 bertanggal 2026-01-05, record dibuat Mei; transaksi keluar bertanggal Mei?Agustus dibuat Mei |
| High | Unggahan BM-0001 bukan dokumen transaksi pembelian | Gambar desain login/dashboard; tidak membuktikan biaya perolehan |
| Medium | Bukti audit edit/delete lama tidak tersedia | Tidak dapat memastikan akar operasional saldo negatif |
| Low | BRG-009 category=Unit, unit=Alat Ukur | Indikasi data master tertukar; bukan koreksi otomatis |

Pemeriksaan seluruh 6 penerimaan dan 4 pengeluaran Laravel: tidak ditemukan referensi barang/pengguna/supplier yang orphan, kuantitas <=0, harga negatif/non-numerik, tanggal kosong/tidak valid, kode transaksi duplikat, duplikasi kombinasi barang/tanggal/qty/biaya yang persis, atau total_harga/total_hpp yang berbeda dari perkalian unit ? qty. Seluruh baris tetap diaudit, termasuk barang bersaldo nol. Harga nol diperbolehkan oleh aplikasi; tidak ada pada dataset ini.

Urutan deterministik rekonstruksi: tanggal bisnis lalu ID; penerimaan tanggal sama tersedia sebelum pengeluaran tanggal sama. Ini kebijakan rekonstruksi, bukan bukti urutan fisik. Satu-satunya shortage urutan saat ini adalah BK-0004.

Tabel legacy memakai ID numerik dan nama berbeda, misalnya legacy ID 4 = Timbangan Digital 60kg; BRG-004 = Timbangan Digital Komersial. Tidak ada dasar mapping langsung.

| Legacy ID | Masuk historis | Keluar historis | Saldo riwayat | persediaan.stok | Selisih |
|---|---:|---:|---:|---:|---:|
| 1 | 5 | 2 | 3 | 10 | +7 |
| 2 | 0 | 0 | 0 | 8 | +8 |
| 3 | 10 | 4 | 6 | 15 | +9 |
| 4 | 0 | 0 | 0 | 12 | +12 |

Saldo legacy total 45 vs riwayat 9 berbeda 36 unit. Ini belum membuktikan kesalahan karena opening balance tidak tersedia. Dua view legacy tetap dipertahankan dalam backup dan restore. Tidak ditemukan trigger, stored routine, atau event DB pada sumber. Scheduler Laravel terpisah dari event DB.

## 5. Rekomendasi koreksi data

Pengguna memilih verifikasi faktur/kartu stok. Untuk BK-0004, cocokkan bukti pengeluaran, kode barang sebenarnya, tanggal dan jumlah; cari penerimaan sah yang hilang melalui bukti transaksi/backup lama. Jika kesalahan terbukti, buat proposal koreksi dengan nilai sebelum/sesudah, alasan, referensi dokumen dan approver. Untuk enam penerimaan, tentukan unit cost yang dapat dipertanggungjawabkan dan komponen biayanya.

Jika bukti tetap tidak cukup, ajukan keputusan baru untuk stok opname dan opening balance pada tanggal cutover yang disepakati. Itu bukan izin mengarang penerimaan historis. Semua koreksi harus disetujui, diterapkan pada clone dahulu, direkonsiliasi, baru diajukan untuk database aktif. Saat ini tidak ada koreksi yang diterapkan pada sumber maupun baris historis clone.

## 6. Backup, clone, dan bukti pengujian

Clone: `fifo_clone_20261211_104438_d0764b`. Database QA sintetis terakhir: `fifo_clone_20261211_104438_d0764b_qa_61dc`. Semua menggunakan server MariaDB yang sama. Nama koneksi diverifikasi dengan SELECT DATABASE() sebelum migration. Probe menolak tujuan yang tidak diawali fifo_clone_ atau sama dengan database aktif.

Backup privat: `storage/app/private/fifo-reconciliation/fifo_clone_20261211_104438_d0764b.sql`. SHA-256: `63293d8b7ee552e9e09699a2c45f9fbab9ddabe1a614e529bcef3f4ab3b7c6f7`. Backup tidak dicetak atau dimasukkan ke Git; berisi data akses sehingga harus dijaga seperti database sumber.

Backup dibuat melalui transaksi read-only snapshot InnoDB; DDL tabel dan dua view turut disimpan. Statement restore diverifikasi identik dengan isi file backup, lalu dijalankan pada schema baru. Semua nilai seluruh baris pada 19 tabel dibandingkan dengan hasil restore, bukan hanya row count. Referensi schema view diarahkan ke clone. Sumber diperiksa kembali dan tidak berubah setelah pengujian clone. Backup ini mencakup database; backup direktori bukti unggahan dan latihan restore media masih perlu dilakukan sebelum cutover.

| Pemeriksaan | Status | Bukti aktual |
|---|---|---|
| Restore backup | PASS | 19 tabel cocok, dua view dibuat; 6 penerimaan/4 pengeluaran tersalin |
| Migration clone | PASS | Minimum stock, notifications, FIFO selesai exit 0 |
| Rollback struktur FIFO lalu up | PASS | Hanya clone; jumlah histori tetap 6/4 |
| FK, index, CHECK | PASS | SHOW CREATE TABLE tersimpan; FK dan nilai tidak valid ditolak |
| Integer/decimal | PASS | Alokasi positif, batas saldo, harga 123,45 dan biaya 200,02 terverifikasi |
| Multi-batch/costing/valuasi | PASS | Keluar 18 = 1.960.000; sisa 27 = 3.840.000 |
| Transaction rollback | PASS | Stok kurang tidak meninggalkan transaksi/alokasi |
| Reversal | PASS | Sumber batch dipulihkan, histori dipertahankan |
| Row locking dan concurrency | PASS | Dua proses meminta 7 dari 10: committed/insufficient; sisa 3 |
| Deadlock handling | PASS | Dua proses mengunci dua barang berlawanan; attempt 1 dan 2 berhasil melalui retry |
| Backfill sintetis/idempotensi | PASS | Dua apply, satu alokasi, HPP lama 1.999,98 tersimpan, FIFO 200,02, sisa 8 |
| Notifikasi backfill | PASS | Tidak ada notifikasi tercipta pada backfill gagal/berhasil sintetis |
| Backfill histori existing | FAIL untuk kesiapan | Guard menolak mismatch; bukan diterapkan |
| Data sumber tidak berubah | PASS | Pembandingan tabel sebelum/sesudah clone |

Probe memakai item QA-SYNTHETIC dengan ID terpisah; data tersebut bukan koreksi maupun tambahan transaksi riil. Notifikasi difake pada probe transaksi target dan mail/cache memakai array. Tidak ada scheduler atau queue worker pada clone. Schema clone/QA sengaja dipertahankan; tidak ada DROP DATABASE, TRUNCATE atau migrate:fresh yang dijalankan terhadap MariaDB.

## 7. Dry-run dan rekonsiliasi stok

Setelah migration clone, dry-run menghasilkan enam mismatch biaya serta shortage BK-0004 yang sama. Percobaan apply pada clone membuktikan guard menolak dan rollback: alokasi=0, seluruh 6 remaining_quantity tetap NULL, notifikasi=0. HPP dan record historis tidak dikoreksi.

Kolom sesudah pada tabel ini adalah saldo agregat setelah **percobaan backfill yang ditolak**, bukan saldo batch FIFO yang berhasil diinisialisasi.

| Kode Barang | Nama Barang | Stok Sebelum | Stok Sesudah | Selisih | Status |
|---|---|---:|---:|---:|---|
| BRG-001 | Timbangan Digital Dapur | 0 | 0 | 0 | Tidak berubah |
| BRG-002 | Timbangan Digital Industri | 0 | 0 | 0 | Tidak berubah |
| BRG-003 | Timbangan Digital Laboratorium | 4 | 4 | 0 | BLOCKED |
| BRG-004 | Timbangan Digital Komersial | -1 | -1 | 0 | BLOCKED |
| BRG-005 | Timbangan Digital Bagasi | 0 | 0 | 0 | Tidak berubah |
| BRG-006 | Timbangan Digital Cemilan | 5 | 5 | 0 | BLOCKED |
| BRG-007 | Timbangan Digital Hewan | 8 | 8 | 0 | BLOCKED |
| BRG-008 | Timbangan Digital Tanaman | 0 | 0 | 0 | Tidak berubah |
| BRG-009 | Timbangan Gantung Digital | 0 | 0 | 0 | Tidak berubah |
| BRG-010 | Timbangan Analitik Digital | 3 | 3 | 0 | BLOCKED |
| BRG-011 | Timbangan Digital Portable | 6 | 6 | 0 | BLOCKED |
| BRG-012 | Timbangan Lantai | 0 | 0 | 0 | Tidak berubah |

Total masuk 32, keluar 7, saldo agregat 25. Sisa rekonstruksi sementara 26 memiliki residual kekurangan 1 unit pada BRG-004; angka 26 tidak boleh dipakai sebagai stok aktual.

## 8. Rekonsiliasi biaya (simulasi bersyarat)

Tidak ada HPP historis yang berubah. Angka FIFO berikut hanya kandidat jika **harga_beli** dikonfirmasi sebagai biaya benar. Ini bukan persetujuan untuk mengabaikan hpp. Jika hpp yang dibuktikan sebagai biaya batch, hasilnya berbeda.

| ID Transaksi | HPP Existing (total) | HPP FIFO kandidat (total) | Selisih | Keterangan |
|---|---:|---:|---:|---|
| 2 / BK-0002 | 483.333,00 | 145.000,00 | -338.333,00 | 1 ? biaya BM-0003 |
| 3 / BK-0003 | 1.763.999,98 | 196.000,00 | -1.567.999,98 | 2 ? biaya BM-0004 |
| 4 / BK-0004 | 190.000,00 | Tidak dapat dihitung | Tidak tersedia | Tidak ada sumber batch |
| 5 / BK-0005 | 570.000,00 | 396.000,00 | -174.000,00 | 3 ? biaya BM-0001 |

Jika hpp unit penerimaan dipilih dengan bukti, tiga transaksi yang memiliki sumber di atas menghasilkan total sama dengan HPP tersimpan masing-masing. Khusus BRG-011, penerimaan BM-0006 dengan tanggal lebih baru baru dimasukkan setelah BK-0005 dibuat; HPP terbaru yang dibaca laporan lama dan HPP keluar tersimpan bisa berbeda karena urutan input. Ini tidak membuktikan satu harga benar.

Nilai sisa kandidat dengan harga_beli: Rp3.701.000,00 untuk batch yang dapat direkonstruksi; kandidat dengan hpp: Rp11.573.331,86. Keduanya belum mencakup penyelesaian BRG-004. Tidak ada nilai persediaan akhir yang dapat disahkan sebelum keputusan biaya dan stok.

## 9. Browser manual

NOT TESTED: tidak tersedia browser automation connector dan Playwright lokal tidak terpasang. Tidak dilakukan login browser, klaim responsive/console bersih, atau pengujian visual. Jalankan pada clone dengan akun QA dan notifikasi eksternal dinonaktifkan:

| Checklist browser | Status |
|---|---|
| Login/logout | NOT TESTED |
| Dashboard dan label menunggu rekonsiliasi | NOT TESTED |
| Master barang | NOT TESTED |
| Barang masuk dan validasi | NOT TESTED |
| Barang keluar, HPP serta multi-batch | NOT TESTED |
| Detail alokasi FIFO dan reversal | NOT TESTED |
| Laporan persediaan dan ekspor PDF | NOT TESTED |
| Notification bell/badge/dropdown | NOT TESTED |
| Notification center dan histori | NOT TESTED |
| Mark as read / mark all as read | NOT TESTED |
| Role/permission tanpa akses yang berlebihan | NOT TESTED |
| Responsive mobile/desktop | NOT TESTED |
| Browser console dan kegagalan jaringan | NOT TESTED |

## 10. Regression dan notifikasi

PASS: suite SQLite terisolasi dijalankan ulang, 45 tests / 140 assertions. Hasil tersebut dibedakan dari 13 pemeriksaan target MariaDB pada probe. Pengujian HTTP otomatis termasuk laporan/dashboard/alokasi; ini tidak menggantikan browser manual. FIFO engine, desain UI, auth dan integrasi notifikasi tidak diimplementasikan ulang pada pekerjaan ini.

Notifikasi stok/transaksi/aging dan deduplikasi dilindungi suite existing. Pada clone historis setelah migration notifikasi berjumlah nol, dan penolakan backfill tetap nol. Database aktif memang belum memiliki tabel notifications; migration clone membuktikan struktur bisa dipasang, bukan bahwa fitur aktif sudah berjalan pada sumber.

## 11. Prosedur cutover dan deployment

1. Selesaikan verifikasi dokumen dan persetujuan tertulis koreksi per transaksi. Tinjau juga apakah data legacy harus tetap diarsipkan atau dimigrasikan melalui mapping terpisah.
2. Terapkan hanya koreksi yang disetujui pada clone; rerun audit, backfill, valuasi, no-notification dan idempotensi. Simpan delta HPP per transaksi.
3. Selesaikan browser checklist dan uji backup media. Jika server deployment berbeda, ulangi probe di engine/versi target tersebut.
4. Tetapkan window dan approver. Hentikan writer HTTP (maintenance), queue, scheduler, API/import dan integrasi lain; pastikan tidak ada transaksi inventory terbuka.
5. Buat backup final DB+media+release, checksum dan restore-verification. Bandingkan snapshot final dengan baseline yang disetujui.
6. Verifikasi SELECT DATABASE(), VERSION(), engine, dan tujuan sebelum migration. Setelah persetujuan eksplisit, jalankan php artisan migrate pada tujuan aktif.
7. Jalankan audit/dry-run; jika ada selisih baru, berhenti dan jangan menjalankan apply. Setelah persetujuan repricing: php artisan inventory:fifo-backfill --apply --approve-historical-repricing dan konfirmasi interaktif.
8. Rekonsiliasi setiap barang: total masuk/keluar, saldo batch, alokasi, biaya FIFO, snapshot HPP lama, row count histori dan notifikasi. Label aktif hanya boleh direkomendasikan setelah seluruh verifikasi dan persetujuan selesai.
9. Smoke test, aktifkan writer bertahap, monitor error/lock/queue/notifikasi dan saldo.

Catatan gate: implementasi label saat ini memakai kesiapan data (tidak ada saldo/proses legacy NULL), belum menyimpan approval bisnis/browser. Karena itu jangan membuka aplikasi atau menjalankan apply pada aktif sebelum seluruh gate selesai. Tidak ada perubahan label/UI pada pekerjaan rekonsiliasi ini.

## 12. Rollback

Roundtrip down/up migration FIFO sudah diuji pada clone tanpa kehilangan baris histori. Ini bukan rollback operasional setelah transaksi baru: down menghapus metadata alokasi/snapshot. Jika failure sebelum reopen, pertahankan writer berhenti dan restore backup final ke schema pemulihan baru, verifikasi penuh lalu alihkan konfigurasi dengan persetujuan. Hindari restore yang menimpa data tanpa persetujuan. Jika transaksi baru telah masuk, gunakan forward fix atau replay yang direkonsiliasi; jangan mengembalikan kode lama sendirian. Backup restore DB teruji, tetapi drill pengalihan aplikasi dan restore media end-to-end masih NOT TESTED.

## 13. Cutover readiness

| Gate | Status |
|---|---|
| Backup DB dan restore clone | PASS; backup final saat cutover tetap wajib |
| Backup/restore media dan pengalihan aplikasi | NOT TESTED |
| BRG-004 terselesaikan | FAIL / menunggu dokumen |
| Enam biaya terselesaikan | FAIL / menunggu dokumen |
| Legacy inventory direkonsiliasi atau dikecualikan secara sah | PENDING keputusan |
| Migration clone | PASS |
| Backfill data historis clone | BLOCKED |
| Konkurensi/locking/deadlock MariaDB | PASS |
| Costing/valuasi sintetis | PASS |
| Total stok dan nilai bisnis disahkan | PENDING |
| Notifikasi dan regresi | PASS otomatis; browser belum |
| Manual browser | NOT TESTED |
| Rollback struktur/restore DB | PASS; operasional penuh belum |
| Persetujuan aktivasi aktif | BELUM DIBERIKAN |

## 14. Keputusan dan bukti yang diperlukan

- Faktur dan kartu stok BK-0004; konfirmasi barang, tanggal, jumlah, serta sumber penerimaan yang sah.
- Faktur/harga satuan/biaya tambahan untuk BM-0001, BM-0003, BM-0004, BM-0005, BM-0006, BM-0007. Bukti dapat disediakan melalui lampiran atau path lokal yang dapat dibaca; jangan mengirim kredensial.
- Persetujuan nilai koreksi sebelum/sesudah dan repricing HPP, setelah dokumen diperiksa.
- Penetapan apakah legacy inventory terpisah tetap arsip atau perlu mapping/reconciliation tersendiri.
- Jadwal cutover, backup final, dan persetujuan migration/backfill aktif setelah seluruh gate selesai.

## 15. Artefak dan reproduksi

Script baru hanya untuk audit/QA, bukan jalur produksi: tests/Support/FifoDataSnapshot.php (read-only sumber), FifoCloneVerification.php (backup dan clone baru), FifoMariaDbVerification.php (probe MariaDB dengan guard prefix schema). File snapshot.json, clone-result.json, mariadb-result.json dan SQL backup berada di storage/app/private/fifo-reconciliation, diabaikan Git. Probe clone bukan perintah produksi dan mempertahankan schema QA untuk inspeksi; setiap pengulangan dapat membuat artefak QA baru.

Perintah yang telah dijalankan:

```powershell
php tests/Support/FifoDataSnapshot.php
php tests/Support/FifoCloneVerification.php
php tests/Support/FifoMariaDbVerification.php
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/pest --compact
```

**Kesimpulan: NOT READY FOR CUTOVER.** Kompatibilitas MariaDB lokal telah dibuktikan, tetapi data historis, browser manual dan persetujuan aktivasi belum selesai. Tahap koreksi dihentikan sesuai pilihan pengguna untuk memverifikasi faktur dan kartu stok terlebih dahulu.
