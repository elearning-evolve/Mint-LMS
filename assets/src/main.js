import Alpine from 'alpinejs';
import Sortable from 'sortablejs';
import { courseBuilder, courseEdit } from './builder.js';
import { mintCourseStudents, mintCourseSettingsEnroll, mintUserCourseEnroll } from './students-admin.js';
import './students-admin.js';
import { mintReports } from './reports-admin.js';
import './reports-admin.js';
import { mintAdminDashboard } from './admin-dashboard.js';
import { mintAdminHeaderSearch } from './admin-header-search.js';
import { mintEssayGrading } from './essays-admin.js';
import { mintSettings } from './settings-admin.js';
import './settings-admin.js';

window.MintLMS = window.MintLMS || {};

window.MintLMS.Sortable = Sortable;

window.MintLMS.toast = {
  show(message, type = 'info', duration = 4000) {
    window.dispatchEvent(
      new CustomEvent('mint-toast', {
        detail: { message, type, duration },
      })
    );
  },
  success(message, duration) {
    this.show(message, 'success', duration);
  },
  error(message, duration) {
    this.show(message, 'error', duration);
  },
  info(message, duration) {
    this.show(message, 'info', duration);
  },
};

window.MintLMS.loading = {
  show(target) {
    const el = typeof target === 'string' ? document.querySelector(target) : target;
    if (!el) return;
    el.setAttribute('data-mint-loading', 'true');
    el.setAttribute('aria-busy', 'true');
    el.classList.add('mint-opacity-50', 'mint-pointer-events-none');
  },
  hide(target) {
    const el = typeof target === 'string' ? document.querySelector(target) : target;
    if (!el) return;
    el.removeAttribute('data-mint-loading');
    el.removeAttribute('aria-busy');
    el.classList.remove('mint-opacity-50', 'mint-pointer-events-none');
  },
};

window.MintLMS.modal = {
  open(id) {
    window.dispatchEvent(new CustomEvent('mint-open-modal', { detail: { id } }));
  },
  close(id) {
    window.dispatchEvent(new CustomEvent('mint-close-modal', { detail: { id } }));
  },
};

document.addEventListener('alpine:init', () => {
  Alpine.data('mintToastContainer', () => ({
    toasts: [],
    nextId: 1,
    add({ message, type = 'info', duration = 4000 }) {
      const id = this.nextId++;
      const toast = { id, message, type, visible: true };
      this.toasts.push(toast);
      if (duration > 0) {
        setTimeout(() => this.dismiss(id), duration);
      }
    },
    dismiss(id) {
      const toast = this.toasts.find((t) => t.id === id);
      if (toast) {
        toast.visible = false;
        setTimeout(() => {
          this.toasts = this.toasts.filter((t) => t.id !== id);
        }, 200);
      }
    },
  }));

  Alpine.data('courseBuilder', courseBuilder);
  Alpine.data('courseEdit', courseEdit);

  Alpine.data('mintCourseStudents', (config = {}) => mintCourseStudents(config));
  Alpine.data('mintCourseSettingsEnroll', (config = {}) => mintCourseSettingsEnroll(config));
  Alpine.data('mintUserCourseEnroll', (config = {}) => mintUserCourseEnroll(config));
  Alpine.data('mintReports', (config = {}) => mintReports(config));
  Alpine.data('mintAdminDashboard', (config = {}) => mintAdminDashboard(config));
  Alpine.data('mintAdminHeaderSearch', () => mintAdminHeaderSearch());
  Alpine.data('mintEssayGrading', (config = {}) => mintEssayGrading(config));
  Alpine.data('mintSettings', (config = {}) => mintSettings(config));

  Alpine.data('mintWelcomeOnboarding', (config = {}) => {
    const maxStep = Math.min(3, Math.max(1, Number(config.maxStep) || 3));
    return {
      step: 1,
      maxStep,
      go(n) {
        const next = Number(n);
        if (next >= 1 && next <= this.maxStep) {
          this.step = next;
        }
      },
      next() {
        if (this.step < this.maxStep) {
          this.step += 1;
        }
      },
      prev() {
        if (this.step > 1) {
          this.step -= 1;
        }
      },
    };
  });

  Alpine.data('mintDashEmpty', () => ({
    flash: false,
    flashTimer: null,
    /** Highest build-order step currently visible (1–4). */
    boVisible: 1,
    /** Steps whose arrow is in the open state. */
    boOpen: {},
    seeStructure() {
      const el = this.$refs.structure;
      if (!el) {
        return;
      }
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      this.flash = true;
      if (this.flashTimer) {
        clearTimeout(this.flashTimer);
      }
      this.flashTimer = setTimeout(() => {
        this.flash = false;
      }, 1400);
    },
    isBoVisible(n) {
      return this.boVisible >= n;
    },
    isBoOpen(n) {
      return !!this.boOpen[n];
    },
    toggleBo(n) {
      const step = Number(n);
      if (step < 1 || step > 3) {
        return;
      }
      if (this.boVisible > step) {
        this.boVisible = step;
        const nextOpen = {};
        Object.keys(this.boOpen).forEach((key) => {
          if (Number(key) < step) {
            nextOpen[key] = true;
          }
        });
        this.boOpen = nextOpen;
        return;
      }
      this.boVisible = step + 1;
      this.boOpen = { ...this.boOpen, [step]: true };
      this.$nextTick(() => {
        const next = this.$root?.querySelector?.(`.mint-dash-zero__bo-step.is-lvl-${step + 1}`);
        if (next && typeof next.scrollIntoView === 'function') {
          next.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      });
    },
  }));
});

window.Alpine = Alpine;
Alpine.start();

/**
 * AI Assistant — copy endpoint or config (no Alpine dependency).
 */
document.addEventListener('DOMContentLoaded', () => {
  const buttons = document.querySelectorAll('.mint-ai-page__copy');
  if (!buttons.length) {
    return;
  }

  buttons.forEach((btn) => {
    const targetId = btn.getAttribute('data-copy-target') || '';
    const target = targetId ? document.getElementById(targetId) : null;
    if (!target) {
      return;
    }

    let resetTimer = null;
    const labelCopy = btn.getAttribute('data-label-copy') || 'Copy';
    const labelCopied = btn.getAttribute('data-label-copied') || 'Copied';

    const markCopied = () => {
      btn.textContent = labelCopied;
      btn.setAttribute('aria-label', labelCopied);
      clearTimeout(resetTimer);
      resetTimer = setTimeout(() => {
        btn.textContent = labelCopy;
        btn.setAttribute('aria-label', btn.getAttribute('data-label-copy-aria') || labelCopy);
      }, 2000);
    };

    const readValue = () => {
      if (typeof target.value === 'string') {
        return String(target.value || '');
      }
      return String(target.textContent || '');
    };

    const fallbackCopy = () => {
      const value = readValue();
      if (typeof target.select === 'function') {
        target.focus();
        target.select();
        if (typeof target.setSelectionRange === 'function') {
          target.setSelectionRange(0, value.length);
        }
      }
      try {
        document.execCommand('copy');
      } catch (e) {
        // Browser blocked legacy copy.
      }
      markCopied();
    };

    btn.addEventListener('click', () => {
      if (btn.disabled || btn.closest('[data-mint-ai-off="1"]')) {
        return;
      }
      const value = readValue();
      if (!value) {
        return;
      }
      if (navigator.clipboard && window.isSecureContext && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(value).then(markCopied).catch(fallbackCopy);
        return;
      }
      fallbackCopy();
    });
  });
});

/**
 * AI Assistant disabled cards: requirement box on hover and keyboard focus.
 */
document.addEventListener('DOMContentLoaded', () => {
  const cards = document.querySelectorAll('.mint-ai-page [data-mint-ai-off="1"]');

  const overlaps = (a, b) => !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);

  const stickyFloor = () => {
    let floor = 8;
    const header = document.querySelector('#mint-lms-root .mint-admin-header');
    if (header) {
      floor = Math.max(floor, header.getBoundingClientRect().bottom + 8);
    }
    if (document.body.classList.contains('admin-bar')) {
      floor = Math.max(floor, (window.innerWidth <= 782 ? 46 : 32) + 8);
    }
    return floor;
  };

  cards.forEach((card) => {
    const content = card.querySelector('.mint-ai-page__off-content');
    const notice = card.querySelector('.mint-ai-page__notice');
    const pop = card.querySelector('.mint-ai-page__req-pop');
    if (!content || !notice || !pop) {
      return;
    }

    let dismissed = false;
    let pointerIn = false;
    let hideTimer = null;

    const blockedRects = () => {
      const nodes = [notice, card.querySelector('.mint-ai-page__gate-action'), card.querySelector('.mint-ai-page__missing')];
      return nodes.filter(Boolean).map((node) => node.getBoundingClientRect());
    };

    const place = () => {
      pop.hidden = false;
      const cardRect = card.getBoundingClientRect();
      const contentRect = content.getBoundingClientRect();
      const floor = stickyFloor();
      const inset = 8;
      const cardLeft = Math.max(inset, cardRect.left + inset);
      const cardRight = Math.min(window.innerWidth - inset, cardRect.right - inset);
      const maxWidth = Math.max(120, cardRight - cardLeft);
      pop.style.width = Math.min(360, maxWidth) + 'px';
      const width = pop.offsetWidth;
      const height = pop.offsetHeight;
      const maxTop = Math.max(floor, window.innerHeight - height - inset);
      const candidates = [
        { top: contentRect.bottom + inset, left: cardLeft },
        { top: contentRect.top, left: cardRight - width },
        { top: contentRect.top + inset, left: cardLeft },
        { top: cardRect.bottom + inset, left: cardLeft },
      ];

      const fits = (top, left) => {
        const right = left + width;
        if (top < floor || left < cardLeft || right > cardRight || top > maxTop) {
          return false;
        }
        if (left < inset || right > window.innerWidth - inset) {
          return false;
        }
        const box = { top, left, right, bottom: top + height };
        return !blockedRects().some((rect) => overlaps(box, rect));
      };

      let chosen = null;
      candidates.forEach((candidate) => {
        if (chosen) {
          return;
        }
        let left = candidate.left;
        if (left + width > cardRight) {
          left = cardRight - width;
        }
        left = Math.max(cardLeft, left);
        const top = Math.min(Math.max(candidate.top, floor), maxTop);
        if (fits(top, left)) {
          chosen = { top, left };
        }
      });

      if (!chosen) {
        let left = cardRight - width;
        left = Math.max(cardLeft, left);
        chosen = {
          top: Math.min(Math.max(contentRect.bottom + inset, floor), maxTop),
          left,
        };
      }

      pop.style.top = chosen.top + 'px';
      pop.style.left = chosen.left + 'px';
    };

    const focusInContent = () => content.contains(document.activeElement) || pop.contains(document.activeElement);

    const show = () => {
      if (dismissed) {
        return;
      }
      clearTimeout(hideTimer);
      place();
    };

    const hideIfIdle = () => {
      clearTimeout(hideTimer);
      hideTimer = setTimeout(() => {
        if (pointerIn || focusInContent()) {
          return;
        }
        pop.hidden = true;
        dismissed = false;
      }, 60);
    };

    const enter = () => {
      pointerIn = true;
      show();
    };

    const leave = (event) => {
      const next = event.relatedTarget;
      if (next && (content.contains(next) || pop.contains(next))) {
        return;
      }
      pointerIn = false;
      hideIfIdle();
    };

    content.addEventListener('mouseenter', enter);
    content.addEventListener('mouseleave', leave);
    pop.addEventListener('mouseenter', enter);
    pop.addEventListener('mouseleave', leave);
    content.addEventListener('focusin', show);
    content.addEventListener('focusout', hideIfIdle);
    pop.addEventListener('focusin', show);
    pop.addEventListener('focusout', hideIfIdle);
    card.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') {
        return;
      }
      dismissed = true;
      pop.hidden = true;
    });
    window.addEventListener('scroll', () => {
      if (!pop.hidden) {
        place();
      }
    }, true);
    window.addEventListener('resize', () => {
      if (!pop.hidden) {
        place();
      }
    });
  });

  document.querySelectorAll('.mint-ai-page__config-pre--locked').forEach((field) => {
    const block = (event) => {
      event.preventDefault();
    };
    field.addEventListener('copy', block);
    field.addEventListener('cut', block);
    field.addEventListener('selectstart', block);
  });
});
