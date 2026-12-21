export function initFifoPreview() {
    document.querySelectorAll('[data-fifo-preview-url]').forEach((form) => {
        const panel = form.querySelector('[data-fifo-preview]');
        if (!panel) return;
        const status = panel.querySelector('[data-preview-status]');
        const result = panel.querySelector('[data-preview-result]');
        const retry = panel.querySelector('[data-preview-retry]');
        const rows = panel.querySelector('[data-preview-allocations]');
        const item = form.querySelector('[name="barang_id"]');
        const date = form.querySelector('[name="tanggal_keluar"]');
        const quantity = form.querySelector('[name="jumlah_keluar"]');
        const correctionImpact = panel.querySelector('[data-preview-correction-impact]');
        let timer;
        let controller;
        let revision = 0;

        function render(data) {
            panel.querySelector('[data-preview-available]').textContent = data.available + ' unit';
            panel.querySelector('[data-preview-quantity]').textContent = data.quantity + ' unit';
            panel.querySelector('[data-preview-unit]').textContent = data.unit_hpp;
            panel.querySelector('[data-preview-total]').textContent = data.total_hpp;

            if (correctionImpact && typeof data.stock_delta !== 'undefined') {
                correctionImpact.hidden = false;
                const stockDeltaEl = correctionImpact.querySelector('[data-preview-stock-delta]');
                const projectedStockEl = correctionImpact.querySelector('[data-preview-projected-stock]');
                const valueDeltaEl = correctionImpact.querySelector('[data-preview-value-delta]');
                if (stockDeltaEl) {
                    const sign = data.stock_delta > 0 ? '+' : '';
                    stockDeltaEl.textContent = sign + data.stock_delta + ' unit';
                }
                if (projectedStockEl) {
                    projectedStockEl.textContent = data.projected_stock + ' unit';
                }
                if (valueDeltaEl) {
                    valueDeltaEl.textContent = data.value_delta ?? 'Rp0';
                }
            }

            rows.replaceChildren();
            data.allocations.forEach((allocation) => {
                const row = document.createElement('tr');
                const cells = [allocation.batch_code, allocation.date, allocation.quantity, allocation.unit_cost, allocation.subtotal];
                const classes = ['text-left', 'text-left', 'text-center', 'text-right', 'text-right'];
                cells.forEach((value, index) => {
                    const cell = document.createElement('td');
                    cell.className = 'whitespace-nowrap border-t border-slate-100 px-3 py-2 ' + classes[index];
                    cell.textContent = value;
                    row.append(cell);
                });
                rows.append(row);
            });
            status.textContent = 'Rencana alokasi batch FIFO';
            result.hidden = false;
        }

        async function load(params, currentRevision) {
            controller = new AbortController();
            panel.setAttribute('aria-busy', 'true');
            status.textContent = 'Menghitung estimasi HPP…';
            try {
                const response = await fetch(form.dataset.fifoPreviewUrl + '?' + params, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: controller.signal,
                });
                const data = await response.json();
                if (currentRevision !== revision) return;
                if (!response.ok) {
                    retry.hidden = false;
                    status.textContent = response.status === 422
                        ? Object.values(data.errors ?? {}).flat()[0] ?? 'Periksa kembali data transaksi.'
                        : 'Estimasi HPP belum dapat dimuat. Periksa koneksi dan coba lagi.';
                    return;
                }
                render(data);
            } catch (error) {
                if (error.name !== 'AbortError' && currentRevision === revision) {
                    retry.hidden = false;
                    status.textContent = 'Estimasi HPP belum dapat dimuat. Periksa koneksi dan coba lagi.';
                }
            } finally {
                if (currentRevision === revision) panel.setAttribute('aria-busy', 'false');
            }
        }

        function refresh() {
            clearTimeout(timer);
            controller?.abort();
            const currentRevision = ++revision;
            result.hidden = true;
            retry.hidden = true;
            panel.setAttribute('aria-busy', 'false');
            status.textContent = 'Pilih barang, tanggal, dan jumlah keluar untuk melihat estimasi.';
            if (!item || !date || !quantity) return;
            const visibleDate = form.querySelector('[data-date-input]');
            const quantityValid = quantity.tagName === 'INPUT' && quantity.type === 'hidden'
                ? Number(quantity.value) > 0
                : (quantity.validity.valid && Boolean(quantity.value));
            const dateValid = visibleDate ? visibleDate.validity.valid : true;
            if (!item.value || !date.value || !quantityValid || !dateValid) return;
            const params = new URLSearchParams({
                barang_id: item.value,
                tanggal_keluar: date.value,
                jumlah_keluar: quantity.value,
            });
            timer = setTimeout(() => load(params, currentRevision), 300);
        }

        [item, quantity, date, form.querySelector('[data-date-input]')].filter(Boolean).forEach((input) => {
            input.addEventListener('input', refresh);
            input.addEventListener('change', refresh);
        });
        const parentForm = form.closest('form');
        parentForm?.addEventListener('submit', () => {
            clearTimeout(timer);
            controller?.abort();
        });
        retry.addEventListener('click', refresh);
        window.addEventListener('pageshow', refresh);
        refresh();
    });
}
