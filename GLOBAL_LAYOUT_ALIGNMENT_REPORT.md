# Laporan penyelarasan global layout

Shared layout menetapkan padding atas 14px, sejajar dengan inset atas panel sidebar desktop. Jarak horizontal antara panel sidebar dan konten desktop adalah 24px. Seluruh halaman menggunakan wrapper app-page dan app-page-content serta komponen Page Header yang sama. Pada mobile, header berada 14px setelah navigasi mobile yang sudah ada.

## Perubahan

- resources/views/layouts/app.blade.php memakai app-main dan app-content sebagai pemilik spacing global.
- resources/css/app.css menetapkan variabel sidebar-width, sidebar-inset, content-gap dan aturan responsif. Min-width pada anak grid dashboard dan batas canvas mencegah overflow konten.
- resources/views/components/page-header.blade.php dibersihkan dari BOM yang sebelumnya menghasilkan baris kosong 24px sebelum header. Pada dashboard flex, baris itu juga menambahkan gap.
- 27 view halaman memakai wrapper bersama. Header diposisikan sebelum tautan Kembali dan flash message sehingga kondisi halaman tidak menambah offset di atas judul.
- Batas max-width dan padding lokal wrapper halaman dihapus. Ukuran teks, isi halaman, action toolbar, badge, dan bell mengikuti komponen existing.

## Cakupan

Dashboard, roles index/create/edit, users index/create/edit, suppliers index/create/edit/show, barang index/create/edit, persediaan, barang-masuk index/create/edit, barang-keluar index/create/edit, laporan index/barang-masuk/barang-keluar/stock, profile, dan notifications.

Route edit transaksi terposting tetap melakukan redirect sesuai perilaku existing. Pengujian layout memeriksa halaman tujuan redirect tersebut. Halaman detail transaksi tetap berupa modal existing.

## Hasil pengujian

| Role aktual | Pemeriksaan expected | Aktual | Lulus | Gagal |
|---|---:|---:|---:|---:|
| Super Admin | 324 | 324 | 324 | 0 |
| Manager Operasional | 170 | 170 | 170 | 0 |
| Direktur Utama | 93 | 93 | 93 | 0 |

Total 587 pemeriksaan. Ada 552 kombinasi halaman, ukuran layar, dan zoom serta 35 pemeriksaan HTTP 403 untuk halaman yang ditolak permission. Super Admin memiliki 27 route yang diuji, Manager Operasional 13, dan Direktur Utama 6.

Ukuran dasar layar adalah 1440, 768, dan 390px. Zoom 100%, 110%, 120%, dan 125% diuji dengan emulasi CSS viewport dan device scale Chrome DevTools. Ini memeriksa rendering setara pembesaran layout. Interaksi menu zoom pada Chrome desktop secara manual belum diuji.

Setiap pemeriksaan mengukur batas atas header 14px dari app-main, jarak panel sidebar ke konten 24px ketika sidebar desktop tampil, satu bell, posisi bell dalam header, dan scrollWidth yang tidak melebihi viewport. Semua kombinasi lulus. HTML setiap halaman pertama kali berasal dari login QA role yang bersangkutan. Variasi zoom berikutnya memakai ulang respons HTML dalam harness, dan dirender kembali oleh Chrome. Request notification feed tetap berjalan.

Akun sintetis menggunakan permission dari ketiga role aktual yang dibaca dari database aktif, dengan akun dan penyalinan role dibuat hanya pada MariaDB QA fifo_clone_final_5a8b48058a. Pengujian role terlarang menggunakan HTTP GET dan mengharapkan 403. Tidak diperlukan migration.

Pest penuh lulus 85 tests dan 1.154 assertions. Build Vite berhasil. Laravel Pint dan git diff --check lulus. Build masih memberi peringatan usia data Browserslist.

## Bukti

- [Super Admin](storage/app/private/fifo-retest/layout-browser-Super-Admin.json)
- [Manager Operasional](storage/app/private/fifo-retest/layout-browser-Manager-Operasional.json)
- [Direktur Utama](storage/app/private/fifo-retest/layout-browser-Direktur-Utama.json)

Screenshot setiap route yang diizinkan pada desktop 100% dan dashboard pada pembesaran mobile tersedia di storage/app/private/fifo-retest dengan prefix layout-. Beberapa screenshot diperiksa langsung untuk memastikan posisi header dan keterbacaan pada desktop serta mobile.

## Berkas view

- resources/views/barang/create.blade.php
- resources/views/barang/edit.blade.php
- resources/views/barang/index.blade.php
- resources/views/barang-keluar/create.blade.php
- resources/views/barang-keluar/edit.blade.php
- resources/views/barang-keluar/index.blade.php
- resources/views/barang-masuk/create.blade.php
- resources/views/barang-masuk/edit.blade.php
- resources/views/barang-masuk/index.blade.php
- resources/views/dashboard.blade.php
- resources/views/laporan/barang-keluar.blade.php
- resources/views/laporan/barang-masuk.blade.php
- resources/views/laporan/index.blade.php
- resources/views/laporan/stock.blade.php
- resources/views/notifications/index.blade.php
- resources/views/persediaan/index.blade.php
- resources/views/profile/edit.blade.php
- resources/views/roles/create.blade.php
- resources/views/roles/edit.blade.php
- resources/views/roles/index.blade.php
- resources/views/suppliers/create.blade.php
- resources/views/suppliers/edit.blade.php
- resources/views/suppliers/index.blade.php
- resources/views/suppliers/show.blade.php
- resources/views/users/create.blade.php
- resources/views/users/edit.blade.php
- resources/views/users/index.blade.php

Perubahan warna sidebar dari task sebelumnya tetap ada pada working tree. Tidak ada perubahan sidebar tambahan dalam pekerjaan layout ini. Hasil pengujian berlaku untuk source lokal dan QA. Commit dan deployment belum dilakukan dalam task ini.
