# Daftar perbaikan hasil audit FIFO

**FIFO VERIFIED ON QA — DEPLOYMENT PENDING.** F01–F10 telah disetujui, diimplementasikan dan diuji pada MariaDB QA. Database aktif masih menggunakan 14 migration. Tabel berikut mencatat hasil pengujian per temuan. Rincian deployment, rollback dan batas verifikasi tersedia di [laporan remediasi](FINAL_FIFO_REMEDIATION_REPORT.md). Bukti awal setiap temuan tercatat di bagian 18 [laporan audit](FINAL_FIFO_AUDIT_REPORT.md).

| Finding | Status QA | Bukti hasil |
|---|---|---|
| F01 | PASS | POST serentak yang identik menghasilkan satu dokumen. Konflik payload menghasilkan HTTP 409. Retry sesudah reversal mengembalikan ID awal. |
| F02 | PASS | Tanggal tampilan dan kanonik memberi keputusan cutoff identik. Kabisat, format ambigu, lintas tahun, filter tanggal dan teks PDF teruji. |
| F03 | PASS | Kedua status dashboard teruji lewat HTTP dan Chrome, termasuk pemulihan setelah data siap. |
| F04 | PASS | Seluruh 205 batch diterima per pengguna yang diperiksa. Run kedua tetap 205. Batas 99/100/101 ikut diuji. |
| F05 | PASS | Dua episode habis menghasilkan dua alert. Callback pertama yang ditunda tetap menghasilkan episode menipis lalu habis, satu per penerima. |
| F06 | PASS | Dua batch Rp6 triliun memberi saldo Rp12 triliun di service, UI dan PDF. Batas transaksi individual tetap ditegakkan. |
| F07 | PASS | Total Rp2,03 untuk dua unit memberi rata-rata Rp1,02. Kasus di bawah dan di atas setengah sen juga lulus. |
| F08 | PASS | Sesi pengguna 1 yang mengirim ID pengguna 2 tetap mencatat pengguna 1. Nama di form read-only dan aktor reversal tetap tercatat. |
| F09 | PASS | Laravel Pint seluruh repositori exit 0, syntax 105 berkas PHP lulus dan Git diff check lulus. |
| F10 | PASS | Angka bulat dan pecahan pada tujuh endpoint PDF cocok dengan formatter UI, termasuk Rp31.666,67 dan Rp475.000. |

## Lingkup dan kriteria yang disetujui


| Prioritas / temuan | Pekerjaan yang diusulkan | Dependensi / keputusan | Kriteria penerimaan dan pengujian ulang |
|---|---|---|---|
| **P0 · F01 · HIGH** | Kenali satu maksud posting sejak form dibuat hingga commit. Simpan kunci idempotensi dan hasil transaksi secara atomik. Untuk retry dengan isi berbeda pada kunci yang sama, kembalikan konflik yang jelas. | Setujui kontrak untuk form masuk/keluar, umur kunci, dan usulan penyimpanan dengan keunikan di database. Perubahan schema memerlukan persetujuan tersendiri. | Dua submit berurutan/simultan dan retry setelah respons terputus dengan kunci sama menghasilkan satu dokumen, satu perubahan stok/HPP dan satu event. Dua transaksi sah dengan isi identik tetapi kunci berbeda tetap dapat dicatat. Ulangi deadlock engine dan fault injection. |
| **P0 · F02 · HIGH** | Tetapkan format tanggal bisnis yang didukung pada boundary, normalisasi sebelum cek cutoff, lalu gunakan tanggal yang sama untuk seleksi batch dan posting. | Pastikan kontrak format untuk semua pemanggil service, termasuk form dan proses internal. Dapat dikerjakan paralel dengan F01. | Semua representasi yang diterima atas tanggal kalender sama mendapat keputusan identik. Uji sehari sebelum, sama, dan sehari sesudah tanggal keluar terakhir, termasuk yang sudah direversal. Penolakan harus mempertahankan header, alokasi, HPP, saldo dan notifikasi. |
| **P1 · F03 · MEDIUM** | Hubungkan badge dashboard dengan readiness yang dihitung pada koneksi aplikasi. | Pakai kebijakan readiness yang digunakan service, sepakati teks untuk state tertunda. | Saat ada sisa batch NULL atau marker pengeluaran kosong, badge menyatakan menunggu. Saat data siap, badge menyatakan aktif. Uji kedua keadaan lewat HTTP dan browser. |
| **P1 · F04 · MEDIUM** | Selaraskan urutan pemindaian aging dengan cursor yang dipakai untuk halaman selanjutnya. | Dapat dikerjakan terpisah dari costing dan idempotensi posting. | Dataset 99, 100, 101 dan lebih dari 200 batch dengan tanggal berbeda urutan dari ID menghasilkan satu alert bagi setiap batch layak per penerima. Pemindaian ulang tidak menggandakan hasil. Batch batal/habis tetap dikecualikan. |
| **P1 · F05 · MEDIUM** | Kelompokkan deduplikasi per episode stok menipis/habis, termasuk transisi kembali normal. | Pemilik proses mengonfirmasi kapan episode terbuka dan berakhir, misalnya saat restock atau reversal. Tinjau kebutuhan penyimpanan jika diperlukan. | Satu episode menghasilkan satu peringatan sesuai aturan. Dua episode terpisah menghasilkan dua peringatan. Uji setelah restock, reversal, pemanggilan berulang dan worker simultan dengan cache bersama. |
| **P1 · F06 · MEDIUM** | Sediakan akumulasi dan representasi agregat persediaan dengan kapasitas memadai. Pertahankan pembatasan nominal pada masing-masing dokumen. | Sepakati batas nominal agregat yang didukung. Jaga presisi sen pada hasil baca dan ekspor. | Dua batch Rp6 triliun masing-masing dapat ditampilkan sebagai total Rp12 triliun. Uji batas satu dokumen, beberapa barang, dashboard dan PDF. Transaksi tunggal yang terlalu besar tetap ditolak tanpa efek samping. |
| **P1 · F07 · MEDIUM** | Terapkan pembulatan rata-rata biaya saldo ke sen terdekat sesuai kebijakan pembulatan unit. | Uji bersama F06 untuk representasi agregat. Dapat dirancang independen. | Dua unit bernilai total Rp2,03 menampilkan rata-rata Rp1,02 dengan nilai saldo tetap Rp2,03. Verifikasi sebelum, tepat, dan sesudah setengah sen pada Data Persediaan, Laporan Stok dan PDF. |
| **P1 · F08 · MEDIUM** | Tetapkan makna kolom Pengguna dan ikat pembuat transaksi ke identitas terautentikasi. Jika petugas dapat ditugaskan, sediakan cara menelusuri kedua identitas. | Perlu keputusan bisnis mengenai pencatatan atas nama petugas dan persetujuan terpisah jika desain memerlukan metadata baru. Histori tanpa bukti tidak boleh diberi atribusi buatan. | Posting sebagai operator A dengan penugasan B selalu dapat ditelusuri ke pembuat yang sah. Uji peran tanpa izin, tampilan/pelaporan petugas serta identitas aktor reversal. |
| **P2 · F10 · LOW** | Samakan format nilai Rupiah bulat dan pecahan di persediaan, laporan stok dan kedua ekspornya. | Gunakan format yang kompatibel dengan hasil F06/F07. | Nilai bulat tanpa ,00, nilai pecahan tetap presisi, status belum direkonsiliasi dan total FIFO tetap sesuai. Bandingkan teks UI dan PDF. |
| **P2 · F09 · LOW** | Rapikan temuan Pint sebagai perubahan gaya tersendiri. | Pisahkan dari perubahan business logic dan jaga perubahan lokal yang sedang berjalan. | Pint repositori exit 0, diff terfokus, suite penuh dan build tetap lulus. |

## Acuan verifikasi ulang saat rilis

1. Gunakan schema QA baru dengan engine dan atribut struktur yang setara. Pertahankan pembanding ber-seed 20261211 dan baseline enam skenario wajib.
2. Jalankan tes tambahan F01 dan F02, uji konkurensi multi-koneksi, rollback dan deadlock. Bandingkan header, alokasi, saldo, biaya dan notifikasi setelah setiap kegagalan atau retry.
3. Jalankan kembali Pest, pemeriksaan sintaks, lint, build, browser desktop/seluler, serta ekspor PDF. Periksa kecocokan ID transaksi, HPP, status batal dan ketiadaan blok summary.
4. Untuk verifikasi operasional scheduler, identifikasi runner yang digunakan dan periksa bukti eksekusi terjadwal beserta hasil aging pada lingkungan yang disetujui. Pengujian manual command telah tercatat terpisah.
5. Catat hasil per finding dan tinjau ulang kriteria penerimaan. Persetujuan atas usulan perbaikan terpisah dari persetujuan perubahan data, migration aktif atau deployment.
