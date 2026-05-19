<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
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
            'entry' => new BarangKeluar(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'items' => $this->itemOptions(),
            'generatedCode' => $this->generateKodeBarangKeluar(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $this->ensureStockIsSufficient(
            (string) $validated['barang_id'],
            (int) $validated['jumlah_keluar']
        );
        $computed = $this->computedValues($validated);

        $payload = [
            'kode_barang_keluar' => $this->generateKodeBarangKeluar(),
            'pengguna_id' => (int) $validated['pengguna_id'],
            'barang_id' => $validated['barang_id'],
            'jumlah_keluar' => (int) $validated['jumlah_keluar'],
            'tanggal_keluar' => $validated['tanggal_keluar'],
            'hpp' => $computed['hpp'],
            'total_hpp' => $computed['total_hpp'],
        ];

        if ($request->hasFile('bukti_keluar')) {
            $payload['bukti_keluar_path'] = $request->file('bukti_keluar')->store('bukti-keluar', 'public');
        }

        BarangKeluar::query()->create($payload);

        return redirect()
            ->route('barang-keluar.index')
            ->with('status', __('Data barang keluar berhasil ditambahkan.'));
    }

    public function edit(BarangKeluar $barangKeluar): View
    {
        return view('barang-keluar.edit', [
            'entry' => $barangKeluar,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'items' => $this->itemOptions(),
            'generatedCode' => $barangKeluar->kode_barang_keluar,
        ]);
    }

    public function update(Request $request, BarangKeluar $barangKeluar): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $this->ensureStockIsSufficient(
            (string) $validated['barang_id'],
            (int) $validated['jumlah_keluar'],
            (int) $barangKeluar->id
        );
        $computed = $this->computedValues($validated);

        $payload = [
            'pengguna_id' => (int) $validated['pengguna_id'],
            'barang_id' => $validated['barang_id'],
            'jumlah_keluar' => (int) $validated['jumlah_keluar'],
            'tanggal_keluar' => $validated['tanggal_keluar'],
            'hpp' => $computed['hpp'],
            'total_hpp' => $computed['total_hpp'],
        ];

        if ($request->hasFile('bukti_keluar')) {
            if (filled($barangKeluar->bukti_keluar_path) && Storage::disk('public')->exists($barangKeluar->bukti_keluar_path)) {
                Storage::disk('public')->delete($barangKeluar->bukti_keluar_path);
            }

            $payload['bukti_keluar_path'] = $request->file('bukti_keluar')->store('bukti-keluar', 'public');
        }

        $barangKeluar->update($payload);

        return redirect()
            ->route('barang-keluar.index')
            ->with('status', __('Data barang keluar berhasil diperbarui.'));
    }

    public function destroy(BarangKeluar $barangKeluar): RedirectResponse
    {
        if (filled($barangKeluar->bukti_keluar_path) && Storage::disk('public')->exists($barangKeluar->bukti_keluar_path)) {
            Storage::disk('public')->delete($barangKeluar->bukti_keluar_path);
        }

        $barangKeluar->delete();

        return redirect()
            ->route('barang-keluar.index')
            ->with('status', __('Data barang keluar berhasil dihapus.'));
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
                $entry->kode_barang_keluar,
                $entry->pengguna?->name ?? '-',
                $barangNames->get($entry->barang_id, $entry->barang_id),
                number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
                optional($entry->tanggal_keluar)->translatedFormat('d M Y') ?? '-',
                'Rp ' . number_format((float) $entry->hpp, 0, ',', '.'),
                'Rp ' . number_format((float) $entry->total_hpp, 0, ',', '.'),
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
                'HPP',
                'Total HPP',
            ],
            $rows,
            'landscape'
        );
    }

    private function barangKeluarQuery(string $search)
    {
        return BarangKeluar::query()
            ->with('pengguna:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_keluar', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('jumlah_keluar', 'like', "%{$search}%")
                        ->orWhereHas('pengguna', function ($userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'pengguna_id' => ['required', 'exists:users,id'],
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'jumlah_keluar' => ['required', 'integer', 'min:1'],
            'tanggal_keluar' => ['required', 'date'],
            'bukti_keluar' => ['nullable', 'image', 'max:2048'],
        ]);
    }

    private function computedValues(array $validated): array
    {
        $hpp = $this->resolveItemHpp((string) $validated['barang_id']);
        $jumlahKeluar = (int) $validated['jumlah_keluar'];

        return [
            'hpp' => $hpp,
            'total_hpp' => $hpp * $jumlahKeluar,
        ];
    }

    private function itemOptions(): array
    {
        $latestHppSubquery = BarangMasuk::query()
            ->select('hpp')
            ->whereColumn('barang_id', 'barangs.id')
            ->orderByDesc('tanggal_masuk')
            ->orderByDesc('id')
            ->limit(1);

        return Barang::query()
            ->select(['id', 'name', 'price'])
            ->selectSub($latestHppSubquery, 'latest_hpp')
            ->orderBy('name')
            ->get()
            ->map(fn (Barang $barang): array => [
                'id' => $barang->id,
                'name' => $barang->name,
                'hpp' => (float) ($barang->latest_hpp ?? $barang->price),
            ])
            ->values()
            ->all();
    }

    private function resolveItemHpp(string $barangId): float
    {
        $latestHpp = BarangMasuk::query()
            ->where('barang_id', $barangId)
            ->orderByDesc('tanggal_masuk')
            ->orderByDesc('id')
            ->value('hpp');

        if ($latestHpp !== null) {
            return (float) $latestHpp;
        }

        return (float) Barang::query()
            ->where('id', $barangId)
            ->value('price');
    }

    private function ensureStockIsSufficient(string $barangId, int $requestedQuantity, ?int $ignoreBarangKeluarId = null): void
    {
        $incomingQuantity = (int) BarangMasuk::query()
            ->where('barang_id', $barangId)
            ->sum('jumlah_barang');

        $outgoingQuery = BarangKeluar::query()
            ->where('barang_id', $barangId);

        if ($ignoreBarangKeluarId !== null) {
            $outgoingQuery->where('id', '!=', $ignoreBarangKeluarId);
        }

        $outgoingQuantity = (int) $outgoingQuery->sum('jumlah_keluar');
        $availableQuantity = $incomingQuantity - $outgoingQuantity;

        if ($requestedQuantity <= $availableQuantity) {
            return;
        }

        throw ValidationException::withMessages([
            'jumlah_keluar' => __('Jumlah barang keluar melebihi stok tersedia. Stok saat ini: :stock', [
                'stock' => number_format(max($availableQuantity, 0), 0, ',', '.'),
            ]),
        ]);
    }

    private function generateKodeBarangKeluar(): string
    {
        $latestCode = (string) BarangKeluar::query()->latest('id')->value('kode_barang_keluar');
        $latestNumber = 0;

        if (preg_match('/^BK-(\d+)$/', $latestCode, $matches) === 1) {
            $latestNumber = (int) $matches[1];
        }

        return 'BK-' . str_pad((string) ($latestNumber + 1), 4, '0', STR_PAD_LEFT);
    }
}
