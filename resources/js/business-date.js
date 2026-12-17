import flatpickr from 'flatpickr';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';


function parseDate(value) {
    const match = /^(\d{2})-(\d{2})-(\d{4})$/.exec(value);
    if (!match || Number(match[3]) < 1000) return undefined;
    const day = Number(match[1]);
    const month = Number(match[2]);
    const year = Number(match[3]);
    const date = new Date(year, month - 1, day);
    return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day
        ? date : undefined;
}

export function initBusinessDates() {
    document.querySelectorAll('[data-business-date]').forEach((container) => {
        const input = container.querySelector('[data-date-input]');
        const hidden = container.querySelector('[data-date-value]');
        const initialValue = input.value;
        const message = 'Tanggal tidak valid. Gunakan format DD-MM-YYYY.';
        function sync() {
            const date = parseDate(input.value);
            input.setCustomValidity(date || (!input.required && input.value === '') ? '' : message);
            const value = date ? flatpickr.formatDate(date, 'Y-m-d') : input.value;
            if (hidden.value !== value) {
                hidden.value = value;
                hidden.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        input.addEventListener('blur', () => {
            const value = input.value;
            if (!parseDate(value)) queueMicrotask(() => {
                input.value = value;
                sync();
            });
        }, true);
        const picker = flatpickr(input, {
            locale: Indonesian,
            dateFormat: 'd-m-Y',
            allowInput: true,
            disableMobile: true,
            parseDate,
            onChange: sync,
            onClose: sync,
            position: 'auto center',
        });
        input.value = initialValue;
        sync();
        input.addEventListener('input', sync);
        input.form.addEventListener('submit', sync, true);
        input.addEventListener('blur', () => {
            const value = input.value;
            if (parseDate(value)) picker.setDate(value, false, 'd-m-Y');
            input.value = value;
            sync();
        });
        input.addEventListener('invalid', () => input.setCustomValidity(message));
        container.querySelector('[data-date-open]').addEventListener('click', () => picker.open());
    });
}
