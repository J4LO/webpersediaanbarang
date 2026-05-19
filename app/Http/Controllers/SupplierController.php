<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SupplierController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $suppliers = $this->supplierQuery($search)
            ->orderBy('id')
            ->paginate(8)
            ->withQueryString();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('suppliers.create', [
            'generatedId' => $this->generateSupplierId(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $payload = [
            'id' => $this->generateSupplierId(),
            'name' => $validated['name'],
            'contact_name' => $validated['contact_name'],
            'address' => $validated['address'],
            'email' => mb_strtolower($validated['email']),
            'phone' => $validated['phone'],
        ];

        Supplier::query()->create($payload);

        return redirect()
            ->route('suppliers.index')
            ->with('status', __('Supplier berhasil ditambahkan.'));
    }

    public function show(string $supplierId): View
    {
        return view('suppliers.show', [
            'supplier' => $this->findSupplierOrFail($supplierId),
        ]);
    }

    public function edit(string $supplierId): View
    {
        return view('suppliers.edit', [
            'supplier' => $this->findSupplierOrFail($supplierId),
        ]);
    }

    public function update(Request $request, string $supplierId): RedirectResponse
    {
        $supplier = $this->findSupplierOrFail($supplierId);
        $validated = $this->validatePayload($request);

        $supplier->update([
            'name' => $validated['name'],
            'contact_name' => $validated['contact_name'],
            'address' => $validated['address'],
            'email' => mb_strtolower($validated['email']),
            'phone' => $validated['phone'],
        ]);

        return redirect()
            ->route('suppliers.index')
            ->with('status', __('Supplier berhasil diperbarui.'));
    }

    public function destroy(string $supplierId): RedirectResponse
    {
        $supplier = $this->findSupplierOrFail($supplierId);

        if (BarangMasuk::query()->where('supplier_id', $supplier->id)->exists()) {
            return redirect()
                ->route('suppliers.index')
                ->with('status', __('Supplier tidak dapat dihapus karena sudah digunakan pada transaksi barang masuk.'));
        }

        $supplier->delete();

        return redirect()
            ->route('suppliers.index')
            ->with('status', __('Supplier berhasil dihapus.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $suppliers = $this->supplierQuery($search)
            ->orderBy('id')
            ->get();

        $rows = $suppliers->map(function (Supplier $supplier): array {
            return [
                $supplier->id,
                $supplier->name,
                $supplier->contact_name,
                $supplier->email,
                $supplier->phone,
                $supplier->address,
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Supplier',
            'suppliers',
            ['ID Supplier', 'Nama Supplier', 'Nama Kontak', 'Email', 'No Telepon', 'Alamat'],
            $rows,
            'landscape'
        );
    }

    private function supplierQuery(string $search)
    {
        return Supplier::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            });
    }

    private function generateSupplierId(): string
    {
        $latestNumber = (int) Supplier::query()
            ->pluck('id')
            ->map(fn (mixed $id): int => $this->extractNumber((string) $id))
            ->max();

        return 'SUP-' . str_pad((string) ($latestNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    private function findSupplierOrFail(string $supplierId): Supplier
    {
        return Supplier::query()->findOrFail($supplierId);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'contact_name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],
        ]);
    }

    private function extractNumber(string $id): int
    {
        if (preg_match('/^SUP-(\d+)$/', $id, $matches) !== 1) {
            return 0;
        }

        return (int) $matches[1];
    }
}
