<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Services\FifoInventoryService;
use App\Services\InventoryPostingRequest;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BarangKeluarController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = $this->barangKeluarQuery($search)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('barang-keluar.index', [
            'entries' => $entries,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('barang-keluar.create', [
            'entry' => new BarangKeluar,
            'keyedPosting' => InventoryPostingRequest::available(),
            'items' => $this->itemOptions(),
            'generatedCode' => __('Otomatis saat disimpan'),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'tanggal_keluar' => ['required', 'string'],
            'jumlah_keluar' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ], [
            'barang_id.required' => 'Pilih barang terlebih dahulu.',
            'barang_id.exists' => 'Barang tidak tersedia.',
            'tanggal_keluar.required' => 'Tanggal keluar wajib diisi.',
            'jumlah_keluar.required' => 'Jumlah keluar wajib diisi.',
            'jumlah_keluar.integer' => 'Jumlah keluar harus berupa bilangan bulat.',
            'jumlah_keluar.min' => 'Jumlah keluar minimal 1 unit.',
            'jumlah_keluar.max' => 'Jumlah keluar melebihi batas yang didukung.',
        ]);
        $plan = app(FifoInventoryService::class)->previewIssue($payload);

        return response()->json([
            'available' => $plan['available'],
            'quantity' => $plan['quantity'],
            'unit_hpp' => InventoryDisplay::rupiah($plan['hpp']),
            'total_hpp' => InventoryDisplay::rupiah($plan['total_hpp']),
            'allocations' => array_map(fn (array $allocation): array => [
                'batch_code' => $allocation['batch']->displayCode(),
                'date' => InventoryDisplay::date($allocation['batch']->tanggal_masuk),
                'quantity' => $allocation['quantity'],
                'unit_cost' => InventoryDisplay::rupiah($allocation['unit_cost']),
                'subtotal' => InventoryDisplay::rupiah($allocation['total_cost']),
            ], $plan['allocations']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        $payload['pengguna_id'] = $request->user()->getKey();
        $file = $request->file('bukti_keluar');
        unset($payload['bukti_keluar']);
        if ($file) {
            $payload['attachment_digest'] = hash_file('sha256', $file->getRealPath());
        }
        $path = $request->hasFile('bukti_keluar')
            ? $request->file('bukti_keluar')->store('bukti-keluar', 'public') : null;
        $payload['bukti_keluar_path'] = $path;
        try {
            $entry = app(FifoInventoryService::class)->issue($payload);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($path !== null && $entry->bukti_keluar_path !== $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()
            ->route('barang-keluar.index')
            ->header('X-Transaction-Code', $entry->displayCode())
            ->with('status', __('Data barang keluar berhasil ditambahkan.'));
    }

    public function edit(BarangKeluar $barangKeluar): RedirectResponse
    {
        return redirect()->route('barang-keluar.index')->with('status', __('Transaksi terposting tidak dapat diedit. Gunakan pembatalan dan transaksi pengganti.'));
    }

    public function update(Request $request, BarangKeluar $barangKeluar): RedirectResponse
    {
        throw ValidationException::withMessages([
            'barang_id' => 'Transaksi terposting tidak dapat diedit. Batalkan lalu buat transaksi pengganti.',
        ]);
    }

    public function destroy(BarangKeluar $barangKeluar): RedirectResponse
    {
        app(FifoInventoryService::class)->reverse($barangKeluar, (int) auth()->id());

        return redirect()->route('barang-keluar.index')->with('status', __('Transaksi dibatalkan; riwayat dipertahankan.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $entries = $this->barangKeluarQuery($search)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->get();

        $barangNames = Barang::query()->pluck('name', 'id');

        $rows = $entries->map(function (BarangKeluar $entry) use ($barangNames): array {
            return [
                $entry->displayCode(),
                $entry->pengguna?->name ?? '-',
                $barangNames->get($entry->barang_id, $entry->barang_id),
                number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
                InventoryDisplay::date($entry->tanggal_keluar).($entry->reversed_at ? ' (Dibatalkan)' : ''),
                InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar),
                InventoryDisplay::rupiah($entry->total_hpp),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Barang Keluar',
            'barang_keluar',
            [
                'Kode',
                'Pengguna',
                'Nama Barang',
                'Jumlah Keluar',
                'Tanggal Keluar',
                'HPP per Unit',
                'Total HPP',
            ],
            $rows,
            'landscape'
        );
    }

    private function barangKeluarQuery(string $search)
    {
        return BarangKeluar::query()
            ->with(['pengguna:id,name', 'barang:id,name', 'alokasis.barangMasuk:id,kode_barang_masuk,tanggal_masuk'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_keluar', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('jumlah_keluar', 'like', "%{$search}%")
                        ->when(InventoryDate::tryParse($search), fn ($dates, $day) => $dates->orWhere('tanggal_keluar', $day->format('Y-m-d')))
                        ->when(preg_match('/^BK-(\d{1,19})$/i', $search, $matches) === 1, function ($idQuery) use ($matches): void {
                            $idQuery->orWhere('id', ltrim($matches[1], '0') ?: '0');
                        })
                        ->orWhereHas('barang', function ($itemQuery) use ($search): void {
                            $itemQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('pengguna', function ($userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function validatePayload(Request $request): array
    {
        $field = 'tanggal_keluar';
        $payload = $request->validate([
            'idempotency_key' => [InventoryPostingRequest::available() ? 'required' : 'nullable', 'uuid'],
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'jumlah_keluar' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'tanggal_keluar' => ['required', 'string'],
            'bukti_keluar' => ['required', 'image', 'max:2048'],
        ], [
            'bukti_keluar.required' => 'Bukti barang keluar wajib diunggah.',
            'bukti_keluar.image' => 'Bukti barang keluar harus berupa gambar.',
            'bukti_keluar.max' => 'Ukuran bukti barang keluar maksimal 2 MB.',
        ]);
        $payload[$field] = InventoryDate::parse($payload[$field], $field)->format('Y-m-d');

        return $payload;
    }

    private function itemOptions(): array
    {
        return Barang::orderBy('name')->get(['id', 'name'])->toArray();
    }
}
