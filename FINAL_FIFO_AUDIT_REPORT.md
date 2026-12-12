# Audit akhir metode FIFO

**FIFO NOT VERIFIED — FIXES REQUIRED.** Audit pada 11 Desember 2026 memeriksa working tree lokal cabang `main` berbasis `482319c`, termasuk perubahan FIFO, UI, dan laporan yang belum di-commit. Nomor baris di bawah merujuk ke working tree tersebut.

## 1. Executive Summary

Alokasi multi-batch, total HPP, pengembalian ke batch asal, dan penguncian baris memberikan hasil yang sesuai pada skenario wajib. Snapshot baca-saja database aktif berisi 13 barang. BRG-013 memiliki sisa 6 unit senilai Rp180.000. Dua belas barang lain bersaldo nol. Selisih stok, nilai dan HPP yang diperiksa semuanya nol.

Dua temuan **HIGH** menghalangi verifikasi penuh. Pengiriman ulang satu formulir dapat membukukan transaksi dua kali saat stok cukup. Penjaga tanggal historis juga membandingkan teks, sedangkan validasi HTTP menerima beberapa penulisan tanggal yang sama. Yang pertama terbukti melalui POST pada MariaDB QA. Yang kedua terbukti pada kontrak validasi dan pembanding tanggal. Tidak ditemukan kerusakan ledger pada snapshot aktif.

| Bukti utama | Hasil aktual |
|---|---|
| Enam skenario wajib berurutan | PASS, termasuk shortage dan dua reversal |
| Rekonsiliasi independen | 4 barang, 160 operasi, 11.381 perbandingan, 0 selisih |
| Konkurensi dan atomicity | Lock teramati pada koneksi terpisah, rollback setelah dua jenis kegagalan, retry deadlock dengan tepat satu posting per permintaan |
| Regresi aplikasi | 63 tes lulus, 954 assertion |
| Laporan dan browser | 7 endpoint PDF diuji, histori batal diekspor terpisah, Chrome desktop dan seluler menggunakan akun QA |
| Temuan | 0 CRITICAL teridentifikasi, 2 HIGH, 6 MEDIUM, 2 LOW |

Audit menggunakan laporan implementasi, rekonsiliasi dan aktivasi sebagai riwayat keputusan. Angka operasional di sini berasal dari pembacaan atau pengujian ulang. Seluruh fixture dan percobaan menulis berjalan di database terisolasi. Output pengujian privat disimpan di [direktori bukti](storage/app/private/final-fifo-audit/).

## 2. Current FIFO Architecture

| Tahap | Jalur aktual dan bukti kode |
|---|---|
| Inisiasi posting | `routes/web.php:85` dan `:109` menerapkan autentikasi grup dan permission per aksi. Controller memvalidasi request lalu memanggil service di `app/Http/Controllers/BarangMasukController.php:50` dan `app/Http/Controllers/BarangKeluarController.php:49`. |
| Penerimaan dan biaya | `app/Services/FifoInventoryService.php:42` mengunci barang, memeriksa tanggal dan membuat penerimaan sebagai batch. Input biaya aktual disimpan menjadi harga batch. |
| Pengeluaran | `app/Services/FifoInventoryService.php:60` memilih batch, menyimpan transaksi dan alokasi, mengurangi saldo, kemudian menyimpan HPP. `app/Services/InventoryMoney.php:9` menangani sen. |
| Relasi Eloquent | `app/Models/BarangMasuk.php:47` menghubungkan barang, supplier, pengguna dan alokasi. `app/Models/BarangKeluar.php:47` menghubungkan barang, pengguna dan alokasi. `app/Models/BarangKeluarAlokasi.php:17` menelusuri kedua sisi. |
| Pembatalan | Kedua route DELETE masuk ke `FifoInventoryService.php:107`. Edit transaksi terposting ditolak di `BarangMasukController.php:76` dan `BarangKeluarController.php:74`. Master barang yang memiliki transaksi dilindungi di `app/Http/Controllers/BarangController.php:81`. |
| Saldo dan pembacaan | `app/Services/InventoryStockService.php:20`, `app/Http/Controllers/PersediaanController.php:88`, `app/Http/Controllers/LaporanController.php:246`, `app/Http/Controllers/DashboardController.php:47`. Nama pasangan relasi diambil dari master saat ditampilkan. |
| UI dan PDF | Kedua `resources/views/barang-*/index.blade.php` memakai modal detail. Halaman laporan memakai `resources/views/laporan/`. Ekspor melalui `app/Http/Controllers/Concerns/ExportsPdf.php:13` dan `resources/views/exports/pdf-table.blade.php:105`. |
| Notifikasi | Callback `DB::afterCommit` di `FifoInventoryService.php:133` dan `:143` memanggil `InventoryNotificationService`. Kanal database di `app/Notifications/InventoryNotification.php:13`. Aging dipanggil dari `routes/console.php:12`. |
| Pemeliharaan histori | `routes/console.php:18` menyediakan audit/dry-run. Jalur penulisan administratif khusus `app/Services/FifoHistoryBackfill.php:13` memerlukan opsi persetujuan dan konfirmasi CLI. Uji backfill idempoten menggunakan schema sintetis kedua. |
| Otomasi pengujian | `tests/Feature/FifoInventoryTest.php:35`, `tests/Support/FifoMariaDbVerification.php:101`, serta probe independen di direktori bukti. |

Pada route posting operasional yang ditelusuri, kedua controller menggunakan satu service FIFO. Akses data menggunakan Eloquent dan Query Builder. Integrasi notifikasi berjalan melalui callback service. Repository khusus, API posting terpisah, dan listener yang menulis ulang alokasi tidak ditemukan pada jalur tersebut.

Masih ada dua jalur baca yang perlu dipahami. `InventoryStockService.php:28` menggunakan selisih kuantitas bagi barang yang datanya belum direkonsiliasi dan mengembalikan valuasi kosong. `BarangKeluarController.php:162` mengambil biaya batch tersedia pertama atau harga master untuk metadata pilihan form. Form menampilkan bahwa HPP dihitung saat simpan (`resources/views/barang-keluar/partials/form.blade.php:54`). Metadata itu tidak menentukan biaya yang diposting.

## 3. Database Integrity Audit

Database aktif `persediaanbarang_fifo` diperiksa menggunakan `REPEATABLE READ` dan `START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY`. Pemeriksaan awal dan akhir menghasilkan snapshot agregat yang identik. Server melaporkan MariaDB 10.4.24, 16 tabel InnoDB dan 14 migration. QA `fifo_clone_final_016cab3e56` dibuat dengan migration pada server yang sama dan menggunakan master serta akun sintetis. Pembandingan metadata tabel/engine, tipe dan nullability kolom, index, jenis constraint, pemetaan key, serta ekspresi kedua CHECK menghasilkan nol selisih pada atribut yang dibandingkan.

| Struktur | Hasil pemeriksaan |
|---|---|
| Master dan transaksi aktif | 13 barang, 12 supplier, 3 pengguna, 3 role, 1 penerimaan, 1 pengeluaran, 1 alokasi, 4 notifikasi |
| PK dan identitas | PK transaksi/batch dan alokasi menggunakan ID internal. Kode kanonik BM/BK memiliki UNIQUE tersendiri. Kode pendek berasal dari PK. |
| FK transaksi | Barang dan pengguna pada kedua transaksi, supplier penerimaan, serta pengguna pembatal terlindungi FK. Kedua FK alokasi melindungi histori dari penghapusan induk. |
| Urutan dan pasangan | Index `incoming_fifo_order` dan `outgoing_fifo_order` memakai barang, tanggal, ID. UNIQUE `fifo_allocation_unique` membatasi satu pasangan keluar–masuk. |
| Kuantitas dan uang | CHECK saldo mengizinkan NULL untuk histori lama atau rentang 0 sampai jumlah penerimaan. CHECK alokasi mensyaratkan qty positif serta biaya nonnegatif. Biaya transaksi dan alokasi memakai DECIMAL(15,2). |
| Status dan notifikasi | `reversed_at` dan `reversed_by` menandai pembatalan. Relasi pemilik notifikasi polimorfik diperiksa via join ke pengguna. |

Dua belas pemeriksaan data mencakup biaya dan saldo penerimaan, penanda FIFO pengeluaran, referensi master/aktor, pasangan duplikat, kelengkapan alokasi, biaya dan jumlah per transaksi, batas tanggal, kecocokan barang, saldo setelah reversal, pemilik notifikasi/role, serta replay urutan FIFO. Hasilnya **0 pelanggaran** pada aktif dan pada snapshot akhir QA dengan 203 penerimaan, 78 pengeluaran dan 130 alokasi. Perhitungan biaya dan kesesuaian lintas barang juga diperiksa di query audit karena FK saja tidak menjamin keduanya. Probe QA mengonfirmasi penolakan FK/alokasi tidak valid dan saldo di luar batas. Bukti struktur di `database/migrations/2026_12_11_000003_add_fifo_inventory.php:12` dan `:38`. [Snapshot aktif](storage/app/private/final-fifo-audit/active.json) · [Snapshot QA](storage/app/private/final-fifo-audit/qa-final.json)

## 4. FIFO Algorithm Audit

**PASS untuk urutan dan pemilihan batch pada tanggal bisnis kanonik.** `FifoInventoryService.php:69` membatasi barang, status aktif, sisa positif dan tanggal penerimaan sampai tanggal keluar. Urutan `tanggal_masuk ASC, id ASC` disertai `FOR UPDATE`. Service mengambil nilai terkecil dari kebutuhan dan saldo, menyimpan satu alokasi, lalu mengurangi batch. Kuantitas yang tersedia diperiksa sebelum header dibuat.

QA mencakup batch kosong, pembatalan penerimaan, barang lain, batch masa depan, batch bertanggal sama, satu batch tepat habis, dan pengeluaran lintas batch. Rekonsiliasi seeded membandingkan ID batch, jumlah dan biaya setiap potong alokasi. Batas penerimaan input tanggal memiliki temuan tersendiri pada bagian 8.

## 5. FIFO Costing Audit

**PASS untuk biaya aktual transaksi dalam kapasitas field.** Harga penerimaan berasal dari input `hpp`. Backend menyalinnya ke `harga_beli` dan menghitung total dari jumlah × biaya. Perubahan harga master menjadi Rp90,99 pada QA mempertahankan biaya A/B/C sebesar Rp30.000, Rp35.000, Rp40.000. Nilai biaya yang ikut dikirim pada request keluar tidak menggantikan hasil server.

Service mengalikan biaya batch dalam sen, menjumlahkan subtotal, lalu membulatkan rata-rata unit ke sen terdekat. Pada pengeluaran pertama, Rp475.000 ÷ 15 ditampilkan sebagai Rp31.666,67. Mengalikannya kembali dengan 15 memberi Rp475.000,05. Database dan PDF tetap menyimpan atau menampilkan **Rp475.000** sebagai total. Bukti di `FifoInventoryService.php:87`, `:97`, `InventoryMoney.php:28`, dan `app/Support/InventoryDisplay.php:22`. Rata-rata dan batas agregat **saldo** memiliki temuan F06/F07.

## 6. Stock Reconciliation

Dua pembanding dipakai per barang. Kuantitas penerimaan efektif dikurangi pengeluaran efektif dicocokkan dengan jumlah sisa batch aktif. Biaya penerimaan efektif dikurangi total HPP efektif dicocokkan dengan jumlah sisa batch × biaya perolehannya.

| Barang aktif | Masuk | Keluar | Saldo agregat | Saldo batch | Nilai lewat mutasi | Nilai lewat batch |
|---|---:|---:|---:|---:|---:|---:|
| BRG-001 sampai BRG-012, masing-masing | 0 | 0 | 0 | 0 | Rp0 | Rp0 |
| BRG-013 | 10 | 4 | 6 | 6 | Rp180.000 | Rp180.000 |
| **Total** | **10** | **4** | **6** | **6** | **Rp180.000** | **Rp180.000** |

Biaya penerimaan efektif aktif Rp300.000 dan HPP efektif Rp120.000. Seluruh barang aktif cocok per baris. Pada QA setelah pengeluaran pertama, Data Persediaan, laporan stok dan kedua PDF menunjukkan 15 unit senilai Rp575.000. Histori alokasi yang dibatalkan dipertahankan dan dikeluarkan dari mutasi efektif. [Pembacaan biaya dan seri dashboard](storage/app/private/final-fifo-audit/readback.json)

## 7. Reversal Audit

**PASS.** Pembatalan pengeluaran aktif terakhir mengembalikan kuantitas ke FK batch asal. Pembatalan kedua atas transaksi yang sama tidak menambah stok, alokasi atau notifikasi. Percobaan membatalkan pengeluaran pertama ketika pengeluaran kedua masih aktif menghasilkan HTTP 422. Setelah kedua reversal, tiga batch masing-masing kembali menjadi 10 unit, HPP efektif nol, biaya dan alokasi historis tetap tersedia.

Penerimaan tanpa alokasi dapat dibatalkan dengan sisa nol dan histori tersimpan. Penerimaan yang pernah dialokasikan ditolak, termasuk setelah pengeluaran dibatalkan pada regresi `tests/Feature/FifoInventoryTest.php:344`. Form trash memanggil route reversal dan menyertakan token CSRF. Bukti mekanisme di `FifoInventoryService.php:111` sampai `:135`. Kebijakan membatalkan dari pengeluaran paling akhir menghindari kebutuhan realokasi histori berikutnya.

## 8. Backdated Transaction Audit

Pada tanggal ISO dari form, penerimaan yang lebih awal dari penerimaan lain diterima selama belum melampaui batas pengeluaran. Pengeluaran sebelum stok tersedia, pengeluaran/penerimaan sebelum pengeluaran terakhir, dan edit tanggal transaksi terposting ditolak. Pengeluaran tanggal sama mengutamakan ID penerimaan kecil. Query maksimum tanggal di `FifoInventoryService.php:36` juga mencakup pengeluaran yang sudah dibatalkan.

**FAIL F02 pada konsistensi kontrak tanggal.** Untuk satu tanggal kalender sebelum batas, tiga representasi diterima validator Laravel. Hanya satu dari tiga dikenali sebagai lebih awal oleh pembanding teks yang digunakan service. Pengujian ini membandingkan validator dan ekspresi penjaga secara terisolasi, tanpa posting transaksi alternatif. Dampak pada histori aktif tidak ditemukan. Normalisasi tanggal perlu diuji melalui kedua endpoint sebelum aspek ini dinyatakan lulus.

## 9. Concurrency Audit

Worker PHP memakai koneksi MariaDB berbeda. Pada tiga skenario pertama, koordinator memegang lock barang sampai query `FOR UPDATE` seluruh worker terlihat di process list. Timestamp worker juga mengonfirmasi interval yang beririsan.

| Percobaan dan expected | Hasil aktual | Status |
|---|---|---|
| Tiga pengguna × 4 dari 10, maksimum dua berhasil | 3 koneksi menunggu, 2 commit, 1 ditolak, sisa 2 | PASS |
| Dua pengeluaran × 7 dari 10, maksimum satu berhasil | 1 commit, 1 ditolak, sisa 3 | PASS |
| Masuk 4 dan keluar 7 bersamaan dari 10 | 2 koneksi menunggu, keduanya commit, sisa batch 3 dan 4 | PASS |
| Reversal atas 4 dan keluar 5 bersamaan dari saldo 6 | 2 koneksi menunggu, reversal mendapat giliran dahulu, kedua commit, saldo akhir 5 | PASS |
| Kegagalan sesudah penulisan alokasi kedua dan sesudah pengurangan batch kedua | Pada masing-masing injeksi, header 0, alokasi 0, saldo kembali 2/3, jumlah notifikasi tetap 96 | PASS |
| Deadlock saat engine sedang memposting, maksimal satu posting per permintaan | Lock silang sintetis sesudah update memicu percobaan 1 dan 2. Per barang tersimpan 1 pengeluaran, 1 alokasi, HPP Rp24,68, sisa 4, 1 notifikasi pengeluaran bagi pengguna yang diperiksa | PASS |
| Dua pengiriman HTTP untuk satu maksud transaksi | Setiap pengiriman memperoleh kode baru dan memengaruhi stok lagi | FAIL F01 |

Hasil retry transaksi database dan hasil pengiriman ulang HTTP memiliki penyebab berbeda. Retry internal memutar ulang transaksi yang di-rollback. Permintaan HTTP berikutnya memulai transaksi baru. [Bukti lock dan rollback](storage/app/private/final-fifo-audit/locking.json) · [Bukti retry engine](storage/app/private/final-fifo-audit/retry.json)

## 10. UI Consistency Audit

**PASS untuk tabel dan modal transaksi pada fixture.** Chrome headless menggunakan server Laravel loopback, aset build aplikasi, akun sintetis dan session QA. Login berhasil. Pada lebar 1440 dan 390 piksel, halaman transaksi, kedua laporan transaksi, persediaan, serta laporan stok memuat item yang dicari tanpa overflow horizontal dokumen. Tombol mata membuka modal masuk dan keluar pada kedua ukuran. Modal keluar memuat batch kanonik yang benar, tanggal, kuantitas, biaya, subtotal serta total. Pada histori transaksi pertama, modal menampilkan Rp175.000 untuk potongan B dan Rp475.000 untuk keseluruhan.

Kode pendek berasal dari `BarangMasuk.php:42` dan `BarangKeluar.php:42`. ID barang dan nama terpisah. Pengguna dan supplier tampil dengan nama. Modal masuk membedakan jumlah diterima, terpakai efektif dan sisa. Modal pembatalan dan permission tombol ikut diperiksa suite regresi. Bukti di `resources/views/barang-masuk/partials/detail-modal.blade.php:13`, `resources/views/barang-keluar/partials/detail-modal.blade.php:38`, `tests/Feature/FifoInventoryTest.php:206` dan `:310`. [Hasil browser](storage/app/private/final-fifo-audit/browser.json)

## 11. Reporting and PDF Audit

**PASS untuk data, status dan kode pada sampel yang diekspor.** Tujuh endpoint menghasilkan HTTP 200 dengan berkas PDF. Teks hasil PDF dibaca kembali dengan Xpdf. Uji Pest juga memeriksa batas horizontal sel dan teks terhadap lebar halaman Dompdf.

| Endpoint ekspor | Data pembanding dan hasil |
|---|---|
| `/barang-masuk/export`, `/laporan/barang-masuk/export`, `/laporan/export` | Tiga kode BM sesuai PK, qty 10 per penerimaan, harga total Rp300.000, Rp350.000, Rp400.000. Nama pengguna, barang, supplier dan tanggal sesuai sampel. Endpoint umum merupakan alias laporan masuk. |
| `/barang-keluar/export`, `/laporan/barang-keluar/export` | BK-000003, qty 15, Rp31.666,67 per unit dan Rp475.000 total. |
| `/persediaan/export`, `/laporan/stock/export` | 15 unit, rata-rata saldo Rp38.333,33 dan nilai Rp575.000,00. |
| Ekspor ulang dengan filter kode sesudah reversal | Satu baris BK-000003, label Dibatalkan, jumlah dan HPP historis utuh. Footer menyatakan satu baris. |

Search kode pendek dan nama diperiksa, termasuk pembatasan ke transaksi yang dicari. Relasi nama dimuat sekaligus pada laporan, dengan uji jumlah query saat jumlah baris bertambah. Summary Transaksi Aktif, Dibatalkan dan Total Aktif tidak dirender sebagai blok di laporan masuk/keluar maupun PDF. Penanda status per baris tetap ada. Query agregat efektif masih tersedia di `LaporanController.php:212`. Perbedaan format Rupiah antarkeluarga laporan tercatat sebagai F10. [PDF sesudah reversal](storage/app/private/final-fifo-audit/cancelled.pdf) · [PDF stok sebelum reversal](storage/app/private/final-fifo-audit/laporan-stock.pdf)

## 12. Dashboard Audit

**PASS untuk isi kartu dan grafik yang dibandingkan.** Satu snapshot QA memberi masuk 101, keluar 44, saldo 57 pada kartu, sama dengan agregat SQL. Dalam snapshot berikutnya, ketiga seri harian tujuh hari dan delapan nilai barang paling banyak keluar cocok dengan perhitungan terpisah atas mutasi efektif. Kategori dan supplier bersumber dari master. Grafik membaca mutasi yang efektif saat query. Dashboard tidak menyediakan kartu nilai persediaan khusus. Saldo menipis, habis dan aging disampaikan lewat bell.

**FAIL F03 untuk label kesiapan.** Pada fixture dengan saldo batch NULL, halaman tetap menulis “Metode FIFO Aktif”. Service posting sendiri memblokir barang yang belum siap. Proses cutover lama menyebut label dinamis, tetapi source kerja dan render saat audit ini membuktikan label statis. Bukti di `resources/views/dashboard.blade.php:28`, `DashboardController.php:47` dan `InventoryStockService.php:12`.

## 13. Notification Audit

| Pemeriksaan | Aktual | Status |
|---|---|---|
| Barang masuk/keluar setelah commit, kegagalan transaksi | Notifikasi tercipta untuk transaksi berhasil. Shortage dan dua injeksi rollback mempertahankan hitungan. Pengiriman ulang event yang sama terdeduplikasi. | PASS |
| Saldo menipis dan habis | Notifikasi sesuai kuantitas aktual pada episode pertama. Dua episode stok habis dengan restock di antaranya hanya menghasilkan satu peringatan habis bagi penerima yang diperiksa. | PASS untuk episode pertama, FAIL F05 untuk pengulangan |
| Aging | Batch lama bersaldo positif memenuhi syarat, batch habis dan dibatalkan menghasilkan 0 alert. Dari 101 batch layak dengan tanggal tidak sejalan dengan ID, hanya 100 terkirim. Run kedua tetap 100. | FAIL F04 untuk kelengkapan lintas halaman |
| Penerima dan unread | User dibatasi status aktif dan permission baca. Badge Chrome cocok dengan feed. Mark-one menurunkan hitungan satu dan mark-all menghasilkan nol. Notifikasi pengguna lain terlindungi. | PASS |
| Reversal | Service memeriksa ulang saldo setelah commit. Tipe pesan tersendiri untuk pembatalan tidak diimplementasikan. | PASS untuk perubahan saldo, NOT APPLICABLE untuk tipe pesan khusus |
| Scheduler Laravel | `schedule:list` menampilkan `0 0 * * * inventory:notify-aging`. Dua pemanggilan command pada QA exit 0. | PASS untuk registrasi dan eksekusi manual |
| Scheduler OS berkala | Pemeriksaan Task Scheduler menemukan 0 task terlihat yang menyebut langsung `schedule:run` atau `schedule:work` pada executable/argumen. Wrapper, sistem eksternal dan satu siklus terjadwal aktual belum dibuktikan. | NOT TESTED |

Satu dari 13 barang aktif mempunyai minimum stok positif. Nilai 0 tidak menghasilkan kondisi menipis saat saldo masih positif. Penerimaan yang sudah habis dikeluarkan dari aging. Handler notifikasi melaporkan kegagalan pengiriman secara terpisah dari commit persediaan. Bukti di `app/Services/InventoryNotificationService.php:28`, `:47`, `:64`, `app/Http/Controllers/NotificationController.php:13`, `routes/console.php:16`. [Bukti command dan aging](storage/app/private/final-fifo-audit/edges.json)

## 14. Security Audit

Route transaksi memerlukan autentikasi dan izin create/read/update/delete yang sesuai. Route laporan memerlukan izin baca laporan. Tanpa izin, kedua POST, GET transaksi, ekspor laporan dan reversal yang diuji menghasilkan HTTP 403. Jumlah transaksi, alokasi, saldo dan notifikasi tidak berubah. Dalam mode middleware web dengan CSRF aktif, POST tanpa token menghasilkan 419. Akses mark-read lintas pemilik menghasilkan 404. Login dan logout browser diuji dengan akun QA. Bukti di `routes/web.php:22`, `:95`, `:119`, `:184`, `app/Http/Middleware/EnsureUserHasPermission.php:11` dan `NotificationController.php:31`.

Controller hanya meneruskan payload tervalidasi. Endpoint keluar menerima barang, jumlah, tanggal, pengguna dan bukti. Harga keluar, pilihan batch, saldo dan metadata reversal ditentukan backend. Kedua model mengizinkan field akuntansi di `$fillable` untuk penulisan internal, sehingga pembatasan field pada controller penting. Mutasi model langsung oleh proses yang memiliki akses DB tetap berada di luar jaminan middleware. Hak akses inventori yang ditemukan bersifat per modul/aksi. Tidak ditemukan persyaratan pembatasan per gudang atau kepemilikan transaksi pada spesifikasi ini.

Ada celah keterlacakan pembuat pada F08. Form membolehkan memilih pengguna lain. Reversal mencatat pengguna dari sesi, sedangkan pencatatan awal tidak memiliki atribut pembuat terautentikasi yang terpisah. [Hasil kontrak HTTP](storage/app/private/final-fifo-audit/contracts.json)

## 15. Independent Reconciliation Result

Pembanding PHP independen memakai seed **20261211**, empat barang sintetis dan tanggal yang bergerak maju, termasuk hari yang sama. Ia membangun ledger di memori dari input uji. Setiap penerimaan memasukkan biaya sen dan jumlah. Untuk setiap pengeluaran, ledger mengurutkan tanggal dan ID, mengonsumsi sisa tertua dan menghitung biaya dari potongan sendiri. Pembatalan pengeluaran memulihkan potongan ledger asal. Pembatalan penerimaan memilih batch yang belum pernah dipakai. ID hasil insert hanya dipakai untuk memasangkan identitas. Expected result tidak membaca alokasi, biaya hasil service atau saldo database.

| Operasi / perbandingan | Jumlah |
|---|---:|
| Penerimaan / pengeluaran | 73 / 58 |
| Reversal pengeluaran / penerimaan | 18 / 11 |
| Total langkah | 160 |
| Perbandingan record/kelompok nilai setelah setiap langkah | 11.381 |
| Selisih | **0** |

Setiap langkah memeriksa saldo per batch, total penerimaan, alokasi berurutan, unit cost, subtotal, total HPP, rata-rata unit, status histori dan stok/nilai per barang. Snapshot aktif juga diputar ulang secara terpisah untuk transaksi efektif. Hasil berlaku untuk seed dan rentang angka yang diuji. Uji batas numerik dan pembulatan saldo di luar distribusi ini dilaporkan tersendiri. [Algoritma pembanding](storage/app/private/final-fifo-audit/reference.php) · [Hasil seed tetap](storage/app/private/final-fifo-audit/reference.json)

## 16. Test Scenarios and Actual Results

Skenario wajib menggunakan barang QA MAND-629b. A/B/C masing-masing diterima 10 unit bertanggal 1, 5 dan 10 Desember 2026 dengan harga Rp30.000, Rp35.000, Rp40.000. Tabel memakai Rupiah.

| Skenario | Expected result | Actual result | Status |
|---|---|---|---|
| Awal | Saldo A/B/C 10/10/10, nilai 1.050.000 | 30 unit, nilai 1.050.000 | PASS |
| 1. Keluar 15 | A10+B5, sisa 0/5/10, HPP 475.000, rata-rata 31.666,67, nilai 575.000 | Subtotal 300.000+175.000, HPP dan rata-rata cocok, sisa 15 unit senilai 575.000 | PASS |
| 2. Keluar 8 | B5+C3, sisa 0/0/7, HPP 295.000, rata-rata 36.875, efektif kumulatif 770.000 | Subtotal 175.000+120.000, sisa 7 unit senilai 280.000, HPP kumulatif 770.000 | PASS |
| 3. Keluar 8 dari 7 | Ditolak, saldo/biaya/alokasi/notifikasi tetap | HTTP 422, saldo 0/0/7, nilai 280.000, header dan alokasi tetap, notifikasi tidak bertambah | PASS |
| 4. Batalkan transaksi kedua | 0/5/10, nilai 575.000, HPP efektif 475.000 | Cocok, aktor tercatat dan dua alokasi transaksi kedua masih ada | PASS |
| 5. Batalkan transaksi pertama | 10/10/10, nilai 1.050.000, HPP efektif 0 | Cocok, 30 unit kembali | PASS |
| 6. Keluar 30 | 0/0/0, HPP 1.050.000, nilai nol, notifikasi habis | Tiga batch habis, HPP 1.050.000, stok dan nilai nol, satu peringatan bagi penerima yang diperiksa | PASS |
| Sebagian satu batch dan biaya pecahan | 1 unit × 2,12, subtotal 2,12 | Alokasi 1 dari batch yang sesuai dan subtotal 2,12 | PASS |
| Tepat satu batch | 2 × 2,11, sisa batch 0 | Satu alokasi dengan subtotal 4,22 | PASS |
| Masuk sesudah keluar | Batch baru pada tanggal lebih akhir dapat dibuat | HTTP 302, 2 unit @1,12, kemudian reversal penerimaan kosong penggunaan berhasil | PASS |
| Biaya antarbatch dan perubahan harga master | Harga tiap batch dan riwayat tetap | Tiga biaya asli tetap setelah harga master berubah, hasil skenario 1 dan 2 sesuai | PASS |
| Qty 0, negatif, di atas batas unsigned | Kedua form menolak ketiga input | Enam respons 422 | PASS |
| Total penerimaan melebihi DECIMAL transaksi | Ditolak sebelum ada dampak | 422, ledger tetap | PASS |
| Barang tidak ditemukan / stok kosong | Ditolak | 422 pada masing-masing | PASS |
| Penerimaan lebih awal, sebelum ada pengeluaran | Terima dan pilih penerimaan paling awal | Batch tanggal 1 mendahului batch tanggal 10 yang dibuat dahulu | PASS |
| Tanggal penerimaan sama | ID lebih kecil lebih dahulu | Batch pertama habis sebelum batch kedua dialokasikan | PASS |
| Penerimaan masa depan atau dibatalkan | Tidak tersedia bagi pengeluaran | 422 pada kedua kasus | PASS |
| Tanggal ISO sebelum pengeluaran terakhir / ubah tanggal terposting | Tolak | 422 untuk masuk, keluar dan edit yang diperiksa | PASS |
| Reversal batch pernah dipakai / reversal pengeluaran bukan terakhir | Tolak, histori tetap | 422, termasuk penolakan batch terpakai setelah reversal keluar di suite regresi | PASS |
| Pengulangan reversal | Stok kembali sekali | Saldo, alokasi dan jumlah notifikasi sama sesudah permintaan kedua | PASS |
| Request tanpa hak / tanpa CSRF | Tolak sebelum posting | 403 / 419, ledger tetap | PASS |
| Dua submit untuk satu maksud bisnis | Satu penerimaan / satu pengeluaran | Masing-masing menjadi dua record, seluruh POST memberi 302 | FAIL F01 |
| Writer simultan dan retry database | Serialisasi sah, nol oversell, nol posting parsial | Lock teramati, stok cocok, sekali posting per transaksi yang di-retry | PASS |

Matriks tambahan untuk tanggal ekuivalen, dua episode stok habis, 101 batch aging dan biaya agregat tercantum pada bagian 8, 13 dan 18. [Hasil rinci skenario wajib](storage/app/private/final-fifo-audit/mandatory.json)

## 17. Regression Testing Result

| Pemeriksaan dijalankan | Hasil aktual |
|---|---|
| Pest, SQLite in-memory dengan ekstensi SQLite per proses | **PASS 63 tes / 954 assertion**, bertambah 16 tes dan 803 assertion dari baseline 47/151. Termasuk auth, permission, FIFO, notifikasi, pembatalan, laporan, PDF dan query count. |
| Probe MariaDB existing | **PASS 13 pemeriksaan**, termasuk FK/CHECK, decimal, shortage, konkurensi, deadlock dan idempotensi backfill sintetis |
| SQLite dua proses | **PASS**, satu commit, satu penolakan, saldo 3 |
| Probe MariaDB baru | Hasil per skenario di atas. Kegagalan perilaku tambahan dilaporkan walaupun seluruh tes Pest lulus. |
| PDF | PASS untuk data kasus wajib, status setelah batal, footer dan summary tersembunyi. Uji posisi horizontal untuk dua laporan transaksi satu halaman lulus. |
| Chrome headless lokal | PASS untuk 20 pemeriksaan login/logout, badge/center, enam halaman dan modal pada dua viewport. Aset lokal disajikan aplikasi. |
| PHP syntax | PASS pada 98 berkas di app, routes, tests, database, config dan bootstrap yang diperiksa |
| Frontend | PASS `npm.cmd run build`, Vite 6.4.2, 60 modul. Browserslist memberi peringatan data browser berumur delapan bulan. |
| Pint repositori | **FAIL**, `php vendor/bin/pint --test --format=json` melaporkan 23 berkas, antara lain urutan import dan penulisan blok. Tidak dijalankan auto-fix. |
| Pemeriksaan whitespace Git | PASS `git diff --check`. Git memberi peringatan konversi CRLF ke LF. |
| Type-check terpisah | NOT APPLICABLE, proyek tidak mendefinisikan script type-check terpisah |

## 18. Findings and Severity

Setiap baris menyertakan lokasi, bukti, expected/actual, penyebab, dampak, usulan dan uji ulang. Severity menilai akibatnya pada sistem. Keberadaan masalah pada fixture dibedakan dari dampak yang benar-benar terlihat di database aktif.

| ID / severity | Lokasi, expected dan actual | Penyebab dan dampak | Usulan dan retest |
|---|---|---|---|
| **F01 HIGH** — permintaan ulang menggandakan posting | `FifoInventoryService.php:52`, `:76`, `BarangMasukController.php:50`, `BarangKeluarController.php:49`. Expected satu posting untuk satu maksud yang diulang. POST penerimaan 5 dua kali menghasilkan 2 penerimaan. POST keluar 2 dua kali menghasilkan 2 pengeluaran. Seluruh respons 302. | ULID unik dibuat pada setiap panggilan. Tidak ada pengenal permintaan yang digunakan kembali. Stok dan HPP dapat sah secara aritmetika tetapi salah terhadap kejadian bisnis. | Ikat satu kunci idempotensi ke maksud posting dan simpan hasil atomik. Ulangi submit berurutan, simultan, timeout dan dua transaksi sah dengan isi identik. |
| **F02 HIGH** — validasi backdated bergantung format | `app/Services/FifoInventoryService.php:34`, `BarangMasukController.php:169`, `BarangKeluarController.php:157`. Expected ketiga representasi tanggal lebih awal menghasilkan keputusan sama. Validator menerima 3/3, pembanding mengenali 1/3. | Input mentah dibandingkan secara leksikografis dengan tanggal ISO. Kebijakan cutoff dapat diterapkan berbeda pada tanggal bisnis yang sama, dengan risiko histori alokasi/HPP kehilangan urutan. | Normalisasi sekali di boundary dan bandingkan tanggal bertipe sama. Uji kedua endpoint pada tanggal ekuivalen, sebelum/sama/setelah cutoff dan sesudah reversal. |
| **F03 MEDIUM** — badge kesiapan selalu aktif | `resources/views/dashboard.blade.php:28`, `InventoryStockService.php:12`. Expected status menunggu saat ada saldo NULL. HTML aktual tetap menunjukkan FIFO aktif. | Blade berisi teks tetap. Operator memperoleh indikasi siap meskipun service memblokir transaksi barang tersebut. | Gunakan hasil readiness untuk label. Uji schema siap, histori belum lengkap dan data siap kembali. |
| **F04 MEDIUM** — aging melewatkan batch | `app/Services/InventoryNotificationService.php:49`. Expected 101 batch layak diterima pengguna. Actual 100, tetap 100 pada run kedua. Batch ber-ID awal dengan tanggal lebih baru dari 100 batch lainnya terlewat. | Query mengurutkan tanggal, sedangkan cursor `chunkById` bergerak menurut ID. Sebagian batch layak dapat tertinggal antarchunk. | Selaraskan urutan dengan cursor atau gunakan cursor komposit. Uji 99/100/101/200+ batch dengan tanggal acak, terbalik, dan sama. |
| **F05 MEDIUM** — episode stok habis berikutnya tidak diberitahukan | `InventoryNotificationService.php:36`, `:71`. Expected satu peringatan per transisi ke habis, dengan restock di tengah. Actual 2 transisi, 1 alert per pengguna teruji. | Kunci memakai barang, tipe dan jumlah saldo sepanjang riwayat. Episode baru kembali memakai kunci yang sudah tersimpan. Operator dapat kehilangan informasi kehabisan berikutnya. | Tetapkan identitas episode/transisi. Uji habis–restock–habis, pemindaian berulang pada episode yang sama, dan pengiriman bersamaan. |
| **F06 MEDIUM** — valuasi agregat valid tidak dapat ditampilkan | `app/Services/InventoryStockService.php:36`, `:45`, `app/Services/InventoryMoney.php:19`. Expected dua batch masing-masing Rp6 triliun memberi Rp12 triliun. Dua penerimaan valid terbentuk di transaksi QA, kemudian pembacaan melempar validation exception. | Batas satu field DECIMAL dipakai juga pada penjumlahan saldo lintas batch. `rows()` memproses seluruh barang, sehingga satu barang besar dapat menghalangi pembacaan dashboard/persediaan/laporan. | Pisahkan kapasitas per dokumen dari presisi agregat. Uji total di bawah, tepat pada, dan di atas maksimum satu dokumen, termasuk barang lain di halaman yang sama. |
| **F07 MEDIUM** — rata-rata biaya saldo terpotong | `InventoryStockService.php:44`, `resources/views/laporan/stock.blade.php:49`. Expected Rp2,03 ÷ 2 dibulatkan menjadi Rp1,02. Actual Rp1,01 dengan nilai persediaan tetap Rp2,03. | `intdiv` membuang pecahan sen. Perbedaan ada pada rata-rata saldo yang dibaca operator. Total HPP transaksi pada skenario ini tidak terpengaruh. | Gunakan aturan pembulatan unit konsisten dengan rata-rata keluar. Uji di bawah, tepat dan di atas setengah sen di UI dan PDF. |
| **F08 MEDIUM** — pembuat posting tidak dapat dibedakan dari petugas pilihan | `BarangMasukController.php:165`, `BarangKeluarController.php:154`, `resources/views/barang-masuk/partials/form.blade.php:21`. Expected aktor sesi dapat ditelusuri. Sesi QA pengguna 1 memilih petugas 2, respons 302, record menyimpan 2. | Kolom pengguna diambil dari pilihan form dengan validasi keberadaan. Tidak ada kolom pembuat terpisah pada transaksi. Ini mengurangi kepastian atribusi, termasuk jika penugasan silang memang diizinkan. | Konfirmasi makna bisnis Pengguna. Jika berarti pembuat, isi dari sesi. Jika berarti petugas penugasan, pertahankan petugas dan usulkan jejak aktor terpisah. Uji kedua identitas dan reversal. |
| **F09 LOW** — lint repositori gagal | Contoh `app/Services/InventoryNotificationService.php:17`, `routes/console.php:6`. Expected Pint exit 0. Actual exit 1 pada 23 berkas. | Gaya import, braces dan aturan format beragam. Ini memengaruhi pemeriksaan CI dan keterbacaan. | Rapikan terpisah dari perubahan costing, jalankan Pint read-only dan suite penuh. |
| **F10 LOW** — format Rupiah bulat berbeda di laporan stok | `LaporanController.php:151`, `PersediaanController.php:58`, `resources/views/laporan/stock.blade.php:50`, `app/Support/InventoryDisplay.php:9`. Expected gaya Rupiah yang sama antarlaporan. PDF transaksi menampilkan Rp475.000, PDF stok menampilkan Rp575.000,00 untuk nilai bulat. | Dua keluarga formatter dipakai. Nilai uang sama, tampilan desimal berbeda. | Gunakan formatter tampilan bersama setelah batas agregat F06 ditangani. Uji nilai bulat, pecahan dan status belum direkonsiliasi pada halaman serta PDF. |

Untuk nama berkas singkat pada tabel, controller berada di `app/Http/Controllers/` dan service di `app/Services/`. Bukti per kasus tersedia pada [posting dan readiness](storage/app/private/final-fifo-audit/mandatory.json), [aging dan angka batas](storage/app/private/final-fifo-audit/edges.json), dan [identitas, tanggal dan episode stok](storage/app/private/final-fifo-audit/additional.json).

## 19. Recommendations

Prioritas pertama adalah F01 dan F02. Pertahankan data histori saat ini serta baseline biaya pengujian. Sesudah perubahan yang disetujui, ulangi enam skenario wajib, kontrol retry, rollback, replay independen dan perbandingan PDF sebelum mempertimbangkan verifikasi penuh. Pisahkan keputusan identitas petugas dan episode notifikasi dari perubahan akuntansi. Urutan pekerjaan, dependensi dan kriteria penerimaan disusun di [FIFO_FIX_TASKS.md](FIFO_FIX_TASKS.md).

## 20. Audit Limitations

- Database aktif hanya mempunyai satu pengeluaran pada saat snapshot. Cakupan multi-batch, benturan lock, batas input dan reversal berasal dari MariaDB QA. Snapshot aktif awal/akhir membandingkan data audit dan struktur yang dibaca, bukan hash semua file atau semua isi database.
- Pengujian browser memakai akun sintetis. Password pengguna aktif dan sesi produksi tidak digunakan. Uji mobile memakai emulasi viewport Chrome. Pengujian PDF mencakup sampel terfilter dan batas halaman pada dua laporan transaksi, bukan seluruh ukuran dataset.
- Command scheduler telah berjalan manual di QA. Pengiriman berkala oleh OS, kegagalan mesin, dan beban produksi berkelanjutan berstatus **NOT TESTED**. Deduplikasi multi-host dengan backend cache produksi juga **NOT TESTED**. Worker QA menggunakan cache lokal proses untuk memisahkan efek samping pengujian.
- Lokasi dan penyebab F02 dibuktikan pada kontrak validasi/pembanding. Dampak pembukuan nonkanonik end-to-end belum diuji. F08 memerlukan keputusan pemilik proses tentang apakah petugas dapat dipilih atas nama orang lain.
- Bukti privat, PDF dan probe tersimpan lokal di `storage/app/private/final-fifo-audit/`. Schema QA serta schema backfill sintetis dipertahankan untuk pemeriksaan ulang. Tidak ada perubahan pada source aplikasi, skema aktif, konfigurasi persisten, atau histori operasional selama audit. Build hanya menghasilkan aset terkompilasi.

## 21. Final Conclusion

**FIFO NOT VERIFIED — FIXES REQUIRED.** Pada data aktif yang dibaca serta pengujian QA inti, urutan batch, total HPP, saldo, valuasi normal, reversal dan atomicity sesuai pembanding. Dua temuan HIGH masih membuka kemungkinan pencatatan ganda dan penerapan batas tanggal yang tidak konsisten. Lulusnya suite regresi tidak memenuhi syarat penerimaan penuh selama kedua temuan tersebut terbuka. Perbaikan menunggu persetujuan pengguna.
