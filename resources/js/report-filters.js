export function reportFilters(initialOpen = false) {
    return {
        open: initialOpen,
        panelStyle: {},
        init() {
            if (this.open) this.$nextTick(() => this.position());
        },
        position() {
            const anchor = this.$refs.trigger.getBoundingClientRect();
            if (anchor.bottom < 0 || anchor.top >= window.innerHeight) {
                this.close(false);
                return;
            }
            const width = Math.min(320, window.innerWidth - 32);
            const left = Math.max(16, Math.min(anchor.left, window.innerWidth - width - 16));
            const top = Math.max(16, anchor.bottom + 8);
            this.panelStyle = {
                width: width + 'px',
                left: left + 'px',
                top: top + 'px',
                maxHeight: Math.max(0, window.innerHeight - top - 16) + 'px',
            };
        },
        toggle() {
            if (this.open) {
                this.close();
                return;
            }
            this.open = true;
            this.$nextTick(() => {
                this.position();
                this.$refs.panel.focus({ preventScroll: true });
            });
        },
        showInvalid(event) {
            if (this.open || !this.$refs.panel.contains(event.target)) return;
            this.open = true;
            this.$nextTick(() => {
                this.position();
                event.target.focus({ preventScroll: true });
                event.target.reportValidity();
            });
        },
        closeCalendars() {
            this.$refs.panel.querySelectorAll('[data-date-input]').forEach((input) => input._flatpickr?.close());
        },
        close(restoreFocus = true) {
            if (!this.open) return;
            this.closeCalendars();
            this.open = false;
            if (restoreFocus) this.$refs.trigger.focus({ preventScroll: true });
        },
    };
}
