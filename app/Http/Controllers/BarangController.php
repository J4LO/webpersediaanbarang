<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Services\InventoryStockEpisodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BarangController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $items = $this->barangQuery($search)
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('barang.index', [
            'items' => $items,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('barang.create', [
            'generatedId' => $this->generateBarangId(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $payload = [
            'id' => $this->generateBarangId(),
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'price' => (float) $validated['price'],
            'minimum_stock' => $validated['minimum_stock'] ?? 5,
        ];

        Barang::query()->create($payload);

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil ditambahkan.'));
    }

    public function edit(string $barangId): View
    {
        return view('barang.edit', [
            'item' => $this->findItemOrFail($barangId),
        ]);
    }

    public function update(Request $request, string $barangId): RedirectResponse
    {
        $item = $this->findItemOrFail($barangId);
        $validated = $this->validatePayload($request);

        DB::transaction(function () use ($barangId, $validated): void {
            $item = Barang::whereKey($barangId)->lockForUpdate()->firstOrFail();
            $item->update([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'price' => (float) $validated['price'],
                'minimum_stock' => $validated['minimum_stock'] ?? $item->minimum_stock,
            ]);
            if (InventoryStockEpisodes::available()) {
                $episodes = app(InventoryStockEpisodes::class);
                $episodes->record($item);
                DB::afterCommit(fn () => $episodes->deliver($barangId));
            }
        }, 3);

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil diperbarui.'));
    }

    public function destroy(string $barangId): RedirectResponse
    {
        $item = $this->findItemOrFail($barangId);

        $usedInMasuk = BarangMasuk::query()->where('barang_id', $barangId)->exists();
        $usedInKeluar = BarangKeluar::query()->where('barang_id', $barangId)->exists();

        if ($usedInMasuk || $usedInKeluar) {
            return redirect()
                ->route('barang.index')
                ->with('status', __('Barang tidak dapat dihapus karena sudah digunakan pada transaksi.'));
        }

        $item->delete();

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil dihapus.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $items = $this->barangQuery($search)
            ->orderBy('id')
            ->get();

        $rows = $items->map(function (Barang $item): array {
            return [
                $item->id,
                $item->name,
                $item->category,
                $item->unit,
                'Rp '.number_format((float) $item->price, 0, ',', '.'),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Barang',
            'barang',
            ['ID Barang', 'Nama Barang', 'Kategori', 'Satuan', 'Harga'],
            $rows,
            'landscape'
        );
    }

    private function barangQuery(string $search)
    {
        return Barang::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('unit', 'like', "%{$search}%");
                });
            });
    }

    private function generateBarangId(): string
    {
        $latestNumber = (int) Barang::query()
            ->pluck('id')
            ->map(fn (mixed $id): int => $this->extractNumber((string) $id))
            ->max();

        return 'BRG-'.str_pad((string) ($latestNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    private function findItemOrFail(string $barangId): Barang
    {
        return Barang::query()->findOrFail($barangId);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'minimum_stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967295'],
        ]);
    }

    private function extractNumber(string $id): int
    {
        if (preg_match('/^BRG-(\d+)$/', $id, $matches) !== 1) {
            return 0;
        }

        return (int) $matches[1];
    }
}
