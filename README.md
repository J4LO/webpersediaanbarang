# Sistem Informasi Persediaan Barang - CV Akurat Sukses Sejati

Aplikasi web manajemen persediaan barang berbasis **Laravel 11** untuk mengelola data master supplier dan barang, pencatatan transaksi barang masuk dan barang keluar dengan perhitungan stok serta HPP (metode FIFO), pengaturan hak akses berbasis peran (RBAC), hingga ekspor laporan PDF.

---

## Fitur Utama

- **Dashboard Analitik**
  - 6 kartu ringkasan (*Kategori Barang*, *Pengguna*, *Supplier*, *Total Barang Masuk*, *Total Barang Keluar*, *Total Persediaan Barang*) lengkap dengan grafik tren mini (*sparkline*).
  - Grafik **Top 5 Kategori Barang** (Donut Chart) dan **Barang yang Paling Banyak Keluar** (Horizontal Bar Chart) menggunakan **Chart.js**.
- **Manajemen Peran & Pengguna (RBAC)**
  - Pengaturan peran (*Super Admin*, *Admin Gudang*, *Petugas Gudang*, *Viewer*, atau peran kustom) dengan matriks izin `Create`, `Read`, `Update`, `Delete` per modul.
  - Pengelolaan data pengguna beserta status aktif/nonaktif.
- **Data Master**
  - CRUD **Data Supplier** (lengkap dengan halaman detail profil supplier) dan **Data Barang** (kategori, satuan, harga).
- **Transaksi & Persediaan**
  - Monitoring stok dan nilai HPP di **Data Persediaan**.
  - Pencatatan **Data Barang Masuk** dan **Data Barang Keluar** dengan validasi kecukupan stok, perhitungan HPP otomatis, dan unggah bukti transaksi (gambar).
- **Laporan & Ekspor PDF**
  - Ringkasan seluruh transaksi, laporan barang masuk, laporan barang keluar, dan laporan stok beserta fitur ekspor PDF (**DomPDF**).

---

## Teknologi yang Digunakan

- **Backend:** PHP `>= 8.2`, Laravel Framework `^11.31`, Laravel Breeze
- **Frontend:** Blade, Tailwind CSS, Alpine.js, Vite `^6.0`, Blade Lucide Icons (`mallardduck/blade-lucide-icons`)
- **Grafik & PDF:** Chart.js `^4.5`, `barryvdh/laravel-dompdf` `^3.1`
- **Database:** MySQL / MariaDB atau SQLite

---

## Prasyarat Sistem

Pastikan perangkat Anda sudah terpasang:
- **PHP >= 8.2** (dengan ekstensi standar Laravel + `pdo_mysql` untuk MySQL atau `pdo_sqlite` untuk SQLite)
- **Composer**
- **Node.js & npm**
- **MySQL / MariaDB** (misalnya melalui XAMPP / Laragon) atau **SQLite**

---

## Tata Cara Instalasi (Lokal)

1. **Clone repository**
   ```bash
   git clone https://github.com/J4LO/webpersediaanbarang.git
   cd webpersediaanbarang
   ```

2. **Install dependensi PHP dan JavaScript**
   ```bash
   composer install
   npm install
   ```

3. **Buat file environment (`.env`) dan generate application key**
   - Di Windows (PowerShell / CMD):
     ```powershell
     copy .env.example .env
     ```
   - Di Linux / macOS:
     ```bash
     cp .env.example .env
     ```
   - Lalu generate key aplikasi:
     ```bash
     php artisan key:generate
     ```

4. **Konfigurasi Database di `.env`**

   - **Menggunakan MySQL (contoh XAMPP):**
     Buat database kosong terlebih dahulu di MySQL/phpMyAdmin (misalnya `persediaanbarang`), lalu atur `.env`:
     ```env
     DB_CONNECTION=mysql
     DB_HOST=127.0.0.1
     DB_PORT=3306
     DB_DATABASE=persediaanbarang
     DB_USERNAME=root
     DB_PASSWORD=
     ```

   - **Menggunakan SQLite:**
     Pastikan ekstensi `pdo_sqlite` aktif di `php.ini`, buat file `database/database.sqlite` jika belum ada, dan gunakan konfigurasi default di `.env`:
     ```env
     DB_CONNECTION=sqlite
     # DB_HOST=127.0.0.1
     # DB_PORT=3306
     # DB_DATABASE=laravel
     # DB_USERNAME=root
     # DB_PASSWORD=
     ```

5. **Jalankan migrasi dan seeder akun awal**
   ```bash
   php artisan migrate
   php artisan db:seed --class=SuperAdminSeeder
   ```
   > Perintah `migrate` akan membuat seluruh tabel sekaligus mengisi peran bawaan (*Super Admin*, *Admin Gudang*, *Petugas Gudang*, *Viewer*), 12 data supplier awal, dan 12 data barang awal.
   > Disarankan menjalankan `--class=SuperAdminSeeder` agar hak akses modul *Laporan* pada peran bawaan tetap sesuai hasil migrasi.

6. **Buat symlink storage & build aset frontend**
   ```bash
   php artisan storage:link
   npm run build
   ```
   *(Untuk mode pengembangan dengan hot-reload CSS/JS, Anda dapat menjalankan `npm run dev` di terminal terpisah.)*

7. **Jalankan server aplikasi**
   ```bash
   php artisan serve
   ```
   Buka browser dan akses `http://127.0.0.1:8000`.

---

## Akun Login Awal

Setelah menjalankan `SuperAdminSeeder`, Anda dapat masuk menggunakan akun berikut:

- **Email:** `superadmin@example.com`
- **Password:** `password`

*(Segera ubah password melalui menu **Pengaturan** setelah login pertama kali.)*

---

## Menjalankan Pengujian (Opsional)

Suite pengujian memakai koneksi SQLite in-memory (konfigurasi di `phpunit.xml`), sehingga pastikan ekstensi PHP `pdo_sqlite` aktif sebelum menjalankan:

```bash
php artisan test
```
