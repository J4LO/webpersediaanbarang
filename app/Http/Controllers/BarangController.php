<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangKeluarAlokasi;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Services\InventoryStockEpisodes;
use App\Support\FilterFlashGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BarangController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        FilterFlashGuard::isolate($request, ['q', 'status', 'category'], ['deactivation_reason', 'reactivation_reason']);
        $search = trim((string) ($filters['q'] ?? ''));

        $items = $this->barangQuery($search, $filters)
            ->with([
                'deactivatedByUser:id,name',
                'reactivatedByUser:id,name',
                'auditTrails.user:id,name',
            ])
            ->withExists(['barangMasuks', 'barangKeluars'])
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $itemIds = $items->getCollection()->pluck('id')->values()->all();

        $stocksByItem = $itemIds === []
            ? []
            : BarangMasuk::query()
                ->whereIn('barang_id', $itemIds)
                ->whereNull('reversed_at')
                ->selectRaw('barang_id, COALESCE(SUM(remaining_quantity), 0) as total_stock')
                ->groupBy('barang_id')
                ->pluck('total_stock', 'barang_id')
                ->map(fn (mixed $qty): int => (int) $qty)
                ->all();

        $episodesByItem = ($itemIds !== [] && DB::getSchemaBuilder()->hasTable('inventory_stock_episodes'))
            ? DB::table('inventory_stock_episodes')
                ->whereIn('barang_id', $itemIds)
                ->distinct()
                ->pluck('barang_id')
                ->flip()
                ->all()
            : [];

        $categories = Barang::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('barang.index', [
            'items' => $items,
            'search' => $search,
            'filters' => $filters,
            'categories' => $categories,
            'stocksByItem' => $stocksByItem,
            'episodesByItem' => $episodesByItem,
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
        $actorId = (int) $request->user()->getKey();

        DB::transaction(function () use ($validated, $actorId): void {
            $newId = filled($validated['id'] ?? null)
                ? trim((string) $validated['id'])
                : $this->generateBarangId();

            $created = Barang::query()->create([
                'id' => $newId,
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'price' => (float) $validated['price'],
                'minimum_stock' => (int) ($validated['minimum_stock'] ?? 5),
                'is_active' => true,
            ]);

            $this->recordItemAuditTrail(
                'create_item',
                $created->id,
                null,
                $this->auditSnapshot($created),
                __('Penambahan master barang baru'),
                $actorId
            );
        }, 3);

        return redirect()
            ->route('barang.index')
            ->with('success', __('Barang berhasil ditambahkan.'));
    }

    public function edit(string $barangId): View
    {
        $item = $this->findItemOrFail($barangId);

        return view('barang.edit', [
            'item' => $item,
            'hasTransactions' => $item->hasBlockingDependencies(),
        ]);
    }

    public function update(Request $request, string $barangId): RedirectResponse
    {
        $item = $this->findItemOrFail($barangId);
        $validated = $this->validatePayload($request, true);
        $actorId = (int) $request->user()->getKey();

        if ($request->filled('id') && (string) $request->input('id') !== $barangId && $item->hasBlockingDependencies()) {
            throw ValidationException::withMessages([
                'id' => __('ID barang yang sudah memiliki histori transaksi tidak dapat diubah.'),
            ]);
        }

        if ($request->has('is_active') || $request->has('status')) {
            throw ValidationException::withMessages([
                'status' => __('Perubahan status barang hanya dapat dilakukan melalui tombol Nonaktifkan atau Aktifkan Kembali.'),
            ]);
        }

        DB::transaction(function () use ($barangId, $validated, $actorId): void {
            $item = $this->lockItemRow($barangId);

            if ($item->hasBlockingDependencies() && strcasecmp(trim((string) $validated['unit']), trim((string) $item->unit)) !== 0) {
                throw ValidationException::withMessages([
                    'unit' => __('Satuan barang tidak dapat diubah karena barang sudah memiliki riwayat transaksi.'),
                ]);
            }

            $before = $this->auditSnapshot($item);

            $item->update([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'price' => (float) $validated['price'],
                'minimum_stock' => (int) ($validated['minimum_stock'] ?? $item->minimum_stock),
            ]);

            $after = $this->auditSnapshot($item->fresh());
            $reason = trim((string) ($validated['edit_reason'] ?? ''));

            $this->recordItemAuditTrail(
                'update_item',
                $item->id,
                $before,
                $after,
                $reason !== '' ? $reason : __('Pembaruan data master barang'),
                $actorId
            );

            if ($item->is_active && InventoryStockEpisodes::available()) {
                $episodes = app(InventoryStockEpisodes::class);
                $episodes->record($item);
                DB::afterCommit(fn () => $episodes->deliver($barangId));
            }
        }, 3);

        return redirect()
            ->route('barang.index')
            ->with('success', __('Barang berhasil diperbarui.'));
    }

    public function destroy(Request $request, string $barangId): RedirectResponse|JsonResponse
    {
        $actorId = (int) $request->user()->getKey();
        $failureReason = null;

        DB::transaction(function () use ($barangId, $actorId, &$failureReason): void {
            $item = $this->lockItemRow($barangId);

            if ($item->hasBlockingDependencies() || $this->liveStock($barangId) > 0) {
                $failureReason = __('Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi.');

                return;
            }

            $before = $this->auditSnapshot($item);
            $this->recordItemAuditTrail(
                'delete_item',
                $item->id,
                $before,
                null,
                __('Penghapusan permanen master barang tanpa transaksi'),
                $actorId
            );

            $item->delete();
        }, 3);

        if ($failureReason !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $failureReason, 'errors' => ['barang_id' => [$failureReason]]], 422);
            }

            return redirect()
                ->route('barang.index')
                ->with('warning', $failureReason);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Barang berhasil dihapus.')]);
        }

        return redirect()
            ->route('barang.index')
            ->with('success', __('Barang berhasil dihapus.'));
    }

    public function deactivate(Request $request, string $barangId): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'deactivation_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'deactivation_reason.required' => 'Alasan penonaktifan barang wajib diisi.',
            'deactivation_reason.min' => 'Alasan penonaktifan minimal 3 karakter.',
            'deactivation_reason.max' => 'Alasan penonaktifan maksimal 500 karakter.',
        ]);

        $actorId = (int) $request->user()->getKey();
        $warningMessage = null;

        DB::transaction(function () use ($barangId, $validated, $actorId, &$warningMessage): void {
            $item = $this->lockItemRow($barangId);

            if (! $item->is_active) {
                $warningMessage = __('Barang sudah berstatus nonaktif.');

                return;
            }

            $stock = $this->liveStock($barangId);
            if ($stock > 0) {
                $warningMessage = __('Barang tidak dapat dinonaktifkan karena masih memiliki stok sebanyak :stock unit.', [
                    'stock' => number_format($stock, 0, ',', '.'),
                ]);

                return;
            }

            if (BarangMasuk::where('barang_id', $barangId)->whereNull('remaining_quantity')->exists()
                || BarangKeluar::where('barang_id', $barangId)->whereNull('fifo_processed_at')->exists()) {
                $warningMessage = __('Barang tidak dapat dinonaktifkan karena masih terdapat transaksi yang belum direkonsiliasi FIFO.');

                return;
            }

            $before = $this->auditSnapshot($item);

            $item->update([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivated_by' => $actorId,
                'deactivation_reason' => trim($validated['deactivation_reason']),
            ]);

            if (DB::getSchemaBuilder()->hasTable('inventory_stock_episodes')) {
                DB::table('inventory_stock_episodes')
                    ->where('barang_id', $barangId)
                    ->whereNull('closed_at')
                    ->update(['closed_at' => now()]);
            }

            $this->recordItemAuditTrail(
                'deactivate_item',
                $item->id,
                $before,
                $this->auditSnapshot($item->fresh()),
                trim($validated['deactivation_reason']),
                $actorId
            );
        }, 3);

        if ($warningMessage !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $warningMessage, 'errors' => ['deactivation_reason' => [$warningMessage]]], 422);
            }

            return redirect()
                ->route('barang.index')
                ->with('warning', $warningMessage);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Barang berhasil dinonaktifkan.')]);
        }

        return redirect()
            ->route('barang.index')
            ->with('success', __('Barang berhasil dinonaktifkan.'));
    }

    public function activate(Request $request, string $barangId): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'reactivation_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reactivation_reason.required' => 'Alasan pengaktifan kembali wajib diisi.',
            'reactivation_reason.min' => 'Alasan pengaktifan minimal 3 karakter.',
            'reactivation_reason.max' => 'Alasan pengaktifan maksimal 500 karakter.',
        ]);

        $actorId = (int) $request->user()->getKey();
        $warningMessage = null;

        DB::transaction(function () use ($barangId, $validated, $actorId, &$warningMessage): void {
            $item = $this->lockItemRow($barangId);

            if ($item->is_active) {
                $warningMessage = __('Barang sudah berstatus aktif.');

                return;
            }

            $before = $this->auditSnapshot($item);

            $item->update([
                'is_active' => true,
                'reactivated_at' => now(),
                'reactivated_by' => $actorId,
                'reactivation_reason' => trim($validated['reactivation_reason']),
            ]);

            $this->recordItemAuditTrail(
                'activate_item',
                $item->id,
                $before,
                $this->auditSnapshot($item->fresh()),
                trim($validated['reactivation_reason']),
                $actorId
            );

            if (InventoryStockEpisodes::available()) {
                $episodes = app(InventoryStockEpisodes::class);
                $episodes->record($item->fresh());
                DB::afterCommit(function () use ($episodes, $barangId): void {
                    $episodes->deliver($barangId);
                    app(\App\Services\InventoryNotificationService::class)->agingBatches($barangId);
                });
            }
        }, 3);

        if ($warningMessage !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $warningMessage, 'errors' => ['reactivation_reason' => [$warningMessage]]], 422);
            }

            return redirect()
                ->route('barang.index')
                ->with('warning', $warningMessage);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Barang berhasil diaktifkan kembali.')]);
        }

        return redirect()
            ->route('barang.index')
            ->with('success', __('Barang berhasil diaktifkan kembali.'));
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $search = trim((string) ($filters['q'] ?? ''));

        $items = $this->barangQuery($search, $filters)
            ->orderBy('id')
            ->get();

        $rows = $items->map(function (Barang $item): array {
            return [
                $item->name,
                $item->id,
                $item->category,
                $item->unit,
                'Rp'.number_format((float) $item->price, 0, ',', '.'),
                number_format((int) $item->minimum_stock, 0, ',', '.'),
                $item->statusLabel(),
            ];
        })->all();

        $columnStyles = [
            ['width' => '24%', 'align' => 'left'],
            ['width' => '10%', 'align' => 'left'],
            ['width' => '18%', 'align' => 'left'],
            ['width' => '10%', 'align' => 'left'],
            ['width' => '13%', 'align' => 'right'],
            ['width' => '10%', 'align' => 'center'],
            ['width' => '11%', 'align' => 'center'],
        ];

        return $this->streamPdfDownload(
            'Laporan Data Barang',
            'barang',
            ['Nama Barang', 'ID Barang', 'Kategori Barang', 'Satuan', 'Harga Referensi', 'Stok Minimum', 'Status'],
            $rows,
            'landscape',
            $columnStyles
        );
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:all,active,inactive'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function barangQuery(string $search, array $filters = [])
    {
        return Barang::query()
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? '') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(filled($filters['category'] ?? null), fn ($query) => $query->where('category', $filters['category']))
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

    private function lockItemRow(string $barangId): Barang
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('barangs')->where('id', $barangId)->update(['id' => $barangId]);
        }

        return Barang::query()->whereKey($barangId)->lockForUpdate()->firstOrFail();
    }

    private function liveStock(string $barangId): int
    {
        return (int) BarangMasuk::query()
            ->where('barang_id', $barangId)
            ->whereNull('reversed_at')
            ->sum('remaining_quantity');
    }

    private function auditSnapshot(Barang $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'category' => $item->category,
            'unit' => $item->unit,
            'price' => (string) $item->price,
            'minimum_stock' => (int) $item->minimum_stock,
            'is_active' => (bool) $item->is_active,
        ];
    }

    private function recordItemAuditTrail(
        string $action,
        string $itemId,
        ?array $beforeData,
        ?array $afterData,
        string $reason,
        int $actorId
    ): void {
        if (! DB::getSchemaBuilder()->hasTable('inventory_audit_trails')) {
            return;
        }

        InventoryAuditTrail::create([
            'action' => $action,
            'transaction_type' => 'barang',
            'transaction_id' => 0,
            'transaction_code' => $itemId,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'reason' => $reason,
            'user_id' => $actorId,
            'stock_delta' => 0,
            'value_delta' => '0.00',
            'created_at' => now(),
        ]);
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

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'minimum_stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967295'],
        ];

        if ($isUpdate) {
            $rules['edit_reason'] = ['nullable', 'string', 'max:500'];
        } else {
            $rules['id'] = ['nullable', 'string', 'max:50', 'unique:barangs,id'];
        }

        return $request->validate($rules, [
            'id.unique' => 'ID barang sudah digunakan. Gunakan ID barang yang unik.',
            'name.required' => 'Nama barang wajib diisi.',
            'category.required' => 'Kategori barang wajib diisi.',
            'unit.required' => 'Satuan barang wajib diisi.',
            'price.required' => 'Harga referensi barang wajib diisi.',
            'price.numeric' => 'Harga referensi harus berupa angka.',
            'price.min' => 'Harga referensi tidak boleh bernilai negatif.',
            'minimum_stock.required' => 'Stok minimum wajib diisi.',
            'minimum_stock.integer' => 'Stok minimum harus berupa bilangan bulat.',
            'minimum_stock.min' => 'Stok minimum tidak boleh bernilai negatif.',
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
