<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Supplier;
use App\Support\FilterFlashGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplierController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        FilterFlashGuard::isolate($request, ['q', 'status'], ['deactivation_reason', 'reactivation_reason']);
        $search = trim((string) ($filters['q'] ?? ''));

        $suppliers = $this->supplierQuery($search, $filters)
            ->with([
                'deactivatedByUser:id,name',
                'reactivatedByUser:id,name',
            ])
            ->withExists(['barangMasuks'])
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'search' => $search,
            'filters' => $filters,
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
        $actorId = (int) $request->user()->getKey();

        DB::transaction(function () use ($validated, $actorId): void {
            $newId = filled($validated['id'] ?? null)
                ? trim((string) $validated['id'])
                : $this->generateSupplierId();

            $created = Supplier::query()->create([
                'id' => $newId,
                'name' => $validated['name'],
                'contact_name' => $validated['contact_name'],
                'address' => $validated['address'],
                'email' => mb_strtolower($validated['email']),
                'phone' => $validated['phone'],
                'is_active' => true,
            ]);

            $this->recordSupplierAuditTrail(
                'create_supplier',
                $created->id,
                null,
                $this->auditSnapshot($created),
                __('Penambahan master supplier baru'),
                $actorId
            );
        }, 3);

        return redirect()
            ->route('suppliers.index')
            ->with('success', __('Supplier berhasil ditambahkan.'));
    }

    public function show(Request $request, string $supplierId): View|JsonResponse
    {
        $supplier = Supplier::query()
            ->with([
                'deactivatedByUser:id,name',
                'reactivatedByUser:id,name',
                'auditTrails.user:id,name',
            ])
            ->withExists(['barangMasuks'])
            ->findOrFail($supplierId);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contact_name' => $supplier->contact_name,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'address' => $supplier->address,
                'is_active' => (bool) $supplier->is_active,
                'status_label' => $supplier->statusLabel(),
                'has_transactions' => (bool) $supplier->barang_masuks_exists,
                'deactivated_at' => $supplier->deactivated_at?->timezone(config('app.timezone'))->format('d-m-Y H:i'),
                'deactivated_by_name' => $supplier->deactivatedByUser?->name,
                'deactivation_reason' => $supplier->deactivation_reason,
                'reactivated_at' => $supplier->reactivated_at?->timezone(config('app.timezone'))->format('d-m-Y H:i'),
                'reactivated_by_name' => $supplier->reactivatedByUser?->name,
                'reactivation_reason' => $supplier->reactivation_reason,
                'audit_trails' => $supplier->auditTrails->take(8)->map(fn (InventoryAuditTrail $trail): array => [
                    'action' => $trail->actionLabel(),
                    'reason' => $trail->reason,
                    'user_name' => $trail->user?->name ?? 'Sistem',
                    'created_at' => $trail->created_at?->timezone(config('app.timezone'))->format('d-m-Y H:i'),
                ])->values()->all(),
            ]);
        }

        return view('suppliers.show', [
            'supplier' => $supplier,
        ]);
    }

    public function edit(string $supplierId): View
    {
        $supplier = $this->findSupplierOrFail($supplierId);

        return view('suppliers.edit', [
            'supplier' => $supplier,
            'hasTransactions' => $supplier->hasTransactionHistory(),
        ]);
    }

    public function update(Request $request, string $supplierId): RedirectResponse
    {
        $supplier = $this->findSupplierOrFail($supplierId);
        $validated = $this->validatePayload($request, true);
        $actorId = (int) $request->user()->getKey();

        if ($request->filled('id') && (string) $request->input('id') !== $supplierId && $supplier->hasTransactionHistory()) {
            throw ValidationException::withMessages([
                'id' => __('ID supplier yang sudah memiliki histori transaksi tidak dapat diubah.'),
            ]);
        }

        if ($request->has('is_active') || $request->has('status')) {
            throw ValidationException::withMessages([
                'status' => __('Perubahan status supplier hanya dapat dilakukan melalui tombol Nonaktifkan atau Aktifkan Kembali.'),
            ]);
        }

        DB::transaction(function () use ($supplierId, $validated, $actorId): void {
            $supplier = $this->lockSupplierRow($supplierId);
            $before = $this->auditSnapshot($supplier);

            $supplier->update([
                'name' => $validated['name'],
                'contact_name' => $validated['contact_name'],
                'address' => $validated['address'],
                'email' => mb_strtolower($validated['email']),
                'phone' => $validated['phone'],
            ]);

            $reason = trim((string) ($validated['edit_reason'] ?? ''));

            $this->recordSupplierAuditTrail(
                'update_supplier',
                $supplier->id,
                $before,
                $this->auditSnapshot($supplier->fresh()),
                $reason !== '' ? $reason : __('Pembaruan data master supplier'),
                $actorId
            );
        }, 3);

        return redirect()
            ->route('suppliers.index')
            ->with('success', __('Supplier berhasil diperbarui.'));
    }

    public function destroy(Request $request, string $supplierId): RedirectResponse|JsonResponse
    {
        $actorId = (int) $request->user()->getKey();
        $failureReason = null;

        DB::transaction(function () use ($supplierId, $actorId, &$failureReason): void {
            $supplier = $this->lockSupplierRow($supplierId);

            if (BarangMasuk::query()->where('supplier_id', $supplier->id)->exists()) {
                $failureReason = __('Supplier tidak dapat dihapus karena memiliki riwayat transaksi.');

                return;
            }

            $before = $this->auditSnapshot($supplier);

            $this->recordSupplierAuditTrail(
                'delete_supplier',
                $supplier->id,
                $before,
                null,
                __('Penghapusan permanen master supplier tanpa transaksi'),
                $actorId
            );

            $supplier->delete();
        }, 3);

        if ($failureReason !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $failureReason, 'errors' => ['supplier_id' => [$failureReason]]], 422);
            }

            return redirect()
                ->route('suppliers.index')
                ->with('warning', $failureReason);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Supplier berhasil dihapus.')]);
        }

        return redirect()
            ->route('suppliers.index')
            ->with('success', __('Supplier berhasil dihapus.'));
    }

    public function deactivate(Request $request, string $supplierId): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'deactivation_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'deactivation_reason.required' => 'Alasan penonaktifan supplier wajib diisi.',
            'deactivation_reason.min' => 'Alasan penonaktifan minimal 3 karakter.',
            'deactivation_reason.max' => 'Alasan penonaktifan maksimal 500 karakter.',
        ]);

        $actorId = (int) $request->user()->getKey();
        $warningMessage = null;

        DB::transaction(function () use ($supplierId, $validated, $actorId, &$warningMessage): void {
            $supplier = $this->lockSupplierRow($supplierId);

            if (! $supplier->is_active) {
                $warningMessage = __('Supplier sudah berstatus nonaktif.');

                return;
            }

            $before = $this->auditSnapshot($supplier);
            $reason = trim($validated['deactivation_reason']);

            $supplier->update([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivated_by' => $actorId,
                'deactivation_reason' => $reason,
            ]);

            $this->recordSupplierAuditTrail(
                'deactivate_supplier',
                $supplier->id,
                $before,
                $this->auditSnapshot($supplier->fresh()),
                $reason,
                $actorId
            );
        }, 3);

        if ($warningMessage !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $warningMessage, 'errors' => ['deactivation_reason' => [$warningMessage]]], 422);
            }

            return redirect()
                ->route('suppliers.index')
                ->with('warning', $warningMessage);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Supplier berhasil dinonaktifkan.')]);
        }

        return redirect()
            ->route('suppliers.index')
            ->with('success', __('Supplier berhasil dinonaktifkan.'));
    }

    public function activate(Request $request, string $supplierId): RedirectResponse|JsonResponse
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

        DB::transaction(function () use ($supplierId, $validated, $actorId, &$warningMessage): void {
            $supplier = $this->lockSupplierRow($supplierId);

            if ($supplier->is_active) {
                $warningMessage = __('Supplier sudah berstatus aktif.');

                return;
            }

            $before = $this->auditSnapshot($supplier);
            $reason = trim($validated['reactivation_reason']);

            $supplier->update([
                'is_active' => true,
                'reactivated_at' => now(),
                'reactivated_by' => $actorId,
                'reactivation_reason' => $reason,
            ]);

            $this->recordSupplierAuditTrail(
                'activate_supplier',
                $supplier->id,
                $before,
                $this->auditSnapshot($supplier->fresh()),
                $reason,
                $actorId
            );
        }, 3);

        if ($warningMessage !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $warningMessage, 'errors' => ['reactivation_reason' => [$warningMessage]]], 422);
            }

            return redirect()
                ->route('suppliers.index')
                ->with('warning', $warningMessage);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Supplier berhasil diaktifkan kembali.')]);
        }

        return redirect()
            ->route('suppliers.index')
            ->with('success', __('Supplier berhasil diaktifkan kembali.'));
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $search = trim((string) ($filters['q'] ?? ''));

        $suppliers = $this->supplierQuery($search, $filters)
            ->orderBy('id')
            ->get();

        $rows = $suppliers->map(function (Supplier $supplier): array {
            return [
                $supplier->name,
                $supplier->id,
                $supplier->contact_name,
                $supplier->email,
                $supplier->address,
                $supplier->phone,
                $supplier->statusLabel(),
            ];
        })->all();

        $columnStyles = [
            ['width' => '18%', 'align' => 'left'],
            ['width' => '10%', 'align' => 'left'],
            ['width' => '13%', 'align' => 'left'],
            ['width' => '17%', 'align' => 'left'],
            ['width' => '17%', 'align' => 'left'],
            ['width' => '12%', 'align' => 'left'],
            ['width' => '9%', 'align' => 'center'],
        ];

        return $this->streamPdfDownload(
            'Laporan Data Supplier',
            'suppliers',
            ['Nama Supplier', 'ID Supplier', 'Nama Kontak', 'Email', 'Alamat', 'No. Telepon', 'Status'],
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
        ]);
    }

    private function supplierQuery(string $search, array $filters = [])
    {
        return Supplier::query()
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? '') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            });
    }

    private function lockSupplierRow(string $supplierId): Supplier
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('suppliers')->where('id', $supplierId)->update(['id' => $supplierId]);
        }

        return Supplier::query()->whereKey($supplierId)->lockForUpdate()->firstOrFail();
    }

    private function auditSnapshot(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'contact_name' => $supplier->contact_name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'is_active' => (bool) $supplier->is_active,
        ];
    }

    private function recordSupplierAuditTrail(
        string $action,
        string $supplierId,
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
            'transaction_type' => 'supplier',
            'transaction_id' => 0,
            'transaction_code' => $supplierId,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'reason' => $reason,
            'user_id' => $actorId,
            'stock_delta' => 0,
            'value_delta' => '0.00',
            'created_at' => now(),
        ]);
    }

    private function generateSupplierId(): string
    {
        $latestNumber = (int) Supplier::query()
            ->pluck('id')
            ->map(fn (mixed $id): int => $this->extractNumber((string) $id))
            ->max();

        return 'SUP-'.str_pad((string) ($latestNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    private function findSupplierOrFail(string $supplierId): Supplier
    {
        return Supplier::query()->findOrFail($supplierId);
    }

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'contact_name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],
        ];

        if ($isUpdate) {
            $rules['edit_reason'] = ['nullable', 'string', 'max:500'];
        } else {
            $rules['id'] = ['nullable', 'string', 'max:30', 'unique:suppliers,id'];
        }

        return $request->validate($rules, [
            'id.unique' => 'ID supplier sudah digunakan. Gunakan ID supplier yang unik.',
            'name.required' => 'Nama supplier wajib diisi.',
            'contact_name.required' => 'Nama kontak supplier wajib diisi.',
            'address.required' => 'Alamat supplier wajib diisi.',
            'email.required' => 'Email supplier wajib diisi.',
            'email.email' => 'Format email supplier tidak valid.',
            'phone.required' => 'No. Telepon supplier wajib diisi.',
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
