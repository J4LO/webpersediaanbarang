# Laporan Perbaikan Error 403 Forbidden dan Penyempurnaan Preview Bukti Transaksi

Tanggal: 21 Desember 2026  
Proyek: `webpersediaanbarang` (Sistem Informasi Persediaan Barang Metode FIFO)  
Status Keseluruhan: **PASS** (119 test Pest / 1.927 assertions lulus 100%, aset Vite dibangun ulang, verifikasi modal/preview browser desktop & mobile berhasil dengan `0` JS exceptions)

---

## 1. Penyebab Aktual Error 403 Forbidden

Dari audit langsung terhadap konfigurasi filesystem (`config/filesystems.php`), routing Laravel (`php artisan route:list`), struktur direktori `public/`, file `.htaccess`, ACL Windows, dan database `persediaanbarang_fifo`, ditemukan dua faktor utama yang saling berkaitan:

1. **Laravel 11 otomatis mendaftarkan route bertanda tangan `storage.local`**:
   Pada [config/filesystems.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/config/filesystems.php), konfigurasi disk `local` menyertakan `'serve' => true`. Konfigurasi bawaan Laravel 11 tersebut secara otomatis mendaftarkan route `GET /storage/{path}` (`name: storage.local`) yang mengarah ke penangan `ServeFile` milik Laravel untuk `storage/app/private`, yang **mewajibkan signature URL kriptografis (`hasValidSignature()`)** — bila tidak memiliki signature valid, endpoint tersebut langsung mengembalikan **HTTP `403 Forbidden`**.
2. **Tidak adanya `public/storage` link sementara view memakai `asset('storage/...')`**:
   File bukti `bukti-masuk/...` dan `bukti-keluar/...` disimpan di disk `public` (`storage/app/public/`), namun di direktori `public/` tidak terdapat symbolic link/junction `public/storage` (verifikasi `Get-ChildItem public` maupun `Test-Path public\storage` menunjukkan tidak ada link). Akibatnya, saat pengguna mengklik tautan `asset('storage/' . $entry->bukti_masuk_path)` (`target="_blank"`), request jatuh ke Laravel Front Controller (`public/index.php`), mengenai route `storage.local` (`/storage/{path}`) tanpa tanda tangan URL, dan menghasilkan **HTTP `403 Forbidden`** (terverifikasi langsung lewat `Http\Kernel::handle(Request::create('/storage/bukti-masuk/...')) -> STATUS=403`).

---

## 2. Daftar File yang Diubah dan Ditambahkan

### File Baru
- [ServesTransactionEvidence.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/Concerns/ServesTransactionEvidence.php) (trait terpusat untuk validasi akses, path traversal, keberadaan file, MIME inspection, dan inline response)
- [evidence-preview-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/evidence-preview-modal.blade.php) (modal preview gambar reusable dengan loading state, error state, tombol Escape/Tutup, dan header hijau tua-emas)
- [transaction-evidence-field.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/components/transaction-evidence-field.blade.php) (komponen upload file bukti reusable dengan pratinjau file baru + tombol batal, thumbnail existing, tombol `Lihat Bukti`, dan fallback pesan terstandar)
- [TransactionEvidencePreviewTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/TransactionEvidencePreviewTest.php) (suite pengujian otomatis akses terautentikasi, upload MIME/ukuran, retain/replace/rollback, path traversal, dan role permission)

### File yang Diubah
- [routes/web.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/routes/web.php) (menambah route `barang-masuk.bukti` & `barang-keluar.bukti` di bawah middleware `auth`)
- [BarangMasukController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangMasukController.php) (method `showEvidence` + validasi `file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|dimensions:min_width=1,min_height=1|max:2048`)
- [BarangKeluarController.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/app/Http/Controllers/BarangKeluarController.php) (method `showEvidence` + validasi konten/MIME/ukuran/dimensi yang konsisten)
- [barang-masuk/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/index.blade.php), [create.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/create.blade.php), [edit.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/edit.blade.php) (memakai `<x-evidence-preview-modal />`)
- [barang-keluar/index.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/index.blade.php), [create.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/create.blade.php), [edit.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/edit.blade.php) (memakai `<x-evidence-preview-modal />`)
- [barang-masuk/partials/form.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/partials/form.blade.php) & [detail-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-masuk/partials/detail-modal.blade.php)
- [barang-keluar/partials/form.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/partials/form.blade.php) & [detail-modal.blade.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/resources/views/barang-keluar/partials/detail-modal.blade.php)

---

## 3. Penjelasan Solusi yang Diterapkan

1. **Route Preview Terautentikasi Tanpa Paparan Storage Publik**:
   - Menambahkan endpoint `GET /barang-masuk/{barangMasuk}/bukti` (`barang-masuk.bukti`) dan `GET /barang-keluar/{barangKeluar}/bukti` (`barang-keluar.bukti`) yang dilindungi middleware `auth` serta verifikasi izin modul di controller (`$user->hasPermission($feature, 'read') || $user->hasPermission($feature, 'update')`).
   - Tidak membuka symlink `public/storage` ke publik maupun melemahkan middleware/policy keamanan. Akses langsung `/storage/...` tanpa signature tetap menghasilkan `403`.
2. **Keamanan Path, MIME, dan Kebersihan Penanganan Error (`ServesTransactionEvidence`)**:
   - Normalisasi path, penolakan byte nol (`\0`) & traversal (`..`), pengecekan prefix folder (`bukti-masuk/...` vs `bukti-keluar/...`), validasi `realpath()` agar selalu di dalam root disk `public`, serta inspeksi `finfo` (`image/jpeg`, `image/png`, `image/webp`) dengan header `Content-Disposition: inline` dan `X-Content-Type-Options: nosniff`.
   - Jika path DB kosong: HTTP `404` dengan pesan `"Belum ada bukti transaksi."`; jika file fisik tidak ada di disk: HTTP `404` dengan pesan `"File bukti transaksi tidak ditemukan."`; tanpa membocorkan absolute filesystem path.
3. **Penyempurnaan UI Form Edit, Pratinjau File Baru, dan Modal Preview**:
   - Form edit menampilkan kartu rapi dengan thumbnail existing, nama file tanpa pemotongan/pecah baris berlebih, tombol **`Lihat Bukti`** berikon mata (`x-lucide-eye`), serta catatan bahwa bukti lama dipertahankan bila tidak diganti.
   - Memilih file pengganti menampilkan kotak **`Preview File Baru`** berisi thumbnail instan, nama file, ukuran file terbaca, tombol `Lihat Preview`, dan `Batalkan File Baru`. Membatalkan edit tetap mempertahankan file & path existing.
   - Mengklik `Lihat Bukti` membuka modal `<x-evidence-preview-modal />` langsung di halaman tanpa tab baru dan tanpa reload (nilai draft pada form tetap utuh), menampilkan judul (`Bukti Barang Masuk` / `Bukti Barang Keluar`), kode transaksi (`BM-000005` / `BK-000002`), state loading spinner, state error terinformatif jika gagal/hilang, gambar dengan `object-contain` yang responsif terhadap viewport, tombol `Tutup`, serta dukungan tombol keyboard `Escape`.
4. **Kebijakan File Lama & Audit Trail**:
   - Mengedit tanpa mengunggah file baru menjaga `bukti_*_path` tetap menunjuk ke file lama. Mengunggah file pengganti menyimpan file baru bernama unik dan **tetap mempertahankan file bukti sebelumnya** di disk untuk histori audit trail. Jika transaksi/validasi gagal, file temp baru dihapus atomik tanpa merusak referensi database lama.

---

## 4–7. Screenshot Aktual Verifikasi

Diambil langsung pada browser headless Edge CDP (`1440x960` desktop dan `390x844` mobile check) terhadap server demo SQLite terisolasi (`http://127.0.0.1:8013`, `0` uncaught JS exceptions):

4. **Form Edit Barang Masuk (Thumbnail `naturalWidth: 1600` & draft terjaga)**:  
   [edit-bukti-masuk.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/edit-bukti-masuk.png)
5. **Form Edit Barang Keluar (Thumbnail `naturalWidth: 1600` & preview FIFO)**:  
   [edit-bukti-keluar.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/edit-bukti-keluar.png)
6. **Modal Preview Bukti Barang Masuk (`BM-000005`, tanpa tab baru, tanpa 403)**:  
   [modal-preview-bukti-masuk.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/modal-preview-bukti-masuk.png)
7. **Modal Preview Bukti Barang Keluar (`BK-000002`, mobile responsive `imgW: 324` di `390x844`)**:  
   [modal-preview-bukti-keluar.png](file:///C:/Users/rizal/.gemini/antigravity/brain/fe82dd42-457d-493d-9d61-52da89e69743/screenshots/modal-preview-bukti-keluar.png)

---

## 8. Hasil Pengujian Upload dan Akses File

Terverifikasi melalui [TransactionEvidencePreviewTest.php](file:///c:/Users/rizal/Downloads/icpmrcy/webpersediaanbarang/tests/Feature/TransactionEvidencePreviewTest.php):
- Request preview bukti oleh pengguna berwenang mengembalikan **HTTP `200`**, `Content-Type` asli (`image/png`, `image/jpeg`), `Content-Disposition: inline`, dan `X-Content-Type-Options: nosniff`.
- Edit tanpa mengganti file menjaga path & file existing utuh; edit dengan mengganti file mengupdate path DB, melayani gambar baru, dan tetap menyimpan file lama pada disk; kegagalan transaksi/validasi menghapus file upload baru tanpa meninggalkan orphan.
- Kondisi tanpa bukti di DB mengembalikan `404` + pesan `"Belum ada bukti transaksi."`; DB memiliki path tetapi file fisik hilang mengembalikan `404` + pesan `"File bukti transaksi tidak ditemukan."`.
- Percobaan path traversal (`../../.env`), file teks yang diganti ekstensi menjadi `.jpg` (spoofed MIME), dan upload > 2 MB seluruhnya ditolak backend (`403` / `422` validation error).

---

## 9. Hasil Pengujian Permission

- Keempat role bawaan dengan hak baca modul transaksi (`Super Admin`, `Admin Gudang`, `Petugas Gudang`, `Viewer`) berhasil mengakses endpoint preview `barang-masuk.bukti` dan `barang-keluar.bukti` dengan HTTP `200`.
- Role dengan akses terbatas (`Incoming Only Role` hanya punya `barang_masuk.read`) ditolak dengan **HTTP `403 Forbidden`** saat mengakses `barang-keluar.bukti`.
- Pengguna tamu (belum login) diarahkan ke halaman login pada route `*.bukti` dan tetap mendapat `403 Forbidden` pada route `/storage/...`.

---

## 10. Hasil Regression Test

Dijalankan penuh setelah seluruh perubahan kode selesai melalui `php -d extension=pdo_sqlite vendor/bin/pest`:
- **Hasil Akhir**: **`119 passed (1.927 assertions), 0 failed`** (`19.53s`).
- Seluruh fitur inti FIFO (`FifoInventoryTest`, `FifoPreviewTest`, `FifoRemediationTest`), edit/koreksi/pembatalan (`TransactionEditAndReversalTest`), laporan & PDF status (`ReportStatusUiTest`, `ReportFiltersTest`), permission (`RolePermissionTest`), autentikasi, serta preview bukti berjalan konsisten tanpa perubahan saldo stok, nilai HPP, maupun algoritma FIFO.
