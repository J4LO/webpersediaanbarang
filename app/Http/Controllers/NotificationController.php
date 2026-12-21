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
        $notifications = $this->applyActionableScope($user->notifications())
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (DatabaseNotification $n): array => $this->presentSummary($n, $user));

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
        $notifications->setCollection(
            $notifications->getCollection()->map(fn (DatabaseNotification $n): array => $this->presentSummary($n, $user) + ['model' => $n])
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

    private function presentSummary(DatabaseNotification $notification, User $viewer): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $type = (string) ($data['type'] ?? 'info');
        $meta = $this->categoryMeta($type);

        return [
            'id' => $notification->id,
            'type' => $type,
            'category_label' => $meta['label'],
            'priority' => $meta['priority'],
            'title' => (string) ($data['title'] ?? $meta['label']),
            'message' => (string) ($data['message'] ?? ''),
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

            $liveBatchQty = $batch && $batch->reversed_at === null ? (int) $batch->remaining_quantity : 0;
            $liveItemStock = $barangId
                ? (int) BarangMasuk::query()->where('barang_id', $barangId)->whereNull('reversed_at')->sum('remaining_quantity')
                : null;
            $liveAge = $batch ? app(InventoryNotificationService::class)->batchAgeDays($batch) : ($data['age_days'] ?? null);

            $episodeOpen = false;
            if (! empty($data['episode_id']) && Schema::hasTable('inventory_stock_episodes')) {
                $episodeOpen = DB::table('inventory_stock_episodes')
                    ->where('id', $data['episode_id'])
                    ->whereNull('closed_at')
                    ->exists();
            }

            $detail = [
                'barang_id' => $barangId ?? '-',
                'barang_name' => $item?->name ?? ($data['barang_name'] ?? '-'),
                'unit' => $item?->unit ?? ($data['unit'] ?? 'unit'),
                'kode_barang_masuk' => $data['kode_barang_masuk'] ?? ($batch?->displayCode() ?? '-'),
                'tanggal_masuk' => ! empty($data['tanggal_masuk'])
                    ? (\App\Support\InventoryDate::tryParse((string) $data['tanggal_masuk'])?->format('d-m-Y') ?? '-')
                    : ($batch ? InventoryDisplay::date($batch->tanggal_masuk) : '-'),
                'remaining_at_alert' => $data['remaining_at_alert'] ?? null,
                'current_remaining_stock' => $liveBatchQty,
                'current_item_stock' => $liveItemStock,
                'age_days' => $data['age_days'] ?? $liveAge,
                'current_age_days' => $liveAge,
                'threshold_days' => $data['threshold_days'] ?? InventorySettingService::agingDays(),
                'episode_status' => $episodeOpen ? 'Aktif (Masih Berlangsung)' : 'Selesai',
                'is_episode_active' => $episodeOpen,
                'transaction_url' => ($viewer->hasPermission('barang_masuk', 'read') && ! empty($data['kode_barang_masuk']))
                    ? route('barang-masuk.index', ['q' => $data['kode_barang_masuk']])
                    : null,
            ];
        } elseif (in_array($type, ['low_stock', 'out_of_stock'], true)) {
            $barangId = $data['barang_id'] ?? null;
            $item = $barangId ? Barang::query()->find($barangId) : null;
            $liveStock = $barangId
                ? (int) BarangMasuk::query()->where('barang_id', $barangId)->whereNull('reversed_at')->sum('remaining_quantity')
                : null;
            $episodeOpen = false;
            if (! empty($data['episode_id']) && Schema::hasTable('inventory_stock_episodes')) {
                $episodeOpen = DB::table('inventory_stock_episodes')
                    ->where('id', $data['episode_id'])
                    ->whereNull('closed_at')
                    ->exists();
            }

            $detail = [
                'barang_id' => $barangId ?? '-',
                'barang_name' => $item?->name ?? ($data['barang_name'] ?? '-'),
                'unit' => $item?->unit ?? ($data['unit'] ?? 'unit'),
                'stock_at_alert' => $data['stock_at_alert'] ?? null,
                'current_item_stock' => $liveStock,
                'minimum_stock' => $item?->minimum_stock ?? ($data['minimum_stock'] ?? null),
                'episode_status' => $episodeOpen ? 'Aktif (Masih Berlangsung)' : 'Selesai',
                'is_episode_active' => $episodeOpen,
                'transaction_url' => ($viewer->hasPermission('barang_masuk', 'read') && ! empty($data['kode_barang_masuk']))
                    ? route('barang-masuk.index', ['q' => $data['kode_barang_masuk']])
                    : null,
            ];
        } elseif ($type === 'transaction_cancelled') {
            $direction = (string) ($data['direction'] ?? 'masuk');
            $permission = $direction === 'masuk' ? 'barang_masuk' : 'barang_keluar';
            $canSeeTx = $viewer->hasPermission($permission, 'read');
            $txCode = $data['transaction_code'] ?? '-';
            $txId = $data['transaction_id'] ?? null;
            $liveTx = $txId
                ? ($direction === 'masuk' ? BarangMasuk::find($txId) : BarangKeluar::find($txId))
                : null;

            $detail = [
                'direction_label' => $direction === 'masuk' ? 'Barang Masuk' : 'Barang Keluar',
                'transaction_code' => $liveTx ? $liveTx->displayCode() : $txCode,
                'barang_id' => $data['barang_id'] ?? '-',
                'barang_name' => $data['barang_name'] ?? '-',
                'quantity' => $data['quantity'] ?? null,
                'unit' => $data['unit'] ?? 'unit',
                'cancelled_by' => $canSeeTx ? ($data['cancelled_by'] ?? '-') : null,
                'cancel_reason' => $canSeeTx ? ($data['cancel_reason'] ?? '-') : null,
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

        if ($type === 'transaction_cancelled') {
            $direction = (string) ($data['direction'] ?? 'masuk');
            $permission = $direction === 'masuk' ? 'barang_masuk' : 'barang_keluar';
            if (! $viewer->hasPermission($permission, 'read')) {
                return null;
            }
            $code = (string) ($data['transaction_code'] ?? '');
            $routeName = $direction === 'masuk' ? 'barang-masuk.index' : 'barang-keluar.index';

            return $code !== '' ? route($routeName, ['q' => $code]) : route($routeName);
        }

        if ($type === 'stock_in') {
            return $viewer->hasPermission('barang_masuk', 'read') ? route('barang-masuk.index') : null;
        }

        if ($type === 'stock_out') {
            return $viewer->hasPermission('barang_keluar', 'read') ? route('barang-keluar.index') : null;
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
