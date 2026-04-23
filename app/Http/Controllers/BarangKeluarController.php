<?php

namespace App\Http\Controllers;

use App\Models\BarangKeluar;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BarangKeluarController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = BarangKeluar::query()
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
            })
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

    private function validatePayload(Request $request): array
    {
        $itemIds = collect($this->itemOptions())->pluck('id')->all();

        return $request->validate([
            'pengguna_id' => ['required', 'exists:users,id'],
            'barang_id' => ['required', 'string', Rule::in($itemIds)],
            'jumlah_keluar' => ['required', 'integer', 'min:1'],
            'tanggal_keluar' => ['required', 'date'],
            'bukti_keluar' => ['nullable', 'image', 'max:2048'],
        ]);
    }

    private function computedValues(array $validated): array
    {
        $item = collect($this->itemOptions())->firstWhere('id', $validated['barang_id']);
        $hpp = (float) data_get($item, 'hpp', 0);
        $jumlahKeluar = (int) $validated['jumlah_keluar'];

        return [
            'hpp' => $hpp,
            'total_hpp' => $hpp * $jumlahKeluar,
        ];
    }

    private function itemOptions(): array
    {
        return [
            ['id' => 'BRG-001', 'name' => 'Aki NS40', 'hpp' => 520000],
            ['id' => 'BRG-002', 'name' => 'Aki N70', 'hpp' => 810000],
            ['id' => 'BRG-003', 'name' => 'Oli Mesin 5W-30', 'hpp' => 118000],
            ['id' => 'BRG-004', 'name' => 'Filter Udara', 'hpp' => 62000],
            ['id' => 'BRG-005', 'name' => 'Kampas Rem Depan', 'hpp' => 132000],
            ['id' => 'BRG-006', 'name' => 'Coolant Radiator', 'hpp' => 54000],
            ['id' => 'BRG-007', 'name' => 'Busi Iridium', 'hpp' => 70000],
            ['id' => 'BRG-008', 'name' => 'Wiper Blade 18"', 'hpp' => 36000],
            ['id' => 'BRG-009', 'name' => 'Ban Dalam 14"', 'hpp' => 43000],
            ['id' => 'BRG-010', 'name' => 'Ban Luar 14"', 'hpp' => 290000],
            ['id' => 'BRG-011', 'name' => 'Lampu LED H4', 'hpp' => 102000],
            ['id' => 'BRG-012', 'name' => 'Kabel Jumper', 'hpp' => 165000],
        ];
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
