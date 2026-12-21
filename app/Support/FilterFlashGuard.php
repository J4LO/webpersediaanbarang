<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

final class FilterFlashGuard
{
    /**
     * Isolate read-only index/filter views from stale transaction-posting flash
     * without clearing user sessions, auth state, or notification history.
     *
     * @param  list<string>  $filterKeys
     * @param  list<string>  $indexActionErrorKeys
     */
    public static function isolate(Request $request, array $filterKeys = [], array $indexActionErrorKeys = []): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $queryKeys = array_values(array_unique(array_merge(
            ['q', 'page', 'start_date', 'end_date', 'status', 'supplier_id', 'barang_id', 'pengguna_id', 'category', 'stock_state', 'period', 'type'],
            $filterKeys
        )));
        $hasFilterOrNavigationQuery = $request->hasAny($queryKeys);

        if ($hasFilterOrNavigationQuery) {
            // Once validateFilters() succeeds on search/filter/reset/pagination, discard leftover error banners and form input.
            $session->forget(['error', '_old_input', '_flash_poll_count', '_flash_poll_deadline']);
        }

        $errors = $session->get('errors');
        if (! $errors instanceof ViewErrorBag) {
            return;
        }

        $allowedKeys = $hasFilterOrNavigationQuery
            ? $filterKeys
            : array_values(array_unique(array_merge($filterKeys, $indexActionErrorKeys)));

        $defaultBag = $errors->getBag('default');
        $messages = $defaultBag->getMessages();
        $filteredMessages = $allowedKeys === []
            ? []
            : array_intersect_key($messages, array_flip($allowedKeys));

        if (count($filteredMessages) === count($messages)) {
            return;
        }

        $filteredBag = new ViewErrorBag;
        if ($filteredMessages !== []) {
            $filteredBag->put('default', new MessageBag($filteredMessages));
        }

        view()->share('errors', $filteredBag);

        if ($filteredBag->isEmpty()) {
            $session->forget(['errors', '_flash_poll_count', '_flash_poll_deadline']);
        }
    }

    /**
     * Prevent background JSON polling or preview fetches from consuming pending
     * validation flash during an in-flight POST redirect race, while bounding
     * retention so stale flash cannot linger indefinitely across navigation.
     */
    public static function preservePendingRedirectFlash(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $flash = $session->get('_flash', []);
        $oldFlash = is_array($flash['old'] ?? null) ? $flash['old'] : [];
        $pendingFlash = array_values(array_intersect($oldFlash, ['errors', '_old_input']));

        if ($pendingFlash === []) {
            return;
        }

        $polls = (int) $session->get('_flash_poll_count', 0);
        $deadline = (int) $session->get('_flash_poll_deadline', now()->addSeconds(5)->timestamp);
        if ($polls < 2 && now()->timestamp <= $deadline) {
            $session->keep($pendingFlash);
            $session->flash('_flash_poll_count', $polls + 1);
            $session->flash('_flash_poll_deadline', $deadline);
        }
    }
}
