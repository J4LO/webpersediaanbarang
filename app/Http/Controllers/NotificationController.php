<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Services\InventoryNotificationService;
use App\Services\InventorySettingService;
use App\Support\FilterFlashGuard;
use App\Support\InventoryDisplay;
use App\Support\InventoryTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public const CATEGORY_OPTIONS = [
        'out_of_stock' => 'Persediaan Habis',
        'low_stock' => 'Persediaan Menipis',
        'aging_stock' => 'Persediaan Lama',
        'transaction_cancelled' => 'Transaksi Dibatalkan',
        'legacy' => 'Riwayat Aktivitas Lama',
    ];

    public function feed(Request $request): JsonResponse
    {
        FilterFlashGuard::preservePendingRedirectFlash($request);

        $user = $request->user();

        $actionableUnread = $this->applyActionableScope($user->unreadNotifications())->count();
        $rawNotifications = $this->applyActionableScope($user->notifications())
            ->latest()
            ->limit(10)
            ->get();
        $preloadedItems = $this->preloadItems($rawNotifications);
        $notifications = $rawNotifications->map(
            fn (DatabaseNotification $n): array => $this->presentSummary($n, $user, $preloadedItems)
        );

        return response()->json([
            'unread' => $actionableUnread,
            'notifications' => $notifications,
        ]);
    }

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:all,unread,read'],
            'type' => ['nullable', 'in:all,out_of_stock,low_stock,aging_stock,transaction_cancelled,legacy'],
        ]);
        FilterFlashGuard::isolate($request, ['status', 'type']);

        $user = $request->user();
        $status = (string) ($validated['status'] ?? 'all');
        $type = (string) ($validated['type'] ?? '');
        if ($type === 'all') {
            $type = '';
        }

        $query = $user->notifications()->latest();

        if ($type === 'legacy') {
            $query->whereIn('data->type', ['stock_in', 'stock_out']);
        } elseif ($type !== '') {
            $query->where('data->type', $type);
        } else {
            $this->applyActionableScope($query);
        }

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query->paginate(10)->withQueryString();
        $collection = $notifications->getCollection();
        $preloadedItems = $this->preloadItems($collection);
        $notifications->setCollection(
            $collection->map(fn (DatabaseNotification $n): array => $this->presentSummary($n, $user, $preloadedItems) + ['model' => $n])
        );

        $unreadCount = $this->applyActionableScope($user->unreadNotifications())->count();

        return view('notifications.index', [
            'notifications' => $notifications,
            'status' => $status,
            'selectedType' => $type,
            'unreadCount' => $unreadCount,
            'categories' => self::CATEGORY_OPTIONS,
        ]);
    }

    public function show(Request $request, DatabaseNotification $notification): JsonResponse
    {
        $user = $request->user();
        $this->authorizeNotification($user, $notification);

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->json([
            'unread' => $this->applyActionableScope($user->unreadNotifications())->count(),
            'notification' => $this->presentDetail($notification->fresh() ?? $notification, $user),
        ]);
    }

    public function read(Request $request, DatabaseNotification $notification): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeNotification($user, $notification);
        $notification->markAsRead();

        $detail = $this->presentDetail($notification->fresh() ?? $notification, $user);

        if (! $request->expectsJson()) {
            $url = $detail['action_url'] ?? route('notifications.index');

            return redirect()->to($url);
        }

        return response()->json([
            'unread' => $this->applyActionableScope($user->unreadNotifications())->count(),
            'url' => $detail['action_url'],
            'notification' => $detail,
        ]);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        if (! $request->expectsJson()) {
            return redirect()
                ->back()
                ->with('success', __('Semua notifikasi telah ditandai dibaca.'));
        }

        return response()->json([
            'unread' => 0,
            'message' => __('Semua notifikasi telah ditandai dibaca.'),
        ]);
    }

    private function authorizeNotification(User $user, DatabaseNotification $notification): void
    {
        abort_unless(
            $notification->notifiable_id === $user->getKey()
            && $notification->notifiable_type === $user::class,
            403
        );
    }

    private function applyActionableScope(Builder|MorphMany $query): Builder|MorphMany
    {
        return $query->where(function ($inner): void {
            $inner->whereNull('data->type')
                ->orWhereNotIn('data->type', ['stock_in', 'stock_out']);
        });
    }

    private function preloadItems(\Illuminate\Support\Collection $notifications): \Illuminate\Support\Collection
    {
        $barangIds = $notifications
            ->map(fn (DatabaseNotification $n) => is_array($n->data) ? ($n->data['barang_id'] ?? null) : null)
            ->filter()
            ->unique()
            ->values();

        $txItems = collect();
        foreach ($notifications as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            if (empty($data['barang_id']) && ! empty($data['dedupe_key']) && preg_match('/^transaction:(stock_in|stock_out):(\d+)$/', (string) $data['dedupe_key'], $m) === 1) {
                $tx = $m[1] === 'stock_in'
                    ? BarangMasuk::query()->with('barang:id,name,unit,minimum_stock,is_active')->find((int) $m[2])
                    : BarangKeluar::query()->with('barang:id,name,unit,minimum_stock,is_active')->find((int) $m[2]);
                if ($tx?->barang) {
                    $txItems->put($notification->id, $tx->barang);
                }
            }
        }

        $byBarangId = $barangIds->isEmpty()
            ? collect()
            : Barang::query()->whereIn('id', $barangIds->all())->get(['id', 'name', 'unit', 'minimum_stock', 'is_active'])->keyBy('id');

        return $byBarangId->merge($txItems);
    }

    private function presentSummary(DatabaseNotification $notification, User $viewer, ?\Illuminate\Support\Collection $preloadedItems = null): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $type = (string) ($data['type'] ?? 'info');
        $meta = $this->categoryMeta($type);
        $barangId = $data['barang_id'] ?? null;
        $item = ($preloadedItems?->get($notification->id))
            ?? ($barangId && $preloadedItems ? $preloadedItems->get($barangId) : ($barangId ? Barang::query()->find($barangId, ['id', 'name', 'unit', 'minimum_stock', 'is_active']) : null));
        $rawUnit = $item?->unit ?? ($data['unit'] ?? null);
        $message = InventoryDisplay::normalizeQuantityUnitsInText((string) ($data['message'] ?? ''), $rawUnit);

        return [
            'id' => $notification->id,
            'type' => $type,
            'category_label' => $meta['label'],
            'priority' => $meta['priority'],
            'title' => (string) ($data['title'] ?? $meta['label']),
            'message' => $message,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_human' => InventoryTime::relativeHuman($notification->created_at),
            'created_datetime' => InventoryTime::businessDateTime($notification->created_at),
            'action_url' => $this->resolveSafeActionUrl($data, $type, $viewer),
            'action_label' => $this->resolveActionLabel($type),
        ];
    }

    private function presentDetail(DatabaseNotification $notification, User $viewer): array
    {
        $summary = $this->presentSummary($notification, $viewer);
        $data = is_array($notification->data) ? $notification->data : [];
        $type = $summary['type'];
        $detail = [];

        if ($type === 'aging_stock') {
            $barangId = $data['barang_id'] ?? null;
            $batchId = $data['batch_id'] ?? null;
            $batch = $batchId ? BarangMasuk::query()->with('barang:id,name,unit,is_active')->find($batchId) : null;
            $item = $batch?->barang ?? ($barangId ? Barang::query()->find($barangId) : null);
            $rawUnit = $item?->unit ?? ($data['unit'] ?? 'unit');
            $unitLabel = InventoryDisplay::unitLabel($rawUnit);

            $liveBatchQty = $batch && $batch->reversed_at === null ? (int) $batch->remaining_quantity : 0;
            $liveItemStock = $barangId
                ? (int) BarangMasuk::query()->where('barang_id', $barangId)->whereNull('reversed_at')->sum('remaining_quantity')
                : null;
            $liveAge = $batch ? app(InventoryNotificationService::class)->batchAgeDays($batch) : ($data['age_days'] ?? null);
            $thresholdDays = InventorySettingService::agingDays();
            $agingEnabled = InventorySettingService::agingEnabled();

            $episodeOpen = false;
            if (! empty($data['episode_id']) && Schema::hasTable('inventory_stock_episodes')) {
                $episodeOpen = DB::table('inventory_stock_episodes')
                    ->where('id', $data['episode_id'])
                    ->whereNull('closed_at')
                    ->exists();
            }

            if ($batch === null || $batch->reversed_at !== null || $liveBatchQty <= 0) {
                $stockCondition = 'safe';
                $stockConditionLabel = 'Batch Habis';
                $adviceText = 'Batch persediaan lama telah habis atau diselesaikan.';
                $adviceTone = 'safe';
            } elseif (! ($item?->is_active ?? true)) {
                $stockCondition = 'neutral';
                $stockConditionLabel = 'Nonaktif';
                $adviceText = 'Master barang saat ini berstatus nonaktif.';
                $adviceTone = 'neutral';
            } elseif (! $agingEnabled || ($liveAge !== null && (int) $liveAge < $thresholdDays)) {
                $stockCondition = 'safe';
                $stockConditionLabel = 'Aman';
                $adviceText = 'Kondisi peringatan persediaan lama sudah tidak berlaku.';
                $adviceTone = 'safe';
            } else {
                $stockCondition = 'aging';
                $stockConditionLabel = 'Perlu Prioritas';
                $adviceText = 'Prioritaskan pengeluaran batch persediaan lama sesuai urutan FIFO.';
                $adviceTone = 'warning';
            }

            $alertQty = isset($data['remaining_at_alert']) ? (int) $data['remaining_at_alert'] : null;
            $displayAge = $liveAge ?? ($data['age_days'] ?? null);

            $detail = [
                'barang_id' => $barangId ?? '-',
                'barang_name' => $item?->name ?? ($data['barang_name'] ?? '-'),
                'unit' => $unitLabel,
                'kode_barang_masuk' => $data['kode_barang_masuk'] ?? ($batch?->displayCode() ?? '-'),
                'tanggal_masuk' => $batch?->tanggal_masuk
                    ? InventoryDisplay::date($batch->tanggal_masuk)
                    : (! empty($data['tanggal_masuk']) ? (\App\Support\InventoryDate::tryParse((string) $data['tanggal_masuk'])?->format('d-m-Y') ?? '-') : '-'),
                'remaining_at_alert' => $alertQty,
                'remaining_at_alert_label' => $alertQty !== null ? InventoryDisplay::quantity($alertQty, $data['unit'] ?? $rawUnit) : null,
                'show_alert_history' => $alertQty !== null && $alertQty !== $liveBatchQty,
                'current_remaining_stock' => $liveBatchQty,
                'current_remaining_label' => InventoryDisplay::quantity($liveBatchQty, $rawUnit),
                'current_item_stock' => $liveItemStock,
                'age_days' => $data['age_days'] ?? $liveAge,
                'current_age_days' => $liveAge,
                'age_days_label' => $displayAge !== null ? "{$displayAge} hari" : '-',
                'threshold_days' => $data['threshold_days'] ?? $thresholdDays,
                'stock_condition' => $stockCondition,
                'stock_condition_label' => $stockConditionLabel,
                'advice_text' => $adviceText,
                'advice_tone' => $adviceTone,
                'episode_status' => $episodeOpen ? 'Aktif (Masih Berlangsung)' : 'Selesai',
                'is_episode_active' => $episodeOpen,
                'transaction_url' => ($viewer->hasPermission('barang_masuk', 'read') && ! empty($data['kode_barang_masuk']))
                    ? route('barang-masuk.index', ['q' => $data['kode_barang_masuk']])
                    : null,
            ];
        } elseif (in_array($type, ['low_stock', 'out_of_stock'], true)) {
            $barangId = $data['barang_id'] ?? null;
            $item = $barangId ? Barang::query()->find($barangId) : null;
            $rawUnit = $item?->unit ?? ($data['unit'] ?? 'unit');
            $unitLabel = InventoryDisplay::unitLabel($rawUnit);
            $liveStock = $barangId
                ? (int) BarangMasuk::query()->where('barang_id', $barangId)->whereNull('reversed_at')->sum('remaining_quantity')
                : null;
            $minStock = $item !== null ? (int) $item->minimum_stock : (isset($data['minimum_stock']) ? (int) $data['minimum_stock'] : 0);

            $episodeOpen = false;
            if (! empty($data['episode_id']) && Schema::hasTable('inventory_stock_episodes')) {
                $episodeOpen = DB::table('inventory_stock_episodes')
                    ->where('id', $data['episode_id'])
                    ->whereNull('closed_at')
                    ->exists();
            }

            if ($liveStock !== null && $liveStock <= 0) {
                $stockCondition = 'empty';
                $stockConditionLabel = 'Habis';
                $adviceText = 'Segera lakukan penambahan stok agar barang kembali tersedia.';
                $adviceTone = 'danger';
            } elseif ($liveStock !== null && $minStock > 0 && $liveStock <= $minStock) {
                $stockCondition = 'low';
                $stockConditionLabel = 'Menipis';
                $adviceText = 'Stok telah mencapai batas minimum. Segera lakukan penambahan persediaan.';
                $adviceTone = 'warning';
            } elseif ($liveStock !== null) {
                $stockCondition = 'safe';
                $stockConditionLabel = 'Aman';
                $adviceText = 'Persediaan telah kembali aman.';
                $adviceTone = 'safe';
            } else {
                $stockCondition = 'neutral';
                $stockConditionLabel = 'Tercatat';
                $adviceText = $summary['message'];
                $adviceTone = 'neutral';
            }

            $alertStock = isset($data['stock_at_alert']) ? (int) $data['stock_at_alert'] : null;

            $detail = [
                'barang_id' => $barangId ?? '-',
                'barang_name' => $item?->name ?? ($data['barang_name'] ?? '-'),
                'unit' => $unitLabel,
                'stock_at_alert' => $alertStock,
                'stock_at_alert_label' => $alertStock !== null ? InventoryDisplay::quantity($alertStock, $data['unit'] ?? $rawUnit) : null,
                'show_alert_history' => $alertStock !== null && $liveStock !== null && $alertStock !== $liveStock,
                'current_item_stock' => $liveStock,
                'stock_label' => InventoryDisplay::quantity($liveStock, $rawUnit),
                'minimum_stock' => $minStock,
                'minimum_stock_label' => InventoryDisplay::quantity($minStock, $rawUnit),
                'stock_condition' => $stockCondition,
                'stock_condition_label' => $stockConditionLabel,
                'advice_text' => $adviceText,
                'advice_tone' => $adviceTone,
                'episode_status' => $episodeOpen ? 'Aktif (Masih Berlangsung)' : 'Selesai',
                'is_episode_active' => $episodeOpen,
                'transaction_url' => ($viewer->hasPermission('barang_masuk', 'read') && ! empty($data['kode_barang_masuk']))
                    ? route('barang-masuk.index', ['q' => $data['kode_barang_masuk']])
                    : null,
            ];
        } elseif (in_array($type, ['transaction_cancelled', 'stock_in', 'stock_out'], true)) {
            $direction = (string) ($data['direction'] ?? ($type === 'stock_out' ? 'keluar' : 'masuk'));
            $permission = $direction === 'masuk' ? 'barang_masuk' : 'barang_keluar';
            $canSeeTx = $viewer->hasPermission($permission, 'read');

            $txId = $data['transaction_id'] ?? null;
            if (! $txId && ! empty($data['dedupe_key']) && preg_match('/^transaction:(stock_in|stock_out):(\d+)$/', (string) $data['dedupe_key'], $m) === 1) {
                $txId = (int) $m[2];
            }

            $liveTx = $txId
                ? ($direction === 'masuk' ? BarangMasuk::with('barang:id,name,unit')->find($txId) : BarangKeluar::with('barang:id,name,unit')->find($txId))
                : null;
            $txCode = $liveTx ? $liveTx->displayCode() : (string) ($data['transaction_code'] ?? '-');
            $barangId = $liveTx?->barang_id ?? ($data['barang_id'] ?? null);
            $item = $liveTx?->barang ?? ($barangId ? Barang::query()->find($barangId, ['id', 'name', 'unit']) : null);
            $rawUnit = $item?->unit ?? ($data['unit'] ?? 'unit');
            $quantity = $data['quantity'] ?? ($liveTx ? ($direction === 'masuk' ? (int) $liveTx->jumlah_barang : (int) $liveTx->jumlah_keluar) : null);

            if ($liveTx) {
                if ($liveTx->reversed_at !== null) {
                    $txStatusLabel = ($liveTx instanceof BarangKeluar && $liveTx->replaced_by_id !== null) ? 'Dikoreksi' : 'Dibatalkan';
                    $txStatusTone = $txStatusLabel === 'Dikoreksi' ? 'warning' : 'danger';
                } else {
                    $txStatusLabel = 'Aktif';
                    $txStatusTone = 'safe';
                }
            } elseif ($type === 'transaction_cancelled') {
                $txStatusLabel = 'Dibatalkan';
                $txStatusTone = 'danger';
            } else {
                $txStatusLabel = 'Tercatat';
                $txStatusTone = 'neutral';
            }

            if ($canSeeTx && $txCode !== '-' && $txCode !== '') {
                $summary['action_url'] = route($direction === 'masuk' ? 'barang-masuk.index' : 'barang-keluar.index', ['q' => $txCode]);
            }

            $detail = [
                'direction' => $direction,
                'direction_label' => $direction === 'masuk' ? 'Barang Masuk' : 'Barang Keluar',
                'quantity_label_title' => $direction === 'masuk'
                    ? ($txStatusLabel === 'Dibatalkan' ? 'Jumlah Dibatalkan' : 'Jumlah Masuk')
                    : ($txStatusLabel === 'Dibatalkan' ? 'Jumlah Dibatalkan' : 'Jumlah Keluar'),
                'transaction_code' => $txCode,
                'barang_id' => $barangId ?? '-',
                'barang_name' => $item?->name ?? ($data['barang_name'] ?? '-'),
                'quantity' => $quantity,
                'quantity_display' => InventoryDisplay::quantity($quantity, $rawUnit),
                'unit' => InventoryDisplay::unitLabel($rawUnit),
                'tx_status_label' => $txStatusLabel,
                'tx_status_tone' => $txStatusTone,
                'tx_tone' => $direction === 'masuk' ? 'in' : 'out',
                'cancelled_by' => $canSeeTx ? ($data['cancelled_by'] ?? ($liveTx?->reversedByUser?->name ?? null)) : null,
                'cancel_reason' => $canSeeTx ? ($data['cancel_reason'] ?? ($liveTx?->cancel_reason ?? null)) : null,
            ];
        }

        return $summary + ['detail' => $detail];
    }

    private function resolveSafeActionUrl(array $data, string $type, User $viewer): ?string
    {
        if (in_array($type, ['low_stock', 'out_of_stock', 'aging_stock'], true)) {
            if (! $viewer->hasPermission('data_persediaan', 'read')) {
                return null;
            }
            $barangId = (string) ($data['barang_id'] ?? '');

            return $barangId !== '' ? route('persediaan.index', ['q' => $barangId]) : route('persediaan.index');
        }

        if (in_array($type, ['transaction_cancelled', 'stock_in', 'stock_out'], true)) {
            $direction = (string) ($data['direction'] ?? ($type === 'stock_out' ? 'keluar' : 'masuk'));
            $permission = $direction === 'masuk' ? 'barang_masuk' : 'barang_keluar';
            if (! $viewer->hasPermission($permission, 'read')) {
                return null;
            }
            $code = (string) ($data['transaction_code'] ?? '');
            $routeName = $direction === 'masuk' ? 'barang-masuk.index' : 'barang-keluar.index';

            return $code !== '' ? route($routeName, ['q' => $code]) : route($routeName);
        }

        return null;
    }

    private function resolveActionLabel(string $type): ?string
    {
        return match ($type) {
            'low_stock', 'out_of_stock', 'aging_stock' => 'Lihat Persediaan',
            'transaction_cancelled', 'stock_in', 'stock_out' => 'Lihat Transaksi',
            default => null,
        };
    }

    private function categoryMeta(string $type): array
    {
        return match ($type) {
            'out_of_stock' => ['label' => 'Persediaan Habis', 'priority' => 'Tinggi'],
            'low_stock' => ['label' => 'Persediaan Menipis', 'priority' => 'Tinggi'],
            'aging_stock' => ['label' => 'Persediaan Lama', 'priority' => 'Sedang'],
            'transaction_cancelled' => ['label' => 'Transaksi Dibatalkan', 'priority' => 'Sedang'],
            'stock_in' => ['label' => 'Barang Masuk (Arsip)', 'priority' => 'Rendah'],
            'stock_out' => ['label' => 'Barang Keluar (Arsip)', 'priority' => 'Rendah'],
            default => ['label' => 'Informasi', 'priority' => 'Rendah'],
        };
    }
}
