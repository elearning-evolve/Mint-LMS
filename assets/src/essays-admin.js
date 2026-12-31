import { mintApi } from './api.js';

export function mintEssayGrading(config = {}) {
  return {
    status: config.status || 'pending',
    items: [],
    loading: false,
    error: '',

    async load() {
      this.loading = true;
      this.error = '';
      try {
        const params = new URLSearchParams();
        if (this.status !== 'all') {
          params.set('status', this.status);
        }
        const rows = await mintApi(`essays?${params.toString()}`);
        this.items = (Array.isArray(rows) ? rows : []).map((row) => ({
          ...row,
          _points: Number(row.pointsAwarded) || Number(row.pointsPossible) || 0,
          _saving: false,
          _pointsError: '',
        }));
      } catch (err) {
        this.error = err?.message || this.t('essayLoadFailed', 'Could not load essays.');
        this.items = [];
      } finally {
        this.loading = false;
      }
    },

    setStatus(next) {
      this.status = next;
      this.load();
    },

    t(key, fallback) {
      return window.mintLmsAdmin?.i18n?.[key] || fallback;
    },

    attemptLabel(item) {
      const attemptId = Number(item?.attemptId || 0);
      if (attemptId <= 0) {
        return this.t('essayAttemptFallback', 'Attempt');
      }
      return String(this.t('essayAttempt', 'Attempt %d')).replace('%d', String(attemptId));
    },

    pointsRangeMessage(item) {
      const max = Number(item?.pointsPossible || 0);
      return String(this.t('essayPointsRange', 'Enter a score from 0 to %s.')).replace('%s', String(max));
    },

    async grade(item) {
      if (!item?.id || item._saving) {
        return;
      }
      const points = Number(item._points);
      const max = Number(item.pointsPossible || 0);
      if (!Number.isFinite(points) || points < 0 || points > max) {
        item._pointsError = this.pointsRangeMessage(item);
        window.MintLMS?.toast?.error?.(item._pointsError);
        return;
      }
      item._pointsError = '';
      item._saving = true;
      try {
        const updated = await mintApi(`essays/${item.id}/grade`, {
          method: 'POST',
          body: JSON.stringify({ points }),
        });
        if (this.status === 'pending') {
          this.items = this.items.filter((row) => row.id !== item.id);
        } else {
          Object.assign(item, updated, {
            _points: Number(updated.pointsAwarded) || 0,
            _saving: false,
            _pointsError: '',
          });
        }
        window.MintLMS?.toast?.success?.(this.t('essayGraded', 'Essay graded'));
      } catch (err) {
        item._pointsError = err?.message || this.t('essayGradeFailed', 'Could not grade essay.');
        window.MintLMS?.toast?.error?.(item._pointsError);
      } finally {
        item._saving = false;
      }
    },
  };
}
