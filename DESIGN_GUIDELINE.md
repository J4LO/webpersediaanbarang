# Design Guideline (Laravel Inventory UI)

Dokumen ini menjadi acuan desain utama agar semua perubahan UI berikutnya konsisten.
Fokus utama: konsistensi spacing, padding, tipografi, komponen tabel, form, dan halaman CRUD.

## 1. Prinsip Utama

- Gunakan layout yang bersih, ringan, dan konsisten.
- Utamakan keterbacaan data (table/form) dibanding ornamen visual.
- Gunakan komponen berulang dengan class Tailwind yang sama.
- Hindari variasi style yang tidak perlu antar halaman sejenis.

## 2. Layout Global

- Wrapper aplikasi:
  - `body`: `font-sans antialiased`
  - background utama: `bg-[#f0f0ec]`
- Offset konten dari sidebar:
  - `lg:pl-[17.5rem]`
- Container halaman:
  - Halaman umum / form: `px-4 py-6 sm:px-6 lg:px-8`
  - Halaman list/tabel (`.table-page-shell`): `px-4 py-6 sm:px-6 lg:pl-1.5 lg:pr-4` (memanfaatkan ruang samping sidebar agar tabel tidak perlu di-scroll horizontal di desktop/laptop)
  - `mx-auto max-w-7xl`
  - `space-y-5` sebagai jarak vertikal antar section utama

## 3. Spacing & Padding Scale (Wajib Konsisten)

Gunakan ini sebagai default:

- `p-6`: default padding card dan form
- `px-6 py-5` atau `px-6 py-6`: toolbar/header area di atas tabel
- `px-2 py-3.5 first:pl-4 last:pr-4 xl:px-2.5 2xl:px-4`: padding cell tabel pada `.app-table` agar seluruh kolom muat di layar desktop/laptop tanpa scrollbar horizontal
- `px-4 py-3`: elemen compact (flash message kecil, pagination container)
- `gap-2`: jarak kecil antar tombol/icon (`gap-1.5` pada tombol aksi tabel `.app-table-actions`)
- `gap-3`: jarak antar elemen toolbar
- `gap-5`: jarak antar blok section/form
- `gap-x-6 gap-y-7`: grid input form (agar input tidak terlalu rapat)

Catatan:
- Untuk halaman list, gunakan class `.app-table` (didefinisikan di `resources/css/app.css`) agar spacing seluruh tabel konsisten dan proporsional.
- Jangan campur terlalu banyak variasi spacing dalam satu komponen.
- Khusus Data Barang Masuk/Keluar, tambahkan `.inventory-table` pada `.app-table`: padding cell `px-2.5 py-3.5`, header `whitespace-nowrap`, tombol aksi 32x32 px.
- Pada dua tabel transaksi tersebut, nomor/jumlah/aksi rata tengah, nominal rata kanan, dan identitas/nama/tanggal rata kiri. Lebar kolom mengikuti konten; scroll horizontal dibatasi pada wrapper tabel di layar kecil.

## 4. Tipografi

- Page title:
  - `text-2xl font-semibold tracking-tight text-slate-900`
- Title create/edit:
  - `text-3xl font-semibold tracking-tight text-slate-900`
- Description/subtitle:
  - `mt-1 text-sm text-slate-500`
- Label form:
  - `text-sm font-semibold text-slate-700`
- Text tabel normal:
  - `text-sm text-slate-700`
- Header tabel:
  - `text-xs font-semibold uppercase tracking-wide text-slate-500`

## 5. Warna, Border, Radius, Shadow

- Card putih:
  - `bg-white border border-slate-200 rounded-2xl shadow-sm`
- Toolbar tabel:
  - `border-b border-slate-200 bg-white`
- Hover row:
  - `hover:bg-slate-50/80`
- Border input:
  - `border-slate-300`
- Primary brand button:
  - background `#284034`, hover `#1f3329`
- Soft accent / active badge:
  - background `#e6ede8`, text `#284034`, gold accent `#d8a858`
- Success flash:
  - `bg-emerald-50 border-emerald-200 text-emerald-700`

## 6. Aturan Header Halaman CRUD (Penting)

Untuk halaman `Tambah` / `Edit`:

- Header harus **polos**.
- Tidak pakai icon dekoratif.
- Tidak pakai card/background khusus.
- Format:
  - Judul (`h1`) + deskripsi (`p`) saja.
- Tombol `Kembali` tetap boleh di atas.

## 7. Pattern Halaman List (Index)

Struktur baku:

1. Section judul halaman (title + subtitle).
2. Card tabel utama:
   - Toolbar atas (search, tambah, export).
   - Table responsive (`overflow-x-auto`).
   - Pagination bawah.

Toolbar:

- Search kiri:
  - input dengan icon search di kiri (`pl-9`)
- Action kanan:
  - tombol outline (`Tambah ... Baru`)
  - tombol primary (`Export`) boleh dummy/tampilan dulu

## 8. Pattern Tabel

- Wrapper:
  - `overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm`
- Table:
  - `.app-table` (`w-full text-xs xl:text-[13px]`) di dalam `<div class="overflow-x-auto">` sebagai fallback mobile
- Head:
  - `bg-slate-50 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500`
- Cell standar:
  - `px-2 py-3.5 align-middle first:pl-4 last:pr-4 xl:px-2.5 2xl:px-4` (otomatis dari `.app-table`)
  - Gunakan `whitespace-nowrap` pada kolom kode/nomor/tanggal/nominal/aksi dan `break-all` / `break-words` pada teks panjang (email/alamat) agar tabel tidak memicu scroll horizontal di desktop/laptop
- Kolom aksi:
  - `text-right`
  - wrapper `.app-table-actions` (`gap-1.5`)
  - tombol icon `.app-table-action-btn` (`h-7 w-7 xl:h-8 xl:w-8`) dengan border halus

## 9. Pattern Form (Create/Edit)

- Form card:
  - `rounded-2xl border border-slate-200 bg-white p-6 shadow-sm`
- Grid:
  - `grid gap-x-6 gap-y-7 md:grid-cols-2`
- Input/select:
  - `rounded-xl border-slate-300 text-sm shadow-sm`
  - focus: `focus:border-[#508064] focus:ring-[#508064]`
- Action bawah:
  - kanan: `Batal` (outline) + `Simpan/Update` (primary)

## 10. Pattern Pagination (Custom)

Pagination bawah table wajib ada:

- kiri: `Sebelumnya`
- tengah: current page badge
- kanan: `Selanjutnya`

Style:

- state aktif: border normal + hover halus
- state disabled: `bg-slate-50 text-slate-300`

## 11. Icon Guideline

- Selalu pakai `mallardduck/blade-lucide-icons`.
- Ukuran standar:
  - icon inline tombol kecil: `h-4 w-4`
  - icon aksi mini pagination: `h-3.5 w-3.5`
- Hindari SVG manual inline jika icon Lucide tersedia.

## 12. Checklist Sebelum Selesai

Sebelum submit perubahan UI:

1. Apakah spacing sudah mengikuti token di dokumen ini?
2. Apakah header create/edit sudah polos (tanpa card/icon)?
3. Apakah table memakai pattern toolbar + table + pagination?
4. Apakah tombol primary/outline konsisten?
5. Apakah icon pakai Lucide?
6. Jalankan validasi:
   - `php artisan test`
   - `npm run build`

## 13. Rule Tambahan Untuk Request Selanjutnya

Jika ada request desain baru:

- Default ke guideline ini.
- Jika user minta deviasi, dokumentasikan perubahan rule di file ini.
- Jangan ubah style global secara mendadak tanpa update guideline.

Riwayat perubahan rule:
- **Compact Table Layout (Opsi 1):** Container halaman tabel memakai `.table-page-shell` dan tabel memakai `.app-table` agar seluruh kolom tampil penuh tanpa horizontal scroll pada layar desktop/laptop standar.
