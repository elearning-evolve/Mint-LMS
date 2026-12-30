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

    const copyBlocked = () => btn.getAttribute('aria-disabled') === 'true' || btn.disabled || Boolean(btn.closest('[data-mint-ai-off="1"]'));

    btn.addEventListener('click', (event) => {
      if (copyBlocked()) {
        event.preventDefault();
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
    btn.addEventListener('keydown', (event) => {
      if (!copyBlocked()) {
        return;
      }
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
      }
    });
  });
});

/**
 * AI Assistant disabled Copy buttons: tooltip beside the button.
 */
document.addEventListener('DOMContentLoaded', () => {
  const buttons = document.querySelectorAll('.mint-ai-page .mint-ai-page__copy[aria-disabled="true"]');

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

  buttons.forEach((btn) => {
    const tipId = btn.getAttribute('aria-describedby') || '';
    const tip = tipId ? document.getElementById(tipId) : null;
    const card = btn.closest('[data-mint-ai-off="1"]') || btn.closest('.mint-ai-page__endpoint--status') || btn.closest('.mint-settings-card');
    if (!tip || !card) {
      return;
    }

    let dismissed = false;
    let pointerIn = false;
    let hideTimer = null;

    const blockedRects = () => {
      const nodes = [
        card.querySelector('.mint-ai-page__notice'),
        card.querySelector('.mint-ai-page__gate-action'),
        ...card.querySelectorAll('.mint-ai-page__steps strong, .mint-ai-page__steps span, .mint-ai-page__steps .mint-settings-field__label'),
      ];
      return nodes.filter(Boolean).map((node) => node.getBoundingClientRect());
    };

    const place = () => {
      tip.hidden = false;
      const btnRect = btn.getBoundingClientRect();
      const cardRect = card.getBoundingClientRect();
      const floor = stickyFloor();
      const inset = 8;
      const gap = 8;
      const cardLeft = Math.max(inset, cardRect.left + inset);
      const cardRight = Math.min(window.innerWidth - inset, cardRect.right - inset);
      const maxWidth = Math.max(120, cardRight - cardLeft);
      tip.style.maxWidth = Math.min(280, maxWidth) + 'px';
      const width = tip.offsetWidth;
      const height = tip.offsetHeight;
      const midTop = btnRect.top + (btnRect.height - height) / 2;
      const candidates = [
        { top: midTop, left: btnRect.right + gap },
        { top: midTop, left: btnRect.left - width - gap },
        { top: btnRect.bottom + gap, left: Math.min(btnRect.left, cardRight - width) },
        { top: btnRect.top - height - gap, left: Math.min(btnRect.left, cardRight - width) },
        { top: btnRect.bottom + gap, left: cardLeft },
        { top: btnRect.top - height - gap, left: cardLeft },
      ];

      const fits = (top, left) => {
        const right = left + width;
        const bottom = top + height;
        if (top < floor || left < cardLeft || right > cardRight) {
          return false;
        }
        if (left < inset || right > window.innerWidth - inset) {
          return false;
        }
        if (bottom > window.innerHeight - inset) {
          return false;
        }
        const box = { top, left, right, bottom };
        if (overlaps(box, btnRect)) {
          return false;
        }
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
        const top = Math.max(candidate.top, floor);
        if (fits(top, left)) {
          chosen = { top, left };
        }
      });

      if (!chosen) {
        const below = btnRect.bottom + gap;
        const above = btnRect.top - height - gap;
        const top = below + height <= window.innerHeight - inset ? below : Math.max(above, floor);
        let left = cardLeft;
        if (left + width > cardRight) {
          left = Math.max(cardLeft, cardRight - width);
        }
        chosen = { top, left };
      }

      tip.style.top = chosen.top + 'px';
      tip.style.left = chosen.left + 'px';
    };

    const focusOnButton = () => document.activeElement === btn;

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
        if (pointerIn || focusOnButton()) {
          return;
        }
        tip.hidden = true;
        dismissed = false;
      }, 60);
    };

    const enter = () => {
      pointerIn = true;
      show();
    };

    const leave = (event) => {
      const next = event.relatedTarget;
      if (next && (btn.contains(next) || tip.contains(next))) {
        return;
      }
      pointerIn = false;
      hideIfIdle();
    };

    btn.addEventListener('mouseenter', enter);
    btn.addEventListener('mouseleave', leave);
    tip.addEventListener('mouseenter', enter);
    tip.addEventListener('mouseleave', leave);
    btn.addEventListener('focusin', () => {
      dismissed = false;
      show();
    });
    btn.addEventListener('focusout', hideIfIdle);
    btn.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') {
        return;
      }
      dismissed = true;
      tip.hidden = true;
    });
    window.addEventListener('scroll', () => {
      if (!tip.hidden) {
        place();
      }
    }, true);
    window.addEventListener('resize', () => {
      if (!tip.hidden) {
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

/**
 * AI Assistant status cards: keep the 2x2 boxes the same size.
 */
document.addEventListener('DOMContentLoaded', () => {
  const grid = document.querySelector('.mint-ai-page__check-tiles');
  if (!grid) {
    return;
  }

  const equalize = () => {
    const cards = [...grid.querySelectorAll('.mint-ai-page__check')];
    cards.forEach((card) => {
      card.style.minHeight = '';
    });
    const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length;
    if (columns < 2 || cards.length === 0) {
      return;
    }
    const max = Math.max(...cards.map((card) => card.getBoundingClientRect().height));
    cards.forEach((card) => {
      card.style.minHeight = Math.ceil(max) + 'px';
    });
  };

  equalize();
  window.addEventListener('resize', equalize);
});

/**
 * AI Assistant option cards: Open steps / Hide steps disclosure.
 */
document.addEventListener('DOMContentLoaded', () => {
  const toggles = document.querySelectorAll('.mint-ai-page .mint-ai-page__steps-toggle');

  const storageKey = (panelId) => 'mintlmsAiSteps:' + panelId;

  const readOpen = (panelId) => {
    try {
      return sessionStorage.getItem(storageKey(panelId)) === '1';
    } catch (e) {
      return false;
    }
  };

  const writeOpen = (panelId, open) => {
    try {
      sessionStorage.setItem(storageKey(panelId), open ? '1' : '0');
    } catch (e) {
      // Storage can be blocked; the toggle still works for this page view.
    }
  };

  const setOpen = (button, panel, open) => {
    const label = button.querySelector('.mint-ai-page__steps-toggle-label');
    const text = open
      ? (button.getAttribute('data-label-hide') || 'Hide steps')
      : (button.getAttribute('data-label-open') || 'Open steps');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (label) {
      label.textContent = text;
    } else {
      button.textContent = text;
    }
    if (open) {
      panel.removeAttribute('hidden');
    } else {
      panel.setAttribute('hidden', '');
    }
    const body = panel.closest('.mint-settings-card__body');
    if (body) {
      const hasNotice = Boolean(body.querySelector('.mint-ai-page__notice'));
      body.classList.toggle('mint-ai-page__card-body--collapsed', !open && !hasNotice);
    }
  };

  toggles.forEach((button) => {
    const panelId = button.getAttribute('aria-controls') || '';
    const panel = panelId ? document.getElementById(panelId) : null;
    if (!panel) {
      return;
    }

    setOpen(button, panel, readOpen(panelId));
    button.addEventListener('click', () => {
      const open = button.getAttribute('aria-expanded') !== 'true';
      setOpen(button, panel, open);
      writeOpen(panelId, open);
    });
  });
});
