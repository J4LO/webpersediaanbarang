<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Models\Barang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangController extends Controller
{
    use ExportsCsv;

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

        $item->update([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'price' => (float) $validated['price'],
        ]);

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil diperbarui.'));
    }

    public function export(Request $request): StreamedResponse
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
                (float) $item->price,
            ];
        })->all();

        return $this->streamCsvDownload(
            'barang',
            ['ID Barang', 'Nama Barang', 'Kategori Barang', 'Satuan Barang', 'Harga Barang'],
            $rows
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

        return 'BRG-' . str_pad((string) ($latestNumber + 1), 3, '0', STR_PAD_LEFT);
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
