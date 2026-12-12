# Tugas tindak lanjut pengujian E2E FIFO

Status seluruh usulan menunggu persetujuan. Bukti dan ID kasus ada di [laporan E2E](END_TO_END_TEST_REPORT.md).

| ID | Prioritas | Lokasi pemeriksaan | Usulan dan kriteria penerimaan |
|---|---|---|---|
| E2E-01 | Sedang | `resources/views/barang/create.blade.php`, `resources/views/barang/edit.blade.php`, `app/Http/Controllers/BarangController.php` metode `validatePayload`, `store`, dan `update` | Sediakan input minimum stok dengan validasi bilangan bulat nonnegatif. Verifikasi bahwa operator dapat menyimpan 10, membuka kembali form, dan memperoleh peringatan dengan ambang 10. |
| E2E-02 | Sedang | `resources/views/barang-keluar/create.blade.php`, `partials/form.blade.php` pada direktori yang sama, serta alur validasi `FifoInventoryService::issue` | Telusuri submit, redirect, session error bag, dan nilai form saat stok kurang. Pastikan percobaan 8 dari saldo 7 menampilkan alasan kepada operator serta mempertahankan saldo, alokasi, dan jumlah transaksi. |
| QA-ENV | Diagnostik | Harness Chrome QA dan pemuatan aset | Catat URL, tipe resource, dan status respons untuk setiap kegagalan jaringan. Pisahkan dependensi eksternal yang diblokir dari kegagalan aset lokal sebelum memutuskan perubahan aplikasi. |
| QA-OPS | Verifikasi operasional | Runner scheduler | Pada jendela yang disetujui, cocokkan jadwal dan log eksekusi otomatis dengan hasil aging. Pemeriksaan manual pada QA sudah lulus. |

## Retest remediasi

Perbaikan source E2E-01 dan E2E-02 serta aset lokal E2E-03 telah diterapkan. Browser mengonfirmasi input minimum, feedback, dan nol kegagalan jaringan dengan aset lokal. QA-OPS tetap menunggu pembuktian eksekusi otomatis. Hasil rinci, perubahan session, dan batas pengujian tercantum pada [laporan remediasi](END_TO_END_REMEDIATION_REPORT.md).
