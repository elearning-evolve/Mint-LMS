import { mintApi } from './api.js';

export function mintAdminHeaderSearch() {
  return {
    q: '',
    open: false,
    loading: false,
    results: [],
    active: -1,
    _timer: null,
    _req: 0,

    onInput() {
      const value = String(this.q || '').trim();
      this.active = -1;

      if (this._timer) {
        clearTimeout(this._timer);
        this._timer = null;
      }

      if (!value) {
        this.results = [];
        this.open = false;
        this.loading = false;
        return;
      }

      this.loading = true;
      this.open = true;
      this._timer = setTimeout(() => this.runSearch(value), 160);
    },

    async runSearch(value) {
      const req = ++this._req;
      try {
        const data = await mintApi(`admin/search?q=${encodeURIComponent(value)}`);
        if (req !== this._req) {
          return;
        }
        const items = Array.isArray(data?.items) ? data.items : [];
        this.results = items;
        this.open = true;
        this.active = items.length ? 0 : -1;
      } catch {
        if (req !== this._req) {
          return;
        }
        this.results = [];
        this.open = true;
        this.active = -1;
      } finally {
        if (req === this._req) {
          this.loading = false;
        }
      }
    },

    onFocus() {
      if (String(this.q || '').trim() && (this.results.length || this.loading)) {
        this.open = true;
      }
    },

    close() {
      this.open = false;
      this.active = -1;
    },

    onKeydown(event) {
      if (!this.open && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
        if (String(this.q || '').trim()) {
          this.open = true;
        }
        return;
      }

      if (!this.open) {
        return;
      }

      if (event.key === 'Escape') {
        event.preventDefault();
        this.close();
        return;
      }

      if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (!this.results.length) {
          return;
        }
        this.active = (this.active + 1) % this.results.length;
        return;
      }

      if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (!this.results.length) {
          return;
        }
        this.active = this.active <= 0 ? this.results.length - 1 : this.active - 1;
        return;
      }

      if (event.key === 'Enter') {
        event.preventDefault();
        const item = this.results[this.active] || this.results[0];
        if (item) {
          this.go(item);
        }
      }
    },

    go(item) {
      const url = item && item.url ? String(item.url) : '';
      if (!url) {
        return;
      }
      window.location.href = url;
    },
  };
}
