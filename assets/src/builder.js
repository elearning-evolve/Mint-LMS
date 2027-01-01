import { getAdminConfig, joinRestUrl, mintApi, t } from './api.js';

export { getAdminConfig, mintApi, t };

function debounce(fn, delay) {
  let timer;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), delay);
  };
}

function fillI18n(template, ...values) {
  let text = String(template || '');
  values.forEach((value, index) => {
    const replacement = String(value);
    text = text.replace(new RegExp('%' + (index + 1) + '\\$s', 'g'), () => replacement);
  });
  if (values.length === 1) {
    text = text.replace(/%s/g, () => String(values[0]));
  }
  return text;
}

function mintEscapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function mintEscapeAttr(value) {
  return mintEscapeHtml(value).replace(/'/g, '&#39;');
}

function mintNormalizeLinkUrl(raw) {
  let value = String(raw || '').trim();
  if (!value) {
    return '';
  }
  if (value.indexOf('//') === 0) {
    value = 'https:' + value;
  }
  const schemeMatch = value.match(/^([a-zA-Z][a-zA-Z0-9+.-]*):/);
  if (schemeMatch) {
    const scheme = schemeMatch[1].toLowerCase();
    if (scheme.indexOf('.') !== -1) {
      value = 'https://' + value;
    } else if (scheme !== 'http' && scheme !== 'https' && scheme !== 'mailto') {
      return '';
    }
  } else {
    value = 'https://' + value;
  }
  return value;
}

function mintCaptureVisualRange(editor) {
  if (!editor) {
    return null;
  }
  const selection = window.getSelection();
  if (!selection || selection.rangeCount === 0) {
    return null;
  }
  const range = selection.getRangeAt(0);
  const node = range.commonAncestorContainer;
  if (node !== editor && !editor.contains(node)) {
    return null;
  }
  return range.cloneRange();
}

function mintPlaceCaretAtEnd(editor) {
  if (!editor) {
    return;
  }
  const range = document.createRange();
  range.selectNodeContents(editor);
  range.collapse(false);
  const selection = window.getSelection();
  if (!selection) {
    return;
  }
  selection.removeAllRanges();
  selection.addRange(range);
}

function mintRestoreVisualRange(editor, range) {
  if (!editor) {
    return;
  }
  editor.focus();
  if (!range) {
    return;
  }
  const selection = window.getSelection();
  if (!selection) {
    return;
  }
  selection.removeAllRanges();
  try {
    selection.addRange(range);
  } catch (err) {
    // Saved range can detach while the dialog is open.
    mintPlaceCaretAtEnd(editor);
  }
}

function mintCaptureTextareaSelection(textarea) {
  if (!textarea) {
    return { start: 0, end: 0 };
  }
  return {
    start: textarea.selectionStart ?? 0,
    end: textarea.selectionEnd ?? 0,
  };
}

function mintRestoreTextareaSelection(textarea, saved) {
  if (!textarea || !saved) {
    return;
  }
  textarea.focus();
  try {
    textarea.setSelectionRange(saved.start, saved.end);
  } catch (err) {
    // Ignore browsers that reject selection on a hidden field.
  }
}

function mintLinkWrapParts(url, selected) {
  const href = mintEscapeAttr(url);
  if (selected) {
    return {
      before: '<a href="' + href + '">',
      after: '</a>',
    };
  }
  return {
    before: '<a href="' + href + '">' + mintEscapeHtml(url) + '</a>',
    after: '',
  };
}

function mintApplyVisualLink(editor, range, url) {
  if (!editor) {
    return;
  }
  if (range) {
    mintRestoreVisualRange(editor, range);
  } else {
    editor.focus();
    mintPlaceCaretAtEnd(editor);
  }
  const selection = window.getSelection();
  const collapsed = !selection || selection.rangeCount === 0 || selection.isCollapsed;
  try {
    if (collapsed) {
      const parts = mintLinkWrapParts(url, '');
      document.execCommand('insertHTML', false, parts.before);
    } else {
      document.execCommand('createLink', false, url);
    }
  } catch (err) {
    // Ignore unsupported commands.
  }
  editor.focus();
}

function mintAnchorFromEditor(editor) {
  if (!editor) {
    return null;
  }
  const selection = window.getSelection();
  let node = selection && selection.anchorNode ? selection.anchorNode : null;
  if (!node) {
    return null;
  }
  if (node.nodeType === Node.TEXT_NODE) {
    node = node.parentElement;
  }
  if (!node || (node !== editor && !editor.contains(node))) {
    return null;
  }
  const link = node.closest ? node.closest('a') : null;
  return link && editor.contains(link) ? link : null;
}

function mintSelectAnchor(link) {
  if (!link) {
    return null;
  }
  const range = document.createRange();
  range.selectNodeContents(link);
  const selection = window.getSelection();
  if (!selection) {
    return range.cloneRange();
  }
  selection.removeAllRanges();
  selection.addRange(range);
  return range.cloneRange();
}

function mintUnlinkVisual(editor, range) {
  if (!editor) {
    return;
  }
  mintRestoreVisualRange(editor, range);
  try {
    document.execCommand('unlink', false, null);
  } catch (err) {
    // Ignore unsupported commands.
  }
  editor.focus();
}

function mintFindTextareaLink(value, start, end) {
  const text = String(value || '');
  const pattern = /<a\b[^>]*href\s*=\s*(["'])([\s\S]*?)\1[^>]*>([\s\S]*?)<\/a>/gi;
  let match = pattern.exec(text);
  while (match) {
    const from = match.index;
    const to = from + match[0].length;
    if (start >= from && end <= to) {
      return {
        start: from,
        end: to,
        href: match[2],
        inner: match[3],
      };
    }
    match = pattern.exec(text);
  }
  return null;
}

function mintReplaceTextareaRange(value, start, end, replacement) {
  return String(value || '').slice(0, start) + replacement + String(value || '').slice(end);
}

function mintLinkButtonTitle(active, url, fallback) {
  if (active && url) {
    return url;
  }
  return fallback;
}

function mintConfirmDialogs(ids) {
  const dangerDialog = '#' + ids.dangerDialog;
  const dangerCancel = '#' + ids.dangerCancel;
  const linkDialog = '#' + ids.linkDialog;
  const linkInput = '#' + ids.linkInput;

  return {
    dangerConfirm: {
      open: false,
      title: '',
      body: '',
      confirmLabel: '',
      trigger: null,
      _resolver: null,
    },
    linkPrompt: {
      open: false,
      value: '',
      error: false,
      editing: false,
      allowEmpty: false,
      trigger: null,
      _resolver: null,
    },

    confirmDialogFocusables(selector) {
      const dialog = document.querySelector(selector);
      if (!dialog) return [];
      return Array.from(
        dialog.querySelectorAll('button, input, [href], [tabindex]:not([tabindex="-1"])')
      ).filter((el) => {
        if (el.disabled || el.getAttribute('aria-hidden') === 'true') return false;
        return el.tabIndex !== -1;
      });
    },

    trapConfirmFocus(event, open, selector) {
      if (!open || event.key !== 'Tab') return;
      const nodes = this.confirmDialogFocusables(selector);
      if (!nodes.length) return;
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    },

    restoreConfirmTrigger(trigger) {
      this.$nextTick(() => {
        if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
          trigger.focus();
        }
      });
    },

    confirmDanger({ title, body, confirmLabel }) {
      return new Promise((resolve) => {
        if (this.dangerConfirm?._resolver) {
          this.dangerConfirm._resolver(false);
        }
        this.dangerConfirm = {
          open: true,
          title: title || '',
          body: body || '',
          confirmLabel: confirmLabel || '',
          trigger: document.activeElement,
          _resolver: resolve,
        };
        this.$nextTick(() => {
          document.querySelector(dangerCancel)?.focus();
        });
      });
    },

    cancelDangerConfirm() {
      if (!this.dangerConfirm.open) return;
      const resolve = this.dangerConfirm._resolver;
      const trigger = this.dangerConfirm.trigger;
      this.dangerConfirm.open = false;
      this.dangerConfirm._resolver = null;
      this.dangerConfirm.trigger = null;
      if (typeof resolve === 'function') resolve(false);
      this.restoreConfirmTrigger(trigger);
    },

    acceptDangerConfirm() {
      if (!this.dangerConfirm.open) return;
      const resolve = this.dangerConfirm._resolver;
      const trigger = this.dangerConfirm.trigger;
      this.dangerConfirm.open = false;
      this.dangerConfirm._resolver = null;
      this.dangerConfirm.trigger = null;
      if (typeof resolve === 'function') resolve(true);
      this.restoreConfirmTrigger(trigger);
    },

    trapDangerConfirmFocus(event) {
      this.trapConfirmFocus(event, this.dangerConfirm.open, dangerDialog);
    },

    askLinkUrl(defaultValue = '', options = {}) {
      const allowEmpty = !!(options && options.allowEmpty);
      return new Promise((resolve) => {
        if (this.linkPrompt?._resolver) {
          this.linkPrompt._resolver(null);
        }
        this.linkPrompt = {
          open: true,
          value: defaultValue || '',
          error: false,
          editing: allowEmpty,
          allowEmpty,
          trigger: document.activeElement,
          _resolver: resolve,
        };
        this.$nextTick(() => {
          const input = document.querySelector(linkInput);
          if (input) {
            input.focus();
            input.select();
          }
        });
      });
    },

    cancelLinkPrompt() {
      if (!this.linkPrompt.open) return;
      const resolve = this.linkPrompt._resolver;
      this.linkPrompt.open = false;
      this.linkPrompt.error = false;
      this.linkPrompt.editing = false;
      this.linkPrompt.allowEmpty = false;
      this.linkPrompt._resolver = null;
      this.linkPrompt.trigger = null;
      if (typeof resolve === 'function') resolve(null);
    },

    acceptLinkPrompt() {
      if (!this.linkPrompt.open) return;
      const raw = String(this.linkPrompt.value || '').trim();
      const allowEmpty = !!this.linkPrompt.allowEmpty;
      let resolved = '';
      if ('' === raw && allowEmpty) {
        resolved = '';
      } else {
        resolved = mintNormalizeLinkUrl(this.linkPrompt.value);
        if (!resolved) {
          this.linkPrompt.error = true;
          this.$nextTick(() => {
            const input = document.querySelector(linkInput);
            if (input) {
              input.focus();
            }
          });
          return;
        }
      }
      const resolve = this.linkPrompt._resolver;
      this.linkPrompt.open = false;
      this.linkPrompt.error = false;
      this.linkPrompt.editing = false;
      this.linkPrompt.allowEmpty = false;
      this.linkPrompt._resolver = null;
      this.linkPrompt.trigger = null;
      if (typeof resolve === 'function') resolve(resolved);
    },

    linkDialogTitle() {
      if (this.linkPrompt?.editing) {
        return this.t('editLinkTitle', 'Edit link');
      }
      return this.t('enterUrlTitle', 'Add a link');
    },

    linkDialogSubmitLabel() {
      if (this.linkPrompt?.editing) {
        return this.t('saveLink', 'Save link');
      }
      return this.t('insertLink', 'Insert link');
    },

    trapLinkPromptFocus(event) {
      this.trapConfirmFocus(event, this.linkPrompt.open, linkDialog);
    },
  };
}

const MINT_LINK_EDITOR_SELECTOR = [
  '#mint_question_prompt_visual',
  '#mint_course_materials_visual',
  '#mint_quiz_materials_visual',
  '[id^="mint-result-msg-visual-"]',
].join(',');

function mintLinkPopover() {
  return {
    linkPopover: {
      open: false,
      url: '',
      top: 0,
      left: 0,
      copied: false,
      editorId: '',
    },

    bindLinkPopover() {
      if (this._linkPopoverBound) {
        return;
      }
      this._linkPopoverBound = true;
      document.addEventListener('click', (event) => this.onLinkPopoverEditorClick(event), true);
      document.addEventListener('selectionchange', () => this.syncLinkPopoverFromCaret());
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && this.linkPopover.open) {
          this.closeLinkPopover();
        }
      });
      document.addEventListener('mousedown', (event) => {
        if (!this.linkPopover.open) {
          return;
        }
        const pop = document.getElementById(this.linkPopoverId());
        if (pop && pop.contains(event.target)) {
          return;
        }
        const link = event.target && event.target.closest ? event.target.closest('a') : null;
        const editor = link ? link.closest(MINT_LINK_EDITOR_SELECTOR) : null;
        if (editor) {
          return;
        }
        this.closeLinkPopover();
      });
    },

    linkPopoverId() {
      return this.linkPopoverDomId || 'mint-builder-link-popover';
    },

    linkPopoverOwns(editor) {
      if (!editor) {
        return false;
      }
      const owned = Array.isArray(this.linkPopoverEditors) ? this.linkPopoverEditors : [];
      return owned.some((selector) => editor.matches(selector));
    },

    onLinkPopoverEditorClick(event) {
      const link = event.target && event.target.closest ? event.target.closest('a') : null;
      if (!link) {
        return;
      }
      const editor = link.closest(MINT_LINK_EDITOR_SELECTOR);
      if (!editor || !editor.contains(link) || !this.linkPopoverOwns(editor)) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      this.openLinkPopover(link, editor);
    },

    syncLinkPopoverFromCaret() {
      const pop = document.getElementById(this.linkPopoverId());
      if (pop && pop.contains(document.activeElement)) {
        return;
      }
      const selection = window.getSelection();
      let node = selection && selection.anchorNode ? selection.anchorNode : null;
      if (node && node.nodeType === Node.TEXT_NODE) {
        node = node.parentElement;
      }
      const editor = node && node.closest ? node.closest(MINT_LINK_EDITOR_SELECTOR) : null;
      if (!editor || !this.linkPopoverOwns(editor)) {
        if (this.linkPopover.open) {
          this.closeLinkPopover();
        }
        return;
      }
      const link = mintAnchorFromEditor(editor);
      if (link) {
        this.openLinkPopover(link, editor);
        return;
      }
      if (this.linkPopover.open) {
        this.closeLinkPopover();
      }
    },

    openLinkPopover(link, editor) {
      const url = link.getAttribute('href') || '';
      const rect = link.getBoundingClientRect();
      this.linkPopover = {
        open: true,
        url,
        top: Math.round(rect.bottom + 6),
        left: Math.round(rect.left),
        copied: false,
        editorId: editor.id || '',
      };
      this._linkPopoverAnchor = link;
      this._linkPopoverEditor = editor;
      const place = () => this.placeLinkPopover(link);
      if (typeof this.$nextTick === 'function') {
        this.$nextTick(place);
      } else {
        place();
      }
    },

    placeLinkPopover(link) {
      const pop = document.getElementById(this.linkPopoverId());
      if (!pop || !link || !this.linkPopover.open) {
        return;
      }
      const rect = link.getBoundingClientRect();
      const width = pop.offsetWidth || 320;
      const height = pop.offsetHeight || 96;
      const margin = 8;
      let left = rect.left;
      let top = rect.bottom + 6;
      if (left + width > window.innerWidth - margin) {
        left = window.innerWidth - width - margin;
      }
      if (left < margin) {
        left = margin;
      }
      if (top + height > window.innerHeight - margin) {
        top = rect.top - height - 6;
      }
      if (top < margin) {
        top = margin;
      }
      this.linkPopover.top = Math.round(top);
      this.linkPopover.left = Math.round(left);
    },

    closeLinkPopover() {
      this.linkPopover.open = false;
      this.linkPopover.copied = false;
      this._linkPopoverAnchor = null;
      this._linkPopoverEditor = null;
    },

    openLinkPopoverUrl() {
      const url = String(this.linkPopover.url || '').trim();
      if (!url || /^javascript:/i.test(url)) {
        return;
      }
      const link = document.createElement('a');
      link.href = url;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      document.body.appendChild(link);
      link.click();
      link.remove();
    },

    async copyLinkPopoverUrl() {
      const url = this.linkPopover.url;
      if (!url) {
        return;
      }
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(url);
        } else {
          const input = document.createElement('textarea');
          input.value = url;
          input.setAttribute('readonly', 'readonly');
          document.body.appendChild(input);
          input.select();
          document.execCommand('copy');
          input.remove();
        }
        this.linkPopover.copied = true;
        window.setTimeout(() => {
          this.linkPopover.copied = false;
        }, 1500);
      } catch (err) {
        window.MintLMS?.toast?.error?.(this.t('copyLinkFailed', 'Could not copy the link'));
      }
    },

    async editLinkPopover() {
      const editor = this._linkPopoverEditor;
      const link = this._linkPopoverAnchor;
      if (!editor || !link) {
        return;
      }
      mintSelectAnchor(link);
      this.closeLinkPopover();
      if (editor.id === 'mint_question_prompt_visual' && typeof this.insertQuestionLink === 'function') {
        await this.insertQuestionLink();
        return;
      }
      if (editor.id === 'mint_course_materials_visual' && typeof this.insertMaterialsLink === 'function') {
        await this.insertMaterialsLink();
        return;
      }
      if (editor.id === 'mint_quiz_materials_visual' && typeof this.insertQuizMaterialsLink === 'function') {
        await this.insertQuizMaterialsLink();
        return;
      }
      if (editor.id.indexOf('mint-result-msg-visual-') === 0 && typeof this.insertResultMessageLink === 'function') {
        const index = Number(editor.id.replace('mint-result-msg-visual-', ''));
        await this.insertResultMessageLink(index);
      }
    },

    removeLinkPopover() {
      const editor = this._linkPopoverEditor;
      const link = this._linkPopoverAnchor;
      if (!editor || !link) {
        this.closeLinkPopover();
        return;
      }
      const range = mintSelectAnchor(link);
      mintUnlinkVisual(editor, range);
      editor.dispatchEvent(new Event('input', { bubbles: true }));
      this.closeLinkPopover();
    },
  };
}

/** In-place save feedback (no full page reload — Publish-style UX). */
function mintToastSaved(message = 'Changes saved') {
  window.MintLMS?.toast?.success?.(message);
}

function courseBuilder(courseId, opts = {}) {
  const config = getAdminConfig();
  let sectionSortable = null;
  const lessonSortables = new Map();
  let treePageSectionSortable = null;
  const treePageLessonSortables = new Map();
  const treePageQuizSortables = new Map();
  const treePageQuestionSortables = new Map();
  let answerOptionSortable = null;
  const standaloneLessonId = Number(opts?.lessonId) || 0;

  return {
    ...mintConfirmDialogs({
      dangerDialog: 'mint-builder-danger-dialog',
      dangerCancel: 'mint-builder-danger-cancel',
      linkDialog: 'mint-builder-link-dialog',
      linkInput: 'mint-builder-link-url',
    }),
    ...mintLinkPopover(),
    linkPopoverDomId: 'mint-builder-link-popover',
    linkPopoverEditors: ['#mint_question_prompt_visual', '#mint_quiz_materials_visual', '[id^="mint-result-msg-visual-"]'],
    courseId,
    standaloneLessonId,
    // Library editors (lesson / quiz / question) use courseId 0 — including quiz with lesson_id=0.
    isStandalone: !Number(courseId),
    /** wp_localize_script strings — use in templates: t('untitledCourse') */
    t,
    attach: { courseId: 0, sectionId: 0, lessonId: 0, quizId: 0, changing: false },
    /** Hint for Attach-to-Lesson when creating a quiz from a lesson context. */
    suggestedAttachLessonId: 0,
    /** Hint for Attach-to-Quiz when creating a question from a quiz context. */
    suggestedAttachQuizId: 0,
    attachCourses: [],
    attachSections: [],
    attachLessons: [],
    attachQuizzes: [],
    attachCourseSearch: '',
    attachSectionSearch: '',
    attachLessonSearch: '',
    attachQuizSearch: '',
    attaching: false,
    /** Quiz "Attach to Lesson" dropdown open state (root scope — avoid nested x-data). */
    quizAttachMenuOpen: false,
    questionAttachMenuOpen: false,
    lessonSectionAttachMenuOpen: false,
    course: {},
    draftCounts: { lessons: 0, quizzes: 0, questions: 0 },
    publishConfirm: { open: false, includeDrafts: false, counts: '' },
    publishConfirmTrigger: null,
    publishSkipped: [],
    sections: [],
    loading: true,
    error: '',
    saveStatus: '',
    passPercentError: '',
    publishing: false,
		addingSection: false,
    addingLesson: false,
    /** Top builder nav dropdown menus (Section / Lesson / Quiz / Question / Tree). */
    navMenus: {
      section: false,
      lesson: false,
      quiz: false,
      question: false,
      tree: false,
    },
    selected: null,
    expanded: {},
    /** Lesson tree branches (quiz/question children). Keys are lesson ids; default expanded. */
    expandedLessons: {},
    /** Quiz tree branches (question children). Keys are quiz ids; default expanded. */
    expandedQuizzes: {},
    editingKey: '',
    editingValue: '',
    linkedCourseId: 0,
    linkedCourseTitle: '',
    previewUrl: '',
    lessonMode: 'text',
    lessonTab: 'written',
    editorView: 'visual',
    lessonTinyMceReady: false,
    questionTinyMceReady: false,
    lessonEditorMarks: {
      bold: false,
      italic: false,
      h2: false,
      ul: false,
      ol: false,
      link: false,
      linkUrl: '',
    },
    questionEditorMarks: {
      bold: false,
      italic: false,
      h2: false,
      ul: false,
      ol: false,
      link: false,
      linkUrl: '',
    },
    quizMaterialsLink: false,
    quizMaterialsLinkUrl: '',
    resultMessageLinkIndex: -1,
    resultMessageLinkUrl: '',
    formatMenuOpen: false,
    formatLabel: 'Paragraph',
    formatOptions: [
      { label: 'Paragraph', value: 'p', size: '14px', weight: '500' },
      { label: 'Heading 1', value: 'h1', size: '20px', weight: '700' },
      { label: 'Heading 2', value: 'h2', size: '16px', weight: '700' },
      { label: 'Heading 3', value: 'h3', size: '16px', weight: '700' },
      { label: 'Heading 4', value: 'h4', size: '16px', weight: '700' },
      { label: 'Heading 5', value: 'h5', size: '14px', weight: '700' },
      { label: 'Preformatted', value: 'pre', size: '14px', weight: '500' },
    ],
    codeTags: ['b', 'i', 'link', 'b-quote', 'del', 'ins', 'img', 'ul', 'ol', 'li', 'code', 'more', 'close tags'],
    lessonQuiz: null,
    quizLoading: false,
    quizSaving: false,
    fromLessons: false,
    fromQuizzes: false,
    fromQuestions: false,
    /** Course-builder Quiz click (not Quizzes list) — keep Course›Lesson›Quiz focus. */
    fromBuilderOrigin: false,
    /** Standalone lesson → Add Quiz — keep Lesson›Quiz hierarchy. */
    fromLessonOrigin: false,
    fromQuizOrigin: false,
    selectionOrigin: '',
    preferredLessonTab: null,
    openQuizEditor: false,
    courseQuizzes: [],
    courseQuestions: [],
    questionSearch: '',
    activeQuestion: null,
    questionAnswerReady: false,
    questionEditorView: 'visual',
    questionFormatMenuOpen: false,
    questionFormatLabel: 'Paragraph',
    essaySubmitOpen: false,
    essayGradingOpen: false,
    essayGradingModes: [
      '-- Select --',
      'Not Graded, No Points Awarded',
      'Not Graded, Full Points Awarded',
      'Graded, Full Points Awarded',
    ],
    quizSearch: '',
    contentsSearch: '',
    overviewKind: null,
    overviewSearch: '',
    /** Lessons Overview filter: '' = all lessons, 'ungrouped' = section 0 only. */
    overviewLessonFilter: '',
    /** Quizzes Overview fill filter: all | empty | with_questions */
    overviewQuizFilter: 'all',
    overviewPage: 1,
    overviewPageSize: 10,
    /**
     * Quizzes-library / standalone quiz Overview focus.
     * When set, Overview lists only this quiz (+ its questions) — not the full library,
     * and not sibling quizzes from an attached lesson.
     */
    overviewFocusQuizId: 0,
    /**
     * Last Course Builder place (editor or overview) before Settings / Hierarchy.
     * In-memory SPA restore; mirrored in query args when possible.
     */
    builderReturnSnapshot: null,
    /** Full-page Quiz Settings (rules / progression) — opened from Quiz builder. */
    quizSettingsView: false,
    /** Full-page Lesson Settings — opened from Lesson builder. */
    lessonSettingsView: false,
    /** Sticky Lesson Settings sidenav active section (display|access|drip). */
    lessonSettingsNavId: 'display',
    lessonSettingsNavLock: false,
    _lessonSettingsNavOnScroll: null,
    /** Sticky Quiz Settings sidenav active section (access|progression|display|results). */
    quizSettingsNavId: 'access',
    quizSettingsNavLock: false,
    _quizSettingsNavOnScroll: null,
    settingsAccordion: {
      lessonDisplay: true,
      lessonAccess: true,
      quizAccess: true,
      quizProgression: true,
      quizDisplay: true,
      quizResults: true,
    },
    settingsDropdowns: {
      prereq: false,
      cert: false,
      apply: false,
      disp: false,
      lessonCourse: false,
      lessonGroup: false,
    },
    quizMaterialsEditorView: 'visual',
    quizMaterialsFormatMenuOpen: false,
    quizMaterialsFormatLabel: 'Paragraph',
    quizMaterialsFormatOptions: [
      { label: 'Paragraph', value: 'p' },
      { label: 'Heading 2', value: 'h2' },
      { label: 'Heading 3', value: 'h3' },
      { label: 'Heading 4', value: 'h4' },
    ],
    quizMaterialsCodeTags: ['b', 'i', 'link', 'ul', 'ol', 'li', 'code', 'img'],
    addingCourseQuiz: false,
    /** Mint “Move to trash” confirm — Course Hierarchy Remove only. */
    trashConfirm: {
      open: false,
      title: '',
      name: '',
      body: '',
      note: '',
      countLabel: '',
      busy: false,
      tossing: false,
      _resolver: null,
    },
    /** Detach confirm — Lesson Group / Lesson / Quiz list Remove (not trash). */
    detachConfirm: {
      open: false,
      title: '',
      name: '',
      body: '',
      note: '',
      countLabel: '',
      confirmLabel: '',
      busy: false,
      _resolver: null,
    },
    /** Mint “Move linked item” confirm (Add Existing when already associated). */
    moveConfirm: {
      open: false,
      title: '',
      itemTitle: '',
      linkedLabel: '',
      linkedName: '',
      groupSentence: '',
      note: '',
      countLabel: '',
      busy: false,
      item: null,
    },
    /** Parent → “Add existing …” picker (lesson group / lesson / quiz). */
    existingPicker: {
      open: false,
      kind: '', // lesson | quiz | question
      title: '',
      search: '',
      loading: false,
      busy: false,
      items: [],
      addedIds: [],
      error: '',
      targetSectionId: 0,
      targetLessonId: 0,
      targetQuizId: 0,
      page: 1,
      perPage: 6,
    },
    /** Inline “Quiz title + Save” row inside lesson Quizzes card. */
    lessonQuizDraftOpen: false,
    lessonQuizDraftTitle: '',
    /** Inline “Question title + Save” row inside quiz Questions card. */
    quizQuestionDraftOpen: false,
    quizQuestionDraftTitle: '',
    /** Inline create row on Course Hierarchy full page: { kind:'lesson', sectionId } */
    treePageInlineAdd: null,
    treePageInlineTitle: '',
    editorReady: false,
    questionEditorReady: false,

    previewPageBaseUrl() {
      return String(config.urls.playerPage || config.urls.catalogPage || '').replace(/\/+$/, '');
    },

    buildPreviewUrl() {
      const base = this.previewPageBaseUrl();
      if (!base) return '#';

      const courseId =
        Number(this.courseId) ||
        Number(this.linkedCourseId) ||
        Number(this.selectedLesson?.courseId) ||
        Number(this.lessonQuiz?.courseId) ||
        0;

      const params = new URLSearchParams();
      if (courseId > 0) {
        params.set('mintlms_course', String(courseId));
        params.set('mint_course', String(courseId));
      }

      const selected = this.selected;
      const quizId = Number(this.lessonQuiz?.id || selected?.quizId || 0);
      const questionId =
        Number(this.activeQuestion?.id) ||
        Number(selected?.questionId) ||
        Number(selected?.type === 'question' ? selected.id : 0) ||
        0;

      let lessonId =
        Number(selected?.lessonId) ||
        Number(this.lessonQuiz?.lessonId) ||
        Number(this.selectedLesson?.id) ||
        Number(this.standaloneLessonId) ||
        0;

      if (selected?.type === 'lesson') {
        lessonId = Number(selected.id) || lessonId;
      }

      const wantQuiz =
        selected?.type === 'quiz' ||
        selected?.type === 'question' ||
        this.questionEditorActive ||
        this.fromQuestions ||
        this.quizEditorActive ||
        this.fromQuizzes ||
        this.lessonTab === 'quiz' ||
        (this.openQuizEditor && quizId > 0);

      if (wantQuiz) {
        if (quizId <= 0 && lessonId <= 0) return '#';
        params.set('mint_preview', 'quiz');
        const quizMeta = this.lessonQuiz || this.selected || {};
        const realLessonParent =
          lessonId > 0 &&
          !this.quizUsesDisposableHost() &&
          (this.quizHasRealLessonParent() || this.isLinkedCourseQuiz(quizMeta));
        if (realLessonParent) params.set('mint_lesson', String(lessonId));
        if (quizId > 0) params.set('mint_quiz', String(quizId));
        if (questionId > 0) params.set('mint_question', String(questionId));
      } else if (lessonId > 0) {
        params.set('mint_preview', 'lesson');
        params.set('mint_lesson', String(lessonId));
      } else {
        return '#';
      }

      try {
        const url = new URL(base, window.location.origin);
        params.forEach((value, key) => url.searchParams.set(key, value));
        return url.toString();
      } catch {
        const join = base.includes('?') ? '&' : '?';
        return `${base}${join}${params.toString()}`;
      }
    },

    refreshPreviewUrl() {
      this.previewUrl = this.buildPreviewUrl();
    },

    openBuilderPreview(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (this.selected?.type === 'question' || this.questionEditorActive) {
        return;
      }
      const url = this.buildPreviewUrl();
      this.previewUrl = url;
      if (!url || url === '#') {
        const needsQuizContext =
          this.selected?.type === 'quiz' ||
          this.quizEditorActive ||
          this.fromQuizzes ||
          this.lessonTab === 'quiz';
        window.MintLMS?.toast?.error?.(
          needsQuizContext
            ? 'Save the quiz first, then try Preview again.'
            : this.selected?.type === 'lesson'
              ? 'Save the lesson first, then try Preview again.'
              : 'Preview page is not configured.'
        );
        return;
      }
      window.open(url, '_blank', 'noopener,noreferrer');
    },

    firstLessonId() {
      for (const section of this.sections) {
        if (section.lessons && section.lessons.length > 0) {
          return section.lessons[0].id;
        }
      }
      return 0;
    },

    get selectedSection() {
      if (!this.selected || this.selected.type !== 'section') return null;
      return this.sections.find((s) => Number(s.id) === Number(this.selected.id)) || null;
    },

    get selectedLesson() {
      if (
        !this.selected ||
        (this.selected.type !== 'lesson' &&
          this.selected.type !== 'quiz' &&
          this.selected.type !== 'question')
      ) {
        return null;
      }
      const lessonId =
        this.selected.type === 'quiz' || this.selected.type === 'question'
          ? Number(this.selected.lessonId)
          : Number(this.selected.id);
      for (const section of this.sections) {
        const lesson = (section.lessons || []).find((item) => Number(item.id) === lessonId);
        if (lesson) return lesson;
      }
      return null;
    },

    get quizEditorActive() {
      return this.selected?.type === 'quiz';
    },

    get quizSettings() {
      if (this.lessonQuiz?.settings) {
        return this.lessonQuiz.settings;
      }
      if (!this._quizSettingsPlaceholder) {
        this._quizSettingsPlaceholder = this.emptyQuizSettings();
      }
      return this._quizSettingsPlaceholder;
    },

    async openQuizSettings() {
      // Overview / shell clears lessonQuiz — resolve existing quiz id and load it.
      // Do not block Settings behind Save/Publish; draft is enough.
      let quizId =
        Number(this.lessonQuiz?.id) ||
        Number(this.overviewFocusQuizId) ||
        Number(this.selected?.quizId) ||
        Number(this.selected?.type === 'quiz' ? this.selected?.id : 0) ||
        0;
      if (quizId <= 0) {
        try {
          const params = new URLSearchParams(window.location.search);
          quizId = parseInt(params.get('quiz_id') || '0', 10) || 0;
        } catch {
          quizId = 0;
        }
      }
      if (quizId > 0 && Number(this.lessonQuiz?.id) !== quizId) {
        try {
          const quiz = await mintApi(`quizzes/${quizId}`);
          this.lessonQuiz = this.normalizeQuiz(quiz);
          this.overviewFocusQuizId = quizId;
        } catch (err) {
          window.MintLMS?.toast?.error?.(err.message || 'Could not open Quiz Settings.');
          return;
        }
      }
      if (!this.lessonQuiz?.id) {
        // Brand-new quiz shell with no id yet — create a silent draft, then open Settings.
        try {
          await this.createQuiz({ silent: true });
        } catch {
          // createQuiz toasts on failure.
        }
      }
      if (!this.lessonQuiz?.id) {
        window.MintLMS?.toast?.error?.('Could not open Quiz Settings.');
        return;
      }
      this.ensureQuizResultMessagesOpen();
      this.teardownLessonSettingsNav();
      this.lessonSettingsView = false;
      this.quizSettingsView = true;
      this.quizSettingsNavId = this.quizSettingsNavIds()[0] || 'access';
      this.syncSettingsViewUrl();
      this.refreshPreviewUrl();
      this.$nextTick(() => {
        this.initQuizSettingsNav();
        if (this.lessonQuiz?.settings?.materialsEnabled) {
          this.mountQuizMaterialsEditor(this.lessonQuiz.settings.materialsContent || '');
        }
        (this.lessonQuiz?.settings?.resultMessages || []).forEach((row, index) => {
          if ((row?.editorView || 'visual') === 'visual') this.mountResultMessageVisual(index);
        });
      });
    },

    /** UI-only: keep graduation editors expanded when opening settings. */
    ensureQuizResultMessagesOpen() {
      if (!this.lessonQuiz?.settings) return;
      if (!Array.isArray(this.lessonQuiz.settings.resultMessages)) {
        this.lessonQuiz.settings.resultMessages = [
          { from: 0, message: '', open: true, editorView: 'visual' },
        ];
        return;
      }
      this.lessonQuiz.settings.resultMessages = this.lessonQuiz.settings.resultMessages.map((row) => ({
        from: Number(row?.from || 0),
        message: String(row?.message || ''),
        open: true,
        editorView: row?.editorView === 'code' ? 'code' : 'visual',
      }));
    },

    quizMaterialsVisualEl() {
      return document.getElementById('mint_quiz_materials_visual');
    },

    quizMaterialsCodeEl() {
      return document.getElementById('mint_quiz_materials_code');
    },

    sanitizeQuizMaterialsHtml(html) {
      const raw = String(html || '');
      if (!raw) return '';
      try {
        const doc = new DOMParser().parseFromString(raw, 'text/html');
        doc.querySelectorAll('script,style,iframe,object,embed').forEach((node) => node.remove());
        return (doc.body?.innerHTML || '').trim();
      } catch {
        return raw;
      }
    },

    mountQuizMaterialsEditor(html = '') {
      if (!this.lessonQuiz?.settings) return;
      const clean = this.sanitizeQuizMaterialsHtml(html);
      this.lessonQuiz.settings.materialsContent = clean;
      this.$nextTick(() => {
        const visual = this.quizMaterialsVisualEl();
        const code = this.quizMaterialsCodeEl();
        if (visual) visual.innerHTML = clean || '';
        if (code) code.value = clean;
      });
    },

    toggleQuizMaterialsEnabled() {
      if (!this.lessonQuiz?.settings) return;
      this.lessonQuiz.settings.materialsEnabled = !this.lessonQuiz.settings.materialsEnabled;
      if (this.lessonQuiz.settings.materialsEnabled) {
        this.$nextTick(() => this.mountQuizMaterialsEditor(this.lessonQuiz.settings.materialsContent || ''));
      }
    },

    pullQuizMaterialsContent() {
      if (!this.lessonQuiz?.settings) return;
      if (this.quizMaterialsEditorView === 'visual') {
        const visual = this.quizMaterialsVisualEl();
        this.lessonQuiz.settings.materialsContent = this.sanitizeQuizMaterialsHtml(visual?.innerHTML || '');
      } else {
        const code = this.quizMaterialsCodeEl();
        this.lessonQuiz.settings.materialsContent = this.sanitizeQuizMaterialsHtml(code?.value || '');
      }
    },

    onQuizMaterialsVisualInput() {
      if (!this.lessonQuiz?.settings) return;
      const visual = this.quizMaterialsVisualEl();
      this.lessonQuiz.settings.materialsContent = this.sanitizeQuizMaterialsHtml(visual?.innerHTML || '');
    },

    onQuizMaterialsCodeInput(event) {
      if (!this.lessonQuiz?.settings) return;
      this.lessonQuiz.settings.materialsContent = this.sanitizeQuizMaterialsHtml(event?.target?.value || '');
    },

    setQuizMaterialsEditorView(view) {
      this.pullQuizMaterialsContent();
      this.quizMaterialsEditorView = view === 'code' ? 'code' : 'visual';
      this.quizMaterialsFormatMenuOpen = false;
      this.$nextTick(() => {
        const clean = this.sanitizeQuizMaterialsHtml(this.lessonQuiz?.settings?.materialsContent || '');
        const visual = this.quizMaterialsVisualEl();
        const code = this.quizMaterialsCodeEl();
        if (this.quizMaterialsEditorView === 'visual' && visual) visual.innerHTML = clean || '';
        if (code) code.value = clean;
      });
    },

    focusQuizMaterialsVisual() {
      const el = this.quizMaterialsVisualEl();
      if (!el) return;
      el.focus();
    },

    runQuizMaterialsCommand(command) {
      if (this.quizMaterialsEditorView !== 'visual') return;
      this.focusQuizMaterialsVisual();
      try {
        document.execCommand(command, false, null);
      } catch {
        /* ignore */
      }
      this.onQuizMaterialsVisualInput();
    },

    applyQuizMaterialsFormat(option) {
      this.quizMaterialsFormatLabel = option.label;
      this.quizMaterialsFormatMenuOpen = false;
      if (this.quizMaterialsEditorView !== 'visual') return;
      this.focusQuizMaterialsVisual();
      const tag = option?.value || 'p';
      try {
        document.execCommand('formatBlock', false, `<${tag}>`);
      } catch {
        try {
          document.execCommand('formatBlock', false, tag);
        } catch {
          /* ignore */
        }
      }
      this.onQuizMaterialsVisualInput();
    },

    async insertQuizMaterialsLink() {
      const visual = this.quizMaterialsEditorView === 'visual';
      const editor = this.quizMaterialsVisualEl();
      const textarea = this.quizMaterialsCodeEl();
      const link = visual ? mintAnchorFromEditor(editor) : null;
      const savedRange = visual ? (link ? mintSelectAnchor(link) : mintCaptureVisualRange(editor)) : null;
      const savedSel = visual ? null : mintCaptureTextareaSelection(textarea);
      const codeLink = visual ? null : mintFindTextareaLink(textarea?.value || '', savedSel.start, savedSel.end);
      const current = link ? (link.getAttribute('href') || '') : (codeLink ? codeLink.href : '');
      const url = await this.askLinkUrl(current, { allowEmpty: !!current || !!link || !!codeLink });
      if (url === null) {
        if (visual) {
          mintRestoreVisualRange(editor, savedRange);
        } else {
          mintRestoreTextareaSelection(textarea, savedSel);
        }
        return;
      }
      if (visual) {
        if ('' === url) {
          mintUnlinkVisual(editor, savedRange);
        } else {
          mintApplyVisualLink(editor, savedRange, url);
        }
        this.onQuizMaterialsVisualInput();
        this.refreshQuizMaterialsLinkMark();
        return;
      }
      if (codeLink) {
        const next = '' === url
          ? mintReplaceTextareaRange(textarea.value || '', codeLink.start, codeLink.end, codeLink.inner)
          : mintReplaceTextareaRange(
            textarea.value || '',
            codeLink.start,
            codeLink.end,
            '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
          );
        textarea.value = this.sanitizeQuizMaterialsHtml(next);
        if (this.lessonQuiz?.settings) {
          this.lessonQuiz.settings.materialsContent = textarea.value;
        }
        mintRestoreTextareaSelection(textarea, { start: codeLink.start, end: codeLink.start });
        return;
      }
      mintRestoreTextareaSelection(textarea, savedSel);
      const selected = (textarea?.value || '').slice(savedSel.start, savedSel.end);
      const parts = mintLinkWrapParts(url, selected);
      this.wrapQuizMaterialsCodeSelection(parts.before, parts.after, savedSel);
    },

    wrapQuizMaterialsCodeSelection(before, after = '', saved = null) {
      const textarea = this.quizMaterialsCodeEl();
      if (!textarea || !this.lessonQuiz?.settings) return;
      const start = saved ? saved.start : (textarea.selectionStart ?? 0);
      const end = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const value = textarea.value || '';
      const selected = value.slice(start, end);
      const next = this.sanitizeQuizMaterialsHtml(
        `${value.slice(0, start)}${before}${selected}${after}${value.slice(end)}`
      );
      textarea.value = next;
      this.lessonQuiz.settings.materialsContent = next;
    },

    insertQuizMaterialsCodeTag(tag) {
      if (tag === 'link') {
        this.insertQuizMaterialsLink();
        return;
      }
      if (tag === 'img') {
        this.addMediaToQuizMaterials();
        return;
      }
      const pairs = {
        b: ['<strong>', '</strong>'],
        i: ['<em>', '</em>'],
        ul: ['<ul>\n<li>', '</li>\n</ul>'],
        ol: ['<ol>\n<li>', '</li>\n</ol>'],
        li: ['<li>', '</li>'],
        code: ['<code>', '</code>'],
      };
      const pair = pairs[tag];
      if (pair) this.wrapQuizMaterialsCodeSelection(pair[0], pair[1]);
    },

    addMediaToQuizMaterials() {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Add media',
        button: { text: 'Insert into materials' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        let html = '';
        if (attachment.type === 'image') {
          html = `<img src="${attachment.url}" alt="${attachment.alt || attachment.title || ''}" />`;
        } else if (attachment.url) {
          html = `<a href="${attachment.url}">${attachment.title || attachment.filename || 'Download'}</a>`;
        }
        if (!html) return;
        this.setQuizMaterialsEditorView('visual');
        this.$nextTick(() => {
          this.focusQuizMaterialsVisual();
          try {
            document.execCommand('insertHTML', false, html);
          } catch {
            const el = this.quizMaterialsVisualEl();
            if (el) el.innerHTML = `${el.innerHTML || ''}${html}`;
          }
          this.onQuizMaterialsVisualInput();
        });
      });
      frame.open();
    },

    closeQuizSettings() {
      this.teardownQuizSettingsNav();
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.syncSettingsViewUrl();
      this.refreshPreviewUrl();
    },

    quizSettingsNavIds() {
      const ids = [];
      if (document.getElementById('mint-qs-access')) ids.push('access');
      ids.push('progression', 'display', 'results');
      return ids;
    },

    quizSettingsScrollRoot() {
      return this.lessonSettingsScrollRoot();
    },

    initQuizSettingsNav() {
      this.teardownQuizSettingsNav();
      if (!this.quizSettingsView) return;
      const ids = this.quizSettingsNavIds();
      const sections = ids
        .map((id) => document.getElementById(`mint-qs-${id}`))
        .filter(Boolean);
      if (!sections.length) return;

      const root = this.quizSettingsScrollRoot();
      const updateFromScroll = () => {
        if (this.quizSettingsNavLock) return;
        const rootTop = root ? root.getBoundingClientRect().top : 0;
        const marker = rootTop + 96;
        let active = ids[0];
        for (const el of sections) {
          if (el.getBoundingClientRect().top <= marker) {
            active = el.getAttribute('data-mint-qs-section') || active;
          }
        }
        if (active && active !== this.quizSettingsNavId) {
          this.quizSettingsNavId = active;
        }
      };

      this._quizSettingsNavOnScroll = updateFromScroll;
      if (root) {
        root.addEventListener('scroll', updateFromScroll, { passive: true });
      } else {
        window.addEventListener('scroll', updateFromScroll, { passive: true });
      }
      updateFromScroll();
    },

    teardownQuizSettingsNav() {
      if (!this._quizSettingsNavOnScroll) return;
      const root = this.quizSettingsScrollRoot();
      if (root) {
        root.removeEventListener('scroll', this._quizSettingsNavOnScroll);
      } else {
        window.removeEventListener('scroll', this._quizSettingsNavOnScroll);
      }
      this._quizSettingsNavOnScroll = null;
    },

    goQuizSettingsSection(id, event) {
      if (event) event.preventDefault();
      const el = document.getElementById(`mint-qs-${id}`);
      if (!el) return;
      this.quizSettingsNavId = id;
      this.quizSettingsNavLock = true;
      const root = this.quizSettingsScrollRoot();
      if (root) {
        const top =
          el.getBoundingClientRect().top -
          root.getBoundingClientRect().top +
          root.scrollTop -
          20;
        root.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
      } else {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      window.setTimeout(() => {
        this.quizSettingsNavLock = false;
      }, 700);
    },

    async openLessonSettings() {
      // Overview / shell may clear selection — restore the lesson before Settings.
      // Do not block Settings behind Save/Publish; draft is enough.
      let lessonId =
        Number(this.selectedLesson?.id) ||
        Number(this.standaloneLessonId) ||
        Number(this.selected?.type === 'lesson' ? this.selected?.id : 0) ||
        Number(this.selected?.lessonId) ||
        0;
      if (lessonId <= 0) {
        try {
          const params = new URLSearchParams(window.location.search);
          lessonId = parseInt(params.get('lesson_id') || '0', 10) || 0;
        } catch {
          lessonId = 0;
        }
      }
      if (lessonId > 0 && Number(this.selectedLesson?.id) !== lessonId) {
        const sectionId = this.resolveSectionIdForLesson(lessonId) || 0;
        this.selectItem('lesson', lessonId, sectionId);
        await this.$nextTick();
      }
      if (!this.selectedLesson?.id) {
        window.MintLMS?.toast?.error?.('Could not open Lesson Settings.');
        return;
      }
      this.ensureLessonSettings(this.selectedLesson);
      this.teardownQuizSettingsNav();
      this.quizSettingsView = false;
      this.lessonSettingsView = true;
      this.lessonSettingsNavId = 'display';
      this.syncSettingsViewUrl();
      this.settingsDropdowns.lessonCourse = false;
      this.settingsDropdowns.lessonGroup = false;
      this.attachCourseSearch = '';
      this.attachSectionSearch = '';
      this.refreshPreviewUrl();
      this.$nextTick(() => this.initLessonSettingsNav());
    },

    filteredAttachCourses() {
      const q = String(this.attachCourseSearch || '').trim().toLowerCase();
      const rows = Array.isArray(this.attachCourses) ? this.attachCourses : [];
      if (!q) return rows;
      return rows.filter((c) => String(c?.title || '').toLowerCase().includes(q));
    },

    filteredAttachSections() {
      const q = String(this.attachSectionSearch || '').trim().toLowerCase();
      const rows = Array.isArray(this.attachSections) ? this.attachSections : [];
      if (!q) return rows;
      return rows.filter((s) => String(s?.title || '').toLowerCase().includes(q));
    },

    filteredAttachLessons() {
      const q = String(this.attachLessonSearch || '').trim().toLowerCase();
      const rows = Array.isArray(this.attachLessons) ? this.attachLessons : [];
      if (!q) return rows;
      return rows.filter((l) => String(l?.title || '').toLowerCase().includes(q));
    },

    filteredAttachQuizzes() {
      const q = String(this.attachQuizSearch || '').trim().toLowerCase();
      const rows = Array.isArray(this.attachQuizzes) ? this.attachQuizzes : [];
      if (!q) return rows;
      return rows.filter((quiz) => String(quiz?.title || '').toLowerCase().includes(q));
    },

    focusAttachSearch(id) {
      this.$nextTick(() => {
        const el = document.getElementById(id);
        if (el) el.focus();
      });
    },

    openLessonCourseMenu() {
      this.settingsDropdowns.lessonGroup = false;
      this.settingsDropdowns.lessonCourse = !this.settingsDropdowns.lessonCourse;
      if (this.settingsDropdowns.lessonCourse) {
        this.attachCourseSearch = '';
        this.$nextTick(() => {
          const el =
            document.getElementById('mint-lesson-course-search') ||
            document.getElementById('mint-lesson-settings-course-search');
          if (el) el.focus();
        });
      }
    },

    openLessonGroupMenu() {
      if (!this.attach.courseId) return;
      this.settingsDropdowns.lessonCourse = false;
      this.settingsDropdowns.lessonGroup = !this.settingsDropdowns.lessonGroup;
      if (this.settingsDropdowns.lessonGroup) {
        this.attachSectionSearch = '';
        this.$nextTick(() => {
          const el =
            document.getElementById('mint-lesson-group-search') ||
            document.getElementById('mint-lesson-settings-group-search');
          if (el) el.focus();
        });
      }
    },

    openQuizLessonAttachMenu() {
      this.quizAttachMenuOpen = !this.quizAttachMenuOpen;
      this.questionAttachMenuOpen = false;
      this.lessonSectionAttachMenuOpen = false;
      if (this.quizAttachMenuOpen) {
        this.attachLessonSearch = '';
        this.focusAttachSearch('mint-quiz-attach-lesson-search');
      }
    },

    openQuestionQuizAttachMenu() {
      this.questionAttachMenuOpen = !this.questionAttachMenuOpen;
      this.quizAttachMenuOpen = false;
      this.lessonSectionAttachMenuOpen = false;
      if (this.questionAttachMenuOpen) {
        this.attachQuizSearch = '';
        this.focusAttachSearch('mint-question-attach-quiz-search');
      }
    },

    openLessonSectionAttachMenu() {
      this.lessonSectionAttachMenuOpen = !this.lessonSectionAttachMenuOpen;
      this.quizAttachMenuOpen = false;
      this.questionAttachMenuOpen = false;
      if (this.lessonSectionAttachMenuOpen) {
        this.attachSectionSearch = '';
        this.focusAttachSearch('mint-lesson-attach-section-search');
      }
    },

    closeLessonSettings() {
      this.teardownLessonSettingsNav();
      this.lessonSettingsView = false;
      this.syncSettingsViewUrl();
      this.refreshPreviewUrl();
    },

    lessonSettingsNavIds() {
      return ['display', 'access', 'drip'];
    },

    lessonSettingsScrollRoot() {
      const shell = document.querySelector('#mint-lms-root #mint-course-builder.mint-builder-shell');
      if (shell) {
        const overflowY = window.getComputedStyle(shell).overflowY;
        if (
          shell.classList.contains('mint-builder-shell--page-scroll') ||
          overflowY === 'auto' ||
          overflowY === 'scroll'
        ) {
          return shell;
        }
      }
      return document.querySelector('#mint-lms-root .mint-builder-settings-host') || null;
    },

    initLessonSettingsNav() {
      this.teardownLessonSettingsNav();
      if (!this.lessonSettingsView) return;
      const ids = this.lessonSettingsNavIds();
      const sections = ids
        .map((id) => document.getElementById(`mint-ls-${id}`))
        .filter(Boolean);
      if (!sections.length) return;

      const root = this.lessonSettingsScrollRoot();
      const updateFromScroll = () => {
        if (this.lessonSettingsNavLock) return;
        const rootTop = root ? root.getBoundingClientRect().top : 0;
        const marker = rootTop + 96;
        let active = ids[0];
        for (const el of sections) {
          if (el.getBoundingClientRect().top <= marker) {
            active = el.getAttribute('data-mint-ls-section') || active;
          }
        }
        if (active && active !== this.lessonSettingsNavId) {
          this.lessonSettingsNavId = active;
        }
      };

      this._lessonSettingsNavOnScroll = updateFromScroll;
      if (root) {
        root.addEventListener('scroll', updateFromScroll, { passive: true });
      } else {
        window.addEventListener('scroll', updateFromScroll, { passive: true });
      }
      updateFromScroll();
    },

    teardownLessonSettingsNav() {
      if (!this._lessonSettingsNavOnScroll) return;
      const root = this.lessonSettingsScrollRoot();
      if (root) {
        root.removeEventListener('scroll', this._lessonSettingsNavOnScroll);
      } else {
        window.removeEventListener('scroll', this._lessonSettingsNavOnScroll);
      }
      this._lessonSettingsNavOnScroll = null;
    },

    goLessonSettingsSection(id, event) {
      if (event) event.preventDefault();
      const el = document.getElementById(`mint-ls-${id}`);
      if (!el) return;
      this.lessonSettingsNavId = id;
      this.lessonSettingsNavLock = true;
      const root = this.lessonSettingsScrollRoot();
      if (root) {
        const top =
          el.getBoundingClientRect().top -
          root.getBoundingClientRect().top +
          root.scrollTop -
          20;
        root.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
      } else {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      window.setTimeout(() => {
        this.lessonSettingsNavLock = false;
      }, 700);
    },

    emptyLessonSettings() {
      return {
        materialsEnabled: false,
        materialsContent: '',
        videoProgression: false,
        videoUrl: '',
        videoTiming: 'before',
        videoAutoplay: false,
        videoControls: false,
        videoPauseHidden: false,
        videoResume: false,
        assignmentUploads: false,
        allowedFileTypes: '',
        maxFileSize: '',
        awardPoints: false,
        awardPointsValue: 10,
        grading: 'auto',
        maxFiles: 1,
        allowDeleteFiles: false,
        minTimeEnabled: false,
        minTimeHours: '00',
        minTimeMinutes: '00',
        minTimeSeconds: '00',
        sampleLesson: false,
        releaseSchedule: 'immediately',
        releaseDays: 0,
        releaseDate: '',
        externalLesson: false,
        externalType: 'virtual',
        requireAttendance: 'no',
      };
    },

    mergeLessonSettings(raw, lesson = null) {
      const base = this.emptyLessonSettings();
      const incoming = raw && typeof raw === 'object' ? raw : {};
      const merged = { ...base, ...incoming };
      if (lesson) {
        if (lesson.videoUrl && !merged.videoUrl) merged.videoUrl = lesson.videoUrl;
        merged.sampleLesson = !!lesson.isPreview;
        const days = lesson.availableAfterDays;
        if (days !== null && days !== undefined && Number(days) > 0 && !incoming.releaseSchedule) {
          merged.releaseSchedule = 'enrollment';
          merged.releaseDays = Number(days);
        }
      }
      return merged;
    },

    ensureLessonSettings(lesson) {
      if (!lesson) return;
      const base = this.emptyLessonSettings();
      const incoming = lesson.settings && typeof lesson.settings === 'object' ? lesson.settings : {};
      lesson.settings = { ...base, ...incoming };
      if (lesson.videoUrl && !lesson.settings.videoUrl) {
        lesson.settings.videoUrl = lesson.videoUrl;
      }
      lesson.settings.sampleLesson = !!lesson.isPreview;
      const days = lesson.availableAfterDays;
      if (days !== null && days !== undefined && Number(days) > 0) {
        lesson.settings.releaseSchedule = lesson.settings.releaseSchedule === 'specific_date'
          ? 'specific_date'
          : 'enrollment';
        lesson.settings.releaseDays = Number(days);
      } else if (!incoming.releaseSchedule) {
        lesson.settings.releaseSchedule = 'immediately';
      }
    },

    setLessonReleaseSchedule(schedule) {
      if (!this.selectedLesson) return;
      this.ensureLessonSettings(this.selectedLesson);
      this.selectedLesson.settings.releaseSchedule = schedule;
      if (schedule === 'immediately') {
        this.selectedLesson.availableAfterDays = null;
        this.selectedLesson.settings.releaseDays = 0;
      } else if (schedule === 'enrollment') {
        const days = Number(this.selectedLesson.settings.releaseDays || this.selectedLesson.availableAfterDays || 0);
        // First time on “days after enrolling” → default to 7 so the wait is obvious.
        this.selectedLesson.availableAfterDays = days > 0 ? days : 7;
        this.selectedLesson.settings.releaseDays = this.selectedLesson.availableAfterDays;
      }
      this.debouncedSaveLesson(this.selectedLesson);
    },

    onLessonDripInput() {
      if (!this.selectedLesson) return;
      this.ensureLessonSettings(this.selectedLesson);
      const days = this.selectedLesson.availableAfterDays;
      if (days === null || days === undefined || days === '' || Number(days) <= 0) {
        this.selectedLesson.settings.releaseSchedule = 'immediately';
        this.selectedLesson.settings.releaseDays = 0;
        this.selectedLesson.availableAfterDays = null;
      } else {
        this.selectedLesson.settings.releaseSchedule = 'enrollment';
        this.selectedLesson.settings.releaseDays = Number(days);
      }
      this.debouncedSaveLesson(this.selectedLesson);
    },

    lessonDripDaysValue() {
      const raw = this.selectedLesson?.availableAfterDays;
      if (raw === null || raw === undefined || raw === '') return 0;
      const n = parseInt(String(raw), 10);
      return Number.isFinite(n) && n > 0 ? n : 0;
    },

    lessonDripDaysDisplay() {
      return String(this.lessonDripDaysValue());
    },

    lessonDripDaysNote() {
      const n = this.lessonDripDaysValue();
      if (n <= 0) {
        return 'Opens right away after a student joins.';
      }
      return `Opens ${n} day${n === 1 ? '' : 's'} after a student joins.`;
    },

    lessonDripDayChips() {
      const current = this.lessonDripDaysValue();
      return [
        { label: '0', value: '0' },
        { label: '3', value: '3' },
        { label: '7', value: '7' },
        { label: '14', value: '14' },
        { label: '30', value: '30' },
      ].map((chip) => ({
        ...chip,
        active: current === Number(chip.value),
      }));
    },

    setLessonDripDays(value) {
      if (!this.selectedLesson) return;
      const cleaned = String(value ?? '').replace(/[^0-9]/g, '');
      const n = cleaned === '' ? 0 : parseInt(cleaned, 10);
      this.selectedLesson.availableAfterDays = n > 0 ? n : null;
      this.onLessonDripInput();
    },

    adjustLessonDripDays(delta) {
      const next = Math.max(0, this.lessonDripDaysValue() + Number(delta || 0));
      this.setLessonDripDays(String(next));
    },

    onLessonDripDaysField(event) {
      const raw = String(event?.target?.value ?? '').replace(/[^0-9]/g, '');
      this.setLessonDripDays(raw);
      if (event?.target) {
        event.target.value = this.lessonDripDaysDisplay();
      }
    },

    quizzesForSelectedLesson() {
      const lessonId = Number(this.selectedLesson?.id || 0);
      if (!lessonId) return [];
      return (this.courseQuizzes || []).filter((quiz) => Number(quiz.lessonId) === lessonId);
    },

    lessonQuizBadge() {
      return 'Quiz';
    },

    /** Label for the lesson-quiz row question chip (? icon + text). */
    lessonQuizQuestionLabel(quiz) {
      const fromSidebar = this.sidebarQuestionsForQuiz(quiz).length;
      const fromMeta = Number(quiz?.questionCount);
      const n = Math.max(
        fromSidebar,
        Number.isFinite(fromMeta) && fromMeta > 0 ? fromMeta : 0
      );
      if (n <= 0) return 'No question yet';
      return n === 1 ? '1 question' : `${n} questions`;
    },

    addNewQuizToLesson() {
      if (!this.selectedLesson?.id) {
        window.MintLMS?.toast?.error?.('Save the lesson first, then add a quiz.');
        return;
      }
      this.lessonQuizDraftOpen = true;
      this.lessonQuizDraftTitle = '';
      this.$nextTick(() => {
        const el = document.getElementById('mint-lesson-quiz-draft-title');
        if (el) el.focus();
      });
    },

    openExistingLessonPicker(sectionId = null) {
      const sid = Number(sectionId ?? this.selectedSection?.id ?? this.selected?.id) || 0;
      if (sid <= 0 || !Number(this.courseId)) {
        window.MintLMS?.toast?.error?.('Open a lesson group in a course to add an existing lesson.');
        return;
      }
      this.openExistingPicker({
        kind: 'lesson',
        title: 'Add existing lessons',
        targetSectionId: sid,
      });
    },

    openExistingQuizPicker(lessonId = null) {
      const lid = Number(lessonId ?? this.selectedLesson?.id) || 0;
      if (lid <= 0) {
        window.MintLMS?.toast?.error?.('Save the lesson first, then add an existing quiz.');
        return;
      }
      this.openExistingPicker({
        kind: 'quiz',
        title: 'Add existing quizzes',
        targetLessonId: lid,
      });
    },

    openExistingQuestionPicker(quizId = null) {
      const qid = Number(quizId ?? this.lessonQuiz?.id) || 0;
      if (qid <= 0) {
        window.MintLMS?.toast?.error?.('Save the quiz first, then add an existing question.');
        return;
      }
      this.openExistingPicker({
        kind: 'question',
        title: 'Add existing questions',
        targetQuizId: qid,
      });
    },

    openExistingPicker({ kind, title, targetSectionId = 0, targetLessonId = 0, targetQuizId = 0 }) {
      this.existingPicker = {
        open: true,
        kind,
        title: title || 'Add existing',
        search: '',
        loading: true,
        busy: false,
        items: [],
        addedIds: [],
        error: '',
        targetSectionId: Number(targetSectionId) || 0,
        targetLessonId: Number(targetLessonId) || 0,
        targetQuizId: Number(targetQuizId) || 0,
        page: 1,
        perPage: 6,
      };
      this.loadExistingPickerItems();
      this.$nextTick(() => {
        const input = document.querySelector('#mint-lms-root .mint-existing-picker__search-input');
        if (input) input.focus();
      });
    },

    closeExistingPicker() {
      if (this.existingPicker.busy) return;
      this.existingPicker.open = false;
      this.existingPicker.loading = false;
      this.existingPicker.busy = false;
      this.existingPicker.items = [];
      this.existingPicker.addedIds = [];
      this.existingPicker.error = '';
      this.existingPicker.search = '';
      this.existingPicker.page = 1;
    },

    filteredExistingPickerItems() {
      const q = String(this.existingPicker.search || '')
        .trim()
        .toLowerCase();
      const rows = Array.isArray(this.existingPicker.items) ? this.existingPicker.items : [];
      if (!q) return rows;
      return rows.filter((row) => String(row.title || '').toLowerCase().includes(q));
    },

    existingPickerPageTotal() {
      const per = Math.max(1, Number(this.existingPicker.perPage) || 6);
      const n = this.filteredExistingPickerItems().length;
      return Math.max(1, Math.ceil(n / per) || 1);
    },

    existingPickerCurrentPage() {
      const pages = this.existingPickerPageTotal();
      let page = Number(this.existingPicker.page) || 1;
      if (page > pages) page = pages;
      if (page < 1) page = 1;
      return page;
    },

    existingPickerPageLabel() {
      return `Page ${this.existingPickerCurrentPage()} of ${this.existingPickerPageTotal()}`;
    },

    pagedExistingPickerItems() {
      const per = Math.max(1, Number(this.existingPicker.perPage) || 6);
      const page = this.existingPickerCurrentPage();
      const rows = this.filteredExistingPickerItems();
      const start = (page - 1) * per;
      return rows.slice(start, start + per);
    },

    existingPickerPrevPage() {
      const page = Number(this.existingPicker.page) || 1;
      if (page <= 1) return;
      this.existingPicker.page = page - 1;
    },

    existingPickerNextPage() {
      const page = Number(this.existingPicker.page) || 1;
      const pages = this.existingPickerPageTotal();
      if (page >= pages) return;
      this.existingPicker.page = page + 1;
    },

    onExistingPickerSearchInput() {
      this.existingPicker.page = 1;
    },

    isExistingPickerAdded(item) {
      const id = Number(item?.id) || 0;
      if (!id) return false;
      const added = Array.isArray(this.existingPicker.addedIds) ? this.existingPicker.addedIds : [];
      return added.includes(id);
    },

    existingPickerSubtitle() {
      const kind = this.existingPicker.kind;
      if (kind === 'lesson') {
        return 'Pick from your lessons (including ones linked elsewhere). Each one is added to this lesson group.';
      }
      if (kind === 'quiz') {
        return 'Pick from your quizzes (including ones linked elsewhere). Each one is added to this lesson.';
      }
      return 'Pick from your questions (including ones linked elsewhere). Each one is added to this quiz.';
    },

    existingPickerSearchPlaceholder() {
      const kind = this.existingPicker.kind;
      if (kind === 'lesson') return 'Search lessons';
      if (kind === 'quiz') return 'Search quizzes';
      return 'Search questions';
    },

    existingPickerEmptyLabel() {
      const kind = this.existingPicker.kind;
      if (kind === 'lesson') return 'No lessons match your search.';
      if (kind === 'quiz') return 'No quizzes match your search.';
      return 'No questions match your search.';
    },

    existingPickerAddLabel() {
      const kind = this.existingPicker.kind;
      // Destination-aware CTA: child → parent (never a bare “Add”).
      if (kind === 'lesson') return 'Add to Lesson Group';
      if (kind === 'quiz') return 'Add to Lesson';
      return 'Add to Quiz';
    },

    existingPickerCountLabel() {
      const total = Array.isArray(this.existingPicker.items) ? this.existingPicker.items.length : 0;
      const added = Array.isArray(this.existingPicker.addedIds) ? this.existingPicker.addedIds.length : 0;
      const n = Math.max(0, total - added);
      return `${n} available`;
    },

    existingPickerBadge(item) {
      const kind = this.existingPicker.kind;
      if (kind === 'question') {
        if (item?.answerTypePending) return 'Answer type not set';
        if (item?.questionType === 'true_false') return 'True / False';
        if (item?.questionType === 'essay') return 'Essay answer';
        if (item?.questionType === 'mcq_multi') return 'Multiple choice';
        return 'Multiple choice';
      }
      if (kind === 'lesson') {
        if (item?.status === 'published') return 'Published';
        if (item?.status === 'draft') return 'Draft';
        if (item?.status === 'archived') return 'Archived';
        return item?.status ? String(item.status) : '';
      }
      if (kind === 'quiz') {
        if (item?.disposableHost || !(Number(item?.lessonId) > 0)) return 'Library';
        return 'Quiz';
      }
      return '';
    },

    async loadExistingPickerItems() {
      const kind = this.existingPicker.kind;
      if (!kind) return;
      this.existingPicker.loading = true;
      this.existingPicker.error = '';
      try {
        const type =
          kind === 'lesson' ? 'lessons' : kind === 'quiz' ? 'quizzes' : 'questions';
        const data = await mintApi(`content/${type}?per_page=100&status=all`);
        const rows = Array.isArray(data?.items) ? data.items : [];
        this.existingPicker.items = rows
          .map((row) => ({
            id: Number(row.id) || 0,
            title: row.title || `(no title)`,
            courseId: Number(row.courseId) || 0,
            sectionId: Number(row.sectionId) || 0,
            lessonId: Number(row.lessonId) || 0,
            quizId: Number(row.quizId) || 0,
            courseTitle: row.courseTitle || '',
            sectionTitle: row.sectionTitle || '',
            lessonTitle: row.lessonTitle || '',
            quizTitle: row.quizTitle || '',
            disposableHost: !!row.disposableHost,
            status: row.status || '',
            questionType: row.questionType || '',
            answerTypePending: !!row.answerTypePending,
          }))
          .filter((row) => this.isExistingPickerCandidate(row));
      } catch (err) {
        this.existingPicker.items = [];
        this.existingPicker.error = err.message || 'Could not load items.';
      } finally {
        this.existingPicker.loading = false;
      }
    },

    isExistingPickerCandidate(row) {
      if (!row?.id || row.status === 'trashed') return false;
      const courseId = Number(this.courseId) || 0;
      const rowCourse = Number(row.courseId) || 0;
      const kind = this.existingPicker.kind;
      // Lifter-style move: show library + other parents/courses.
      // Only hide trash, disposable lesson hosts, and items already on *this* parent.
      if (kind === 'lesson') {
        // Do NOT hide unassociated (courseId 0) lessons — including quiz host
        // shells that appear as "New Lesson" drafts in the Lessons list. Adding
        // them here claims them into this group. Only skip rows already in
        // *this* lesson group.
        const sid = Number(this.existingPicker.targetSectionId) || 0;
        if (sid > 0 && Number(row.sectionId) === sid && rowCourse === courseId && courseId > 0) {
          return false;
        }
        return true;
      }
      if (kind === 'quiz') {
        const lid = Number(this.existingPicker.targetLessonId) || 0;
        if (Number(row.lessonId) === lid && lid > 0 && !row.disposableHost) return false;
        return true;
      }
      const qid = Number(this.existingPicker.targetQuizId) || 0;
      if (Number(row.quizId) === qid && qid > 0 && !row.disposableHost) return false;
      return true;
    },

    needsExistingMoveConfirm(item) {
      const kind = this.existingPicker.kind;
      if (kind === 'lesson') {
        const courseId = Number(item.courseId) || 0;
        const sectionId = Number(item.sectionId) || 0;
        const targetSection = Number(this.existingPicker.targetSectionId) || 0;
        if (courseId <= 0) return false;
        return (
          courseId !== Number(this.courseId) ||
          sectionId !== targetSection
        );
      }
      if (kind === 'quiz') {
        if (item.disposableHost) return false;
        const lessonId = Number(item.lessonId) || 0;
        return lessonId > 0 && lessonId !== Number(this.existingPicker.targetLessonId);
      }
      if (item.disposableHost) return false;
      const quizId = Number(item.quizId) || 0;
      return quizId > 0 && quizId !== Number(this.existingPicker.targetQuizId);
    },

    async addExistingPickerItem(item) {
      const id = Number(item?.id) || 0;
      if (!id || this.existingPicker.busy || this.isExistingPickerAdded(item) || this.moveConfirm.open) {
        return;
      }
      if (this.needsExistingMoveConfirm(item)) {
        this.openMoveConfirm(item);
        return;
      }
      try {
        await this.runExistingPickerAttach(item);
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not add item.');
      }
    },

    openMoveConfirm(item) {
      const kind = this.existingPicker.kind;
      const itemTitle = String(item?.title || '').trim() || '(no title)';
      let title = '';
      let linkedLabel = '';
      let linkedName = '';
      let groupSentence = '';
      let note = '';

      if (kind === 'lesson') {
        const courseTitle = String(item?.courseTitle || '').trim() || 'another course';
        const sectionTitle = String(item?.sectionTitle || '').trim();
        const sameCourse = Number(item?.courseId) === Number(this.courseId) && Number(this.courseId) > 0;
        if (sameCourse) {
          title = 'This lesson is linked to another lesson group';
          linkedLabel = 'the lesson group';
          linkedName = sectionTitle || 'another lesson group';
        } else {
          title = 'This lesson is linked to another course';
          linkedLabel = 'the course';
          linkedName = courseTitle;
          if (sectionTitle && Number(item?.sectionId) > 0) {
            groupSentence = sectionTitle;
          }
        }
        note = 'If you want to add this lesson to this lesson group, click Move.';
      } else if (kind === 'quiz') {
        // Quiz → lesson only (never course name).
        title = 'This quiz is linked to another lesson';
        linkedLabel = 'the lesson';
        linkedName = String(item?.lessonTitle || '').trim() || 'another lesson';
        note = 'If you want to add this quiz to this lesson, click Move.';
      } else {
        title = 'This question is linked to another quiz';
        linkedLabel = 'the quiz';
        linkedName = String(item?.quizTitle || '').trim() || 'another quiz';
        note = 'If you want to add this question to this quiz, click Move.';
      }

      this.moveConfirm = {
        open: true,
        title,
        itemTitle,
        linkedLabel,
        linkedName,
        groupSentence,
        note,
        countLabel: this.existingPickerItemCountLabel(item),
        busy: false,
        item,
      };
    },

    cancelMoveConfirm() {
      if (this.moveConfirm.busy) return;
      this.moveConfirm.open = false;
      this.moveConfirm.item = null;
      this.moveConfirm.busy = false;
    },

    async acceptMoveConfirm() {
      if (this.moveConfirm.busy || !this.moveConfirm.item) return;
      this.moveConfirm.busy = true;
      try {
        await this.runExistingPickerAttach(this.moveConfirm.item);
        this.moveConfirm.open = false;
        this.moveConfirm.item = null;
        this.moveConfirm.busy = false;
      } catch (err) {
        this.moveConfirm.busy = false;
        window.MintLMS.toast.error(err.message || 'Could not move item.');
      }
    },

    async runExistingPickerAttach(item) {
      const id = Number(item?.id) || 0;
      if (!id || this.existingPicker.busy) return;
      this.existingPicker.busy = true;
      try {
        const kind = this.existingPicker.kind;
        if (kind === 'lesson') {
          await this.attachExistingLessonToGroup(item);
        } else if (kind === 'quiz') {
          await this.attachExistingQuizToLesson(item);
        } else {
          await this.attachExistingQuestionToQuiz(item);
        }
        if (!Array.isArray(this.existingPicker.addedIds)) {
          this.existingPicker.addedIds = [];
        }
        if (!this.existingPicker.addedIds.includes(id)) {
          this.existingPicker.addedIds.push(id);
        }
        this.existingPicker.busy = false;
      } catch (err) {
        this.existingPicker.busy = false;
        throw err;
      }
    },

    async attachExistingLessonToGroup(item) {
      const lessonId = Number(item.id) || 0;
      const sectionId = Number(this.existingPicker.targetSectionId) || 0;
      const courseId = Number(this.courseId) || 0;
      if (!lessonId || !sectionId || !courseId) {
        throw new Error('Missing lesson group or course.');
      }
      await mintApi(`lessons/${lessonId}/attach`, {
        method: 'POST',
        body: JSON.stringify({
          course_id: courseId,
          section_id: sectionId,
        }),
      });
      await this.loadStructure();
    },

    async attachExistingQuizToLesson(item) {
      const quizId = Number(item.id) || 0;
      const lessonId = Number(this.existingPicker.targetLessonId) || 0;
      if (!quizId || !lessonId) {
        throw new Error('Missing quiz or lesson.');
      }
      await mintApi(`quizzes/${quizId}/attach`, {
        method: 'POST',
        body: JSON.stringify({ lesson_id: lessonId }),
      });
      if (Number(this.courseId) > 0) {
        await this.loadCourseQuizzes();
      }
      if (Number(this.lessonQuiz?.id) === quizId) {
        const quiz = await mintApi(`quizzes/${quizId}`);
        this.lessonQuiz = this.normalizeQuiz(quiz);
      }
    },

    async attachExistingQuestionToQuiz(item) {
      const questionId = Number(item.id) || 0;
      const quizId = Number(this.existingPicker.targetQuizId) || 0;
      if (!questionId || !quizId) {
        throw new Error('Missing question or quiz.');
      }
      const quiz = await mintApi(`questions/${questionId}/attach`, {
        method: 'POST',
        body: JSON.stringify({ quiz_id: quizId }),
      });
      if (Number(this.lessonQuiz?.id) === quizId) {
        this.lessonQuiz = this.normalizeQuiz(quiz);
      }
      if (this.fromQuestions || this.showCourseContentsTree()) {
        await this.loadCourseQuestions();
      }
    },

    cancelLessonQuizDraft() {
      this.lessonQuizDraftOpen = false;
      this.lessonQuizDraftTitle = '';
    },

    async saveLessonQuizDraft() {
      if (!this.selectedLesson?.id || this.quizSaving) return;
      const title = String(this.lessonQuizDraftTitle || '').trim() || 'New Quiz';
      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
        await this.saveLesson(this.selectedLesson, { toast: false });
      }
      this.suggestedAttachLessonId = Number(this.selectedLesson.id) || 0;
      const created = await this.createQuiz({ title, stayOnLesson: true });
      if (created?.id) {
        this.lessonQuizDraftOpen = false;
        this.lessonQuizDraftTitle = '';
      }
    },

    async editLessonQuiz(quiz) {
      const quizId = Number(quiz?.id || 0);
      const lessonId = Number(this.selectedLesson?.id || quiz?.lessonId || 0);
      if (!quizId || !lessonId) return;
      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
        if (this.selectedLesson) {
          await this.saveLesson(this.selectedLesson, { toast: false });
        }
      }
      // Lesson → Edit Quiz: keep lesson as the known parent for Attach to Lesson.
      this.markLessonOriginFromAttach();
      this.suggestedAttachLessonId = lessonId;
      this.persistQuizAttachLesson(quizId, lessonId);
      const sectionId = this.selected?.sectionId ?? this.resolveSectionIdForLesson(lessonId);
      await this.selectQuiz(lessonId, sectionId, quizId);
    },

    async removeQuizFromLessonList(quiz) {
      const quizId = Number(quiz?.id || 0);
      if (!quizId) return;
      const title =
        quiz?.title ||
        (this.courseQuizzes || []).find((row) => Number(row.id) === quizId)?.title ||
        '';
      const fromHost =
        this.isCourseBuilderSurface() && Number(this.courseId) > 0 ? 'course' : 'lesson';
      if (!(await this.confirmDetach(this.detachCopy('quiz', title, quiz, fromHost)))) return;
      this.clearPersistedQuizAttachLesson(quizId);
      this.attaching = true;
      try {
        await mintApi(`quizzes/${quizId}/detach`, {
          method: 'POST',
          body: '{}',
        });
        this.courseQuizzes = (this.courseQuizzes || []).filter((row) => Number(row.id) !== quizId);
        if (Number(this.lessonQuiz?.id) === quizId) {
          this.lessonQuiz = this.emptyQuizState();
        }
        if (this.selected?.type === 'quiz' && Number(this.selected.id) === quizId) {
          const lessonId = Number(this.selectedLesson?.id || this.selected?.lessonId || 0);
          const sectionId = Number(this.selected?.sectionId) || 0;
          if (lessonId > 0) {
            this.selectItem('lesson', lessonId, sectionId);
          }
        }
        window.MintLMS.toast.success(
          fromHost === 'course'
            ? 'Quiz removed from course. It’s now in your Quizzes library.'
            : 'Quiz removed from lesson. It’s now in your Quizzes library.'
        );
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove quiz.');
      } finally {
        this.attaching = false;
      }
    },

    /**
     * Lesson Group list Remove — detach from course (Lessons library keeps the CPT).
     */
    async removeLessonFromGroupList(lesson) {
      const lessonId = Number(lesson?.id || 0);
      if (!lessonId) return;
      const sectionId =
        Number(lesson?.sectionId) || this.resolveSectionIdForLesson(lessonId) || 0;
      await this.deleteLesson(lessonId, sectionId);
    },

    async saveLessonSettings() {
      if (!this.selectedLesson) return false;
      this.ensureLessonSettings(this.selectedLesson);
      this.selectedLesson.isPreview = !!this.selectedLesson.settings.sampleLesson;
      if (this.selectedLesson.settings.videoUrl) {
        this.selectedLesson.videoUrl = this.selectedLesson.settings.videoUrl;
      }
      return this.saveLesson(this.selectedLesson, { toast: false });
    },

    quizPrereqLabel() {
      const id = Number(this.lessonQuiz?.settings?.prerequisiteQuizId || 0);
      if (!id) return 'No prerequisite';
      const match = (this.courseQuizzes || []).find((q) => Number(q.id) === id);
      return match?.title || 'Selected quiz';
    },

    quizPrerequisiteOptions() {
      const current = Number(this.lessonQuiz?.id || 0);
      return (this.courseQuizzes || []).filter((q) => Number(q.id) !== current);
    },

    quizCertificateLabel() {
      const v = this.lessonQuiz?.settings?.certificate || 'none';
      return v === 'default' ? 'Default certificate' : 'No certificate';
    },

    quizRetriesApplyLabel() {
      return 'All users';
    },

    quizQuestionDisplayLabel() {
      const v = this.lessonQuiz?.settings?.questionDisplay || 'one';
      return v === 'all' ? 'All questions at once' : 'One question at a time';
    },

    quizCustomElementToggles() {
      return [
        { key: 'showPointValue', label: 'Point value' },
        { key: 'showCategory', label: 'Question category' },
        { key: 'showPosition', label: 'Question position' },
        { key: 'showNumbering', label: 'Question numbering' },
        { key: 'numberAnswers', label: 'Number answers' },
        { key: 'randomizeAnswers', label: 'Randomize answers', hint: 'Shuffle the answer choices for each student' },
      ];
    },

    quizCustomResultsToggles() {
      const surface = (typeof mintLmsAdmin !== 'undefined' && mintLmsAdmin.settingsSurface) || {};
      return [
        { key: 'showAverageScore', label: 'Average score', hint: 'Show how the class averaged', feature: 'quiz.show_average_score' },
        { key: 'showCategoryScore', label: 'Category score', hint: 'Show scores per question category', feature: 'quiz.show_category_score' },
        { key: 'showOverallScore', label: 'Overall score' },
        { key: 'showCorrectCount', label: 'No. of correct answers' },
        { key: 'showTimeSpent', label: 'Time spent' },
      ].filter((el) => !el.feature || surface[el.feature] !== false);
    },

    quizAnswerFeedbackToggles() {
      return [
        { key: 'correctIncorrectMessages', label: 'Correct / incorrect messages' },
        { key: 'correctIncorrectMarks', label: 'Correct / incorrect answer marks' },
        { key: 'viewQuestionsButton', label: 'View questions button' },
      ];
    },

    toggleQuizResultMessages() {
      if (!this.lessonQuiz?.settings) return;
      const next = !this.lessonQuiz.settings.resultMessagesEnabled;
      this.lessonQuiz.settings.resultMessagesEnabled = next;
      if (!next) return;
      if (!Array.isArray(this.lessonQuiz.settings.resultMessages) || this.lessonQuiz.settings.resultMessages.length === 0) {
        this.lessonQuiz.settings.resultMessages = [
          { from: 0, message: '', open: true, editorView: 'visual' },
        ];
        return;
      }
      this.lessonQuiz.settings.resultMessages = this.lessonQuiz.settings.resultMessages.map((row) => ({
        ...row,
        open: true,
        editorView: row?.editorView === 'code' ? 'code' : 'visual',
      }));
    },

    addQuizResultMessage() {
      if (!this.lessonQuiz?.settings) return;
      if (!Array.isArray(this.lessonQuiz.settings.resultMessages)) {
        this.lessonQuiz.settings.resultMessages = [];
      }
      this.lessonQuiz.settings.resultMessages.push({
        from: 0,
        message: '',
        open: true,
        editorView: 'visual',
      });
    },

    removeQuizResultMessage(index) {
      if (!Array.isArray(this.lessonQuiz?.settings?.resultMessages)) return;
      if (this.lessonQuiz.settings.resultMessages.length <= 1) return;
      this.lessonQuiz.settings.resultMessages.splice(index, 1);
    },

    /** @param {number} index */
    resultMessageTextarea(index) {
      return document.getElementById(`mint-result-msg-${Number(index)}`);
    },

    resultMessageVisualEl(index) {
      return document.getElementById('mint-result-msg-visual-' + Number(index));
    },

    mountResultMessageVisual(index) {
      const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
      const visual = this.resultMessageVisualEl(index);
      if (!row || !visual) return;
      visual.innerHTML = String(row.message || '');
    },

    onResultMessageVisualInput(index) {
      const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
      const visual = this.resultMessageVisualEl(index);
      if (!row || !visual) return;
      row.message = visual.innerHTML || '';
      this.refreshResultMessageLinkMark();
    },

    setResultMessageEditorView(index, view) {
      const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
      if (!row) return;
      if ((row.editorView || 'visual') === 'visual') {
        this.onResultMessageVisualInput(index);
      }
      row.editorView = view === 'code' ? 'code' : 'visual';
      this.$nextTick(() => {
        if (row.editorView === 'visual') this.mountResultMessageVisual(index);
      });
    },

    resultMessageLinkTitle(index) {
      if (this.resultMessageLinkIndex === Number(index) && this.resultMessageLinkUrl) {
        return this.resultMessageLinkUrl;
      }
      return this.t('link', 'Link');
    },

    insertResultMessageVisualCommand(index, command) {
      const editor = this.resultMessageVisualEl(index);
      if (!editor) return;
      editor.focus();
      try {
        document.execCommand(command, false, null);
      } catch (err) {
        // Ignore unsupported commands.
      }
      this.onResultMessageVisualInput(index);
    },

    async insertResultMessageLink(index) {
      const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
      const editor = this.resultMessageVisualEl(index);
      if (!row || !editor) return;
      const link = mintAnchorFromEditor(editor);
      const savedRange = link ? mintSelectAnchor(link) : mintCaptureVisualRange(editor);
      const current = link ? (link.getAttribute('href') || '') : '';
      const url = await this.askLinkUrl(current, { allowEmpty: !!link });
      if (url === null) {
        mintRestoreVisualRange(editor, savedRange);
        return;
      }
      if ('' === url) {
        mintUnlinkVisual(editor, savedRange);
      } else {
        mintApplyVisualLink(editor, savedRange, url);
      }
      this.onResultMessageVisualInput(index);
    },

    wrapResultMessageSelection(index, before, after = '', saved = null) {
      const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
      if (!row) return;
      const textarea = this.resultMessageTextarea(index);
      const value = String(row.message || '');
      if (!textarea) {
        row.message = `${before}${value}${after}`;
        return;
      }
      const start = saved ? saved.start : (textarea.selectionStart ?? 0);
      const end = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const selected = value.slice(start, end);
      const next = `${value.slice(0, start)}${before}${selected}${after}${value.slice(end)}`;
      row.message = next;
      this.$nextTick(() => {
        const el = this.resultMessageTextarea(index);
        if (!el) return;
        el.focus();
        const cursor = start + before.length + selected.length;
        try {
          el.setSelectionRange(cursor, cursor);
        } catch {
          /* ignore */
        }
      });
    },

    async insertResultMessageCodeTag(index, tag) {
      const name = String(tag || '');
      if (name === 'close tags') return;
      if (name === 'link') {
        const textarea = this.resultMessageTextarea(index);
        const savedSel = mintCaptureTextareaSelection(textarea);
        const row = this.lessonQuiz?.settings?.resultMessages?.[Number(index)];
        const visual = (row?.editorView || 'visual') === 'visual';
        if (visual) {
          await this.insertResultMessageLink(index);
          return;
        }
        const value = String(row?.message || textarea?.value || '');
        const codeLink = mintFindTextareaLink(value, savedSel.start, savedSel.end);
        const url = await this.askLinkUrl(codeLink ? codeLink.href : 'https://', { allowEmpty: !!codeLink });
        if (url === null) {
          mintRestoreTextareaSelection(textarea, savedSel);
          return;
        }
        if (codeLink) {
          const next = '' === url
            ? mintReplaceTextareaRange(value, codeLink.start, codeLink.end, codeLink.inner)
            : mintReplaceTextareaRange(
              value,
              codeLink.start,
              codeLink.end,
              '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
            );
          if (row) row.message = next;
          this.$nextTick(() => mintRestoreTextareaSelection(this.resultMessageTextarea(index), { start: codeLink.start, end: codeLink.start }));
          return;
        }
        if ('' === url) {
          mintRestoreTextareaSelection(textarea, savedSel);
          return;
        }
        mintRestoreTextareaSelection(textarea, savedSel);
        const selected = value.slice(savedSel.start, savedSel.end);
        const parts = mintLinkWrapParts(url, selected);
        this.wrapResultMessageSelection(index, parts.before, parts.after, savedSel);
        return;
      }
      if (name === 'img') {
        this.addMediaToResultMessage(index);
        return;
      }
      if (name === 'more') {
        this.wrapResultMessageSelection(index, '<!--more-->', '');
        return;
      }
      const pairs = {
        b: ['<strong>', '</strong>'],
        i: ['<em>', '</em>'],
        'b-quote': ['<blockquote>', '</blockquote>'],
        del: ['<del>', '</del>'],
        ins: ['<ins>', '</ins>'],
        ul: ['<ul>\n<li>', '</li>\n</ul>'],
        ol: ['<ol>\n<li>', '</li>\n</ol>'],
        li: ['<li>', '</li>'],
        code: ['<code>', '</code>'],
      };
      const pair = pairs[name];
      if (pair) this.wrapResultMessageSelection(index, pair[0], pair[1]);
    },

    addMediaToResultMessage(index) {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Add media',
        button: { text: 'Insert into message' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        let html = '';
        if (attachment.type === 'image') {
          const alt = attachment.alt || attachment.title || '';
          html = `<img src="${attachment.url}" alt="${alt}" />`;
        } else if (attachment.url) {
          html = `<a href="${attachment.url}">${attachment.title || attachment.filename || 'Download'}</a>`;
        }
        if (!html) return;
        this.wrapResultMessageSelection(index, html, '');
      });
      frame.open();
    },

    async resetAllQuizAttempts() {
      const quizId = Number(this.lessonQuiz?.id || 0);
      if (!quizId) return;
      if (
        !(await this.confirmDanger({
          title: this.t('resetQuizAttemptsTitle', 'Reset all attempts?'),
          body: this.t(
            'resetQuizAttemptsBody',
            "This clears every student's attempt history for this quiz. Essay answers and grades for this quiz are removed too. This cannot be undone. Lessons already marked complete stay complete, and course progress from those lessons does not change. Students who have not finished the lesson must pass the quiz again."
          ),
          confirmLabel: this.t('resetQuizAttemptsAction', 'Reset all attempts'),
        }))
      ) {
        return;
      }
      this.quizSaving = true;
      try {
        await mintApi(`quizzes/${quizId}/reset-attempts`, {
          method: 'POST',
          body: '{}',
        });
        window.MintLMS.toast.success(this.t('resetQuizAttemptsDone', 'All attempts reset.'));
      } catch (err) {
        window.MintLMS.toast.error(err.message || this.t('resetQuizAttemptsFailed', 'Could not reset attempts.'));
      } finally {
        this.quizSaving = false;
      }
    },

    get questionEditorActive() {
      return this.selected?.type === 'question';
    },

    get filteredCourseQuizzes() {
      let rows = Array.isArray(this.courseQuizzes) ? [...this.courseQuizzes] : [];
      // Hide disposable question-host quizzes from the Quiz contents list.
      rows = rows.filter((item) => !item.questionShell || this.isLinkedCourseQuiz(item));
      if (this.fromBuilderOrigin && !this.isStandalone) {
        const lessonId = this.breadcrumbParentLessonId();
        if (lessonId > 0) {
          rows = rows.filter((item) => Number(item.lessonId) === lessonId);
        }
      }
      const q = (this.quizSearch || '').trim().toLowerCase();
      if (!q) return rows;
      return rows.filter((item) => (item.title || '').toLowerCase().includes(q));
    },

    get filteredCourseQuestions() {
      const q = (this.questionSearch || '').trim().toLowerCase();
      if (!q) return this.courseQuestions;
      return this.courseQuestions.filter((item) =>
        (item.title || item.prompt || '').toLowerCase().includes(q)
      );
    },

  debouncedSaveSection: null,
  debouncedSaveLesson: null,

    async init() {
      this.ensureEditorMarksListener();
      this.bindLinkPopover();
      this.debouncedSaveSection = debounce((section) => this.saveSection(section), 800);
      this.debouncedSaveLesson = debounce((lesson) => this.saveLesson(lesson), 800);
      const params = new URLSearchParams(window.location.search);
      const fromParam = params.get('from');
      this.fromQuestions = fromParam === 'questions';
      this.fromQuizzes =
        fromParam === 'quizzes' ||
        fromParam === 'questions' ||
        (this.isStandalone &&
          Number(params.get('quiz_id') || 0) > 0 &&
          fromParam !== 'lessons');
      this.fromLessons =
        fromParam === 'lessons' ||
        (this.isStandalone && !this.fromQuizzes && !this.fromQuestions);
      this.fromBuilderOrigin = params.get('origin') === 'builder';
      this.fromLessonOrigin = params.get('origin') === 'lesson';
      this.fromQuizOrigin = params.get('origin') === 'quiz';
      this.selectionOrigin = this.selectionOriginAllowed(params.get('origin'))
        ? params.get('origin')
        : '';
      const tab = params.get('tab');
      this.preferredLessonTab = tab === 'quiz' || tab === 'video' || tab === 'written' ? tab : null;
      this.openQuizEditor = this.fromQuizzes || tab === 'quiz' || !!params.get('quiz_id') || !!params.get('question_id');

      // Keep the loading screen up until URL selection is restored — otherwise
      // "Add a lesson" flashes for a moment after refresh.
      this.loading = true;
      try {
        // Alpine already calls init(); keep boot requests independent and concurrent.
        if (this.isStandalone) {
          await this.loadStructure({ keepLoading: true });
        } else {
          const boot = [this.loadStructure({ keepLoading: true, deferAttachCourses: true })];
          boot.push(this.loadAttachCourses());
          if (Number(this.courseId) > 0) {
            boot.push(this.loadCourseQuizzes());
          }
          await Promise.all(boot);
          // Always load course questions so Contents can nest Quiz → Question under Lesson.
          if (Number(this.courseId) > 0) {
            await this.loadCourseQuestions();
          }
        }
        const bootView = String(params.get('view') || '').trim();
        const bootSettings = String(params.get('settings') || '');
        const itemSettings = bootSettings === 'quiz' || bootSettings === 'lesson';
        // settings=quiz|lesson with view=settings is Quiz settings or Lesson settings.
        // Course settings is view=settings with no item settings flag.
        // Settings / Hierarchy overlays keep content query args for return — do not
        // auto-open the lesson/quiz editor on boot when view=settings|tree.
        if ((bootView === 'settings' && !itemSettings) || bootView === 'tree') {
          this.builderReturnSnapshot =
            this.snapshotFromQueryParams(params) ||
            this.readPersistedBuilderReturnSnapshot();
          this.overviewKind = bootView;
          if (bootView === 'tree') {
            this.applyTreePageDefaultToggles();
            this.$nextTick(() => this.initTreePageSortables());
          }
        } else if (['sections', 'lessons', 'quizzes', 'questions'].includes(bootView)) {
          // Refresh must restore Overview — do not open lesson/quiz from leftover ids.
          this.overviewKind = bootView;
          this.selected = null;
          this.activeQuestion = null;
          this.lessonQuiz = null;
          this.openQuizEditor = false;
          if (
            (bootView === 'quizzes' || bootView === 'questions') &&
            this.isLibraryQuizOverviewSurface()
          ) {
            const bootQuizId = parseInt(params.get('quiz_id') || '0', 10) || 0;
            this.overviewFocusQuizId = bootQuizId;
            if (bootQuizId > 0) {
              await this.loadFocusedQuizOverviewData(bootQuizId);
            } else {
              // Library shell without a quiz focus: empty list (not the whole library).
              this.courseQuizzes = [];
              this.courseQuestions = [];
            }
          }
        } else {
          await this.selectFromQuery();
          if (
            !this.selected &&
            !this.isStandalone &&
            Number(this.courseId) > 0 &&
            !this.isLessonsLibraryFlow() &&
            !this.isQuizzesLibraryFlow() &&
            !this.isQuestionsLibraryFlow()
          ) {
            // Edit Course: open the highest content overview that exists.
            // Lesson Groups → Lessons (incl. ungrouped) → Quizzes.
            const defaultOverview = this.resolveDefaultCourseOverview();
            if (defaultOverview) {
              this.enterTypeOverview(defaultOverview);
            }
          }
        }
        if (this.isStandalone && !this.selected && this.standaloneLessonId) {
          // Prefer ?view= overview (e.g. Quizzes Overview) over auto-opening the quiz editor.
          if (this.overviewKind) {
            // Stay on overview.
          } else if (this.openQuizEditor) {
            const quizId = parseInt(params.get('quiz_id') || '0', 10);
            await this.selectQuiz(this.standaloneLessonId, 0, quizId || null);
          } else {
            this.selectItem('lesson', this.standaloneLessonId, 0);
            if (this.preferredLessonTab && this.preferredLessonTab !== 'quiz') {
              this.lessonTab = this.preferredLessonTab;
            }
          }
        }
        if (
          params.get('open_nav') === 'tree' &&
          !this.isStandalone &&
          Number(this.courseId) > 0 &&
          !this.isLessonsLibraryFlow() &&
          !this.isQuizzesLibraryFlow() &&
          !this.isQuestionsLibraryFlow()
        ) {
          // Legacy query: open full tree page (not just the nav dropdown).
          this.enterTypeOverview('tree');
        }
      } finally {
        this.restoreSettingsViewFromUrl();
        this.loading = false;
        const root = document.getElementById('mint-course-builder');
        if (root) window.MintLMS?.loading?.hide?.(root);
      }
    },

    restoreSettingsViewFromUrl() {
      const params = new URLSearchParams(window.location.search);
      const settings = String(params.get('settings') || '');
      if (settings === 'lesson' && this.selectedLesson?.id) {
        this.ensureLessonSettings(this.selectedLesson);
        this.lessonSettingsView = true;
        this.quizSettingsView = false;
        this.lessonSettingsNavId = 'display';
        this.$nextTick(() => this.initLessonSettingsNav());
        return;
      }
      if (settings === 'quiz' && this.lessonQuiz?.id) {
        this.ensureQuizResultMessagesOpen();
        this.quizSettingsView = true;
        this.lessonSettingsView = false;
        this.quizSettingsNavId = this.quizSettingsNavIds()[0] || 'access';
        this.$nextTick(() => {
          this.initQuizSettingsNav();
          if (this.lessonQuiz?.settings?.materialsEnabled) {
            this.mountQuizMaterialsEditor(this.lessonQuiz.settings.materialsContent || '');
          }
        });
      }
    },

    syncSettingsViewUrl() {
      try {
        const url = new URL(window.location.href);
        if (this.lessonSettingsView) {
          url.searchParams.set('settings', 'lesson');
        } else if (this.quizSettingsView) {
          url.searchParams.set('settings', 'quiz');
        } else {
          url.searchParams.delete('settings');
        }
        window.history.replaceState({}, '', url.toString());
      } catch {
        // Ignore history failures.
      }
    },

    /**
     * Keep course-builder selection in the URL so refresh / share restores
     * lesson group, lesson, quiz, or question.
     */
    selectionOriginAllowed(value) {
      const origin = String(value || '');
      return origin === 'builder' || origin === 'lesson' || origin === 'quiz' || origin === 'question';
    },

    currentSelectionOrigin() {
      try {
        const origin = new URL(window.location.href).searchParams.get('origin') || '';
        if (this.selectionOriginAllowed(origin)) return origin;
      } catch {
        // Fall through to the origin captured when this screen opened.
      }
      return this.selectionOriginAllowed(this.selectionOrigin) ? this.selectionOrigin : '';
    },

    /**
     * Remember the parent lesson for Attach.
     * Do not change the origin the author arrived with.
     */
    markLessonOriginFromAttach() {
      const origin = this.currentSelectionOrigin();
      if (origin === 'builder' || origin === 'quiz' || origin === 'question') {
        return;
      }
      if (
        origin === 'lesson' ||
        this.fromLessonOrigin ||
        this.fromLessons ||
        this.isLessonsLibraryFlow()
      ) {
        this.fromLessonOrigin = true;
      }
    },

    syncBuilderSelectionUrl(options = {}) {
      try {
        const url = new URL(window.location.href);
        const type = options.type ?? this.selected?.type ?? null;
        const entryOrigin = this.selectionOriginAllowed(url.searchParams.get('origin'))
          ? url.searchParams.get('origin')
          : '';
        const entryFrom = url.searchParams.get('from') || '';

        if (options.clearContent) {
          ['mint_section', 'section_id', 'lesson_id', 'quiz_id', 'question_id', 'tab'].forEach(
            (key) => {
              url.searchParams.delete(key);
            }
          );
          this.clearPersistedLessonGroupSelection();
          if (options.view) {
            url.searchParams.set('view', String(options.view));
          } else {
            url.searchParams.delete('view');
          }
          // Keep focused quiz on Quizzes/Questions library Overview (scoped list).
          const keepQuizId = Number(options.keepQuizId || 0);
          if (keepQuizId > 0) {
            url.searchParams.set('quiz_id', String(keepQuizId));
          }
          if (this.isLessonsLibraryFlow()) {
            url.searchParams.set('from', 'lessons');
          } else if (this.isQuizzesLibraryFlow()) {
            url.searchParams.set('from', 'quizzes');
          } else if (this.isQuestionsLibraryFlow()) {
            url.searchParams.set('from', 'questions');
          }
          window.history.replaceState({}, '', url.toString());
          return;
        }

        if (type === 'lesson' || type === 'quiz' || type === 'question' || type === 'section') {
          url.searchParams.delete('view');
        }

        // Keep library-flow chrome across SPA selection (no upgrade to full course builder).
        if (this.isLessonsLibraryFlow()) {
          url.searchParams.set('from', 'lessons');
        } else if (this.isQuizzesLibraryFlow()) {
          url.searchParams.set('from', 'quizzes');
        } else if (this.isQuestionsLibraryFlow()) {
          url.searchParams.set('from', 'questions');
        }

        if (type === 'lesson') {
          const lessonId = Number(options.lessonId ?? this.selected?.id ?? 0);
          if (lessonId > 0) {
            url.searchParams.set('lesson_id', String(lessonId));
          } else {
            url.searchParams.delete('lesson_id');
          }
          url.searchParams.delete('mint_section');
          url.searchParams.delete('section_id');
          url.searchParams.delete('quiz_id');
          url.searchParams.delete('question_id');
          url.searchParams.delete('tab');
          this.clearPersistedLessonGroupSelection();
        } else if (type === 'quiz') {
          const lessonId = Number(options.lessonId ?? this.selected?.lessonId ?? 0);
          const quizId = Number(
            options.quizId ?? this.selected?.quizId ?? this.lessonQuiz?.id ?? 0
          );
          if (lessonId > 0) url.searchParams.set('lesson_id', String(lessonId));
          else url.searchParams.delete('lesson_id');
          if (quizId > 0) url.searchParams.set('quiz_id', String(quizId));
          else url.searchParams.delete('quiz_id');
          url.searchParams.delete('mint_section');
          url.searchParams.delete('section_id');
          url.searchParams.delete('question_id');
          url.searchParams.delete('tab');
          this.clearPersistedLessonGroupSelection();
          // Persist lesson→quiz context so Attach to Lesson stays prefilled after refresh.
          // Never rewrite Quizzes-library entry into Lesson chrome after associate.
          if (
            this.fromLessonOrigin &&
            !this.fromQuizzes &&
            !this.isQuizzesLibraryFlow() &&
            !this.isStandaloneQuizSurface()
          ) {
            url.searchParams.set('origin', 'lesson');
            if (this.isStandalone && !url.searchParams.get('from')) {
              url.searchParams.set('from', 'lessons');
            }
          } else if (this.fromQuizzes || this.isQuizzesLibraryFlow() || this.isStandaloneQuizSurface()) {
            url.searchParams.set('from', 'quizzes');
            url.searchParams.set('origin', 'quiz');
          }
        } else if (type === 'question') {
          const lessonId = Number(options.lessonId ?? this.selected?.lessonId ?? 0);
          const quizId = Number(
            options.quizId ?? this.selected?.quizId ?? this.lessonQuiz?.id ?? 0
          );
          const questionId = Number(
            options.questionId ?? this.selected?.questionId ?? this.selected?.id ?? 0
          );
          if (lessonId > 0) url.searchParams.set('lesson_id', String(lessonId));
          else url.searchParams.delete('lesson_id');
          if (quizId > 0) url.searchParams.set('quiz_id', String(quizId));
          else url.searchParams.delete('quiz_id');
          if (questionId > 0) url.searchParams.set('question_id', String(questionId));
          else url.searchParams.delete('question_id');
          url.searchParams.delete('mint_section');
          url.searchParams.delete('section_id');
          this.clearPersistedLessonGroupSelection();
          // Persist quiz→question context so Attach to Quiz stays prefilled after refresh.
          // Prefer quiz origin whenever a quiz_id is present (Attach parent).
          const hasQuizParent =
            this.fromQuizOrigin ||
            Number(
              options.quizId ?? this.selected?.quizId ?? this.lessonQuiz?.id ?? 0
            ) > 0;
          if (hasQuizParent) {
            url.searchParams.set('origin', 'quiz');
            if (this.isStandalone && !url.searchParams.get('from')) {
              url.searchParams.set('from', 'questions');
            }
          } else if (this.fromLessonOrigin) {
            url.searchParams.set('origin', 'lesson');
            if (this.isStandalone && !url.searchParams.get('from')) {
              url.searchParams.set('from', 'lessons');
            }
          }
        } else if (type === 'section') {
          const sectionId = Number(
            options.sectionId ?? this.selected?.id ?? this.selectedSection?.id ?? 0
          );
          if (sectionId > 0) {
            // Mint-specific key (avoid generic section_id collisions).
            url.searchParams.set('mint_section', String(sectionId));
            url.searchParams.delete('section_id');
            this.persistLessonGroupSelection(sectionId);
          } else {
            url.searchParams.delete('mint_section');
            url.searchParams.delete('section_id');
            this.clearPersistedLessonGroupSelection();
          }
          url.searchParams.delete('lesson_id');
          url.searchParams.delete('quiz_id');
          url.searchParams.delete('question_id');
          url.searchParams.delete('tab');
        } else {
          return;
        }

        // Opening, reloading, or restoring a quiz/question must keep the origin
        // already in the URL. Only a later explicit navigation may replace it.
        if ((type === 'quiz' || type === 'question') && entryOrigin) {
          url.searchParams.set('origin', entryOrigin);
          if (entryFrom) {
            url.searchParams.set('from', entryFrom);
          } else if (entryOrigin === 'builder') {
            url.searchParams.delete('from');
          }
        }

        window.history.replaceState({}, '', url.toString());
      } catch {
        // Ignore history failures (private mode / unsupported).
      }
    },

    lessonGroupStorageKey() {
      const courseId = Number(this.courseId) || 0;
      return courseId > 0 ? `mintlms_course_${courseId}_section` : '';
    },

    persistLessonGroupSelection(sectionId) {
      const key = this.lessonGroupStorageKey();
      const sid = Number(sectionId) || 0;
      if (!key || sid <= 0) return;
      try {
        window.sessionStorage.setItem(key, String(sid));
      } catch {
        // Ignore storage failures.
      }
    },

    clearPersistedLessonGroupSelection() {
      const key = this.lessonGroupStorageKey();
      if (!key) return;
      try {
        window.sessionStorage.removeItem(key);
      } catch {
        // Ignore storage failures.
      }
    },

    readPersistedLessonGroupSelection() {
      const key = this.lessonGroupStorageKey();
      if (!key) return 0;
      try {
        return parseInt(window.sessionStorage.getItem(key) || '0', 10) || 0;
      } catch {
        return 0;
      }
    },

    /**
     * Restore Lesson Group editor without selectItem() early-returns
     * (e.g. from=lessons library chrome can block type=section).
     */
    restoreLessonGroupSelection(sectionId) {
      const sid = Number(sectionId) || 0;
      if (sid <= 0 || !this.isCourseBuilderSurface()) return false;
      const section = (this.sections || []).find((row) => Number(row.id) === sid);
      if (!section) return false;
      this.overviewKind = null;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.expanded = { ...this.expanded, [sid]: true };
      this.selected = { type: 'section', id: sid, sectionId: null };
      this.refreshPreviewUrl?.();
      this.syncBuilderSelectionUrl({ type: 'section', sectionId: sid });
      return true;
    },

    async selectFromQuery() {
      const params = new URLSearchParams(window.location.search);
      const questionId = parseInt(params.get('question_id') || '0', 10);
      const quizId = parseInt(params.get('quiz_id') || '0', 10);
      const lessonId = parseInt(params.get('lesson_id') || '0', 10);
      const sectionId =
        parseInt(params.get('mint_section') || params.get('section_id') || '0', 10) || 0;

      if (questionId > 0) {
        let row = this.courseQuestions.find((item) => Number(item.id) === questionId);
        if (!row && quizId > 0) {
          const quizRow = this.courseQuizzes.find((item) => Number(item.id) === quizId);
          if (quizRow) {
            this.rememberQuestionQuizAssociation({
              id: questionId,
              quizId,
              lessonId: quizRow.lessonId,
            });
            await this.selectQuestion(questionId, quizRow.lessonId, quizRow.sectionId || null, quizId);
            return;
          }
          if (lessonId > 0) {
            this.rememberQuestionQuizAssociation({ id: questionId, quizId, lessonId });
            await this.selectQuestion(questionId, lessonId, null, quizId);
            return;
          }
          await this.selectQuestionById(questionId, quizId);
          return;
        }
        if (row) {
          this.rememberQuestionQuizAssociation(row);
          await this.selectQuestion(questionId, row.lessonId, row.sectionId || null, row.quizId || quizId || null);
          return;
        }
        if (lessonId > 0) {
          this.rememberQuestionQuizAssociation({
            id: questionId,
            quizId: quizId || 0,
            lessonId,
          });
          await this.selectQuestion(questionId, lessonId, null, quizId || null);
          return;
        }
        if (quizId > 0) {
          await this.selectQuestionById(questionId, quizId);
          return;
        }
      }

      // Always honour quiz_id from the URL — do not fall back to "first quiz on lesson"
      // (host lessons can accumulate extra "New Quiz" drafts from prior opens).
      if (quizId > 0) {
        const row = this.courseQuizzes.find((item) => Number(item.id) === quizId);
        const resolvedLessonId = Number(row?.lessonId || lessonId || 0);
        if (resolvedLessonId > 0) {
          if (row?.sectionId) {
            this.expanded[row.sectionId] = true;
          }
          this.rememberQuizLessonAssociation(
            row || { id: quizId, lessonId: resolvedLessonId }
          );
          await this.selectQuiz(resolvedLessonId, row?.sectionId || null, quizId);
          return;
        }
        await this.selectQuizById(quizId);
        return;
      }

      if (lessonId > 0) {
        for (const section of this.sections) {
          const lesson = (section.lessons || []).find((item) => Number(item.id) === lessonId);
          if (lesson) {
            this.expanded[section.id] = true;
            this.selectItem('lesson', lesson.id, section.id);
            if (this.preferredLessonTab && this.preferredLessonTab !== 'quiz') {
              this.lessonTab = this.preferredLessonTab;
            }
            return;
          }
        }

        // Lesson id in URL but not in the course tree (trashed / detached) — do not open empty chrome.
        if (this.isCourseBuilderSurface() && Number(this.courseId) > 0) {
          window.MintLMS?.toast?.info?.(
            'That lesson is not in this course. It may be in trash.'
          );
          return;
        }
        this.selectItem('lesson', lessonId, this.resolveSectionIdForLesson(lessonId) || 0);
        if (this.preferredLessonTab && this.preferredLessonTab !== 'quiz') {
          this.lessonTab = this.preferredLessonTab;
        }
        return;
      }

      // Lesson Group editor: restore via ?mint_section= (or legacy section_id / session).
      if (sectionId > 0) {
        this.restoreLessonGroupSelection(sectionId);
      }
    },

    async loadStructure(options = {}) {
      const keepLoading = !!options.keepLoading;
      this.loading = true;
      this.error = '';
      const root = document.getElementById('mint-course-builder');
      if (root) window.MintLMS.loading.show(root);

      try {
        if (this.isStandalone) {
          if (Number(this.standaloneLessonId) > 0) {
            await this.loadStandaloneStructure();
          } else {
            await this.loadStandaloneQuizLibraryStructure();
          }
          return;
        }

        const data = await mintApi(`courses/${this.courseId}/structure`);
        this.course = {
          title: data.title,
          slug: data.slug,
          status: data.status,
        };
        this.draftCounts = {
          lessons: Number(data.draftCounts?.lessons) || 0,
          quizzes: Number(data.draftCounts?.quizzes) || 0,
          questions: Number(data.draftCounts?.questions) || 0,
        };
        this.rememberCoursesTab(data.status);
        this.rememberOriginTab(data.status);
        this.sections = (data.sections || []).map((section) => ({
          ...section,
          lessons: (section.lessons || []).map((lesson) => ({
            ...lesson,
            status: this.normalizeMintContentStatus(lesson.status),
            settings: this.mergeLessonSettings(lesson.settings, lesson),
          })),
        }));
        // Ungrouped (section id 0) stays expanded — no section chrome to toggle.
        const ungrouped = this.sections.find((s) => Number(s.id) === 0);
        if (ungrouped) {
          this.expanded[0] = true;
        }
        this.refreshPreviewUrl();

        // Sections stay collapsed until the user opens them (or we expand the active path).

        if (!options.deferAttachCourses) {
          await this.loadAttachCourses();
        }

        this.$nextTick(() => {
          this.initSortables();
          this.initLessonEditor();
        });
      } catch (err) {
        this.error = err.message;
        window.MintLMS.toast.error(err.message);
      } finally {
        if (!keepLoading) {
          this.loading = false;
          if (root) window.MintLMS.loading.hide(root);
        }
      }
    },

    async resolveMediaUrl(id) {
      if (!id) return '';
      try {
        const res = await fetch(joinRestUrl(config.mediaBase, String(id)), {
          headers: { 'X-WP-Nonce': config.nonce },
        });
        if (!res.ok) return '';
        const json = await res.json();
        return json?.source_url || json?.media_details?.sizes?.medium?.source_url || '';
      } catch {
        return '';
      }
    },

    /**
     * Quizzes / Questions library with no lesson parent (lesson_id = 0).
     */
    async loadStandaloneQuizLibraryStructure() {
      this.linkedCourseId = 0;
      this.linkedCourseTitle = '';
      this.course = {
        title: '',
        slug: '',
        status: 'draft',
      };
      this.sections = [
        {
          id: 0,
          title: '',
          sortOrder: 0,
          lessons: [],
        },
      ];
      this.expanded[0] = true;
      this.courseQuizzes = [];
      this.courseQuestions = [];

      const params = new URLSearchParams(window.location.search);
      const preferredQuizId = parseInt(params.get('quiz_id') || '0', 10);
      if (preferredQuizId > 0) {
        try {
          const quiz = await mintApi(`quizzes/${preferredQuizId}`);
          if (quiz?.id) {
            const quizIsShell = !!quiz.questionShell;
            this.courseQuizzes = [
              {
                id: quiz.id,
                title: quiz.title,
                lessonId: Number(quiz.lessonId) || 0,
                lessonTitle: '',
                courseId: Number(quiz.courseId) || 0,
                sectionId: 0,
                questionCount: (quiz.questions || []).length,
                linked: false,
                disposableHost: false,
                questionShell: quizIsShell,
                updatedAt: quiz.updatedAt || '',
                createdAt: quiz.createdAt || '',
              },
            ];
            this.courseQuestions = (quiz.questions || []).map((q) => {
              const settings = q.settings && typeof q.settings === 'object' ? q.settings : {};
              const displayTitle = (settings.displayTitle || '').trim();
              return {
                id: q.id,
                title: displayTitle || q.prompt || q.title || 'New Question',
                prompt: q.prompt || '',
                type: q.type,
                lessonId: 0,
                lessonTitle: '',
                quizId: quiz.id,
                quizTitle: quiz.title || 'New Quiz',
                sectionId: 0,
                status: this.normalizeMintContentStatus(q.status),
                linked: false,
                questionShell: quizIsShell,
                settings,
                updatedAt: q.updatedAt || '',
                createdAt: q.createdAt || '',
              };
            });
            this.course = {
              title: quiz.title || 'New Quiz',
              slug: '',
              status: 'draft',
            };
          }
        } catch {
          // quiz may still be opening via selectQuizById
        }
      }

      await this.loadAttachCourses();
      if (
        this.showQuizLessonAttachPanel?.() ||
        this.fromQuizzes ||
        this.fromQuestions
      ) {
        await this.loadAttachLessons({
          preferLessonId: Number(this.suggestedAttachLessonId) || 0,
        });
      }
      if (this.fromQuestions || this.showQuestionQuizAttachPanel?.()) {
        await this.loadAttachQuizzes({
          preferQuizId: Number(this.suggestedAttachQuizId) || 0,
        });
      }

      this.$nextTick(() => {
        this.initSortables();
        this.initLessonEditor();
      });
    },

    async loadStandaloneStructure() {
      const lesson = await mintApi(`lessons/${this.standaloneLessonId}`);
      const featuredImageUrl = await this.resolveMediaUrl(lesson.featuredImageId);
      this.linkedCourseId = Number(lesson.courseId) || 0;
      this.linkedCourseTitle = '';
      const lessonStatus = this.normalizeMintContentStatus(lesson.status);
      this.course = {
        title: lesson.title || 'New Lesson',
        slug: lesson.slug || '',
        // Standalone lesson chrome — not a real course; never drive Publish from this.
        status: 'draft',
      };
      this.sections = [
        {
          id: 0,
          title: '',
          sortOrder: 0,
          lessons: [
            {
              id: lesson.id,
              title: lesson.title || 'New Lesson',
              content: this.sanitizeEditorHtml(lesson.content || ''),
              videoUrl: lesson.videoUrl || '',
              attachmentId: lesson.attachmentId || null,
              featuredImageId: lesson.featuredImageId || null,
              featuredImageUrl,
              isPreview: !!lesson.isPreview,
              availableAfterDays: lesson.availableAfterDays ?? null,
              settings: this.mergeLessonSettings(lesson.settings, lesson),
              courseId: Number(lesson.courseId) || 0,
              status: lessonStatus,
              sortOrder: 0,
              disposableHost: false,
              createdAt: lesson.createdAt || '',
              updatedAt: lesson.updatedAt || lesson.createdAt || '',
            },
          ],
        },
      ];
      this.expanded[0] = true;
      this.courseQuizzes = [];
      this.courseQuestions = [];

      await this.loadStandaloneLessonQuizzes(lesson);

      await this.loadAttachCourses();
      if (this.linkedCourseId > 0) {
        const linked = (this.attachCourses || []).find(
          (c) => Number(c.id) === Number(this.linkedCourseId)
        );
        this.linkedCourseTitle = String(linked?.title || '').trim();
        if (!this.linkedCourseTitle) {
          try {
            const linkedCourse = await mintApi(`courses/${this.linkedCourseId}`);
            this.linkedCourseTitle = String(linkedCourse?.title || '').trim();
          } catch {
            this.linkedCourseTitle = '';
          }
        }
        if (!Number(this.attach.courseId)) {
          this.attach.courseId = this.linkedCourseId;
        }
        if (this.attach.courseId) {
          await this.loadAttachSections({
            preserve: true,
            courseId: this.attach.courseId,
          });
        }
      }
      if (
        this.showQuizLessonAttachCard() ||
        this.showQuizLessonAttachPanel() ||
        (this.fromQuizzes && !this.fromQuestions)
      ) {
        await this.loadAttachLessons();
      }
      if (
        this.showQuestionQuizAttachPanel() ||
        (this.isStandalone && this.fromQuestions && !this.fromQuizOrigin && !this.fromLessonOrigin) ||
        ((!this.isStandalone || this.fromLessonOrigin || this.fromQuizOrigin) && this.fromQuestions)
      ) {
        await this.loadAttachQuizzes();
      }
      this.refreshPreviewUrl();
      this.$nextTick(() => {
        this.initLessonEditor();
      });
    },

    async loadAttachCourses() {
      try {
        const data = await mintApi('courses?per_page=100');
        this.attachCourses = (data?.items || []).map((c) => ({
          id: c.id,
          title: c.title || `Course #${c.id}`,
        }));
      } catch {
        this.attachCourses = [];
      }
    },

    async loadAttachLessons(options = {}) {
      const preserve = options?.preserve === true;
      const preserved = preserve ? Number(this.attach.lessonId) || 0 : 0;
      this.attachLessons = [];
      if (!preserve) {
        this.attach.lessonId = 0;
      }

      const currentLessonId =
        Number(this.lessonQuiz?.lessonId) ||
        Number(this.selected?.lessonId) ||
        Number(this.standaloneLessonId) ||
        0;
      // When the quiz still sits on a disposable host, that host must stay out of the picker —
      // but never exclude the standalone lesson this quiz already belongs to (Attach parent).
      const hostLessonId = (() => {
        if (!this.quizUsesDisposableHost()) return 0;
        if (
          this.isStandalone &&
          currentLessonId > 0 &&
          currentLessonId === Number(this.standaloneLessonId)
        ) {
          return 0;
        }
        return currentLessonId;
      })();
      const courseId = Number(this.courseId) || 0;

      // One lesson may hold multiple quizzes — never disable occupied lessons.
      if (courseId > 0 && Array.isArray(this.sections) && this.sections.length > 0) {
        const fromTree = [];
        for (const section of this.sections) {
          for (const lesson of section.lessons || []) {
            const id = Number(lesson.id) || 0;
            if (id <= 0 || id === hostLessonId) continue;
            // Skip disposable hosts that somehow appear in the tree.
            if (this.isDisposableHostLesson(lesson)) continue;
            const lessonTitle = String(lesson.title || '').trim() || `Lesson #${id}`;
            const sectionTitle = String(section.title || '').trim();
            fromTree.push({
              id,
              // Keep searchable title as lesson name only — group shown as separate meta.
              title: lessonTitle,
              lessonTitle,
              courseId,
              sectionId: Number(section.id) || 0,
              sectionTitle,
            });
          }
        }
        this.attachLessons = fromTree;
      } else {
        try {
          const lessonsData = await mintApi('content/lessons?per_page=100&status=all');
          // Only hide disposable hosts — a real standalone lesson must stay selectable.
          this.attachLessons = (lessonsData?.items || [])
            .map((l) => ({
              id: Number(l.id) || 0,
              title: l.title || `Lesson #${l.id}`,
              courseId: Number(l.courseId) || 0,
              disposableHost: !!l.disposableHost,
            }))
            .filter(
              (l) =>
                l.id > 0 &&
                l.id !== hostLessonId &&
                !l.disposableHost
            );
        } catch {
          this.attachLessons = [];
        }
      }

      if (preserve && preserved > 0 && this.attachLessons.some((l) => Number(l.id) === preserved)) {
        this.attach.lessonId = preserved;
      }
      this.prefillQuizAttachLesson(options?.preferLessonId);
    },

    /**
     * Seed Attach-to-Lesson when the author came from a lesson (or quiz is already linked).
     * Author can still change the picker afterward.
     */
    prefillQuizAttachLesson(preferLessonId = 0) {
      if (this.attach.changing) return;
      if (Number(this.attach.lessonId) > 0) return;

      const ensureAttachLessonRow = (lessonId) => {
        const id = Number(lessonId) || 0;
        if (id <= 0) return 0;
        if (this.attachLessons.some((lesson) => Number(lesson.id) === id)) {
          return id;
        }
        const fromTree = (() => {
          for (const section of this.sections || []) {
            const found = (section.lessons || []).find((lesson) => Number(lesson.id) === id);
            if (found) {
              const lessonTitle = String(found.title || '').trim() || `Lesson #${id}`;
              return {
                id,
                title: lessonTitle,
                lessonTitle,
                courseId: Number(found.courseId || this.courseId) || 0,
                sectionId: Number(section.id) || 0,
                sectionTitle: section.title || '',
              };
            }
          }
          return null;
        })();
        const selectedMatches =
          Number(this.selectedLesson?.id) === id
            ? String(this.selectedLesson?.title || '').trim()
            : '';
        const fallbackTitle = selectedMatches || `Lesson #${id}`;
        const row =
          fromTree ||
          {
            id,
            // Never borrow the quiz host's "New Lesson" title for a different lesson id.
            title: fallbackTitle,
            lessonTitle: fallbackTitle,
            courseId: Number(
              (Number(this.selectedLesson?.id) === id
                ? this.selectedLesson?.courseId
                : 0) || this.courseId
            ) || 0,
          };
        this.attachLessons = [row, ...this.attachLessons];
        return id;
      };

      const preferred =
        Number(preferLessonId) ||
        Number(this.suggestedAttachLessonId) ||
        this.readPersistedQuizAttachLesson(
          this.lessonQuiz?.id || this.selected?.quizId || 0
        ) ||
        0;
      // Explicit Lesson → Add Quiz → Edit hint wins even if the empty lesson is
      // heuristically flagged disposableHost (same shape as an internal quiz host).
      if (preferred > 0) {
        this.attach.lessonId = ensureAttachLessonRow(preferred);
        this.suggestedAttachLessonId = preferred;
        // Prefill Attach only — do not rewrite Quizzes-library chrome into Lesson-origin.
        if (!this.fromQuizzes && !this.isStandaloneQuizSurface() && !this.isQuizzesLibraryFlow()) {
          this.markLessonOriginFromAttach();
        }
        this.persistQuizAttachLesson(
          this.lessonQuiz?.id || this.selected?.quizId || 0,
          preferred
        );
        return;
      }

      const linkedLesson = !this.quizUsesDisposableHost()
        ? Number(this.lessonQuiz?.lessonId || this.selected?.lessonId || this.standaloneLessonId || 0)
        : 0;
      const contextLesson = Number(
        (this.selectedLesson && !this.isDisposableHostLesson(this.selectedLesson)
          ? this.selectedLesson.id
          : 0) ||
          (this.fromLessonOrigin
            ? this.standaloneLessonId || this.selected?.lessonId || 0
            : 0) ||
          0
      );
      const candidates = [linkedLesson, contextLesson].filter((id) => id > 0);

      for (const id of candidates) {
        if (this.attachLessons.some((lesson) => Number(lesson.id) === id)) {
          this.attach.lessonId = id;
          return;
        }
      }

      const injectId = candidates[0] || 0;
      if (injectId > 0) {
        this.attach.lessonId = ensureAttachLessonRow(injectId);
      }
    },

    async attachStandaloneQuizToLesson() {
      const targetLessonId = Number(this.attach.lessonId) || 0;
      const quizId = Number(this.lessonQuiz?.id) || 0;
      if (!targetLessonId || !quizId) {
        window.MintLMS.toast.error('Pick a lesson first.');
        return;
      }

      this.attaching = true;
      try {
        const quiz = await mintApi(`quizzes/${quizId}/attach`, {
          method: 'POST',
          body: JSON.stringify({
            lesson_id: targetLessonId,
          }),
        });
        const lessonId = Number(quiz?.lessonId) || targetLessonId;
        const courseId = Number(quiz?.courseId) || Number(this.courseId) || 0;
        const linkedQuizId = Number(quiz?.id) || quizId;

        const wasChanging = !!this.attach.changing;
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.attach.lessonId = 0;
        this.attach.changing = false;
        // Quizzes-library entry stays Quiz → Question — do not flip into Lesson-origin chrome.
        this.fromLessonOrigin = false;
        this.suggestedAttachLessonId = lessonId;
        this.persistQuizAttachLesson(linkedQuizId, lessonId);

        window.MintLMS.toast.success(
          wasChanging ? 'Lesson updated.' : 'Quiz added to lesson.'
        );

        // Stay on Quiz → Question shell — associating a lesson/course must not jump into Course hierarchy.
        this.fromQuizzes = true;
        this.fromQuestions = false;
        this.fromBuilderOrigin = false;
        this.fromLessons = false;
        this.standaloneLessonId = lessonId;
        this.overviewFocusQuizId = linkedQuizId;
        if (courseId > 0) {
          this.linkedCourseId = courseId;
        }

        if (this.isCourseBuilderSurface() && courseId > 0 && lessonId > 0) {
          await this.loadCourseQuizzes();
        }

        const sectionId = this.resolveSectionIdForLesson(lessonId);
        await this.selectQuiz(lessonId, sectionId || 0, linkedQuizId);
        // Overview stays on THIS quiz only — never adopt the lesson’s other quizzes.
        if (
          (this.overviewKind === 'quizzes' || this.overviewKind === 'questions') &&
          this.isLibraryQuizOverviewSurface()
        ) {
          await this.loadFocusedQuizOverviewData(linkedQuizId);
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not add quiz to lesson.');
      } finally {
        this.attaching = false;
      }
    },

    async loadAttachQuizzes() {
      const liveParent = this.resolveLiveQuestionQuizParentId();
      const preserved = Number(this.attach.quizId) || 0;
      this.attachQuizzes = [];
      // Exclude disposable question-shell hosts — not a valid attach target.
      // Do NOT exclude the real parent quiz the question already sits on; prefill needs it.
      const shellHostQuizId = (() => {
        const candidate =
          Number(this.activeQuestion?.quizId || this.selected?.quizId || 0) ||
          Number(this.lessonQuiz?.id || 0);
        if (candidate <= 0) return 0;
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === candidate);
        if (row?.questionShell === true || this.lessonQuiz?.questionShell === true) {
          return candidate;
        }
        return 0;
      })();
      const courseId = Number(this.courseId) || 0;

      if (courseId > 0 && !(this.courseQuizzes || []).length) {
        await this.loadCourseQuizzes();
      }

      const seen = new Set();
      const addQuiz = (quiz) => {
        const id = Number(quiz?.id) || 0;
        if (id <= 0 || id === shellHostQuizId || seen.has(id)) return;
        if (quiz.questionShell && !this.isLinkedCourseQuiz(quiz)) return;
        const onStandaloneLesson =
          this.isStandalone &&
          Number(quiz.lessonId) === Number(this.standaloneLessonId) &&
          quiz.questionShell !== true;
        // Course: only real linked quizzes. Standalone: also allow this lesson's quizzes.
        if (!this.isLinkedCourseQuiz(quiz) && !onStandaloneLesson) return;
        seen.add(id);
        this.attachQuizzes.push({
          id,
          title: String(quiz.title || '').trim() || `Quiz #${id}`,
          lessonId: Number(quiz.lessonId) || 0,
          courseId: Number(quiz.courseId || courseId) || 0,
        });
      };

      for (const quiz of this.courseQuizzes || []) {
        addQuiz(quiz);
      }

      // Merge library list so course-linked quizzes missing from sidebar meta still appear.
      try {
        const data = await mintApi('content/quizzes?per_page=100&status=all');
        for (const quiz of data?.items || []) {
          const lessonId = Number(quiz.lessonId) || 0;
          const inTree = this.isCourseTreeLesson(lessonId);
          const qCourse = Number(quiz.courseId) || 0;
          if (courseId > 0 && !inTree && qCourse !== courseId) continue;
          if (courseId > 0 && !inTree && qCourse <= 0) continue;
          addQuiz({
            ...quiz,
            linked: inTree || quiz.linked === true,
            questionShell: !!quiz.questionShell,
          });
        }
      } catch {
        // Keep whatever we already collected from courseQuizzes.
      }

      this.attachQuizzes.sort((a, b) =>
        String(a.title).localeCompare(String(b.title), undefined, { sensitivity: 'base' })
      );

      // Live owning quiz beats a preserved stale Attach id.
      if (liveParent > 0) {
        this.syncQuestionAttachToLiveParent(liveParent);
      } else if (
        preserved > 0 &&
        this.attachQuizzes.some((quiz) => Number(quiz.id) === preserved)
      ) {
        this.attach.quizId = preserved;
      }
      this.prefillQuestionAttachQuiz(liveParent || 0);
    },

    /**
     * Seed Attach-to-Quiz when the author came from a quiz (or question is already linked).
     * Author can still change the picker afterward.
     * Live membership / preferQuizId always overwrites a stale attach.quizId.
     */
    prefillQuestionAttachQuiz(preferQuizId = 0) {
      if (this.attach.changing) return;

      const ensureAttachQuizRow = (quizId) => {
        const id = Number(quizId) || 0;
        if (id <= 0) return 0;
        if (!this.attachQuizzes.some((quiz) => Number(quiz.id) === id)) {
          const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === id);
          const title =
            String(row?.title || this.lessonQuiz?.title || '').trim() || `Quiz #${id}`;
          this.attachQuizzes = [
            {
              id,
              title,
              lessonId: Number(row?.lessonId || this.lessonQuiz?.lessonId || 0),
              courseId: Number(row?.courseId || this.courseId || 0),
            },
            ...this.attachQuizzes,
          ];
        }
        return id;
      };

      const liveParent = this.resolveLiveQuestionQuizParentId(preferQuizId);
      const preferred =
        Number(preferQuizId) ||
        liveParent ||
        Number(this.suggestedAttachQuizId) ||
        this.readPersistedQuestionAttachQuiz(
          this.activeQuestion?.id || this.selected?.questionId || 0
        ) ||
        0;

      // Explicit / live parent wins — overwrite stale Blood Quiz 2 style leftovers.
      if (preferred > 0) {
        const preferredRow = (this.courseQuizzes || []).find(
          (quiz) => Number(quiz.id) === preferred
        );
        if (
          preferredRow?.questionShell === true ||
          (Number(this.lessonQuiz?.id) === preferred && this.lessonQuiz?.questionShell === true)
        ) {
          // Disposable shell is not a real Attach parent.
        } else {
          this.attach.quizId = ensureAttachQuizRow(preferred);
          this.persistQuestionAttachQuiz(
            this.activeQuestion?.id || this.selected?.questionId || 0,
            preferred
          );
          this.suggestedAttachQuizId = preferred;
          this.fromQuizOrigin = true;
          return;
        }
      }

      if (Number(this.attach.quizId) > 0) return;

      if (this.showSidebarQuizParent()) {
        const linked = Number(
          this.lessonQuiz?.id || this.selected?.quizId || this.activeQuestion?.quizId || 0
        );
        if (linked > 0) {
          const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === linked);
          // Never auto-attach to the disposable “New Quiz” shell host.
          if (row?.questionShell === true || this.lessonQuiz?.questionShell === true) {
            return;
          }
          this.attach.quizId = ensureAttachQuizRow(linked);
        }
        return;
      }

      const contextQuiz = Number(
        this.fromQuizOrigin || this.fromLessonOrigin
          ? this.selected?.quizId || this.lessonQuiz?.id || 0
          : 0
      );
      if (contextQuiz > 0) {
        this.attach.quizId = ensureAttachQuizRow(contextQuiz);
        this.suggestedAttachQuizId = 0;
      }
    },

    async attachStandaloneQuestionToQuiz() {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      if (!this.attach.quizId || !questionId) return;
      this.attaching = true;
      try {
        const quiz = await mintApi(`questions/${questionId}/attach`, {
          method: 'POST',
          body: JSON.stringify({
            quiz_id: this.attach.quizId,
          }),
        });
        const lessonId = Number(quiz.lessonId) || 0;
        const courseId = Number(quiz.courseId) || 0;
        const quizId = Number(quiz.id) || Number(this.attach.quizId) || 0;

        let url;
        if (courseId > 0) {
          const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
          url = new URL(base, window.location.href);
          url.searchParams.set('course_id', String(courseId));
          url.searchParams.set('lesson_id', String(lessonId));
          if (quizId > 0) url.searchParams.set('quiz_id', String(quizId));
          url.searchParams.set('question_id', String(questionId));
          url.searchParams.set('tab', 'quiz');
          url.searchParams.set('from', 'questions');
          url.searchParams.set('origin', 'builder');
        } else {
          const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
          url = new URL(base, window.location.href);
          url.searchParams.set('lesson_id', String(lessonId));
          if (quizId > 0) url.searchParams.set('quiz_id', String(quizId));
          url.searchParams.set('question_id', String(questionId));
          url.searchParams.set('tab', 'quiz');
          url.searchParams.set('from', 'questions');
          url.searchParams.set('origin', 'quiz');
        }

        this.persistQuestionAttachQuiz(questionId, quizId);
        window.MintLMS.toast.success(
          this.attach.changing ? 'Quiz updated.' : 'Question added to quiz.'
        );
        window.location.href = url.toString();
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not add question to quiz.');
      } finally {
        this.attaching = false;
      }
    },

    async loadAttachSections({ preserve = false, courseId = null } = {}) {
      const preserved = preserve ? Number(this.attach.sectionId) || 0 : 0;
      this.attachSections = [];
      const cid =
        Number(courseId) ||
        Number(this.attach.courseId) ||
        Number(this.courseId) ||
        0;
      if (!cid) {
        this.attach.sectionId = 0;
        return;
      }

      if (cid === Number(this.courseId) && Array.isArray(this.sections) && this.sections.length > 0) {
        this.attachSections = (this.sections || [])
          .filter((s) => Number(s.id) > 0)
          .map((s) => ({
            id: Number(s.id),
            title: s.title || `Lesson Group #${s.id}`,
          }));
      } else {
        try {
          const data = await mintApi(`courses/${cid}/structure`);
          this.attachSections = (data?.sections || [])
            .filter((s) => Number(s.id) > 0)
            .map((s) => ({
              id: Number(s.id),
              title: s.title || `Lesson Group #${s.id}`,
            }));
        } catch {
          this.attachSections = [];
        }
      }

      if (preserve && preserved > 0 && this.attachSections.some((s) => Number(s.id) === preserved)) {
        this.attach.sectionId = preserved;
      } else {
        this.attach.sectionId = 0;
      }
    },

    /** Move a lesson between section buckets in local tree state. */
    relocateLessonInTree(lessonId, toSectionId) {
      const lid = Number(lessonId) || 0;
      const toSid = Number(toSectionId) || 0;
      if (lid <= 0) return null;

      let moved = null;
      for (const section of this.sections || []) {
        const list = section.lessons || [];
        const idx = list.findIndex((l) => Number(l.id) === lid);
        if (idx >= 0) {
          moved = list.splice(idx, 1)[0];
          break;
        }
      }
      if (!moved) return null;

      const target = this.ensureSectionBucket(toSid);
      if (!target) return moved;
      if (!Array.isArray(target.lessons)) target.lessons = [];
      moved.sectionId = toSid;
      target.lessons.push(moved);
      if (toSid > 0) this.expanded[toSid] = true;
      else this.expanded[0] = true;
      return moved;
    },

    async attachLessonToSection() {
      const lessonId = Number(this.selectedLesson?.id || this.selected?.id || 0);
      const sectionId = Number(this.attach.sectionId) || 0;
      const courseId = Number(this.courseId) || 0;
      if (!lessonId || !sectionId || !courseId) return;
      this.attaching = true;
      try {
        await mintApi(`lessons/${lessonId}/attach`, {
          method: 'POST',
          body: JSON.stringify({
            course_id: courseId,
            section_id: sectionId,
          }),
        });
        this.relocateLessonInTree(lessonId, sectionId);
        if (this.selected?.type === 'lesson') {
          this.selected = { ...this.selected, sectionId };
        }
        this.attach.sectionId = 0;
        window.MintLMS.toast.success(
          this.attach.changing ? 'Lesson group updated.' : 'Lesson added to lesson group.'
        );
        this.attach.changing = false;
        this.$nextTick(() => this.initSortables());
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not add lesson to lesson group.');
      } finally {
        this.attaching = false;
      }
    },

    async detachLessonFromSection() {
      // Same product rule as Overview Remove: leave the course → Lessons library.
      const lessonId = Number(this.selectedLesson?.id || this.selected?.id || 0);
      if (!lessonId) return;
      const sectionId =
        Number(this.selected?.sectionId) ||
        this.resolveSectionIdForLesson(lessonId) ||
        0;
      await this.deleteLesson(lessonId, sectionId);
    },

    async attachStandaloneToCourse() {
      if (!this.attach.courseId || !this.standaloneLessonId && !this.selectedLesson?.id) return;
      const lessonId = Number(this.standaloneLessonId || this.selectedLesson?.id || 0);
      if (!lessonId) return;
      // Lesson group is optional — course can associate with section_id 0 (None).
      const sectionId = Number(this.attach.sectionId) || 0;
      this.attaching = true;
      try {
        if (this.selectedLesson) {
          await this.saveLesson(this.selectedLesson, { toast: false });
        }
        const lesson = await mintApi(`lessons/${lessonId}/attach`, {
          method: 'POST',
          body: JSON.stringify({
            course_id: this.attach.courseId,
            section_id: sectionId > 0 ? sectionId : 0,
          }),
        });
        // Stay on the Lesson interface — associating a course must not jump into Course hierarchy.
        this.linkedCourseId = Number(lesson?.courseId || this.attach.courseId) || 0;
        if (this.selectedLesson) {
          this.selectedLesson.courseId = this.linkedCourseId;
          if (sectionId >= 0) {
            this.selectedLesson.sectionId = sectionId;
          }
        }
        const linked = (this.attachCourses || []).find(
          (c) => Number(c.id) === Number(this.linkedCourseId)
        );
        this.linkedCourseTitle = String(linked?.title || '').trim();
        if (!this.linkedCourseTitle && this.linkedCourseId > 0) {
          try {
            const linkedCourse = await mintApi(`courses/${this.linkedCourseId}`);
            this.linkedCourseTitle = String(linkedCourse?.title || '').trim();
          } catch {
            this.linkedCourseTitle = '';
          }
        }
        const wasChanging = !!this.attach.changing;
        this.attach.courseId = this.linkedCourseId;
        this.attach.sectionId = sectionId;
        this.attach.changing = false;
        if (this.linkedCourseId > 0) {
          await this.loadAttachSections({
            preserve: true,
            courseId: this.linkedCourseId,
          });
        }
        window.MintLMS.toast.success(
          wasChanging ? 'Course updated.' : 'Lesson added to course.'
        );
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not update course association.');
      } finally {
        this.attaching = false;
      }
    },

    /**
     * Course Settings stays in the top header for Course → Lesson → Quiz.
     * Preview is for lesson and quiz only — never the question editor.
     */
    showCourseSettingsButton() {
      return (
        Number(this.courseId) > 0 &&
        !this.isStandalone &&
        !this.isLessonsLibraryFlow() &&
        !this.isQuizzesLibraryFlow() &&
        !this.isQuestionsLibraryFlow()
      );
    },

    /** Same 3-tab shell as Course Settings (Settings | Builder | Hierarchy). */
    showCourseShellSwitcher() {
      return this.showCourseSettingsButton();
    },

    /**
     * Lesson shell (Lesson settings | Lesson builder) for lesson-origin UI.
     * Stays on even after the lesson is associated to a course.
     */
    showLessonShellSwitcher() {
      if (this.showQuizShellSwitcher()) return false;
      if (this.isStandaloneQuestionSurface() || this.isQuestionsLibraryFlow()) return false;
      return this.isLessonsLibraryFlow() || (!!this.isStandalone && !this.fromQuizzes && !this.fromQuestions);
    },

    /**
     * Quiz shell (Quiz settings | Quiz builder) for Quiz → Question.
     * Stays on even after the quiz is associated to a lesson/course.
     */
    showQuizShellSwitcher() {
      return this.isStandaloneQuizSurface() || this.isQuizzesLibraryFlow();
    },

    /** Course / lesson / quiz design shells (shared mint-cshell chrome). */
    showDesignShell() {
      return (
        this.showCourseShellSwitcher() ||
        this.showLessonShellSwitcher() ||
        this.showQuizShellSwitcher()
      );
    },

    /** Active shell tab: settings | builder | hierarchy (same page, no reload). */
    courseShellTab() {
      if (this.overviewKind === 'settings') return 'settings';
      if (this.overviewKind === 'tree') return 'hierarchy';
      return 'builder';
    },

    /** Standalone lesson shell tab: settings | builder (no hierarchy). */
    lessonShellTab() {
      return this.lessonSettingsView ? 'settings' : 'builder';
    },

    /** Standalone quiz shell tab: settings | builder (no hierarchy). */
    quizShellTab() {
      return this.quizSettingsView ? 'settings' : 'builder';
    },

    /** Design chead title — follows active shell tab. */
    courseShellTitle() {
      const tab = this.courseShellTab();
      if (tab === 'settings') return this.t('courseShellSettings', 'Course settings');
      if (tab === 'hierarchy') return this.t('courseShellHierarchy', 'Course hierarchy');
      return this.t('courseShellBuilder', 'Course builder');
    },

    /** Design chead subtitle — course name baked into the line. */
    courseShellSubtitle() {
      const name = String(this.course?.title || '').trim() || this.t('thisCourse', 'this course');
      const tab = this.courseShellTab();
      if (tab === 'settings') {
        return fillI18n(
          this.t('courseShellSettingsSubtitle', 'Set how students join, what they see and how they move through %s.'),
          name
        );
      }
      if (tab === 'hierarchy') {
        return fillI18n(
          this.t('courseShellHierarchySubtitle', 'Browse and reorder every lesson group, lesson, quiz and question in %s.'),
          name
        );
      }
      return fillI18n(
        this.t('courseShellBuildSubtitle', 'Build lessons, quizzes and questions for %s.'),
        name
      );
    },

    lessonShellTitle() {
      return this.lessonShellTab() === 'settings'
        ? this.t('lessonShellSettings', 'Lesson settings')
        : this.t('lessonShellBuilder', 'Lesson builder');
    },

    lessonShellSubtitle() {
      const name = String(this.lessonIdentityName() || '').trim() || this.t('thisLesson', 'this lesson');
      if (this.lessonShellTab() === 'settings') {
        return fillI18n(
          this.t('lessonShellSettingsSubtitle', 'Control what students see and when they can open %s.'),
          name
        );
      }
      return fillI18n(
        this.t('lessonShellBuildSubtitle', 'Build the lesson, quiz and questions for %s.'),
        name
      );
    },

    quizShellTitle() {
      return this.quizShellTab() === 'settings'
        ? this.t('quizShellSettings', 'Quiz settings')
        : this.t('quizShellBuilder', 'Quiz builder');
    },

    quizShellSubtitle() {
      const name = String(this.lessonQuiz?.title || this.t('newQuiz') || '').trim() || this.t('thisQuiz', 'this quiz');
      if (this.quizShellTab() === 'settings') {
        return fillI18n(
          this.t('quizShellSettingsSubtitle', 'Set access, progression and results for %s.'),
          name
        );
      }
      return fillI18n(
        this.t('quizShellBuildSubtitle', 'Build the quiz and questions for %s.'),
        name
      );
    },

    designShellTitle() {
      if (this.quizSettingsView && this.lessonQuiz?.id) return this.t('quizShellSettings', 'Quiz settings');
      if (this.lessonSettingsView && this.selectedLesson?.id) return this.t('lessonShellSettings', 'Lesson settings');
      if (this.showQuizShellSwitcher()) return this.quizShellTitle();
      if (this.showLessonShellSwitcher()) return this.lessonShellTitle();
      return this.courseShellTitle();
    },

    designShellSubtitle() {
      if (this.quizSettingsView && this.lessonQuiz?.id) {
        const name = String(this.lessonQuiz?.title || this.t('newQuiz') || '').trim() || this.t('thisQuiz', 'this quiz');
        return fillI18n(this.t('quizShellSettingsSubtitle', 'Set access, progression and results for %s.'), name);
      }
      if (this.lessonSettingsView && this.selectedLesson?.id) {
        const name = String(this.lessonIdentityName() || '').trim() || this.t('thisLesson', 'this lesson');
        return fillI18n(this.t('lessonShellSettingsSubtitle', 'Control what students see and when they can open %s.'), name);
      }
      if (this.showQuizShellSwitcher()) return this.quizShellSubtitle();
      if (this.showLessonShellSwitcher()) return this.lessonShellSubtitle();
      return this.courseShellSubtitle();
    },

    isCourseSettingsShell() {
      return this.showCourseShellSwitcher() && this.courseShellTab() === 'settings';
    },

    /** Full-page Lesson Settings (standalone shell tab or rail open). */
    isLessonSettingsShell() {
      return !!this.lessonSettingsView && !!this.selectedLesson?.id;
    },

    /** Full-page Quiz Settings (standalone quiz shell tab or rail open). */
    isQuizSettingsShell() {
      return !!this.quizSettingsView && !!this.lessonQuiz?.id;
    },

    async goLessonShellSettings(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showLessonShellSwitcher()) return;
      this.closeAllNavMenus();
      this.captureBuilderReturnSnapshot();
      await this.openLessonSettings();
    },

    async goLessonShellBuilder(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showLessonShellSwitcher()) return;
      this.closeAllNavMenus();
      this.closeLessonSettings();
      if (await this.restoreBuilderReturnSnapshot()) {
        return;
      }
      if (this.standaloneLessonId) {
        this.selectItem('lesson', this.standaloneLessonId, 0);
      }
    },

    async goQuizShellSettings(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showQuizShellSwitcher()) return;
      this.closeAllNavMenus();
      this.captureBuilderReturnSnapshot();
      await this.openQuizSettings();
    },

    async goQuizShellBuilder(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showQuizShellSwitcher()) return;
      this.closeAllNavMenus();
      this.closeQuizSettings();
      if (await this.restoreBuilderReturnSnapshot()) {
        return;
      }
      const quizId = Number(this.lessonQuiz?.id || 0);
      const lessonId = Number(
        this.lessonQuiz?.lessonId || this.standaloneLessonId || this.selected?.lessonId || 0
      );
      if (lessonId > 0) {
        await this.selectQuiz(lessonId, this.resolveSectionIdForLesson(lessonId) || 0, quizId || null);
      }
    },

    /** Course Settings tab — SPA panel on this builder page. */
    goCourseShellSettings(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showCourseShellSwitcher()) return;
      this.closeAllNavMenus();
      this.enterShellOverlay('settings');
    },

    /**
     * Course Builder tab: restore last builder place (A + B lite), else default overview.
     * SPA when already on this course builder page — no full reload.
     */
    async goCourseShellBuilder(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showCourseShellSwitcher()) return;
      this.closeAllNavMenus();
      if (await this.restoreBuilderReturnSnapshot()) {
        return;
      }
      const view = this.resolveDefaultCourseOverview();
      if (view) {
        this.enterTypeOverview(view);
        return;
      }
      this.overviewKind = null;
      this.overviewSearch = '';
      this.overviewPage = 1;
      this.selected = null;
      this.activeQuestion = null;
      this.questionAnswerReady = false;
      this.lessonQuiz = null;
      this.openQuizEditor = false;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.syncBuilderSelectionUrl({ clearContent: true });
    },

    /** Course Hierarchy tab — SPA tree overview (no full reload). */
    goCourseShellHierarchy(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!this.showCourseShellSwitcher()) return;
      this.closeAllNavMenus();
      this.enterShellOverlay('tree');
    },

    /**
     * Serializable “where was I in Course Builder?” for Settings / Hierarchy return.
     * @param {URLSearchParams} [params]
     */
    snapshotFromQueryParams(params) {
      const q = params || new URLSearchParams(window.location.search);
      const questionId = parseInt(q.get('question_id') || '0', 10) || 0;
      const quizId = parseInt(q.get('quiz_id') || '0', 10) || 0;
      const lessonId = parseInt(q.get('lesson_id') || '0', 10) || 0;
      const sectionId =
        parseInt(q.get('mint_section') || q.get('section_id') || '0', 10) || 0;
      const view = String(q.get('view') || '').trim();
      const overviewKind = ['sections', 'lessons', 'quizzes', 'questions'].includes(view)
        ? view
        : null;
      let selectedType = null;
      if (questionId > 0) selectedType = 'question';
      else if (quizId > 0) selectedType = 'quiz';
      else if (lessonId > 0) selectedType = 'lesson';
      else if (sectionId > 0) selectedType = 'section';
      if (!selectedType && !overviewKind) {
        return null;
      }
      return {
        overviewKind: selectedType ? null : overviewKind,
        selectedType,
        lessonId,
        quizId,
        questionId,
        sectionId,
        openQuizEditor: quizId > 0 && !questionId,
        quizSettingsView: false,
        lessonSettingsView: false,
      };
    },

    builderReturnStorageKey() {
      const courseId = Number(this.courseId) || 0;
      return courseId > 0 ? `mintlms_course_${courseId}_builder_return` : '';
    },

    persistBuilderReturnSnapshot(snap) {
      const key = this.builderReturnStorageKey();
      if (!key) return;
      try {
        if (!snap) {
          window.sessionStorage.removeItem(key);
        } else {
          window.sessionStorage.setItem(key, JSON.stringify(snap));
        }
      } catch {
        // Ignore storage failures.
      }
    },

    readPersistedBuilderReturnSnapshot() {
      const key = this.builderReturnStorageKey();
      if (!key) return null;
      try {
        const raw = window.sessionStorage.getItem(key);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' ? parsed : null;
      } catch {
        return null;
      }
    },

    /** Capture current builder editor/overview before leaving for Settings / Hierarchy. */
    captureBuilderReturnSnapshot() {
      if (this.courseShellTab() !== 'builder') {
        return;
      }
      const type = this.selected?.type || null;
      let lessonId = 0;
      let quizId = 0;
      let questionId = 0;
      let sectionId = 0;
      if (type === 'lesson') {
        lessonId = Number(this.selected?.id) || 0;
        sectionId = Number(this.selected?.sectionId) || 0;
      } else if (type === 'quiz') {
        lessonId = Number(this.selected?.lessonId) || 0;
        quizId =
          Number(this.selected?.quizId || this.selected?.id || this.lessonQuiz?.id) || 0;
        sectionId = Number(this.selected?.sectionId) || 0;
      } else if (type === 'question') {
        lessonId = Number(this.selected?.lessonId) || 0;
        quizId = Number(this.selected?.quizId || this.lessonQuiz?.id) || 0;
        questionId = Number(this.selected?.questionId || this.selected?.id) || 0;
        sectionId = Number(this.selected?.sectionId) || 0;
      } else if (type === 'section') {
        sectionId = Number(this.selected?.id) || 0;
      }
      const overviewKind = ['sections', 'lessons', 'quizzes', 'questions'].includes(
        String(this.overviewKind || '')
      )
        ? this.overviewKind
        : null;
      if (!type && !overviewKind) {
        this.builderReturnSnapshot = null;
        this.persistBuilderReturnSnapshot(null);
        return;
      }
      this.builderReturnSnapshot = {
        overviewKind: type ? null : overviewKind,
        selectedType: type,
        lessonId,
        quizId,
        questionId,
        sectionId,
        openQuizEditor: !!this.openQuizEditor,
        quizSettingsView: !!this.quizSettingsView,
        lessonSettingsView: !!this.lessonSettingsView,
      };
      this.persistBuilderReturnSnapshot(this.builderReturnSnapshot);
    },

    /** Set view=settings|tree without wiping lesson/quiz/question query args. */
    syncShellOverlayUrl(view) {
      try {
        const url = new URL(window.location.href);
        url.searchParams.set('view', String(view));
        const snap = this.builderReturnSnapshot;
        if (snap) {
          if (snap.questionId > 0) {
            url.searchParams.set('question_id', String(snap.questionId));
          }
          if (snap.quizId > 0) {
            url.searchParams.set('quiz_id', String(snap.quizId));
          } else if (!(snap.questionId > 0)) {
            url.searchParams.delete('quiz_id');
          }
          if (snap.lessonId > 0) {
            url.searchParams.set('lesson_id', String(snap.lessonId));
          } else if (!(snap.quizId > 0) && !(snap.questionId > 0)) {
            url.searchParams.delete('lesson_id');
          }
          if (snap.sectionId > 0 && snap.selectedType === 'section') {
            url.searchParams.set('mint_section', String(snap.sectionId));
          }
        }
        window.history.replaceState({}, '', url.toString());
      } catch {
        // Ignore history failures.
      }
    },

    /**
     * Leave Course Builder for Settings or Hierarchy — keep return snapshot + query args.
     * @param {'settings'|'tree'} view
     */
    enterShellOverlay(view) {
      if (view !== 'settings' && view !== 'tree') {
        return;
      }
      if (
        (this.isLessonsLibraryFlow() && (view === 'tree' || view === 'settings')) ||
        (this.isQuizzesLibraryFlow() && (view === 'tree' || view === 'settings')) ||
        (this.isQuestionsLibraryFlow() && view !== 'questions')
      ) {
        return;
      }
      this.captureBuilderReturnSnapshot();
      this.overviewKind = view;
      this.overviewSearch = '';
      this.overviewPage = 1;
      this.selected = null;
      this.activeQuestion = null;
      this.questionAnswerReady = false;
      this.lessonQuiz = null;
      this.openQuizEditor = false;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.syncShellOverlayUrl(view);
      if (view === 'tree') {
        this.applyTreePageDefaultToggles();
        this.treePageCancelInlineAdd();
        this.$nextTick(() => this.initTreePageSortables());
      }
      if (view === 'settings') {
        this.$nextTick(() => {
          window.dispatchEvent(new CustomEvent('mint-course-settings-shown'));
        });
      }
    },

    /** Restore last builder place from memory, sessionStorage, or remaining query args. */
    async restoreBuilderReturnSnapshot() {
      let snap =
        this.builderReturnSnapshot ||
        this.readPersistedBuilderReturnSnapshot() ||
        this.snapshotFromQueryParams(new URLSearchParams(window.location.search));
      this.builderReturnSnapshot = null;
      this.persistBuilderReturnSnapshot(null);
      if (!snap) {
        return false;
      }

      if (snap.questionId > 0) {
        const row = (this.courseQuestions || []).find(
          (item) => Number(item.id) === Number(snap.questionId)
        );
        const quizId = Number(snap.quizId || row?.quizId || 0) || 0;
        const lessonId = Number(snap.lessonId || row?.lessonId || 0) || 0;
        const sectionId = Number(snap.sectionId || row?.sectionId || 0) || null;
        if (row) {
          this.rememberQuestionQuizAssociation(row);
          await this.selectQuestion(snap.questionId, lessonId, sectionId, quizId || null);
        } else if (quizId > 0) {
          await this.selectQuestionById(snap.questionId, quizId);
        } else if (lessonId > 0) {
          await this.selectQuestion(snap.questionId, lessonId, null, quizId || null);
        } else {
          return false;
        }
        return true;
      }

      if (snap.quizId > 0) {
        const row = (this.courseQuizzes || []).find(
          (item) => Number(item.id) === Number(snap.quizId)
        );
        const lessonId = Number(snap.lessonId || row?.lessonId || 0) || 0;
        if (lessonId > 0) {
          if (row?.sectionId) {
            this.expanded[row.sectionId] = true;
          }
          this.rememberQuizLessonAssociation(
            row || { id: snap.quizId, lessonId }
          );
          await this.selectQuiz(lessonId, row?.sectionId || snap.sectionId || null, snap.quizId);
        } else {
          await this.selectQuizById(snap.quizId);
        }
        if (snap.quizSettingsView) {
          this.ensureQuizResultMessagesOpen();
          this.quizSettingsView = true;
          this.quizSettingsNavId = this.quizSettingsNavIds()[0] || 'access';
          this.$nextTick(() => {
            this.initQuizSettingsNav();
            if (this.lessonQuiz?.settings?.materialsEnabled) {
              this.mountQuizMaterialsEditor(this.lessonQuiz.settings.materialsContent || '');
            }
          });
        }
        return true;
      }

      if (snap.lessonId > 0) {
        let sectionId = Number(snap.sectionId) || 0;
        for (const section of this.sections || []) {
          const lesson = (section.lessons || []).find(
            (item) => Number(item.id) === Number(snap.lessonId)
          );
          if (lesson) {
            sectionId = Number(section.id) || sectionId;
            this.expanded[section.id] = true;
            break;
          }
        }
        if (
          this.isCourseBuilderSurface() &&
          Number(this.courseId) > 0 &&
          !this.isCourseTreeLesson(snap.lessonId)
        ) {
          return false;
        }
        this.selectItem('lesson', snap.lessonId, sectionId || 0);
        if (snap.lessonSettingsView) {
          this.lessonSettingsView = true;
        }
        return true;
      }

      if (snap.selectedType === 'section' && snap.sectionId > 0) {
        return this.restoreLessonGroupSelection(snap.sectionId);
      }

      if (['sections', 'lessons', 'quizzes', 'questions'].includes(String(snap.overviewKind || ''))) {
        this.overviewKind = snap.overviewKind;
        this.overviewSearch = '';
        this.overviewLessonFilter = '';
        this.overviewPage = 1;
        this.selected = null;
        this.activeQuestion = null;
        this.questionAnswerReady = false;
        this.lessonQuiz = null;
        this.openQuizEditor = false;
        this.quizSettingsView = false;
        this.lessonSettingsView = false;
        this.syncBuilderSelectionUrl({ clearContent: true, view: snap.overviewKind });
        return true;
      }

      return false;
    },

    isOverviewOrHierarchyPage() {
      return ['settings', 'sections', 'lessons', 'quizzes', 'questions', 'tree'].includes(
        String(this.overviewKind || '')
      );
    },

    /**
     * Preview visibility (Mint rule):
     * - Course builder lesson/quiz edit → yes
     * - Standalone / library shells → no (Settings already in header)
     * - Question editor → no
     * - Settings / Hierarchy / Overview → no
     */
    showHeaderPreviewButton() {
      if (this.lessonSettingsView || this.quizSettingsView) {
        return false;
      }
      if (this.isOverviewOrHierarchyPage()) {
        return false;
      }
      if (this.selected?.type === 'question' || this.questionEditorActive) {
        return false;
      }
      if (
        this.isStandalone ||
        this.showLessonShellSwitcher() ||
        this.showQuizShellSwitcher() ||
        this.isLessonsLibraryFlow() ||
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow()
      ) {
        return false;
      }
      // Only the in-course builder surface.
      if (!this.isCourseBuilderSurface()) {
        return false;
      }
      if (this.selected?.type === 'lesson') {
        return Number(this.selectedLesson?.id || this.selected?.id || 0) > 0;
      }
      if (this.selected?.type === 'quiz') {
        return Number(this.lessonQuiz?.id || this.selected?.quizId || 0) > 0;
      }
      return false;
    },

    async startChangeCourse() {
      this.attach.changing = true;
      this.attach.courseId =
        Number(this.courseId) ||
        Number(this.linkedCourseId) ||
        Number(this.selectedLesson?.courseId) ||
        0;
      this.attach.sectionId = Number(this.selected?.sectionId || this.selectedLesson?.sectionId || 0);
      await this.loadAttachCourses();
      if (this.attach.courseId) {
        await this.loadAttachSections({ preserve: true, courseId: this.attach.courseId });
      }
    },

    cancelChangeAssociation() {
      this.attach.changing = false;
      // Restore the current parent in the picker — do not leave Attach empty after Cancel.
      if (this.selected?.type === 'lesson' && this.showLessonCourseAttachPanel()) {
        this.attach.courseId =
          Number(this.linkedCourseId) ||
          Number(this.selectedLesson?.courseId) ||
          0;
        this.attach.sectionId =
          Number(this.selected?.sectionId) ||
          Number(this.selectedLesson?.sectionId) ||
          this.resolveSectionIdForLesson(this.selectedLesson?.id) ||
          0;
        this.attach.lessonId = 0;
        this.attach.quizId = 0;
        return;
      }
      if (this.selected?.type === 'lesson' && this.showLessonSectionAttachPanel()) {
        this.attach.sectionId =
          Number(this.selected?.sectionId) ||
          this.resolveSectionIdForLesson(this.selectedLesson?.id || this.selected?.id) ||
          0;
        this.attach.courseId = Number(this.courseId) || 0;
        this.attach.lessonId = 0;
        this.attach.quizId = 0;
        return;
      }
      if (this.selected?.type === 'quiz' || this.lessonQuiz?.id) {
        const lessonId = this.resolveQuizAttachLessonId(
          Number(this.lessonQuiz?.lessonId || this.selected?.lessonId || 0)
        );
        this.attach.lessonId = lessonId > 0 ? lessonId : 0;
        if (lessonId > 0) {
          this.suggestedAttachLessonId = lessonId;
          this.prefillQuizAttachLesson(lessonId);
        }
        this.attach.quizId = 0;
        this.attach.courseId = Number(this.courseId) || 0;
        this.attach.sectionId = Number(this.selected?.sectionId) || 0;
        return;
      }
      if (this.selected?.type === 'question' || this.activeQuestion?.id) {
        const quizId = this.resolveQuestionAttachQuizId(
          Number(this.lessonQuiz?.id || this.selected?.quizId || 0)
        );
        this.attach.quizId = quizId > 0 ? quizId : 0;
        if (quizId > 0) {
          this.suggestedAttachQuizId = quizId;
          this.prefillQuestionAttachQuiz(quizId);
        }
        this.attach.lessonId = 0;
        this.attach.courseId = Number(this.courseId) || 0;
        this.attach.sectionId = Number(this.selected?.sectionId) || 0;
        return;
      }
      this.attach.courseId = 0;
      this.attach.sectionId = 0;
      this.attach.lessonId = 0;
      this.attach.quizId = 0;
    },

    attachCourseLabel() {
      const id = Number(this.attach.courseId) || 0;
      if (!id) return '';
      const fromList = this.attachCourses.find((c) => Number(c.id) === id)?.title || '';
      if (fromList) return fromList;
      // Keep associated course visible after Add to course / on refresh.
      if (Number(this.linkedCourseId) === id && this.linkedCourseTitle) {
        return this.linkedCourseTitle;
      }
      if (Number(this.courseId) === id) {
        const title = String(this.course?.title || '').trim();
        if (title) return title;
      }
      return '';
    },

    attachSectionLabel() {
      const id = Number(this.attach.sectionId) || 0;
      if (!id) return '';
      return this.attachSections.find((s) => Number(s.id) === id)?.title || '';
    },

    attachLessonLabel() {
      const id = Number(this.attach.lessonId) || 0;
      if (!id) return '';
      const row = this.attachLessons.find((l) => Number(l.id) === id);
      return String(row?.lessonTitle || row?.title || '').trim();
    },

    attachLessonGroupLabel() {
      const id = Number(this.attach.lessonId) || 0;
      if (!id) return '';
      const group = String(
        this.attachLessons.find((l) => Number(l.id) === id)?.sectionTitle || ''
      ).trim();
      return group ? `Lesson group: ${group}` : '';
    },

    attachQuizLabel() {
      const id = Number(this.attach.quizId) || 0;
      if (!id) return '';
      return this.attachQuizzes.find((q) => Number(q.id) === id)?.title || '';
    },

    async pickAttachCourse(courseId) {
      this.attach.courseId = Number(courseId) || 0;
      await this.loadAttachSections({ courseId: this.attach.courseId });
    },

    pickAttachSection(sectionId) {
      this.attach.sectionId = Number(sectionId) || 0;
    },

    pickAttachLesson(lessonId) {
      this.attach.lessonId = Number(lessonId) || 0;
      this.attach.changing = Number(lessonId) > 0 ? this.attach.changing : false;
    },

    pickAttachQuiz(quizId) {
      this.attach.quizId = Number(quizId) || 0;
    },

    async detachLessonFromCourse() {
      // Capture before API/tree changes — selectedLesson is a getter over sections.
      const lessonRow = this.selectedLesson;
      const lessonId = Number(lessonRow?.id || this.standaloneLessonId || 0);
      if (!lessonId || !lessonRow) return;
      // Lesson interface → linked course Remove: "Remove this course from Lesson?"
      const courseTitle =
        this.attachCourseLabel() ||
        this.linkedCourseTitle ||
        this.course?.title ||
        '';
      if (
        !(await this.confirmDetach(this.detachCopy('course', courseTitle, null, 'lesson')))
      ) {
        return;
      }
      this.attaching = true;
      try {
        const lesson = await mintApi(`lessons/${lessonId}/detach`, { method: 'POST', body: '{}' });

        // Stay on this lesson — no full-page refresh.
        // Keep the lesson row in a host section so selectedLesson() still resolves
        // (filtering it out of sections blanks the Lesson editor).
        lessonRow.courseId = Number(lesson?.courseId) || 0;
        lessonRow.sectionId = Number(lesson?.sectionId) || 0;

        this.linkedCourseId = 0;
        this.linkedCourseTitle = '';
        this.attach.courseId = 0;
        this.attach.sectionId = 0;
        this.attach.changing = false;

        this.fromLessons = true;
        this.fromLessonOrigin = true;
        this.fromBuilderOrigin = false;
        this.fromQuizzes = false;
        this.fromQuestions = false;
        this.standaloneLessonId = lessonId;
        this.courseId = 0;
        this.isStandalone = true;
        this.selected = {
          type: 'lesson',
          id: lessonId,
          sectionId: 0,
        };
        this.sections = [
          {
            id: 0,
            title: '',
            sortOrder: 0,
            lessons: [lessonRow],
          },
        ];
        this.courseQuizzes = (this.courseQuizzes || []).filter(
          (quiz) => Number(quiz.lessonId) === lessonId
        );
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.lessonId) === lessonId
        );
        this.course = {
          title: lessonRow.title || 'New Lesson',
          slug: lessonRow.slug || '',
          status: 'draft',
        };

        try {
          const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
          const url = new URL(base, window.location.href);
          url.searchParams.set('lesson_id', String(lessonId));
          url.searchParams.set('from', 'lessons');
          url.searchParams.set('origin', 'lesson');
          url.searchParams.delete('course_id');
          url.searchParams.delete('mint_section');
          url.searchParams.delete('section_id');
          url.searchParams.delete('quiz_id');
          url.searchParams.delete('question_id');
          url.searchParams.delete('tab');
          url.searchParams.delete('view');
          window.history.replaceState({}, '', url.toString());
        } catch {
          /* ignore URL sync errors */
        }

        this.$nextTick(() => {
          this.initLessonEditor?.();
          this.initSortables?.();
        });

        window.MintLMS.toast.success('Course removed from lesson.');
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove course from lesson.');
      } finally {
        this.attaching = false;
      }
    },

    async startChangeLesson() {
      this.attach.changing = true;
      this.attach.lessonId = 0;
      await this.loadAttachLessons();
    },

    async detachQuizFromLesson() {
      if (!this.lessonQuiz?.id) return;
      // Quiz interface → Attach to Lesson Remove: "Remove this lesson from Quiz?"
      const lessonTitle =
        this.quizAttachSelectedLabel() ||
        this.breadcrumbParentLessonTitle() ||
        this.attachLessonLabel() ||
        '';
      const quizId = Number(this.lessonQuiz.id) || 0;
      // Capture parent before API clears lessonId on the quiz.
      const parentLessonId = Number(
        this.lessonQuiz?.lessonId ||
          this.selected?.lessonId ||
          this.standaloneLessonId ||
          this.breadcrumbParentLessonId() ||
          0
      );
      const sectionId =
        Number(this.selected?.sectionId) ||
        this.resolveSectionIdForLesson(parentLessonId) ||
        0;
      const leftCourse = this.isCourseBuilderSurface() && Number(this.courseId) > 0;
      // Quizzes-library chrome: author is removing the lesson from the quiz — stay on quiz.
      const onQuizzesChrome =
        this.isQuizzesLibraryFlow() ||
        this.isStandaloneQuizSurface() ||
        (this.fromQuizzes && !this.fromLessonOrigin && !this.fromLessons);
      if (
        !(await this.confirmDetach(
          leftCourse
            ? this.detachCopy('quiz', this.lessonQuiz?.title || '', this.lessonQuiz, 'course')
            : this.detachCopy('lesson', lessonTitle, null, 'quiz')
        ))
      ) {
        return;
      }
      this.clearPersistedQuizAttachLesson(quizId);
      this.suggestedAttachLessonId = 0;
      this.fromLessonOrigin = false;
      this.attaching = true;
      try {
        const quiz = await mintApi(`quizzes/${quizId}/detach`, {
          method: 'POST',
          body: '{}',
        });

        // Option C: if detach started from a lesson/course parent context, stay on that lesson.
        // Do not jump into Quizzes library chrome.
        if (!onQuizzesChrome && parentLessonId > 0) {
          this.courseQuizzes = (this.courseQuizzes || []).filter(
            (row) => Number(row.id) !== quizId
          );
          if (Number(this.lessonQuiz?.id) === quizId) {
            this.lessonQuiz = this.emptyQuizState();
          }
          window.MintLMS.toast.success(
            leftCourse
              ? 'Quiz removed from course. It’s now in your Quizzes library.'
              : 'Quiz removed from lesson. It’s now in your Quizzes library.'
          );
          this.navigateToLesson(parentLessonId, sectionId);
          return;
        }

        // Quizzes library / unattached quiz surface: stay on this quiz (SPA).
        // Only clear the lesson link — do NOT drop this quiz from Overview memory
        // or reload the full library (Overview stays on this quiz only).
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.attach.lessonId = 0;
        this.standaloneLessonId = 0;
        this.fromLessons = false;
        this.fromLessonOrigin = false;
        this.fromQuizzes = true;
        this.overviewFocusQuizId = quizId;
        this.selected = {
          type: 'quiz',
          id: quizId,
          quizId,
          lessonId: 0,
          sectionId: 0,
        };
        this.syncBuilderSelectionUrl({
          type: 'quiz',
          quizId,
          lessonId: 0,
        });
        if (
          (this.overviewKind === 'quizzes' || this.overviewKind === 'questions') &&
          this.isLibraryQuizOverviewSurface()
        ) {
          await this.loadFocusedQuizOverviewData(quizId);
        } else {
          this.courseQuizzes = (this.courseQuizzes || []).map((row) =>
            Number(row.id) === quizId
              ? {
                  ...row,
                  lessonId: 0,
                  lessonTitle: '',
                  courseId: 0,
                  linked: false,
                  disposableHost: true,
                }
              : row
          );
          this.courseQuestions = (this.courseQuestions || []).map((row) =>
            Number(row.quizId) === quizId
              ? {
                  ...row,
                  lessonId: 0,
                  lessonTitle: '',
                  courseId: 0,
                  linked: false,
                }
              : row
          );
        }
        window.MintLMS.toast.success('Lesson removed from quiz.');
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove lesson from quiz.');
      } finally {
        this.attaching = false;
      }
    },

    async startChangeQuiz() {
      this.attach.changing = true;
      this.attach.quizId = 0;
      await this.loadAttachQuizzes();
    },

    async detachQuestionFromQuiz() {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      if (!questionId) return;
      // Question interface → Attach to Quiz Remove: "Remove this quiz from Question?"
      const quizTitle =
        this.questionAttachSelectedLabel() ||
        this.breadcrumbQuizLabel() ||
        this.attachQuizLabel() ||
        this.lessonQuiz?.title ||
        '';
      const questionTitle =
        this.activeQuestion?.title ||
        this.activeQuestion?.prompt ||
        this.t('newQuestion') ||
        '';
      const leftCourse = this.isCourseBuilderSurface() && Number(this.courseId) > 0;
      if (
        !(await this.confirmDetach(
          leftCourse
            ? this.detachCopy('question', questionTitle, null, 'course')
            : this.detachCopy('quiz', quizTitle, null, 'question')
        ))
      ) {
        return;
      }
      this.clearPersistedQuestionAttachQuiz(questionId);
      this.suggestedAttachQuizId = 0;
      this.fromQuizOrigin = false;
      this.attaching = true;
      try {
        const quiz = await mintApi(`questions/${questionId}/detach`, {
          method: 'POST',
          body: '{}',
        });
        const lessonId = Number(quiz.lessonId) || 0;
        const quizId = Number(quiz.id) || 0;
        // Detach clears course membership — open Questions library editor (no host lesson).
        const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
        const url = new URL(base, window.location.href);
        if (lessonId > 0) url.searchParams.set('lesson_id', String(lessonId));
        if (quizId > 0) url.searchParams.set('quiz_id', String(quizId));
        url.searchParams.set('question_id', String(questionId));
        url.searchParams.set('tab', 'quiz');
        url.searchParams.set('from', 'questions');

        window.MintLMS.toast.success(
          leftCourse
            ? 'Question removed from course. It’s now in your Questions library.'
            : 'Quiz removed from question. Question is still in your Questions library.'
        );
        window.location.href = url.toString();
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove quiz from question.');
      } finally {
        this.attaching = false;
      }
    },

    initSortables() {
      const Sortable = window.MintLMS.Sortable;
      if (!Sortable) return;

      const sectionsEl = document.getElementById('mint-sections-sortable');
      if (sectionsEl) {
        if (sectionSortable) sectionSortable.destroy();
        sectionSortable = Sortable.create(sectionsEl, {
          handle: '.mint-handle-section',
          animation: 150,
          draggable: '[data-section-id]',
          filter: '[data-ungrouped]',
          onEnd: () => {
            this.syncSectionOrderFromDom(sectionsEl);
            this.persistSectionOrder();
          },
        });
      }

      document.querySelectorAll('.mint-lessons-sortable').forEach((el) => {
        const sectionId = parseInt(el.dataset.sectionId, 10);
        if (Number.isNaN(sectionId)) return;
        if (lessonSortables.has(sectionId)) {
          lessonSortables.get(sectionId).destroy();
        }
        const instance = Sortable.create(el, {
          group: 'mint-sidebar-lessons',
          handle: '.mint-handle-lesson',
          animation: 150,
          draggable: '[data-lesson-id]',
          emptyInsertThreshold: 28,
          onEnd: (evt) => {
            this.handleLessonSortEnd(evt);
          },
        });
        lessonSortables.set(sectionId, instance);
      });

      this.initTreePageSortables();
    },

    initTreePageSortables() {
      const Sortable = window.MintLMS.Sortable;
      if (!Sortable || this.overviewKind !== 'tree') return;

      const sectionsEl = document.getElementById('mint-tree-page-sections');
      if (sectionsEl) {
        if (treePageSectionSortable) {
          treePageSectionSortable.destroy();
          treePageSectionSortable = null;
        }
        treePageSectionSortable = Sortable.create(sectionsEl, {
          handle: '.mint-handle-section',
          animation: 150,
          draggable: '[data-section-id]',
          filter: '[data-ungrouped]',
          onEnd: () => {
            this.syncSectionOrderFromDom(sectionsEl);
            this.persistSectionOrder();
          },
        });
      }

      treePageLessonSortables.forEach((instance) => instance.destroy());
      treePageLessonSortables.clear();
      treePageQuizSortables.forEach((instance) => instance.destroy());
      treePageQuizSortables.clear();
      treePageQuestionSortables.forEach((instance) => instance.destroy());
      treePageQuestionSortables.clear();

      document.querySelectorAll('.mint-tree-page-lessons').forEach((el) => {
        const sectionId = parseInt(el.dataset.sectionId, 10);
        if (Number.isNaN(sectionId)) return;
        const instance = Sortable.create(el, {
          group: 'mint-tree-page-lessons',
          handle: '.mint-handle-lesson',
          animation: 150,
          draggable: '[data-lesson-id]',
          emptyInsertThreshold: 28,
          onMove: (evt) => {
            const toSid = parseInt(evt.to?.dataset?.sectionId, 10);
            if (toSid > 0 && !this.isExpanded(toSid)) {
              this.expanded = { ...this.expanded, [toSid]: true };
            }
            return true;
          },
          onEnd: (evt) => {
            this.handleLessonSortEnd(evt);
          },
        });
        treePageLessonSortables.set(sectionId, instance);
      });

      document.querySelectorAll('.mint-tree-page-quizzes').forEach((el) => {
        const lessonId = parseInt(el.dataset.lessonId, 10);
        if (!lessonId) return;
        const instance = Sortable.create(el, {
          handle: '.mint-handle-quiz',
          animation: 150,
          draggable: '[data-quiz-id]',
          emptyInsertThreshold: 28,
          onEnd: () => {
            this.handleQuizSortEnd(lessonId, el);
          },
        });
        treePageQuizSortables.set(lessonId, instance);
      });

      document.querySelectorAll('.mint-tree-page-questions').forEach((el) => {
        const quizId = parseInt(el.dataset.quizId, 10);
        if (!quizId) return;
        const instance = Sortable.create(el, {
          handle: '.mint-handle-question',
          animation: 150,
          draggable: '[data-question-id]',
          emptyInsertThreshold: 28,
          onEnd: () => {
            this.handleQuestionSortEnd(quizId, el);
          },
        });
        treePageQuestionSortables.set(quizId, instance);
      });
    },

    syncSectionOrderFromDom(container) {
      if (!container) return;
      const ids = Array.from(container.children)
        .map((node) => Number(node.getAttribute('data-section-id') || 0))
        .filter((id) => id > 0);
      if (!ids.length) return;
      const byId = new Map((this.sections || []).map((section) => [Number(section.id), section]));
      const ordered = ids.map((id) => byId.get(id)).filter(Boolean);
      const rest = (this.sections || []).filter((section) => !ids.includes(Number(section.id)));
      this.sections = [...ordered, ...rest];
    },

    ensureSectionBucket(sectionId) {
      const sid = Number(sectionId);
      let section = (this.sections || []).find((row) => Number(row.id) === sid);
      if (section) return section;
      if (sid !== 0) return null;
      section = { id: 0, title: '', lessons: [] };
      this.sections = [...(this.sections || []), section];
      return section;
    },

    lessonIdsFromContainer(container) {
      if (!container) return [];
      return Array.from(container.children)
        .map((node) => Number(node.getAttribute('data-lesson-id') || 0))
        .filter((id) => id > 0);
    },

    syncLessonOrderFromDom(container, sectionId) {
      if (!container) return;
      const sid = Number(sectionId);
      const section = this.ensureSectionBucket(sid);
      if (!section) return;
      const ids = this.lessonIdsFromContainer(container);
      const byId = new Map();
      for (const row of this.sections || []) {
        for (const lesson of row.lessons || []) {
          byId.set(Number(lesson.id), lesson);
        }
      }
      section.lessons = ids.map((id) => byId.get(id)).filter(Boolean);
      for (const lesson of section.lessons) {
        lesson.sectionId = sid;
      }
    },

    /**
     * Reorder within a section, or move a lesson across sections / ungrouped ↔ section.
     */
    async handleLessonSortEnd(evt) {
      if (!evt?.from || !evt?.to) return;
      const fromSid = parseInt(evt.from.dataset.sectionId, 10);
      const toSid = parseInt(evt.to.dataset.sectionId, 10);
      if (Number.isNaN(fromSid) || Number.isNaN(toSid)) return;

      const lessonId = Number(evt.item?.getAttribute('data-lesson-id') || 0);
      const fromSection = this.ensureSectionBucket(fromSid);
      const toSection = this.ensureSectionBucket(toSid);
      if (!fromSection || !toSection) return;

      const byId = new Map();
      for (const row of this.sections || []) {
        for (const lesson of row.lessons || []) {
          byId.set(Number(lesson.id), lesson);
        }
      }

      if (fromSid === toSid) {
        this.syncLessonOrderFromDom(evt.to, toSid);
        await this.persistLessonOrder(toSid);
        return;
      }

      const toIds = this.lessonIdsFromContainer(evt.to);
      const fromIds = this.lessonIdsFromContainer(evt.from);
      const moved = byId.get(lessonId);
      if (moved) moved.sectionId = toSid;

      fromSection.lessons = fromIds.map((id) => byId.get(id)).filter(Boolean);
      toSection.lessons = toIds.map((id) => {
        const lesson = byId.get(id);
        if (lesson) lesson.sectionId = toSid;
        return lesson;
      }).filter(Boolean);

      try {
        if (lessonId > 0 && this.courseId) {
          await mintApi(`lessons/${lessonId}/attach`, {
            method: 'POST',
            body: JSON.stringify({
              course_id: this.courseId,
              section_id: toSid > 0 ? toSid : 0,
            }),
          });
        }
        await this.persistLessonOrder(toSid);
        if ((fromSection.lessons || []).length > 0) {
          await this.persistLessonOrder(fromSid);
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not move lesson.');
        await this.loadStructure();
      }

      this.$nextTick(() => {
        this.initSortables();
      });
    },

    quizIdsFromContainer(container) {
      if (!container) return [];
      return Array.from(container.children)
        .map((node) => Number(node.getAttribute('data-quiz-id') || 0))
        .filter((id) => id > 0);
    },

    questionIdsFromContainer(container) {
      if (!container) return [];
      return Array.from(container.children)
        .map((node) => Number(node.getAttribute('data-question-id') || 0))
        .filter((id) => id > 0);
    },

    syncQuizOrderFromDom(container, lessonId) {
      const lid = Number(lessonId);
      const ids = this.quizIdsFromContainer(container);
      if (!ids.length) return;
      const byId = new Map((this.courseQuizzes || []).map((quiz) => [Number(quiz.id), quiz]));
      const ordered = [];
      ids.forEach((id, index) => {
        const quiz = byId.get(id);
        if (!quiz) return;
        quiz.sortOrder = index;
        ordered.push(quiz);
      });
      const rest = (this.courseQuizzes || []).filter(
        (quiz) => Number(quiz.lessonId) !== lid || !ids.includes(Number(quiz.id))
      );
      this.courseQuizzes = [...ordered, ...rest];
    },

    syncQuestionOrderFromDom(container, quizId) {
      const qid = Number(quizId);
      const ids = this.questionIdsFromContainer(container);
      if (!ids.length) return;

      if (this.lessonQuiz?.id && Number(this.lessonQuiz.id) === qid) {
        const byId = new Map(
          (this.lessonQuiz.questions || []).map((question) => [Number(question.id), question])
        );
        this.lessonQuiz.questions = ids.map((id, index) => {
          const question = byId.get(id);
          if (question) question.sortOrder = index;
          return question;
        }).filter(Boolean);
      }

      const byId = new Map(
        (this.courseQuestions || [])
          .filter((question) => Number(question.quizId) === qid)
          .map((question) => [Number(question.id), question])
      );
      const ordered = ids.map((id, index) => {
        const question = byId.get(id);
        if (question) question.sortOrder = index;
        return question;
      }).filter(Boolean);
      this.courseQuestions = [
        ...(this.courseQuestions || []).filter((question) => Number(question.quizId) !== qid),
        ...ordered,
      ];
    },

    async handleQuizSortEnd(lessonId, container) {
      this.syncQuizOrderFromDom(container, lessonId);
      await this.persistQuizOrder(lessonId);
      this.$nextTick(() => this.initTreePageSortables());
    },

    async handleQuestionSortEnd(quizId, container) {
      this.syncQuestionOrderFromDom(container, quizId);
      await this.persistQuestionOrder(quizId);
      this.$nextTick(() => this.initTreePageSortables());
    },

    async persistQuizOrder(lessonId) {
      const lid = Number(lessonId);
      if (!lid) return;
      const ids = (this.courseQuizzes || [])
        .filter((quiz) => Number(quiz.lessonId) === lid)
        .sort((a, b) => Number(a.sortOrder || 0) - Number(b.sortOrder || 0))
        .map((quiz) => Number(quiz.id))
        .filter((id) => id > 0);
      if (!ids.length) return;
      try {
        await mintApi(`lessons/${lid}/quizzes/reorder`, {
          method: 'POST',
          body: JSON.stringify({ ids }),
        });
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not reorder quizzes.');
        await this.loadCourseQuizzes();
      }
    },

    async persistQuestionOrder(quizId) {
      const qid = Number(quizId);
      if (!qid) return;
      let ids = [];
      if (this.lessonQuiz?.id && Number(this.lessonQuiz.id) === qid) {
        ids = (this.lessonQuiz.questions || [])
          .map((question) => Number(question.id))
          .filter((id) => id > 0);
      } else {
        ids = (this.courseQuestions || [])
          .filter((question) => Number(question.quizId) === qid)
          .map((question) => Number(question.id))
          .filter((id) => id > 0);
      }
      if (!ids.length) return;
      try {
        await mintApi(`quizzes/${qid}/questions/reorder`, {
          method: 'POST',
          body: JSON.stringify({ ids }),
        });
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not reorder questions.');
        await this.loadCourseQuestions();
        if (this.lessonQuiz?.id && Number(this.lessonQuiz.id) === qid) {
          const lessonId = Number(this.lessonQuiz.lessonId || 0);
          if (lessonId > 0) {
            await this.loadLessonQuiz(lessonId, qid);
          }
        }
      }
    },

    statusLabel(status) {
      const labels = { draft: 'Draft', published: 'Published', archived: 'Archived' };
      return labels[status] || status;
    },

    courseStatusChipClass() {
      const status = String(this.course?.status || '');
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    courseIdentityTitle() {
      if (this.loading) return this.t('loadingCourse');
      const name = this.course?.title || this.t('untitledCourse');
      const status = this.statusLabel(this.course?.status);
      return `${name} · ${status}`;
    },

    /**
     * Lesson identity (title → native WP editor).
     * Shows when the current editor surface is a lesson — Course builder or Lesson → Quiz flow.
     */
    showLessonIdentityHeader() {
      // Standalone lesson shell crumbs replace the old identity strip.
      if (this.showLessonShellSwitcher()) return false;
      if (this.questionEditorActive || this.quizEditorActive) return false;
      if (this.selected?.type === 'lesson' && Number(this.selectedLesson?.id || this.selected?.id || 0) > 0) {
        return true;
      }
      // Lessons library shell before a row is selected.
      return (
        !this.showCourseSettingsButton() &&
        !!this.fromLessons &&
        !this.fromQuizzes &&
        !this.fromQuestions
      );
    },

    /**
     * Course identity only when not on Lesson/Quiz/Question editor surfaces.
     * Hidden when the design course shell (chead) is showing — crumbs replace it.
     */
    showCourseIdentityHeader() {
      return (
        this.showCourseSettingsButton() &&
        !this.showCourseShellSwitcher() &&
        !this.showLessonIdentityHeader() &&
        !this.showQuizIdentityHeader() &&
        !this.showQuestionIdentityHeader()
      );
    },

    /** Toolbar row under shell — hide empty bar on overview/settings/hierarchy. */
    showBuilderToolbar() {
      if (!this.showDesignShell()) {
        return true;
      }
      if (this.isLessonSettingsShell() || this.isQuizSettingsShell()) {
        return false;
      }
      return (
        this.showLessonIdentityHeader() ||
        this.showQuizIdentityHeader() ||
        this.showQuestionIdentityHeader() ||
        this.showHeaderPreviewButton() ||
        this.showEditorRailActions()
      );
    },

    lessonIdentityBackUrl() {
      if (this.isCourseBuilderSurface()) {
        return this.listDashboardUrl('courses');
      }
      return this.listDashboardUrl('lessons');
    },

    lessonIdentityName() {
      if (this.loading || !this.selectedLesson) return this.t('loadingLesson');
      const selected = String(this.selectedLesson?.title || '').trim();
      if (selected) return selected;
      const crumb = String(this.breadcrumbParentLessonTitle?.() || '').trim();
      if (crumb) return crumb;
      const lessonId = Number(this.standaloneLessonId) || 0;
      if (lessonId > 0) {
        for (const section of this.sections || []) {
          const lesson = (section.lessons || []).find((item) => Number(item.id) === lessonId);
          const title = String(lesson?.title || '').trim();
          if (title) return title;
        }
      }
      const loaded = String(this.course?.title || '').trim();
      if (this.isStandalone && loaded) return loaded;
      return this.t('newLesson');
    },

    lessonIdentityStatus() {
      if (this.loading || !this.selectedLesson) return '';
      return this.selectedLesson?.status || 'draft';
    },

    lessonStatusChipClass() {
      const status = String(this.lessonIdentityStatus());
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    lessonIdentityTitle() {
      return `${this.lessonIdentityName()} · ${this.statusLabel(this.lessonIdentityStatus())}`;
    },

    /**
     * Library chrome to restore after WP editor → Open in Mint.
     * Entry chrome wins globally: Lesson/Quiz/Question starts must NOT upgrade to
     * Course → Lesson Group after a WP round-trip (even when the item is course-linked).
     * Only a true Course-builder entry sends empty from + origin=builder.
     */
    mintReturnFrom() {
      if (this.fromQuestions || this.isQuestionsLibraryFlow()) return 'questions';
      if (this.fromQuizzes || this.isQuizzesLibraryFlow()) return 'quizzes';
      if (
        this.fromLessonOrigin ||
        this.fromLessons ||
        this.isLessonsLibraryFlow() ||
        this.showLessonShellSwitcher()
      ) {
        return 'lessons';
      }
      if (this.fromQuizOrigin || this.showQuizShellSwitcher()) return 'quizzes';
      // Pure Course builder entry only.
      if (this.fromBuilderOrigin || this.isCourseBuilderSurface()) return '';
      return '';
    },

    mintReturnOrigin() {
      // Author entry chrome first — never overwrite Lessons/Quizzes/Questions with builder.
      if (this.fromQuestions || this.isQuestionsLibraryFlow()) return 'question';
      if (this.fromQuizzes || this.isQuizzesLibraryFlow() || this.showQuizShellSwitcher()) {
        return 'quiz';
      }
      if (
        this.fromLessonOrigin ||
        this.fromLessons ||
        this.isLessonsLibraryFlow() ||
        this.showLessonShellSwitcher()
      ) {
        return 'lesson';
      }
      if (this.fromQuizOrigin) return 'quiz';
      if (this.fromBuilderOrigin || this.isCourseBuilderSurface()) return 'builder';
      return '';
    },

    rememberMintReturnContext(postId) {
      const id = Number(postId) || 0;
      if (id <= 0 || typeof document === 'undefined') return;
      const from = this.mintReturnFrom();
      const origin = this.mintReturnOrigin();
      if (!from && !origin) return;
      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = `mintlms_builder_return=${id}|${from}|${origin}; path=/; max-age=86400; SameSite=Lax${secure}`;
    },

    nativePostEditUrl(postId) {
      const id = Number(postId);
      if (id <= 0) return '#';
      const params = new URLSearchParams({
        post: String(id),
        action: 'edit',
      });
      const from = this.mintReturnFrom();
      const origin = this.mintReturnOrigin();
      if (from) {
        params.set('mint_from', from);
      }
      if (origin) {
        params.set('mint_origin', origin);
      }
      return `post.php?${params.toString()}`;
    },

    goToNativePostEdit(postId, event) {
      if (event) event.preventDefault();
      const id = Number(postId) || 0;
      this.rememberMintReturnContext(id);
      const href = this.nativePostEditUrl(id);
      if (!href || href === '#') return;
      window.location.href = href;
    },

    standaloneLessonEditId() {
      return Number(
        this.standaloneLessonId ||
          this.selectedLesson?.id ||
          (this.selected?.type === 'lesson' ? this.selected.id : 0) ||
          0
      );
    },

    goToStandaloneLessonHome(event) {
      this.goToNativePostEdit(this.standaloneLessonEditId(), event);
    },

    /**
     * Quiz identity (title → native WP editor).
     * Shows whenever the Quiz screen is open — Course builder, Lesson → Quiz, or Quizzes library.
     */
    showQuizIdentityHeader() {
      // Standalone quiz shell crumbs replace the old identity strip.
      if (this.showQuizShellSwitcher()) return false;
      if (this.questionEditorActive || this.selected?.type === 'question') return false;
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      if (this.quizEditorActive && quizId > 0) {
        return true;
      }
      // Quizzes library shell before a row is selected.
      return (
        !this.showCourseSettingsButton() &&
        !!this.fromQuizzes &&
        !this.fromQuestions
      );
    },

    quizIdentityBackUrl() {
      if (this.isCourseBuilderSurface()) {
        return this.listDashboardUrl('courses');
      }
      if (this.fromLessonOrigin || (this.fromLessons && !this.isQuizzesLibraryFlow())) {
        return this.listDashboardUrl('lessons');
      }
      return this.listDashboardUrl('quizzes');
    },

    quizIdentityName() {
      if (this.loading || this.quizLoading || !this.lessonQuiz) return this.t('loadingQuiz');
      return this.lessonQuiz?.title || this.breadcrumbQuizLabel?.() || this.t('newQuiz');
    },

    quizIdentityStatus() {
      if (this.loading || this.quizLoading || !this.lessonQuiz) return '';
      return this.lessonQuiz?.status || 'draft';
    },

    quizStatusChipClass() {
      const status = String(this.quizIdentityStatus());
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    quizIdentityTitle() {
      return `${this.quizIdentityName()} · ${this.statusLabel(this.quizIdentityStatus())}`;
    },

    standaloneQuizEditId() {
      return Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
    },

    goToStandaloneQuizHome(event) {
      this.goToNativePostEdit(this.standaloneQuizEditId(), event);
    },

    /**
     * Question identity (title → native WP editor).
     * Shows whenever the Question screen is open — Course builder, Quiz → Question, or Questions library.
     */
    showQuestionIdentityHeader() {
      const questionId = Number(
        this.activeQuestion?.id || (this.selected?.type === 'question' ? this.selected.id : 0) || 0
      );
      return (this.questionEditorActive || this.selected?.type === 'question') && questionId > 0;
    },

    questionIdentityBackUrl() {
      if (this.isCourseBuilderSurface()) {
        return this.listDashboardUrl('courses');
      }
      if (this.fromQuizOrigin || (this.fromQuizzes && !this.isQuestionsLibraryFlow())) {
        return this.listDashboardUrl('quizzes');
      }
      if (this.fromLessonOrigin || (this.fromLessons && !this.isQuestionsLibraryFlow())) {
        return this.listDashboardUrl('lessons');
      }
      return this.listDashboardUrl('questions');
    },

    questionIdentityName() {
      if (this.loading || this.quizLoading || !this.activeQuestion) return this.t('loadingQuestion');
      return this.activeQuestion?.title || this.t('newQuestion');
    },

    questionIdentityStatus() {
      if (this.loading || this.quizLoading || !this.activeQuestion) return '';
      return this.activeQuestion?.status || 'draft';
    },

    questionStatusChipClass() {
      const status = String(this.questionIdentityStatus());
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    questionIdentityTitle() {
      return `${this.questionIdentityName()} · ${this.statusLabel(this.questionIdentityStatus())}`;
    },

    standaloneQuestionEditId() {
      return Number(
        this.activeQuestion?.id || (this.selected?.type === 'question' ? this.selected.id : 0) || 0
      );
    },

    async goToStandaloneQuestionHome(event) {
      if (event) event.preventDefault();
      const questionId = this.standaloneQuestionEditId();
      if (questionId <= 0) return;
      // Persist answer type / options before WP round-trip so return restores them.
      try {
        if (this.activeQuestion && Number(this.activeQuestion.id || 0) === questionId) {
          const saved = await this.saveQuizQuestion(this.activeQuestion);
          if (saved !== true) return;
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not save question before WordPress editor.');
        return;
      }
      this.goToNativePostEdit(questionId, event);
    },

    statusBadgeClass(status) {
      const map = {
        draft: 'mint-inline-flex mint-items-center mint-rounded-full mint-bg-bg-subtle mint-px-2 mint-py-0.5 mint-text-xs mint-font-medium mint-text-ink-2',
        published: 'mint-inline-flex mint-items-center mint-rounded-full mint-bg-success-wash mint-px-2 mint-py-0.5 mint-text-xs mint-font-medium mint-text-success',
        archived: 'mint-inline-flex mint-items-center mint-rounded-full mint-bg-danger-wash mint-px-2 mint-py-0.5 mint-text-xs mint-font-medium mint-text-danger',
      };
      return map[status] || map.draft;
    },

    isExpanded(sectionId) {
      return this.expanded[Number(sectionId)] === true;    },

    /**
     * In-course Mint builder (LearnDash-style). Stay in this SPA for create/edit/nav.
     * Standalone library editors (no courseId / lesson-edit shell) are a separate flow.
     */
    isCourseBuilderSurface() {
      return !this.isStandalone && Number(this.courseId) > 0;
    },

    /** Lessons library: Lesson → Quiz → Question (no Course / Lesson Group chrome). */
    isLessonsLibraryFlow() {
      // Lesson-origin UI stays Lesson → Quiz → Question even when a course is linked
      // (or the URL has course_id). Full Course hierarchy only from Course builder.
      if (this.fromBuilderOrigin) {
        return false;
      }
      return !!this.fromLessons && !this.fromQuizzes && !this.fromQuestions;
    },

    /** Quizzes library: Quiz → Question (no Lesson / Group / Course chrome). */
    isQuizzesLibraryFlow() {
      // Quiz-origin UI stays Quiz → Question even when linked to a lesson/course.
      if (this.fromBuilderOrigin) {
        return false;
      }
      return !!this.fromQuizzes && !this.fromQuestions;
    },

    /** Questions library: Question (+ parent Quiz/Lesson when they exist). */
    isQuestionsLibraryFlow() {
      // Keep forward-only chrome even when the lesson is course-linked.
      if (this.fromBuilderOrigin) {
        return false;
      }
      return !!this.fromQuestions;
    },

    /** Full Course → Section → Lesson → Quiz → Question tree (course builder pages). */
    showCourseContentsTree() {
      if (!this.isCourseBuilderSurface()) return false;
      // Library flows stay forward-only — never expose Course Hierarchy / Lesson Groups.
      if (
        this.isLessonsLibraryFlow() ||
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow()
      ) {
        return false;
      }
      return true;
    },

    /**
     * Left rail for lesson-scoped editing (standalone lesson OR Lessons library on a course).
     * Shows Lesson → Quiz → Question only — not the course tree.
     */
    showLessonScopedContentsTree() {
      if (this.isStandalone) return true;
      return this.isCourseBuilderSurface() && this.isLessonsLibraryFlow();
    },

    /**
     * Sections payload for the lesson-scoped sidebar (current lesson only on course).
     */
    lessonScopedSidebarSections() {
      if (this.isStandalone) {
        return Array.isArray(this.sections) ? this.sections : [];
      }
      const lessonId =
        Number(this.selectedLesson?.id) ||
        Number(this.selected?.type === 'lesson' ? this.selected.id : 0) ||
        Number(this.selected?.lessonId) ||
        0;
      if (lessonId <= 0) return [];
      for (const section of this.sections || []) {
        const lesson = (section.lessons || []).find((row) => Number(row.id) === lessonId);
        if (!lesson) continue;
        return [
          {
            ...section,
            lessons: [lesson],
          },
        ];
      }
      return [
        {
          id: Number(this.selected?.sectionId) || 0,
          title: '',
          lessons: [
            this.selectedLesson || {
              id: lessonId,
              title: 'Lesson',
            },
          ],
        },
      ];
    },

    /**
     * Progressive course-builder navbar:
     * empty course → Lesson Group only (Course Hierarchy lives in the shell header tabs);
     * after a lesson exists → Lesson; after a quiz → Quiz; after a question → Question.
     *
     * Standalone lesson / quiz (Open in Mint LMS Builder): same forward-only tabs as
     * library flows — always show the current entity (Lesson or Quiz); reveal Quiz /
     * Question only after children exist. Never Lesson Group / Course Hierarchy.
     * Standalone question keeps Question-only.
     *
     * Lessons/Quizzes library on a course: same forward-only tabs (no Group / Hierarchy).
     *
     * @param {'section'|'lesson'|'quiz'|'question'|'tree'} kind
     */
    showBuilderNavTab(kind) {
      // Questions library / standalone question: Question always; Quiz/Lesson when parents exist.
      if (this.isStandaloneQuestionSurface() || this.isQuestionsLibraryFlow()) {
        if (kind === 'section' || kind === 'tree') return false;
        if (kind === 'question') return true;
        if (kind === 'quiz') return this.showSidebarQuizParent() || this.questionHasRealQuizParent();
        if (kind === 'lesson') {
          return this.showSidebarLessonParent() || this.quizHasRealLessonParent();
        }
        return false;
      }

      // Standalone quiz (Quizzes → Open in builder): Quiz → Question only.
      // Attach to Lesson must not insert a Lesson tab — entry chrome stays forward-only.
      if (this.isStandaloneQuizSurface()) {
        if (kind === 'section' || kind === 'tree' || kind === 'lesson') return false;
        if (kind === 'quiz') return true;
        if (kind === 'question') {
          return this.standaloneHasQuestions();
        }
        return false;
      }

      // Standalone + Quizzes entry (even if flags flicker after attach): Quiz → Question only.
      if (this.isStandalone && this.fromQuizzes && !this.fromQuestions) {
        if (kind === 'section' || kind === 'tree' || kind === 'lesson') return false;
        if (kind === 'quiz') return true;
        if (kind === 'question') return this.standaloneHasQuestions();
        return false;
      }

      // Standalone lesson (Lessons → Open in builder): Lesson always; Quiz/Question after children.
      if (this.isStandalone) {
        if (kind === 'lesson') return true;
        if (kind === 'quiz') {
          return this.standaloneHasQuizzes();
        }
        if (kind === 'question') {
          return this.standaloneHasQuestions();
        }
        return false;
      }

      if (!this.isCourseBuilderSurface()) {
        return false;
      }

      // Lessons library on a course: Lesson → Quiz → Question only.
      if (this.isLessonsLibraryFlow()) {
        if (kind === 'section' || kind === 'tree') return false;
        if (kind === 'lesson') return true;
        if (kind === 'quiz') {
          return (this.courseQuizzes || []).some((quiz) => Number(quiz?.id) > 0);
        }
        if (kind === 'question') {
          return (this.courseQuestions || []).some((question) => Number(question?.id) > 0);
        }
        return false;
      }

      // Quizzes library: Quiz → Question only (even after Attach to Lesson).
      if (this.isQuizzesLibraryFlow()) {
        if (kind === 'section' || kind === 'tree' || kind === 'lesson') return false;
        if (kind === 'quiz') return true;
        if (kind === 'question') {
          return (this.courseQuestions || []).some((question) => Number(question?.id) > 0);
        }
        return false;
      }

      if (kind === 'tree') {
        // Shell header already has Course Hierarchy — hide the duplicate progressive tab.
        if (this.showCourseShellSwitcher()) {
          return false;
        }
        return true;
      }
      if (kind === 'section') {
        return true;
      }
      if (kind === 'lesson') {
        return this.navLessonList().length > 0;
      }
      if (kind === 'quiz') {
        return (this.courseQuizzes || []).some((quiz) => Number(quiz?.id) > 0);
      }
      if (kind === 'question') {
        return (this.courseQuestions || []).some((question) => Number(question?.id) > 0);
      }
      return false;
    },

    /** Any tab visible → keep the mint nav strip; otherwise hide the empty bar. */
    showBuilderNavBar() {
      if (this.isCourseSettingsShell() || this.isLessonSettingsShell() || this.isQuizSettingsShell()) {
        return false;
      }
      return (
        this.showBuilderNavTab('section') ||
        this.showBuilderNavTab('lesson') ||
        this.showBuilderNavTab('quiz') ||
        this.showBuilderNavTab('question') ||
        this.showBuilderNavTab('tree')
      );
    },

    standaloneHasQuizzes() {
      return (this.courseQuizzes || []).some((quiz) => Number(quiz?.id) > 0);
    },

    standaloneHasQuestions() {
      if ((this.courseQuestions || []).some((question) => Number(question?.id) > 0)) {
        return true;
      }
      return (this.lessonQuiz?.questions || []).some((question) => Number(question?.id) > 0);
    },

    toggleSection(sectionId) {
      const id = Number(sectionId);
      this.expanded = {
        ...this.expanded,
        [id]: !this.isExpanded(id),
      };
      if (this.overviewKind === 'tree') {
        this.$nextTick(() => this.initTreePageSortables());
      }
    },

    isLessonExpanded(lessonId) {
      const id = Number(lessonId || 0);
      if (id <= 0) return false;
      return this.expandedLessons[id] === true;
    },

    toggleLesson(lessonId) {
      const id = Number(lessonId || 0);
      if (id <= 0) return;
      this.expandedLessons = {
        ...this.expandedLessons,
        [id]: !this.isLessonExpanded(id),
      };
      if (this.overviewKind === 'tree') {
        this.$nextTick(() => this.initTreePageSortables());
      }
    },

    expandLesson(lessonId) {
      const id = Number(lessonId || 0);
      if (id <= 0) return;
      this.expandedLessons = {
        ...this.expandedLessons,
        [id]: true,
      };
    },

    isQuizExpanded(quizId) {
      const id = Number(quizId || 0);
      if (id <= 0) return false;
      return this.expandedQuizzes[id] === true;
    },

    toggleQuiz(quizId) {
      const id = Number(quizId || 0);
      if (id <= 0) return;
      this.expandedQuizzes = {
        ...this.expandedQuizzes,
        [id]: !this.isQuizExpanded(id),
      };
      if (this.overviewKind === 'tree') {
        this.$nextTick(() => this.initTreePageSortables());
      }
    },

    expandQuiz(quizId) {
      const id = Number(quizId || 0);
      if (id <= 0) return;
      this.expandedQuizzes = {
        ...this.expandedQuizzes,
        [id]: true,
      };
    },

    sectionChildCountLabel(section) {
      const n = Array.isArray(section?.lessons) ? section.lessons.length : 0;
      return n === 1 ? '1 lesson' : `${n} lessons`;
    },

    lessonChildCountLabel(lesson) {
      const n = this.sidebarQuizzesForLesson(lesson).length;
      return n === 1 ? '1 quiz' : `${n} quizzes`;
    },

    quizChildCountLabel(quiz) {
      const n = this.sidebarQuestionsForQuiz(quiz).length;
      return n === 1 ? '1 question' : `${n} questions`;
    },

    /** Child-count pill for Add Existing picker rows. */
    existingPickerItemCountLabel(item) {
      const kind = this.existingPicker?.kind;
      const id = Number(item?.id) || 0;
      if (!id) return '';
      if (kind === 'lesson') {
        const n = (this.courseQuizzes || []).filter(
          (quiz) => Number(quiz.lessonId) === id && !quiz.disposableHost && !quiz.questionShell
        ).length;
        return n === 1 ? '1 quiz' : `${n} quizzes`;
      }
      if (kind === 'quiz') {
        const n = (this.courseQuestions || []).filter(
          (question) => Number(question.quizId) === id
        ).length;
        return n === 1 ? '1 question' : `${n} questions`;
      }
      return '';
    },

    /** Child-count pill for Attach rails (linked parent). */
    attachRailCountLabel() {
      if (this.selected?.type === 'question' || this.activeQuestion) {
        const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
        if (quizId > 0) {
          return this.quizChildCountLabel({ id: quizId });
        }
      }
      if (this.selected?.type === 'quiz' || this.lessonQuiz?.id) {
        const lessonId = Number(
          this.lessonQuiz?.lessonId || this.selected?.lessonId || this.selectedLesson?.id || 0
        );
        if (lessonId > 0) {
          return this.lessonChildCountLabel({ id: lessonId });
        }
      }
      if (this.selected?.type === 'lesson' && this.selectedLesson) {
        const sectionId = Number(
          this.selectedLesson.sectionId || this.selected?.sectionId || 0
        );
        if (sectionId > 0) {
          const section =
            (this.sections || []).find((row) => Number(row.id) === sectionId) || null;
          if (section) {
            return this.sectionChildCountLabel(section);
          }
        }
        return this.lessonChildCountLabel(this.selectedLesson);
      }
      return '';
    },

    isSelected(type, id) {
      return this.selected && this.selected.type === type && this.selected.id === id;
    },

    closeAllNavMenus() {
      this.navMenus = {
        section: false,
        lesson: false,
        quiz: false,
        question: false,
        tree: false,
      };
    },

    openNavMenu(key) {
      this.navMenus = {
        section: key === 'section',
        lesson: key === 'lesson',
        quiz: key === 'quiz',
        question: key === 'question',
        tree: key === 'tree',
      };
    },

    closeNavMenu(key) {
      if (this.navMenus[key]) {
        this.navMenus = { ...this.navMenus, [key]: false };
      }
    },

    toggleNavMenu(key) {
      if (this.navMenus[key]) {
        this.closeNavMenu(key);
      } else {
        this.openNavMenu(key);
      }
    },

    navMenuOpen(key) {
      return !!this.navMenus[key];
    },

    navChevronDeg(key) {
      return this.navMenuOpen(key) ? 180 : 0;
    },

    navTabActive(key) {
      if (key === 'section' && this.overviewKind === 'sections') return true;
      if (key === 'lesson' && this.overviewKind === 'lessons') return true;
      if (key === 'quiz' && this.overviewKind === 'quizzes') return true;
      if (key === 'question' && this.overviewKind === 'questions') return true;
      if (key === 'tree' && this.overviewKind === 'tree') return true;
      const type = this.selected?.type || '';
      if (key === 'section') return type === 'section';
      if (key === 'lesson') return type === 'lesson';
      if (key === 'quiz') return type === 'quiz' || !!this.quizEditorActive;
      if (key === 'question') return type === 'question' || !!this.questionEditorActive;
      return false;
    },

    navTabInk(key) {
      // Active = ink; inactive = darker secondary so tabs stay readable on mint wash.
      return this.navTabActive(key) ? '#0F0E1A' : '#3A3948';
    },

    navSectionList() {
      return (this.sections || []).filter((s) => Number(s.id) > 0);
    },

    
    /** Total count for a navbar type key (section|lesson|quiz|question). */
    navTypeTotal(kind) {
      if (kind === 'section') return this.navSectionList().length;
      if (kind === 'lesson') return this.navLessonList().length;
      if (kind === 'quiz') return this.navQuizMenuList().length;
      if (kind === 'question') return this.navQuestionList().length;
      return 0;
    },

    hasRealSections() {
      return this.navSectionList().length > 0;
    },

    /**
     * Best default overview when opening a course with no selected item / view.
     * Priority: Lesson Groups → Lessons (incl. ungrouped) → Quizzes.
     * @return {'sections'|'lessons'|'quizzes'|null}
     */
    resolveDefaultCourseOverview() {
      if (this.hasRealSections()) {
        return 'sections';
      }
      if (this.navLessonList().length > 0) {
        return 'lessons';
      }
      if (this.navQuizMenuList().length > 0) {
        return 'quizzes';
      }
      return null;
    },

    async addLessonToFirstSection() {
      const first = (this.sections || []).find((s) => Number(s.id) > 0);
      await this.createCourseLesson(Number(first?.id) || 0);
    },

    /**
     * Lesson group to nest a new lesson under (LearnDash-style context create).
     * Prefer explicit id, then selected lesson group, then current lesson's group.
     */
    resolveTargetLessonGroupId(explicitId = 0) {
      const fromArg = Number(explicitId) || 0;
      if (fromArg > 0) return fromArg;

      if (this.selected?.type === 'section') {
        const sid = Number(this.selected.id) || 0;
        if (sid > 0) return sid;
      }

      const fromSelected = Number(this.selected?.sectionId) || 0;
      if (fromSelected > 0) return fromSelected;

      if (this.selected?.type === 'lesson') {
        const fromLesson = this.resolveSectionIdForLesson(this.selected.id);
        if (fromLesson > 0) return fromLesson;
      }

      if (this.selectedSection?.id) {
        const fromCanvas = Number(this.selectedSection.id) || 0;
        if (fromCanvas > 0) return fromCanvas;
      }

      return 0;
    },

    navUngroupedSection() {
      return (this.sections || []).find((s) => Number(s.id) === 0) || null;
    },

    navLessonList() {
      const rows = [];
      for (const section of this.sections || []) {
        for (const lesson of section.lessons || []) {
          rows.push({
            ...lesson,
            sectionId: Number(section.id) || 0,
          });
        }
      }
      return rows;
    },

    
    navQuizList() {
      return Array.isArray(this.courseQuizzes) ? this.courseQuizzes : [];
    },

    /**
     * Quizzes / Questions library Overview (and standalone quiz shell).
     * Includes unattached quizzes (lessonId = 0) — unlike Course Overview.
     */
    isLibraryQuizOverviewSurface() {
      // Course builder Overview stays linked-only (detach policy).
      if (Number(this.courseId) > 0 && this.isCourseBuilderSurface()) {
        return false;
      }
      return (
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow() ||
        this.isStandaloneQuizSurface() ||
        (this.isStandalone && (this.fromQuizzes || this.fromQuestions))
      );
    },

    /** Standalone lesson opened from Lessons, with no course. */
    isStandaloneLessonOverview() {
      return this.isStandalone && this.isLessonsLibraryFlow() && !Number(this.courseId);
    },

    /** Lessons Overview subtitle: course list, ungrouped filter, or the opened lesson. */
    overviewLessonsCopy() {
      if (this.overviewLessonFilter === 'ungrouped') {
        return this.t('ungroupedLessonsCopy', 'Lessons that are not in a lesson group.');
      }
      if (this.isStandaloneLessonOverview()) {
        return this.t('thisLessonOnly', 'Showing only the lesson you opened.');
      }
      return this.t('lessonsOverviewCopy', 'Every lesson in this course, with or without a lesson group.');
    },

    /**
     * Overview rail stat label with the right singular or plural for the count.
     *
     * @param {'lesson'|'lessonTotal'|'section'|'quiz'|'question'|'questionTotal'} kind
     * @param {number} count
     */
    overviewStatLabel(kind, count) {
      const n = Number(count) || 0;
      const i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
      const canTranslate = i18n && typeof i18n._n === 'function';
      if (kind === 'lesson') {
        return canTranslate ? i18n._n('Lesson', 'Lessons', n, 'mint-lms') : n === 1 ? 'Lesson' : 'Lessons';
      }
      if (kind === 'lessonTotal') {
        return canTranslate
          ? i18n._n('Lesson total', 'Lessons total', n, 'mint-lms')
          : n === 1
            ? 'Lesson total'
            : 'Lessons total';
      }
      if (kind === 'section') {
        return canTranslate
          ? i18n._n('Lesson Group', 'Lesson Groups', n, 'mint-lms')
          : n === 1
            ? 'Lesson Group'
            : 'Lesson Groups';
      }
      if (kind === 'quiz') {
        return canTranslate ? i18n._n('Quiz', 'Quizzes', n, 'mint-lms') : n === 1 ? 'Quiz' : 'Quizzes';
      }
      if (kind === 'question') {
        return canTranslate
          ? i18n._n('Question', 'Questions', n, 'mint-lms')
          : n === 1
            ? 'Question'
            : 'Questions';
      }
      if (kind === 'questionTotal') {
        return canTranslate
          ? i18n._n('Question total', 'Questions total', n, 'mint-lms')
          : n === 1
            ? 'Question total'
            : 'Questions total';
      }
      return '';
    },

    /** True when an overview lesson still belongs to a course. */
    overviewLessonHasCourse(item) {
      return (
        Number(item?.courseId) > 0 ||
        Number(this.linkedCourseId) > 0 ||
        Number(this.courseId) > 0
      );
    },

    /** True when an overview quiz still belongs to a real lesson. */
    overviewQuizHasLesson(item) {
      return Number(item?.lessonId) > 0 && item?.disposableHost !== true;
    },

    /** True when an overview question still belongs to a real quiz. */
    overviewQuestionHasQuiz(item) {
      return Number(item?.quizId) > 0 && item?.questionShell !== true;
    },

    /** Lessons stat description for the overview rail. */
    overviewLessonsStatDesc() {
      if (this.isStandaloneLessonOverview()) {
        return this.t('lessonsStatLessonDesc', 'The lesson you opened');
      }
      return this.t('lessonsStatCourseDesc', 'All lessons in this course, in a group or not');
    },

    /** Lessons overview tip: course grouping, or add this standalone lesson to a course. */
    overviewLessonsTip() {
      if (this.isStandaloneLessonOverview()) {
        return this.t(
          'lessonsTipStandalone',
          'Lessons hold the teaching content. Add this lesson to a course when it is ready.'
        );
      }
      return this.t(
        'lessonsTipCourse',
        'Lessons hold the teaching content. Put a lesson in a lesson group, or leave it ungrouped.'
      );
    },

    /** Quizzes Overview subtitle: focused quiz vs full library vs lesson vs course. */
    overviewQuizzesCopy() {
      if (this.isLibraryQuizOverviewSurface() && this.resolveFocusedQuizId() > 0) {
        return this.t('thisQuizOnly');
      }
      if (this.isStandaloneQuizSurface() || this.isLibraryQuizOverviewSurface()) {
        return this.t('everyQuizInLibrary');
      }
      if (this.isStandaloneLessonOverview()) {
        return this.t('quizzesOnThisLesson', 'Quizzes on this lesson.');
      }
      return this.t('everyQuizInCourse');
    },

    /** Questions Overview subtitle when scoped to one quiz, a lesson, a library, or a course. */
    overviewQuestionsCopy() {
      if (this.isLibraryQuizOverviewSurface() && this.resolveFocusedQuizId() > 0) {
        return this.t('thisQuizQuestionsOnly');
      }
      if (this.isLibraryQuizOverviewSurface()) {
        return this.t('everyQuestionInLibrary');
      }
      if (this.isStandaloneLessonOverview()) {
        return this.t('questionsInLessonQuizzes', "Questions in this lesson's quizzes.");
      }
      return this.t('everyQuestionInCourse');
    },

    /**
     * Flat quiz list for Quiz navbar / Quiz Overview.
     * Course Overview: linked course quizzes only.
     * Quizzes library: all real quizzes (including lessonId = 0), not question shells.
     */
    navQuizMenuList() {
      if (this.isLibraryQuizOverviewSurface()) {
        return this.navQuizList().filter(
          (quiz) => quiz && quiz.questionShell !== true && Number(quiz.id) > 0
        );
      }
      return this.navQuizList().filter((quiz) => this.isLinkedCourseQuiz(quiz));
    },

    
    navQuestionList() {
      let rows = [];
      if (Array.isArray(this.courseQuestions) && this.courseQuestions.length) {
        rows = this.courseQuestions;
      } else {
        for (const quiz of this.courseQuizzes || []) {
          for (const question of this.sidebarQuestionsForQuiz(quiz)) {
            rows.push({
              ...question,
              quizId: quiz.id,
              quizTitle: quiz.title || 'Untitled quiz',
              lessonId: quiz.lessonId,
              lessonTitle: quiz.lessonTitle || this.quizParentLessonTitle(quiz) || '',
              sectionId: quiz.sectionId || 0,
            });
          }
        }
      }
      // Quizzes / Questions library — keep library items (including unattached).
      if (this.isLibraryQuizOverviewSurface()) {
        return rows.filter((question) => {
          if (!question || !(Number(question.id) > 0)) return false;
          const quiz = (this.courseQuizzes || []).find(
            (row) => Number(row.id) === Number(question.quizId)
          );
          // Hide prompts that only exist on a question-shell host in Quizzes overview.
          if (this.isQuizzesLibraryFlow() && quiz?.questionShell === true) {
            return false;
          }
          return true;
        });
      }
      // Course Question Overview — only questions still attached to a real course quiz.
      return rows.filter((question) => this.isLinkedCourseQuestion(question));
    },

    
    /** True when quiz is attached to a real course lesson (Course Overview / tree). */
    isLinkedCourseQuiz(quiz) {
      if (!quiz) return false;
      // Disposable question-host quizzes are never a real parent association.
      if (quiz.questionShell === true) return false;

      const lessonId = Number(quiz.lessonId) || 0;
      // Standalone lesson library: quiz on this lesson is a real child.
      if (
        this.isLessonsLibraryFlow() &&
        lessonId > 0 &&
        lessonId === Number(this.standaloneLessonId)
      ) {
        return true;
      }

      // Unattached library quiz (lessonId = 0) is not course-linked.
      if (lessonId <= 0) return false;
      if (quiz.disposableHost === true) return false;
      if (typeof quiz.linked === 'boolean') {
        return quiz.linked === true;
      }
      // Course Contents tree is the source of truth for "real" lesson membership.
      if (this.isCourseTreeLesson(lessonId)) return true;
      return false;
    },

    /** True when lesson id appears in the course structure tree. */
    isCourseTreeLesson(lessonId) {
      const id = Number(lessonId) || 0;
      if (id <= 0) return false;
      if (this.isStandalone || !Number(this.courseId)) return false;
      for (const section of this.sections || []) {
        if ((section.lessons || []).some((lesson) => Number(lesson.id) === id)) {
          return true;
        }
      }
      return false;
    },

    /** True when a question sits on a quiz that is linked to a course lesson. */
    isLinkedCourseQuestion(question) {
      if (!question) return false;
      const quizId = Number(question.quizId) || 0;
      if (quizId <= 0) return false;
      const quiz = (this.courseQuizzes || []).find((row) => Number(row.id) === quizId);

      // Question-shell hosts are disposable — never treat as a real parent.
      if (quiz?.questionShell === true || question?.questionShell === true) {
        return false;
      }

      // Standalone lesson library: question on this lesson's quiz is associated.
      if (this.isLessonsLibraryFlow()) {
        if (Number(question.lessonId) === Number(this.standaloneLessonId)) {
          return true;
        }
        if (Number(this.lessonQuiz?.id) === quizId) {
          return true;
        }
      }

      if (typeof question.linked === 'boolean') {
        return question.linked;
      }
      return this.isLinkedCourseQuiz(
        quiz || {
          lessonId: question.lessonId,
          linked: question.linked,
          lessonTitle: question.lessonTitle,
        }
      );
    },

    async selectNavSection(section) {
      this.closeAllNavMenus();
      if (!section?.id) return;
      this.selectItem('section', Number(section.id));
    },

    async selectNavLesson(lesson) {
      this.closeAllNavMenus();
      if (!lesson?.id) return;
      this.selectItem('lesson', Number(lesson.id), Number(lesson.sectionId || 0));
    },

    async selectNavQuiz(quiz) {
      this.closeAllNavMenus();
      if (!quiz) return;
      this.rememberQuizLessonAssociation(quiz);
      await this.openSidebarQuiz(quiz, { id: quiz.lessonId }, quiz.sectionId || null);
    },

    async selectNavQuestion(question) {
      this.closeAllNavMenus();
      if (!question) return;
      this.rememberQuestionQuizAssociation(question);
      await this.openSidebarQuestion(question, {
        id: question.quizId,
        lessonId: question.lessonId,
        sectionId: question.sectionId || 0,
      });
    },

    persistQuizAttachLesson(quizId, lessonId) {
      const qid = Number(quizId) || 0;
      const parentLessonId = Number(lessonId) || 0;
      if (qid <= 0 || parentLessonId <= 0) return;
      try {
        window.sessionStorage.setItem(`mintlms_quiz_attach_${qid}`, String(parentLessonId));
      } catch {
        // Private mode / blocked storage — in-memory flags still work for SPA.
      }
    },

    readPersistedQuizAttachLesson(quizId) {
      const qid = Number(quizId) || 0;
      if (qid <= 0) return 0;
      try {
        return Number(window.sessionStorage.getItem(`mintlms_quiz_attach_${qid}`)) || 0;
      } catch {
        return 0;
      }
    },

    clearPersistedQuizAttachLesson(quizId) {
      const qid = Number(quizId) || 0;
      if (qid <= 0) return;
      try {
        window.sessionStorage.removeItem(`mintlms_quiz_attach_${qid}`);
      } catch {
        // Ignore.
      }
    },

    /** Mark Attach-to-Lesson for restore when this quiz already has a real/author parent. */
    rememberQuizLessonAssociation(quiz) {
      const quizId = Number(quiz?.id) || 0;
      const persisted = this.readPersistedQuizAttachLesson(quizId);
      if (persisted > 0) {
        this.suggestedAttachLessonId = persisted;
        this.markLessonOriginFromAttach();
      }

      const lessonId = Number(quiz?.lessonId) || persisted || 0;
      if (lessonId <= 0) return;
      const fromList = (this.courseQuizzes || []).find(
        (item) => Number(item.id) === quizId
      );
      const row = { ...(fromList || {}), ...(quiz || {}) };
      const linked =
        row.linked === true ||
        this.isLinkedCourseQuiz(row) ||
        this.isCourseTreeLesson(lessonId) ||
        !!String(row.lessonTitle || '').trim() ||
        (this.isStandalone && Number(this.standaloneLessonId) === lessonId);

      // Truly unassociated library quiz → leave empty unless author/persisted parent.
      if (
        !linked &&
        row.disposableHost === true &&
        !this.fromLessonOrigin &&
        persisted <= 0
      ) {
        return;
      }

      this.suggestedAttachLessonId = lessonId;
      this.markLessonOriginFromAttach();
      if (quizId > 0) {
        this.persistQuizAttachLesson(quizId, lessonId);
      }
    },

    /** Persist Attach-to-Quiz preference so Overview → reopen still shows Parent Quiz. */
    persistQuestionAttachQuiz(questionId, quizId) {
      const qid = Number(questionId) || 0;
      const parentQuizId = Number(quizId) || 0;
      if (qid <= 0 || parentQuizId <= 0) return;
      try {
        window.sessionStorage.setItem(`mintlms_q_attach_${qid}`, String(parentQuizId));
      } catch {
        // Private mode / blocked storage — in-memory flags still work for SPA.
      }
    },

    readPersistedQuestionAttachQuiz(questionId) {
      const qid = Number(questionId) || 0;
      if (qid <= 0) return 0;
      try {
        return Number(window.sessionStorage.getItem(`mintlms_q_attach_${qid}`)) || 0;
      } catch {
        return 0;
      }
    },

    clearPersistedQuestionAttachQuiz(questionId) {
      const qid = Number(questionId) || 0;
      if (qid <= 0) return;
      try {
        window.sessionStorage.removeItem(`mintlms_q_attach_${qid}`);
      } catch {
        // Ignore.
      }
    },

    /**
     * Live quiz membership wins over stale Attach / sessionStorage (1 question → 1 quiz).
     * Prefer the quiz currently loaded that actually contains the open question.
     */
    resolveLiveQuestionQuizParentId(fallbackQuizId = 0) {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      const loadedId = Number(this.lessonQuiz?.id || 0);
      const onLoadedQuiz =
        questionId > 0 &&
        loadedId > 0 &&
        Array.isArray(this.lessonQuiz?.questions) &&
        this.lessonQuiz.questions.some((item) => Number(item.id) === questionId);
      if (onLoadedQuiz && this.lessonQuiz?.questionShell !== true) {
        return loadedId;
      }

      const candidates = [
        Number(fallbackQuizId) || 0,
        Number(this.selected?.quizId) || 0,
        Number(this.activeQuestion?.quizId) || 0,
      ];
      if (questionId > 0) {
        const listRow = (this.courseQuestions || []).find(
          (item) => Number(item.id) === questionId
        );
        candidates.push(Number(listRow?.quizId) || 0);
      }

      for (const id of candidates) {
        if (id <= 0) continue;
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === id);
        if (row?.questionShell === true) continue;
        if (loadedId === id && this.lessonQuiz?.questionShell === true) continue;
        return id;
      }
      return 0;
    },

    /**
     * Force Attach + session parent to the live owning quiz (clears stale hierarchy labels).
     */
    syncQuestionAttachToLiveParent(forceQuizId = 0) {
      const liveId = Number(forceQuizId) || this.resolveLiveQuestionQuizParentId();
      if (liveId <= 0) return 0;

      const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === liveId);
      const title =
        String(
          (Number(this.lessonQuiz?.id) === liveId ? this.lessonQuiz?.title : '') ||
            row?.title ||
            ''
        ).trim() || `Quiz #${liveId}`;

      if (!this.attachQuizzes.some((quiz) => Number(quiz.id) === liveId)) {
        this.attachQuizzes = [
          {
            id: liveId,
            title,
            lessonId: Number(
              row?.lessonId ||
                (Number(this.lessonQuiz?.id) === liveId ? this.lessonQuiz?.lessonId : 0) ||
                0
            ),
            courseId: Number(row?.courseId || this.courseId || 0),
          },
          ...this.attachQuizzes,
        ];
      }

      this.attach.quizId = liveId;
      this.suggestedAttachQuizId = liveId;
      this.fromQuizOrigin = true;
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      if (questionId > 0) {
        this.persistQuestionAttachQuiz(questionId, liveId);
      }
      return liveId;
    },

    /** Mark Attach-to-Quiz for restore when this question already belongs to a quiz. */
    rememberQuestionQuizAssociation(question) {
      const questionId = Number(question?.id) || 0;
      const liveId = this.resolveLiveQuestionQuizParentId(Number(question?.quizId) || 0);
      const persisted = this.readPersistedQuestionAttachQuiz(questionId);

      // Live membership always beats a stale session parent.
      if (liveId > 0) {
        this.suggestedAttachQuizId = liveId;
        this.fromQuizOrigin = true;
        if (questionId > 0) {
          this.persistQuestionAttachQuiz(questionId, liveId);
        }
        return;
      }

      if (persisted > 0) {
        this.suggestedAttachQuizId = persisted;
        this.fromQuizOrigin = true;
      }

      const quizId = Number(question?.quizId) || persisted || 0;
      if (quizId <= 0) return;
      const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId);
      const isShell = row?.questionShell === true || question?.questionShell === true;
      const linked =
        question?.linked === true ||
        this.isLinkedCourseQuestion(question) ||
        this.isLinkedCourseQuiz(row) ||
        !!String(question?.quizTitle || '').trim();

      // Shell host with no author/persisted parent → leave Attach empty.
      if (
        isShell &&
        !linked &&
        !this.fromQuizOrigin &&
        !this.fromLessonOrigin &&
        persisted <= 0
      ) {
        return;
      }

      const restoreId = quizId;
      this.suggestedAttachQuizId = restoreId;
      this.fromQuizOrigin = true;
      if (questionId > 0 && restoreId > 0) {
        this.persistQuestionAttachQuiz(questionId, restoreId);
      }
    },

    async navAddSection() {
      this.closeAllNavMenus();
      await this.addSection();
    },

    async navAddLesson() {
      this.closeAllNavMenus();
      await this.createCourseLesson(this.resolveTargetLessonGroupId());
    },

    /**
     * Standalone / Quizzes-library quiz shell: one quiz document — Add Quiz stays visible but disabled.
     * New quizzes are created from the Quizzes list (WP Add New), not nested inside this quiz.
     */
    quizNavAddDisabled() {
      return (
        this.isStandaloneQuizSurface() ||
        (this.isStandalone && !!this.fromQuizzes && !this.fromQuestions)
      );
    },

    async navAddQuiz() {
      this.closeAllNavMenus();
      if (this.quizNavAddDisabled()) {
        return;
      }
      if (
        !this.isCourseBuilderSurface() &&
        (this.isStandaloneQuizSurface() || (this.isStandalone && this.fromQuizzes))
      ) {
        this.goToWpNewQuiz();
        return;
      }
      // Always create unassociated — author links via Attach to Lesson.
      await this.addCourseQuiz();
    },

    /** Standalone-only: Quizzes list Add New uses native WP Gutenberg. */
    goToWpNewQuiz() {
      if (this.isCourseBuilderSurface()) {
        this.addCourseQuiz();
        return;
      }
      const url = config.urls?.newQuiz || 'post-new.php?post_type=mint-quiz';
      window.location.assign(url);
    },

    async navAddQuestion() {
      this.closeAllNavMenus();
      // Course builder: always create in-place. Standalone quiz library → WP Add New Question.
      if (!this.isCourseBuilderSurface() && (this.isStandaloneQuizSurface() || (this.isStandalone && this.fromQuizzes))) {
        this.goToWpNewQuestion();
        return;
      }

      // Questions overview / Questions tab: stay unassociated until Attach to Quiz.
      // Do not seed leftover lessonQuiz / shell "New Quiz" as the parent.
      const fromQuestionsOverview =
        this.overviewKind === 'questions' ||
        (this.fromQuestions && this.selected?.type !== 'quiz' && !this.quizEditorActive);
      if (fromQuestionsOverview) {
        this.suggestedAttachQuizId = 0;
        this.fromQuizOrigin = false;
        this.attach.quizId = 0;
        await this.addIndependentCourseQuestion({ unassociated: true });
        return;
      }

      // Prefer the quiz the author is already editing when seeding Attach to Quiz.
      const contextQuizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      if (contextQuizId > 0) {
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === contextQuizId);
        if (row?.questionShell === true) {
          // Disposable host is not a real parent.
        } else if (!row || this.isLinkedCourseQuiz(row)) {
          this.suggestedAttachQuizId = contextQuizId;
          this.fromQuizOrigin = true;
        }
      }
      // Create via shell host — author links a real quiz via Attach when needed.
      await this.addIndependentCourseQuestion({
        unassociated: !(Number(this.suggestedAttachQuizId) > 0 && this.fromQuizOrigin),
      });
    },

    /** Standalone-only: list Add New Question uses native WP Gutenberg. */
    goToWpNewQuestion() {
      if (this.isCourseBuilderSurface()) {
        this.addIndependentCourseQuestion();
        return;
      }
      const url = config.urls?.newQuestion || 'post-new.php?post_type=mint-question';
      window.location.assign(url);
    },

    /** Open searchable Overview for a content type (lists live in the editor, not the dropdown). */
    navOpenOverview(kind) {
      this.closeAllNavMenus();
      // Library flows: no backward overview (Lesson Group / prior levels).
      if (this.isLessonsLibraryFlow() && kind === 'section') return;
      if (this.isQuizzesLibraryFlow() && kind === 'section') return;
      // Quizzes / Questions library: Lesson tab opens the parent lesson editor (not Course overview).
      if (
        (this.isQuizzesLibraryFlow() || this.isQuestionsLibraryFlow() || this.isStandaloneQuizSurface()) &&
        kind === 'lesson'
      ) {
        this.navigateToLesson(this.breadcrumbParentLessonId());
        return;
      }
      if (this.isQuestionsLibraryFlow() && kind === 'quiz') {
        this.goToParentQuiz();
        return;
      }
      if (this.isQuestionsLibraryFlow() && kind !== 'question') return;
      const map = {
        section: 'sections',
        lesson: 'lessons',
        quiz: 'quizzes',
        question: 'questions',
      };
      const view = map[kind];
      if (!view) return;

      // Always SPA — a full reload wiped fromLessonOrigin / fromQuizOrigin / attach
      // parents, so Overview → reopen Quiz/Question dropped Parent Lesson/Quiz.
      // Capture quiz focus BEFORE enterTypeOverview clears lessonQuiz/selected.
      const keepQuizId =
        view === 'quizzes' || view === 'questions' ? this.resolveFocusedQuizId() : 0;
      this.enterTypeOverview(view);
      try {
        const url = new URL(window.location.href);
        if (Number(this.courseId) > 0) {
          url.searchParams.set('course_id', String(this.courseId));
        }
        url.searchParams.set('view', view);
        // Clear content selection in the URL, but KEEP from/origin so parents restore.
        ['mint_section', 'section_id', 'quiz_id', 'question_id', 'tab', 'open_nav'].forEach(
          (key) => {
            url.searchParams.delete(key);
          }
        );
        this.clearPersistedLessonGroupSelection();
        // Quizzes-library Overview must keep quiz_id or it reloads the full library.
        if (keepQuizId > 0 && (view === 'quizzes' || view === 'questions')) {
          url.searchParams.set('quiz_id', String(keepQuizId));
        }
        // Standalone lesson shell must keep lesson_id or Overview loses the parent context.
        if (this.isStandalone && Number(this.standaloneLessonId) > 0) {
          url.searchParams.set('lesson_id', String(this.standaloneLessonId));
        } else {
          url.searchParams.delete('lesson_id');
        }
        // Questions overview: keep quiz origin so Attach to Quiz restores on Edit.
        if (view === 'questions' && (this.fromQuizOrigin || keepQuizId > 0)) {
          url.searchParams.set('origin', 'quiz');
          if (!url.searchParams.get('from')) {
            url.searchParams.set('from', 'questions');
          }
        }
        window.history.replaceState({}, '', url.toString());
      } catch {
        // Ignore history failures.
      }
    },

    /** Open the full-page Course Hierarchy view (SPA when already on this builder). */
    navOpenTreePage() {
      this.closeAllNavMenus();
      if (!Number(this.courseId)) return;
      // Library flows never open Course Hierarchy.
      if (
        this.isLessonsLibraryFlow() ||
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow()
      ) {
        return;
      }
      this.enterTypeOverview('tree');
    },

    enterTypeOverview(view) {
      if (
        (this.isLessonsLibraryFlow() &&
          (view === 'sections' || view === 'tree' || view === 'settings')) ||
        (this.isQuizzesLibraryFlow() &&
          (view === 'sections' ||
            view === 'lessons' ||
            view === 'tree' ||
            view === 'settings')) ||
        (this.isQuestionsLibraryFlow() && view !== 'questions')
      ) {
        return;
      }
      // Settings / Hierarchy: keep builder return context (do not wipe content query args).
      if (view === 'settings' || view === 'tree') {
        this.enterShellOverlay(view);
        return;
      }
      const focusQuizId =
        view === 'quizzes' || view === 'questions' ? this.resolveFocusedQuizId() : 0;
      this.overviewKind = view;
      this.overviewSearch = '';
      this.overviewLessonFilter = '';
      this.overviewQuizFilter = 'all';
      this.overviewPage = 1;
      this.selected = null;
      this.activeQuestion = null;
      this.questionAnswerReady = false;
      this.lessonQuiz = null;
      this.openQuizEditor = false;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      // Quizzes library / standalone quiz: Overview is THIS quiz only (LMS practice).
      // Never load the full library or a linked lesson’s sibling quizzes here.
      if (
        (view === 'quizzes' || view === 'questions') &&
        this.isLibraryQuizOverviewSurface()
      ) {
        this.overviewFocusQuizId = focusQuizId > 0 ? focusQuizId : 0;
        this.syncBuilderSelectionUrl({
          clearContent: true,
          view,
          keepQuizId: focusQuizId > 0 ? focusQuizId : 0,
        });
        if (focusQuizId > 0) {
          this.loadFocusedQuizOverviewData(focusQuizId);
        } else {
          this.courseQuizzes = [];
          this.courseQuestions = [];
        }
        return;
      }
      this.overviewFocusQuizId = 0;
      this.syncBuilderSelectionUrl({ clearContent: true, view });
    },

    /** Current quiz for scoped Quizzes/Questions library Overview. */
    resolveFocusedQuizId() {
      const fromState =
        Number(this.overviewFocusQuizId) ||
        Number(this.lessonQuiz?.id) ||
        Number(this.selected?.quizId) ||
        Number(this.selected?.type === 'quiz' ? this.selected?.id : 0) ||
        0;
      if (fromState > 0) return fromState;
      try {
        const params = new URLSearchParams(window.location.search);
        return parseInt(params.get('quiz_id') || '0', 10) || 0;
      } catch {
        return 0;
      }
    },

    /**
     * Quizzes-library Overview: only this quiz + its questions.
     * Lesson attach/remove must not change which quiz rows appear.
     */
    async loadFocusedQuizOverviewData(quizId) {
      const id = Number(quizId) || 0;
      if (id <= 0) {
        this.courseQuizzes = [];
        this.courseQuestions = [];
        return;
      }
      try {
        const quiz = await mintApi(`quizzes/${id}`);
        const normalized = this.normalizeQuiz(quiz);
        const lessonId = Number(normalized?.lessonId) || 0;
        const courseId = Number(normalized?.courseId) || 0;
        const questionShell = !!normalized?.questionShell;
        const questions = Array.isArray(normalized?.questions) ? normalized.questions : [];
        this.overviewFocusQuizId = id;
        this.courseQuizzes = [
          {
            id,
            title: normalized?.title || '',
            lessonId,
            lessonTitle: normalized?.lessonTitle || '',
            courseId,
            sectionId: Number(normalized?.sectionId) || 0,
            questionCount: questions.length,
            linked: lessonId > 0 && courseId > 0,
            disposableHost: !!normalized?.disposableHost || lessonId <= 0,
            questionShell,
            updatedAt: normalized?.updatedAt || '',
            createdAt: normalized?.createdAt || '',
          },
        ].filter((row) => !row.questionShell);

        this.courseQuestions = questions
          .filter((question) => Number(question?.id || 0) > 0)
          .map((question) => {
            const settings =
              question.settings && typeof question.settings === 'object' ? question.settings : {};
            const displayTitle = String(settings.displayTitle || question.title || '').trim();
            return {
              id: Number(question.id) || 0,
              title: displayTitle || String(question.prompt || '').trim() || '',
              prompt: String(question.prompt || '').trim(),
              quizId: id,
              quizTitle: normalized?.title || '',
              lessonId,
              lessonTitle: normalized?.lessonTitle || '',
              courseId,
              sectionId: Number(normalized?.sectionId) || 0,
              linked: lessonId > 0 && courseId > 0 && !questionShell,
              questionShell,
              status: this.normalizeMintContentStatus(question.status),
              type: question.type || question.questionType || '',
              updatedAt: question.updatedAt || '',
              createdAt: question.createdAt || '',
            };
          });
      } catch (err) {
        window.MintLMS?.toast?.error?.(err.message || 'Could not load quiz.');
        this.courseQuizzes = [];
        this.courseQuestions = [];
      }
    },

    /**
     * Load Quizzes + Questions library lists for Mint Overview (lessonId may be 0).
     */
    async loadLibraryQuizOverviewData() {
      try {
        const [quizData, questionData] = await Promise.all([
          mintApi('content/quizzes?per_page=100&status=all'),
          mintApi('content/questions?per_page=100&status=all'),
        ]);
        const quizItems = Array.isArray(quizData?.items) ? quizData.items : [];
        this.courseQuizzes = quizItems
          .filter((quiz) => quiz && !quiz.questionShell)
          .map((quiz) => {
            const lessonId = Number(quiz.lessonId) || 0;
            const courseId = Number(quiz.courseId) || 0;
            return {
              id: Number(quiz.id) || 0,
              title: quiz.title || '',
              lessonId,
              lessonTitle: quiz.lessonTitle || '',
              courseId,
              sectionId: Number(quiz.sectionId) || 0,
              questionCount: Number(quiz.questionCount) || 0,
              linked: lessonId > 0 && courseId > 0,
              disposableHost: !!quiz.disposableHost,
              questionShell: !!quiz.questionShell,
              updatedAt: quiz.updatedAt || '',
              createdAt: quiz.createdAt || '',
            };
          })
          .filter((quiz) => Number(quiz.id) > 0);

        const questionItems = Array.isArray(questionData?.items) ? questionData.items : [];
        this.courseQuestions = questionItems
          .filter((question) => question && Number(question.id) > 0)
          .map((question) => {
            const quizId = Number(question.quizId) || 0;
            const lessonId = Number(question.lessonId) || 0;
            const courseId = Number(question.courseId) || 0;
            const quizRow = this.courseQuizzes.find((row) => Number(row.id) === quizId);
            return {
              id: Number(question.id) || 0,
              title: question.title || '',
              prompt: question.prompt || '',
              quizId,
              quizTitle: question.quizTitle || quizRow?.title || '',
              lessonId,
              lessonTitle: question.lessonTitle || quizRow?.lessonTitle || '',
              courseId,
              sectionId: Number(question.sectionId) || Number(quizRow?.sectionId) || 0,
              linked: lessonId > 0 && courseId > 0 && quizRow?.questionShell !== true,
              questionShell: !!quizRow?.questionShell || !!question.disposableHost,
              status: this.normalizeMintContentStatus(question.status),
              type: question.type || question.questionType || '',
              updatedAt: question.updatedAt || '',
              createdAt: question.createdAt || '',
            };
          });
      } catch (err) {
        window.MintLMS?.toast?.error?.(err.message || 'Could not load quizzes.');
      }
    },

    /**
     * After delete, send the author to that content type’s Overview
     * (Lesson Groups / Lessons / Quizzes / Questions).
     */
    redirectToTypeOverview(view) {
      const allowed = ['sections', 'lessons', 'quizzes', 'questions'];
      if (!allowed.includes(view)) return;

      if (!Number(this.courseId)) {
        const listUrl =
          (view === 'lessons' && config.urls?.lessons) ||
          (view === 'quizzes' && config.urls?.quizzes) ||
          (view === 'questions' && config.urls?.questions) ||
          '';
        if (listUrl) {
          window.location.assign(listUrl);
          return;
        }
        this.enterTypeOverview(view);
        return;
      }

      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('view', view);
      [
        'mint_section',
        'section_id',
        'lesson_id',
        'quiz_id',
        'question_id',
        'tab',
        'from',
        'origin',
        'open_nav',
      ].forEach((key) => {
        url.searchParams.delete(key);
      });
      this.clearPersistedLessonGroupSelection();
      window.location.assign(url.toString());
    },

    treeStepsCount() {
      return (
        this.navSectionList().length +
        this.navLessonList().length +
        this.navQuizMenuList().length +
        this.navQuestionList().length
      );
    },

    treeStepsLabel() {
      const n = this.treeStepsCount();
      return n === 1 ? '1 step in this course' : `${n} steps in this course`;
    },

    /**
     * Full-page hierarchy defaults:
     * - Lesson Group with lessons → expanded (so lesson rows are visible)
     * - Empty Lesson Group → collapsed
     * - Lessons & Quizzes stay collapsed — child context is shown in meta text
     */
    applyTreePageDefaultToggles() {
      const nextSec = { ...this.expanded };
      const nextLes = { ...this.expandedLessons };
      const nextQuiz = { ...this.expandedQuizzes };

      const collapseLesson = (lesson) => {
        nextLes[Number(lesson.id)] = false;
        for (const quiz of this.sidebarQuizzesForLesson(lesson)) {
          nextQuiz[Number(quiz.id)] = false;
        }
      };

      for (const section of this.navSectionList()) {
        const lessons = section.lessons || [];
        nextSec[Number(section.id)] = lessons.length > 0;
        for (const lesson of lessons) {
          collapseLesson(lesson);
        }
      }

      const ungrouped = this.navUngroupedSection();
      if (ungrouped) {
        for (const lesson of ungrouped.lessons || []) {
          collapseLesson(lesson);
        }
      }

      this.expanded = nextSec;
      this.expandedLessons = nextLes;
      this.expandedQuizzes = nextQuiz;
    },

    expandAllTree() {
      const nextSec = { ...this.expanded };
      const nextLes = { ...this.expandedLessons };
      const nextQuiz = { ...this.expandedQuizzes };
      const expandLesson = (lesson) => {
        nextLes[Number(lesson.id)] = true;
        for (const quiz of this.sidebarQuizzesForLesson(lesson)) {
          nextQuiz[Number(quiz.id)] = true;
        }
      };
      for (const section of this.navSectionList()) {
        nextSec[Number(section.id)] = true;
        for (const lesson of section.lessons || []) {
          expandLesson(lesson);
        }
      }
      const ungrouped = this.navUngroupedSection();
      if (ungrouped) {
        for (const lesson of ungrouped.lessons || []) {
          expandLesson(lesson);
        }
      }
      this.expanded = nextSec;
      this.expandedLessons = nextLes;
      this.expandedQuizzes = nextQuiz;
    },

    collapseAllTree() {
      const nextSec = { ...this.expanded };
      const nextLes = { ...this.expandedLessons };
      const nextQuiz = { ...this.expandedQuizzes };
      const collapseLesson = (lesson) => {
        nextLes[Number(lesson.id)] = false;
        for (const quiz of this.sidebarQuizzesForLesson(lesson)) {
          nextQuiz[Number(quiz.id)] = false;
        }
      };
      for (const section of this.navSectionList()) {
        nextSec[Number(section.id)] = false;
        for (const lesson of section.lessons || []) {
          collapseLesson(lesson);
        }
      }
      const ungrouped = this.navUngroupedSection();
      if (ungrouped) {
        for (const lesson of ungrouped.lessons || []) {
          collapseLesson(lesson);
        }
      }
      this.expanded = nextSec;
      this.expandedLessons = nextLes;
      this.expandedQuizzes = nextQuiz;
    },

    isTreeFullyCollapsed() {
      for (const section of this.navSectionList()) {
        if (this.isExpanded(section.id)) return false;
        for (const lesson of section.lessons || []) {
          if (this.isLessonExpanded(lesson.id)) return false;
          for (const quiz of this.sidebarQuizzesForLesson(lesson)) {
            if (this.isQuizExpanded(quiz.id)) return false;
          }
        }
      }
      const ungrouped = this.navUngroupedSection();
      if (ungrouped) {
        for (const lesson of ungrouped.lessons || []) {
          if (this.isLessonExpanded(lesson.id)) return false;
          for (const quiz of this.sidebarQuizzesForLesson(lesson)) {
            if (this.isQuizExpanded(quiz.id)) return false;
          }
        }
      }
      return true;
    },

    treeExpandCollapseLabel() {
      return this.isTreeFullyCollapsed() ? 'Expand all' : 'Collapse all';
    },

    toggleTreeExpandCollapse() {
      if (this.isTreeFullyCollapsed()) {
        this.expandAllTree();
      } else {
        this.collapseAllTree();
      }
      this.$nextTick(() => this.initTreePageSortables());
    },

    editTreeSection(section) {
      if (!section?.id) return;
      this.overviewKind = null;
      this.selectItem('section', Number(section.id));
    },

    editTreeLesson(lesson) {
      if (!lesson?.id) return;
      this.overviewKind = null;
      this.selectItem('lesson', Number(lesson.id), Number(lesson.sectionId || 0));
    },

    async treePageAddLesson(sectionId) {
      this.treePageStartAddLesson(sectionId);
    },

    treePageFocusInlineInput() {
      this.$nextTick(() => {
        const id = this.treePageInlineInputId();
        const el = id ? document.getElementById(id) : null;
        if (el) el.focus();
      });
    },

    treePageInlineInputId() {
      const add = this.treePageInlineAdd;
      if (!add?.kind) return '';
      if (add.kind === 'lesson') return 'mint-tree-page-inline-title-lesson-' + Number(add.sectionId || 0);
      if (add.kind === 'quiz') return 'mint-tree-page-inline-title-quiz-' + Number(add.lessonId || 0);
      if (add.kind === 'question') return 'mint-tree-page-inline-title-question-' + Number(add.quizId || 0);
      return '';
    },

    treePageStartAddLesson(sectionId) {
      const sid = Number(sectionId || 0);
      if (sid <= 0) return;
      this.expanded = { ...this.expanded, [sid]: true };
      this.treePageInlineAdd = { kind: 'lesson', sectionId: sid };
      this.treePageInlineTitle = '';
      this.treePageFocusInlineInput();
    },

    treePageCancelInlineAdd() {
      this.treePageInlineAdd = null;
      this.treePageInlineTitle = '';
    },

    treePageInlineLessonOpen(sectionId) {
      return (
        this.treePageInlineAdd?.kind === 'lesson' &&
        Number(this.treePageInlineAdd?.sectionId) === Number(sectionId)
      );
    },

    treePageInlineQuizOpen(lessonId) {
      return (
        this.treePageInlineAdd?.kind === 'quiz' &&
        Number(this.treePageInlineAdd?.lessonId) === Number(lessonId)
      );
    },

    treePageInlineQuestionOpen(quizId) {
      return (
        this.treePageInlineAdd?.kind === 'question' &&
        Number(this.treePageInlineAdd?.quizId) === Number(quizId)
      );
    },

    async treePageConfirmAddLesson() {
      if (this.addingLesson || !Number(this.courseId)) return;
      const title = (this.treePageInlineTitle || '').trim() || 'New Lesson';
      const sectionId = Number(this.treePageInlineAdd?.sectionId || 0);
      this.addingLesson = true;
      try {
        const body = { title, content: '', is_preview: false };
        if (sectionId > 0) {
          body.section_id = sectionId;
        }
        const lesson = await mintApi(`courses/${this.courseId}/lessons`, {
          method: 'POST',
          body: JSON.stringify(body),
        });
        const lessonId = Number(lesson?.id || 0);
        if (!lessonId) {
          throw new Error('Could not create lesson');
        }
        let section = this.sections.find((s) => Number(s.id) === sectionId);
        if (!section) {
          section = { id: sectionId, title: '', sortOrder: sectionId > 0 ? 0 : -1, lessons: [] };
          if (sectionId === 0) {
            this.sections.unshift(section);
          } else {
            this.sections.push(section);
          }
        }
        if (!Array.isArray(section.lessons)) section.lessons = [];
        section.lessons.push({ ...lesson, id: lessonId, sectionId });
        this.expanded = { ...this.expanded, [sectionId]: true };
        this.treePageCancelInlineAdd();
        window.MintLMS.toast.success('Lesson created');
        this.$nextTick(() => this.initTreePageSortables());
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create lesson');
      } finally {
        this.addingLesson = false;
      }
    },

    treePageStartAddQuiz(lesson, sectionId = null) {
      const lessonId = Number(lesson?.id || 0);
      if (lessonId <= 0) return;
      const sid = Number(sectionId ?? lesson?.sectionId ?? 0) || 0;
      if (sid > 0) {
        this.expanded = { ...this.expanded, [sid]: true };
      }
      this.expandedLessons = { ...this.expandedLessons, [lessonId]: true };
      this.treePageInlineAdd = { kind: 'quiz', lessonId, sectionId: sid };
      this.treePageInlineTitle = '';
      this.treePageFocusInlineInput();
    },

    async treePageAddQuiz(lesson, sectionId = null) {
      this.treePageStartAddQuiz(lesson, sectionId);
    },

    async treePageConfirmAddQuiz() {
      if (this.addingCourseQuiz || !Number(this.courseId)) return;
      const title = (this.treePageInlineTitle || '').trim() || 'New Quiz';
      const suggestedLessonId = Number(this.treePageInlineAdd?.lessonId || 0);
      this.addingCourseQuiz = true;
      try {
        // Hierarchy “New Quiz” also stays unassociated; author uses Attach to Lesson.
        const quiz = await mintApi(`courses/${this.courseId}/quizzes`, {
          method: 'POST',
          body: JSON.stringify({ title, pass_percent: 80 }),
        });
        const quizId = Number(quiz?.id || 0);
        const lessonId = Number(quiz?.lessonId || 0);
        if (!quizId) {
          throw new Error('Could not create quiz');
        }
        this.suggestedAttachLessonId = suggestedLessonId;
        await this.loadCourseQuizzes();
        this.treePageCancelInlineAdd();
        window.MintLMS.toast.success('Quiz created');
        if (quizId > 0 && lessonId > 0) {
          await this.selectQuiz(lessonId, 0, quizId);
          this.syncCourseQuizTitle();
        }
        this.$nextTick(() => this.initTreePageSortables());
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create quiz');
      } finally {
        this.addingCourseQuiz = false;
      }
    },

    treePageStartAddQuestion(quiz) {
      const quizId = Number(quiz?.id || 0);
      const lessonId = Number(quiz?.lessonId || 0);
      if (quizId <= 0 || lessonId <= 0) return;
      const sectionId = Number(quiz?.sectionId || 0);
      if (sectionId > 0) {
        this.expanded = { ...this.expanded, [sectionId]: true };
      }
      this.expandedLessons = { ...this.expandedLessons, [lessonId]: true };
      this.expandedQuizzes = { ...this.expandedQuizzes, [quizId]: true };
      this.treePageInlineAdd = { kind: 'question', quizId, lessonId, sectionId };
      this.treePageInlineTitle = '';
      this.treePageFocusInlineInput();
    },

    async treePageAddQuestion(quiz) {
      this.treePageStartAddQuestion(quiz);
    },

    async treePageConfirmAddQuestion() {
      if (this.quizSaving || this.addingCourseQuiz || !Number(this.courseId)) return;
      const suggestedQuizId = Number(this.treePageInlineAdd?.quizId || 0);
      this.suggestedAttachQuizId = suggestedQuizId;
      this.treePageCancelInlineAdd();
      // Hierarchy “Add Question” also stays unassociated; author uses Attach to Quiz.
      await this.addIndependentCourseQuestion();
    },

    overviewTitle() {
      if (this.overviewKind === 'sections') return 'Lesson Groups';
      if (this.overviewKind === 'lessons') return 'Lessons';
      if (this.overviewKind === 'quizzes') return 'Quizzes';
      if (this.overviewKind === 'questions') return 'Questions';
      return 'Overview';
    },

    overviewCount() {
      if (this.overviewKind === 'sections') return this.navSectionList().length;
      if (this.overviewKind === 'lessons') return this.navLessonList().length;
      if (this.overviewKind === 'quizzes') return this.navQuizMenuList().length;
      if (this.overviewKind === 'questions') return this.navQuestionList().length;
      return 0;
    },

    overviewTotalLabel() {
      const n = this.overviewCount();
      if (this.overviewKind === 'sections') {
        return n === 1 ? '1 lesson group' : `${n} lesson groups`;
      }
      if (this.overviewKind === 'lessons') {
        return n === 1 ? '1 lesson' : `${n} lessons`;
      }
      if (this.overviewKind === 'quizzes') {
        return n === 1 ? '1 quiz' : `${n} quizzes`;
      }
      if (this.overviewKind === 'questions') {
        return n === 1 ? '1 question' : `${n} questions`;
      }
      return '';
    },

    overviewCopy() {
      const n = this.overviewCount();
      if (this.overviewKind === 'sections') {
        return n
          ? `This course has ${n} lesson group${n === 1 ? '' : 's'}. Search or open one below.`
          : 'No lesson groups yet. Add the first lesson group to start organizing the course.';
      }
      if (this.overviewKind === 'lessons') {
        return n
          ? `This course has ${n} lesson${n === 1 ? '' : 's'}. Hierarchy stays in Course Hierarchy.`
          : 'No lessons yet. Add a lesson to begin building content.';
      }
      if (this.overviewKind === 'quizzes') {
        return n
          ? `This course has ${n} quiz${n === 1 ? '' : 'zes'}. Attach them to lessons when ready.`
          : 'No quizzes yet. Add a quiz, then link it to a lesson.';
      }
      if (this.overviewKind === 'questions') {
        return n
          ? `This course has ${n} question${n === 1 ? '' : 's'}. Attach them to quizzes when ready.`
          : 'No questions yet. Add a question, then attach it to a quiz.';
      }
      return '';
    },

    overviewSearchPlaceholder() {
      if (this.overviewKind === 'sections') return 'Search lesson groups…';
      if (this.overviewKind === 'lessons') return 'Search lessons…';
      if (this.overviewKind === 'quizzes') return 'Search quizzes…';
      if (this.overviewKind === 'questions') return 'Search questions…';
      return 'Search…';
    },

    overviewUntitledLabel() {
      if (this.overviewKind === 'sections') return 'Untitled lesson group';
      if (this.overviewKind === 'lessons') return 'Untitled lesson';
      if (this.overviewKind === 'quizzes') return 'Untitled quiz';
      return 'Untitled question';
    },

    overviewEmptyLabel() {
      const q = (this.overviewSearch || '').trim();
      if (q) return 'No matches';
      if (this.overviewKind === 'quizzes' && this.overviewQuizFilter === 'empty') {
        return 'No empty quizzes';
      }
      if (this.overviewKind === 'quizzes' && this.overviewQuizFilter === 'with_questions') {
        return 'No quizzes with questions';
      }
      if (this.overviewKind === 'sections') return 'No lesson groups yet';
      if (this.overviewKind === 'lessons') return 'No lessons yet';
      if (this.overviewKind === 'quizzes') return 'No quizzes yet';
      return 'No questions yet';
    },

    overviewAddLabel() {
      if (this.overviewKind === 'sections') return 'Add Lesson Group';
      if (this.overviewKind === 'lessons') return 'Add Lesson';
      if (this.overviewKind === 'quizzes') return 'Add Quiz';
      return 'Add Question';
    },

    overviewAddShown() {
      if (this.overviewKind === 'sections' || this.overviewKind === 'lessons') {
        return !this.isStandalone && !!this.courseId;
      }
      if (this.overviewKind === 'quizzes') {
        return !this.quizNavAddDisabled();
      }
      return true;
    },

    overviewAddDisabled() {
      if (this.overviewKind === 'sections') return this.addingSection;
      if (this.overviewKind === 'lessons') return this.addingLesson;
      if (this.overviewKind === 'quizzes') {
        return this.addingCourseQuiz || this.quizSaving;
      }
      return this.addingCourseQuiz || this.quizSaving;
    },

    async overviewAddNew() {
      if (!this.overviewAddShown() || this.overviewAddDisabled()) {
        return;
      }
      if (this.overviewKind === 'sections') {
        await this.navAddSection();
        return;
      }
      if (this.overviewKind === 'lessons') {
        await this.navAddLesson();
        return;
      }
      if (this.overviewKind === 'quizzes') {
        await this.navAddQuiz();
        return;
      }
      await this.navAddQuestion();
    },

    overviewSectionEmptyCount() {
      return this.navSectionList().filter(
        (section) => !(Array.isArray(section.lessons) && section.lessons.length)
      ).length;
    },

    overviewSectionAvgLessons() {
      const sections = this.navSectionList();
      if (!sections.length) return '0';
      const total = sections.reduce(
        (sum, section) =>
          sum + (Array.isArray(section.lessons) ? section.lessons.length : 0),
        0
      );
      const avg = total / sections.length;
      return Number.isInteger(avg) ? String(avg) : avg.toFixed(1).replace(/\.0$/, '');
    },

    sectionUpdatedAt(section) {
      let latest = section?.createdAt || '';
      let latestTs = latest ? Date.parse(latest) : 0;
      for (const lesson of section?.lessons || []) {
        const iso = lesson?.updatedAt || lesson?.createdAt || '';
        const ts = iso ? Date.parse(iso) : 0;
        if (ts > latestTs) {
          latestTs = ts;
          latest = iso;
        }
      }
      return latest;
    },

    formatOverviewDate(iso) {
      if (!iso) return '—';
      const date = new Date(iso);
      if (Number.isNaN(date.getTime())) return '—';
      const day = date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
      });
      const time = date
        .toLocaleTimeString('en-US', {
          hour: 'numeric',
          minute: '2-digit',
          hour12: true,
        })
        .toLowerCase();
      return `${day} · ${time}`;
    },

    overviewQuestionTypeLabel(question) {
      const type = question?.type || question?.questionType || '';
      if (type === 'mcq_multi') return this.t('questionTypeMultipleAnswers', 'Multiple answers');
      if (type === 'true_false') return this.t('questionTypeTrueFalse', 'True/False');
      if (type === 'essay') return this.t('questionTypeEssay', 'Essay');
      return this.t('questionTypeMultipleChoice', 'Multiple choice');
    },

    stampOverviewDates(row, source) {
      if (!row || !source) return;
      if (source.updatedAt) row.updatedAt = source.updatedAt;
      if (source.createdAt) row.createdAt = source.createdAt;
    },

    syncOverviewDatesFromLessonQuiz() {
      if (!this.lessonQuiz?.id) return;
      const quizRow = (this.courseQuizzes || []).find(
        (item) => Number(item.id) === Number(this.lessonQuiz.id)
      );
      if (quizRow) this.stampOverviewDates(quizRow, this.lessonQuiz);
      this.syncSidebarQuestionsFromLessonQuiz();
    },

    overviewItems() {
      const q = (this.overviewSearch || '').trim().toLowerCase();
      let rows = [];

      if (this.overviewKind === 'sections') {
        rows = this.navSectionList().map((section, index) => {
          const lessonCount = Array.isArray(section.lessons)
            ? section.lessons.length
            : 0;
          const updatedAt = this.sectionUpdatedAt(section);
          return {
            id: Number(section.id),
            title: section.title || '',
            kind: 'section',
            index: index + 1,
            lessonCount,
            isEmpty: lessonCount === 0,
            countLabel: this.sectionChildCountLabel(section),
            meta: this.sectionChildCountLabel(section),
            updatedAt,
            updatedLabel: this.formatOverviewDate(updatedAt),
          };
        });
      } else if (this.overviewKind === 'lessons') {
        const lessonSource =
          this.overviewLessonFilter === 'ungrouped'
            ? this.navLessonList().filter((lesson) => Number(lesson.sectionId) === 0)
            : this.navLessonList();
        rows = lessonSource.map((lesson) => {
          const sectionId = Number(lesson.sectionId) || 0;
          const section = sectionId
            ? (this.sections || []).find((s) => Number(s.id) === sectionId)
            : null;
          const sectionTitle =
            sectionId > 0
              ? section?.title || this.t('untitledLessonGroup', 'Untitled lesson group')
              : this.isStandaloneLessonOverview()
                ? this.t('notInCourse', 'Not in a course')
                : this.t('noLessonGroup', 'No lesson group');
          const quizCount = this.sidebarQuizzesForLesson(lesson).length;
          const updatedAt = lesson?.updatedAt || lesson?.createdAt || '';
          return {
            id: Number(lesson.id),
            title: lesson.title || '',
            kind: 'lesson',
            sectionId,
            courseId:
              Number(lesson.courseId) ||
              Number(this.linkedCourseId) ||
              Number(this.courseId) ||
              0,
            quizCount,
            groupLabel: sectionTitle,
            countLabel: this.lessonChildCountLabel(lesson),
            meta: `${sectionTitle} · ${this.lessonChildCountLabel(lesson)}`,
            updatedAt,
            updatedLabel: this.formatOverviewDate(updatedAt),
          };
        });
      } else if (this.overviewKind === 'quizzes') {
        rows = this.navQuizMenuList().map((quiz) => {
          const linked = this.isLinkedCourseQuiz(quiz);
          const lessonTitle = linked
            ? quiz.lessonTitle ||
              this.quizParentLessonTitle(quiz) ||
              (this.isStandalone
                ? this.course?.title ||
                  this.sections?.[0]?.lessons?.[0]?.title ||
                  ''
                : '') ||
              'Lesson'
            : this.t('notAttachedToLesson', 'Not attached to a lesson');
          const questionCount = this.sidebarQuestionsForQuiz(quiz).length;
          const updatedAt = quiz?.updatedAt || quiz?.createdAt || '';
          const lessonChip = linked
            ? lessonTitle
            : this.t('notAttachedToLesson', 'Not attached to a lesson');
          return {
            id: Number(quiz.id),
            title: quiz.title || '',
            kind: 'quiz',
            lessonId: Number(quiz.lessonId) || 0,
            sectionId: Number(quiz.sectionId) || 0,
            linked,
            lessonTitle: linked ? lessonTitle : '',
            lessonChip,
            disposableHost: !!quiz.disposableHost,
            questionCount,
            isEmpty: questionCount === 0,
            countLabel: this.quizChildCountLabel(quiz),
            meta: `${lessonChip} · ${this.quizChildCountLabel(quiz)}`,
            updatedAt,
            updatedLabel: this.formatOverviewDate(updatedAt),
          };
        });
      } else if (this.overviewKind === 'questions') {
        rows = this.navQuestionList().map((question) => {
          const updatedAt = question?.updatedAt || question?.createdAt || '';
          const linked = this.isLinkedCourseQuestion(question);
          const quizRow = (this.courseQuizzes || []).find(
            (quiz) => Number(quiz.id) === Number(question.quizId)
          );
          const questionShell = !!quizRow?.questionShell || !!question.questionShell;
          const quizId = Number(question.quizId) || 0;
          const hasQuiz = quizId > 0 && !questionShell;
          const quizChip = hasQuiz
            ? question.quizTitle || this.questionParentQuizTitle(question) || ''
            : this.t('notAttachedToQuiz', 'Not attached to a quiz');
          return {
            id: Number(question.id),
            title: question.title || question.prompt || '',
            kind: 'question',
            lessonId: Number(question.lessonId) || 0,
            quizId,
            sectionId: Number(question.sectionId) || 0,
            linked,
            quizTitle: hasQuiz
              ? question.quizTitle || this.questionParentQuizTitle(question) || ''
              : '',
            questionShell,
            typeLabel: this.overviewQuestionTypeLabel(question),
            meta: quizChip,
            updatedAt,
            updatedLabel: this.formatOverviewDate(updatedAt),
          };
        });
      }

      if (this.overviewKind === 'quizzes') {
        const fill = String(this.overviewQuizFilter || 'all');
        if (fill === 'empty') {
          rows = rows.filter((row) => Number(row.questionCount) === 0);
        } else if (fill === 'with_questions') {
          rows = rows.filter((row) => Number(row.questionCount) > 0);
        }
      }

      if (!q) return rows;
      return rows.filter(
        (row) =>
          String(row.title || '')
            .toLowerCase()
            .includes(q) ||
          String(row.meta || '')
            .toLowerCase()
            .includes(q)
      );
    },

    overviewTotalCount() {
      return this.overviewItems().length;
    },

    overviewTotalPages() {
      const size = Math.max(1, Number(this.overviewPageSize) || 10);
      return Math.max(1, Math.ceil(this.overviewTotalCount() / size));
    },

    overviewSafePage() {
      return Math.min(Math.max(1, Number(this.overviewPage) || 1), this.overviewTotalPages());
    },

    overviewPagedItems() {
      const size = Math.max(1, Number(this.overviewPageSize) || 10);
      const page = this.overviewSafePage();
      const start = (page - 1) * size;
      return this.overviewItems().slice(start, start + size);
    },

    overviewItemsCountLabel() {
      const n = this.overviewTotalCount();
      return n === 1 ? '1 item' : `${n} items`;
    },

    overviewPageStatusLabel() {
      return `${this.overviewSafePage()} of ${this.overviewTotalPages()}`;
    },

    overviewCanPrevPage() {
      return this.overviewSafePage() > 1;
    },

    overviewCanNextPage() {
      return this.overviewSafePage() < this.overviewTotalPages();
    },

    overviewGoPage(page) {
      const next = Math.min(
        Math.max(1, Number(page) || 1),
        this.overviewTotalPages()
      );
      this.overviewPage = next;
    },

    overviewResetPage() {
      this.overviewPage = 1;
    },

    clearOverviewLessonFilter() {
      this.overviewLessonFilter = '';
      this.overviewSearch = '';
      this.overviewPage = 1;
    },

    overviewItemIcon(kind) {
      if (kind === 'section') {
        return '<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8" /></svg>';
      }
      if (kind === 'lesson') {
        return '<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5" /></svg>';
      }
      if (kind === 'quiz') {
        return '<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5" /></svg>';
      }
      return '<span style="font-weight:700;font-size:12px;line-height:1">?</span>';
    },

    ungroupedLessonCount() {
      const ungrouped = this.navUngroupedSection();
      return ungrouped && Array.isArray(ungrouped.lessons) ? ungrouped.lessons.length : 0;
    },

    ungroupedLessonsNote() {
      const count = this.ungroupedLessonCount();
      const i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
      const template =
        i18n && typeof i18n._n === 'function'
          ? i18n._n(
              // translators: %d: number of lessons that are not in a lesson group.
              '%d lesson is not in a lesson group.',
              '%d lessons are not in a lesson group.',
              count,
              'mint-lms'
            )
          : count === 1
            ? '%d lesson is not in a lesson group.'
            : '%d lessons are not in a lesson group.';
      if (i18n && typeof i18n.sprintf === 'function') {
        return i18n.sprintf(template, count);
      }
      return String(template).replace('%d', String(count));
    },

    openUngroupedLessonsOverview() {
      this.navOpenOverview('lesson');
      this.overviewLessonFilter = 'ungrouped';
      this.overviewSearch = '';
      this.overviewPage = 1;
    },

    async openOverviewItem(item) {
      if (!item) return;
      this.overviewKind = null;
      if (item.kind === 'section') {
        this.selectItem('section', item.id);
        return;
      }
      if (item.kind === 'lesson') {
        this.selectItem('lesson', item.id, item.sectionId || 0);
        return;
      }
      if (item.kind === 'quiz') {
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === Number(item.id));
        const persisted = this.readPersistedQuizAttachLesson(item.id);
        const lessonId =
          persisted ||
          Number(item.lessonId) ||
          Number(row?.lessonId) ||
          0;
        const linked =
          item.linked === true ||
          row?.linked === true ||
          this.isCourseTreeLesson(lessonId);
        // Restore Parent Lesson when linked, persisted, or author origin still in memory (SPA Overview).
        if (
          lessonId > 0 &&
          (linked || persisted > 0 || this.fromLessonOrigin)
        ) {
          this.markLessonOriginFromAttach();
          this.suggestedAttachLessonId = lessonId;
          this.persistQuizAttachLesson(item.id, lessonId);
        }
        this.rememberQuizLessonAssociation({
          id: item.id,
          lessonId,
          lessonTitle: item.lessonTitle || row?.lessonTitle || '',
          linked,
          disposableHost: item.disposableHost ?? row?.disposableHost,
        });
        await this.selectNavQuiz({
          id: item.id,
          title: item.title,
          lessonId,
          sectionId: item.sectionId || row?.sectionId || 0,
          lessonTitle: item.lessonTitle || row?.lessonTitle || '',
          linked,
          disposableHost: item.disposableHost ?? row?.disposableHost,
        });
        return;
      }

      const qRow = (this.courseQuestions || []).find(
        (question) => Number(question.id) === Number(item.id)
      );
      const quizRow = (this.courseQuizzes || []).find(
        (quiz) => Number(quiz.id) === Number(item.quizId || qRow?.quizId || 0)
      );
      const persisted = this.readPersistedQuestionAttachQuiz(item.id);
      const quizId =
        persisted ||
        Number(item.quizId) ||
        Number(qRow?.quizId) ||
        0;
      const isShell =
        item.questionShell === true ||
        quizRow?.questionShell === true;
      const linked =
        item.linked === true ||
        qRow?.linked === true ||
        this.isLinkedCourseQuiz(quizRow);
      // Restore Parent Quiz when linked / persisted / origin — never promote a bare shell.
      if (
        quizId > 0 &&
        (persisted > 0 || linked || this.fromQuizOrigin || this.fromLessonOrigin) &&
        !(isShell && persisted <= 0 && !linked && !this.fromQuizOrigin)
      ) {
        this.fromQuizOrigin = true;
        this.suggestedAttachQuizId = quizId;
        this.persistQuestionAttachQuiz(item.id, quizId);
      }
      this.rememberQuestionQuizAssociation({
        id: item.id,
        quizId,
        lessonId: item.lessonId || qRow?.lessonId || 0,
        quizTitle: item.quizTitle || qRow?.quizTitle || quizRow?.title || '',
        linked,
        questionShell: isShell,
      });
      await this.selectNavQuestion({
        id: item.id,
        title: item.title,
        lessonId: item.lessonId || qRow?.lessonId || 0,
        quizId,
        sectionId: item.sectionId || qRow?.sectionId || 0,
        quizTitle: item.quizTitle || qRow?.quizTitle || quizRow?.title || '',
        linked,
      });
    },

    async deleteOverviewQuiz(item) {
      const quizId = Number(item?.id) || 0;
      if (!quizId) return;
      if (!this.overviewQuizHasLesson(item)) return;
      const title =
        item?.title ||
        (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId)?.title ||
        '';
      const quizRow =
        item || (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId) || null;
      const onLibraryQuizSurface = this.isLibraryQuizOverviewSurface();
      const hasLessonLink = Number(quizRow?.lessonId || item?.lessonId || 0) > 0;

      // Quizzes-library / focused Overview: Remove = unlink lesson only; keep this quiz row.
      if (onLibraryQuizSurface) {
        if (!hasLessonLink) {
          return;
        }
        const lessonTitle =
          quizRow?.lessonTitle || item?.lessonTitle || this.t('selectALesson') || 'Lesson';
        if (!(await this.confirmDetach(this.detachCopy('lesson', lessonTitle, null, 'quiz')))) {
          return;
        }
        this.clearPersistedQuizAttachLesson(quizId);
        this.attaching = true;
        try {
          await mintApi(`quizzes/${quizId}/detach`, {
            method: 'POST',
            body: '{}',
          });
          this.overviewFocusQuizId = quizId;
          await this.loadFocusedQuizOverviewData(quizId);
          if (Number(this.lessonQuiz?.id) === quizId) {
            this.lessonQuiz = {
              ...this.lessonQuiz,
              lessonId: 0,
              lessonTitle: '',
              courseId: 0,
              linked: false,
              disposableHost: true,
            };
          }
          this.attach.lessonId = 0;
          this.standaloneLessonId = 0;
          window.MintLMS.toast.success('Lesson removed from quiz.');
        } catch (err) {
          window.MintLMS.toast.error(err.message || 'Could not remove lesson from quiz.');
        } finally {
          this.attaching = false;
        }
        return;
      }

      if (!(await this.confirmDetach(this.detachCopy('quiz', title, quizRow, 'course')))) return;
      this.clearPersistedQuizAttachLesson(quizId);
      this.attaching = true;
      try {
        await mintApi(`quizzes/${quizId}/detach`, {
          method: 'POST',
          body: '{}',
        });
        this.courseQuizzes = (this.courseQuizzes || []).filter(
          (quiz) => Number(quiz.id) !== quizId
        );
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.quizId) !== quizId
        );
        if (Number(this.lessonQuiz?.id) === quizId) {
          this.lessonQuiz = this.emptyQuizState();
        }
        if (this.selected?.type === 'quiz' && Number(this.selected.id) === quizId) {
          this.selected = null;
        }
        window.MintLMS.toast.success(
          'Quiz removed from course. It’s now in your Quizzes library.'
        );
        if (this.overviewKind === 'quizzes') {
          this.enterTypeOverview('quizzes');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove quiz from course.');
      } finally {
        this.attaching = false;
      }
    },

    async deleteOverviewQuestion(item) {
      const questionId = Number(item?.id) || 0;
      const quizId = Number(item?.quizId) || 0;
      if (!questionId) return;
      if (!this.overviewQuestionHasQuiz(item)) return;
      const title =
        item?.title ||
        (this.courseQuestions || []).find((question) => Number(question.id) === questionId)
          ?.title ||
        '';
      if (!(await this.confirmDetach(this.detachCopy('question', title, null, 'course')))) return;
      this.clearPersistedQuestionAttachQuiz(questionId);
      this.attaching = true;
      try {
        await mintApi(`questions/${questionId}/detach`, {
          method: 'POST',
          body: '{}',
        });
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.id) !== questionId
        );
        if (Number(this.lessonQuiz?.id) === quizId && Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter(
            (question) => Number(question.id) !== questionId
          );
        } else if (Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter(
            (question) => Number(question.id) !== questionId
          );
        }
        if (
          this.selected?.type === 'question' &&
          Number(this.selected.id) === questionId
        ) {
          this.selected = null;
          this.activeQuestion = null;
        }
        window.MintLMS.toast.success(
          'Question removed from course. It’s now in your Questions library.'
        );
        if (this.overviewKind === 'questions') {
          this.enterTypeOverview('questions');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove question from course.');
      } finally {
        this.attaching = false;
      }
    },

    isQuizLessonSelected(lessonId) {
      return this.selected?.type === 'quiz' && this.selected.lessonId === lessonId;
    },

    selectItem(type, id, sectionId = null) {
      this.overviewKind = null;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      // Library flows cannot navigate backward to Course / Lesson Group / prior levels.
      if (this.isLessonsLibraryFlow() && type === 'section') {
        return;
      }
      // Quizzes library: never open Lesson Groups. Parent Lesson is allowed (forward to lesson chrome).
      if (this.isQuizzesLibraryFlow() && type === 'section') {
        return;
      }
      if (this.isQuizzesLibraryFlow() && type === 'lesson') {
        this.fromQuizzes = false;
        this.fromQuestions = false;
        this.fromLessons = true;
        this.fromLessonOrigin = true;
        this.fromBuilderOrigin = false;
      }
      if (this.isQuestionsLibraryFlow() && type !== 'question') {
        if (type === 'lesson' || type === 'quiz') {
          this.fromQuestions = false;
          if (type === 'lesson') {
            this.fromQuizzes = false;
            this.fromLessons = true;
            this.fromLessonOrigin = true;
          } else {
            this.fromQuizzes = true;
            this.fromQuizOrigin = true;
          }
          this.fromBuilderOrigin = false;
        } else {
          return;
        }
      }
      // Course builder: never open a lesson that is not in the live tree (trashed / detached).
      if (
        type === 'lesson' &&
        this.isCourseBuilderSurface() &&
        Number(this.courseId) > 0 &&
        !this.isCourseTreeLesson(id)
      ) {
        window.MintLMS?.toast?.info?.(
          'That lesson is not in this course. It may be in trash.'
        );
        return;
      }
      // Course builder: stay in SPA even if URL still has from=quizzes/questions.
      // Standalone library shells keep hard-nav when switching back to lesson chrome.
      if (
        !this.isCourseBuilderSurface() &&
        (this.fromQuizzes || this.fromQuestions) &&
        (type === 'lesson' || type === 'section')
      ) {
        if (type === 'lesson') {
          const href = this.parentLessonEditorUrlFor(id);
          if (href && href !== '#') {
            window.location.assign(href);
            return;
          }
        }
        if (type === 'section') {
          const href = this.parentCourseEditorUrl();
          if (href && href !== '#') {
            window.location.assign(href);
            return;
          }
        }
      }

      // Leaving a quizzes/questions library shell for a lesson/section — drop library
      // chrome flags only. Keep fromLessonOrigin / fromQuizOrigin so Attach parents
      // still restore if the author immediately re-opens a child from this lesson.
      if (this.isCourseBuilderSurface() && (this.fromQuizzes || this.fromQuestions)) {
        this.fromQuizzes = false;
        this.fromQuestions = false;
        this.fromBuilderOrigin = false;
        try {
          const url = new URL(window.location.href);
          ['from', 'tab'].forEach((key) => {
            url.searchParams.delete(key);
          });
          window.history.replaceState({}, '', url.toString());
        } catch {
          // Ignore history failures.
        }
      }

      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
      }
      this.formatMenuOpen = false;
      this.selected = { type, id, sectionId };
      this.refreshPreviewUrl();
      // Lesson Group list shows live quiz counts — keep courseQuizzes fresh.
      if (type === 'section' && Number(this.courseId) > 0) {
        this.loadCourseQuizzes();
      }
      if (type === 'lesson') {
        this.lessonQuizDraftOpen = false;
        this.lessonQuizDraftTitle = '';
        this.syncLessonMode();
        this.$nextTick(() => {
          this.initLessonEditor();
          this.syncEditorFromLesson();
        });
        this.loadLessonQuiz(id);
        if (Number(this.courseId)) {
          this.loadCourseQuizzes();
        }
        if (this.showLessonSectionAttachPanel()) {
          const linked =
            Number(sectionId) ||
            Number(this.selected?.sectionId) ||
            this.resolveSectionIdForLesson(id) ||
            0;
          this.attach.sectionId = linked;
          this.loadAttachSections({ courseId: this.courseId, preserve: true });
        }
        if (this.showLessonCourseAttachPanel()) {
          // Restore parent course from the lesson itself (Overview / refresh must not drop it).
          const linkedCourse =
            Number(this.linkedCourseId) ||
            Number(this.selectedLesson?.courseId) ||
            Number(this.attach.courseId) ||
            0;
          this.attach.courseId = linkedCourse;
          this.attach.sectionId =
            Number(this.attach.sectionId) ||
            Number(sectionId) ||
            Number(this.selectedLesson?.sectionId) ||
            0;
          this.loadAttachCourses();
          if (this.attach.courseId) {
            this.loadAttachSections({ preserve: true, courseId: this.attach.courseId });
          }
        }
      }
      this.syncBuilderSelectionUrl({
        type,
        lessonId: type === 'lesson' ? id : undefined,
        sectionId: type === 'section' ? id : undefined,
      });
    },

    /**
     * Open a quiz by id when lesson is unknown / not yet in courseQuizzes.
     */
    async selectQuizById(quizId) {
      const id = Number(quizId) || 0;
      if (id <= 0) return;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.quizLoading = true;
      try {
        const quiz = await mintApi(`quizzes/${id}`);
        const lessonId = Number(quiz?.lessonId || this.standaloneLessonId || 0);
        this.rememberQuizLessonAssociation({
          id,
          lessonId,
          lessonTitle: quiz?.lessonTitle || '',
          linked: quiz?.linked,
          disposableHost: quiz?.disposableHost,
        });
        if (lessonId <= 0) {
          this.lessonQuiz = this.normalizeQuiz(quiz);
          this.selected = {
            type: 'quiz',
            id,
            lessonId: 0,
            quizId: id,
            sectionId: 0,
          };
          this.lessonTab = 'quiz';
          this.syncCourseQuizSidebarRow();
          this.syncCourseQuizTitle();
          if (this.showQuizLessonAttachPanel()) {
            await this.loadAttachLessons({
              preferLessonId: Number(this.suggestedAttachLessonId) || 0,
            });
          }
          return;
        }
        await this.selectQuiz(lessonId, null, id);
      } catch (err) {
        this.lessonQuiz = this.emptyQuizState();
        window.MintLMS.toast.error(err.message || 'Could not open quiz');
      } finally {
        this.quizLoading = false;
      }
    },

    async selectQuiz(lessonId, sectionId = null, quizId = null) {
      this.overviewKind = null;
      this.quizSettingsView = false;
      this.lessonSettingsView = false;
      this.quizQuestionDraftOpen = false;
      this.quizQuestionDraftTitle = '';
      // Leaving a question surface — drop stale Attach quiz so the next Edit uses this quiz.
      this.attach.quizId = 0;
      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
      }
      this.formatMenuOpen = false;
      this.activeQuestion = null;
      this.questionAnswerReady = false;
      const resolvedSectionId = this.resolveSectionIdForLesson(lessonId, sectionId);
      const preferredQuizId = Number(quizId) || 0;
      this.selected = {
        type: 'quiz',
        id: preferredQuizId || lessonId,
        lessonId,
        quizId: preferredQuizId || null,
        sectionId: resolvedSectionId || sectionId || 0,
      };
      this.lessonTab = 'quiz';
      if (resolvedSectionId) this.expanded[resolvedSectionId] = true;      this.expandLesson(lessonId);
      this.refreshPreviewUrl();
      await this.loadLessonQuiz(lessonId, preferredQuizId || null);
      // Never invent a "New Quiz" when the URL asked for a specific quiz_id, and
      // never on standalone host lessons (isCourseTreeLesson is true there too).
      if (
        !this.lessonQuiz?.id &&
        !preferredQuizId &&
        !this.fromQuizzes &&
        this.isCourseTreeLesson(lessonId) &&
        !this.isStandalone
      ) {
        await this.createQuiz({ silent: true });
      }
      if (this.lessonQuiz?.id) {
        this.selected = {
          ...this.selected,
          id: this.lessonQuiz.id,
          quizId: this.lessonQuiz.id,
        };
        this.overviewFocusQuizId = Number(this.lessonQuiz.id) || 0;
        this.expandQuiz(this.lessonQuiz.id);
        this.rememberQuizLessonAssociation({
          id: this.lessonQuiz.id,
          lessonId: Number(this.lessonQuiz.lessonId || lessonId || 0),
          lessonTitle: this.lessonQuiz.lessonTitle || '',
          linked: this.lessonQuiz.linked,
          disposableHost: this.lessonQuiz.disposableHost,
        });
      } else if (preferredQuizId > 0) {
        this.overviewFocusQuizId = preferredQuizId;
      }
      this.syncCourseQuizTitle();
      this.syncBuilderSelectionUrl({
        type: 'quiz',
        lessonId,
        quizId: Number(this.lessonQuiz?.id || preferredQuizId || 0),
      });
      if (this.showQuizLessonAttachPanel()) {
        let parentLessonId = this.resolveQuizAttachLessonId(lessonId);
        // Standalone / explicit lesson id from Overview → Edit must always win.
        if (
          parentLessonId <= 0 &&
          this.isStandalone &&
          Number(this.standaloneLessonId) > 0
        ) {
          parentLessonId = Number(this.standaloneLessonId);
        }
        if (parentLessonId > 0) {
          this.suggestedAttachLessonId = parentLessonId;
          // Restore Attach prefill only. Quizzes-library entry must stay Quiz → Question
          // even after the quiz is associated with a lesson.
          if (!this.fromQuizzes && !this.isStandaloneQuizSurface() && !this.isQuizzesLibraryFlow()) {
            this.markLessonOriginFromAttach();
          }
          this.persistQuizAttachLesson(
            Number(this.lessonQuiz?.id || preferredQuizId || 0),
            parentLessonId
          );
        }
        await this.loadAttachLessons({ preferLessonId: parentLessonId });
        // Last resort: force Attach selection if prefill still empty.
        if (Number(this.attach.lessonId) <= 0 && parentLessonId > 0) {
          const title =
            this.quizParentLessonTitle({
              lessonId: parentLessonId,
              lessonTitle: '',
            }) ||
            this.course?.title ||
            `Lesson #${parentLessonId}`;
          if (!this.attachLessons.some((lesson) => Number(lesson.id) === parentLessonId)) {
            this.attachLessons = [
              {
                id: parentLessonId,
                title,
                courseId: Number(this.courseId || 0),
              },
              ...this.attachLessons,
            ];
          }
          this.attach.lessonId = parentLessonId;
          // Quizzes-library entry must stay Quiz → Question (do not flip Lesson origin).
          if (!this.fromQuizzes && !this.isStandaloneQuizSurface() && !this.isQuizzesLibraryFlow()) {
            this.markLessonOriginFromAttach();
          }
        }
      }
    },

    /**
     * Lesson id to seed in Attach to Lesson when opening a quiz.
     * Prefers a real parent; still restores empty library lessons the author created.
     */
    resolveQuizAttachLessonId(fallbackLessonId = 0) {
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      const persisted = this.readPersistedQuizAttachLesson(quizId);
      // Standalone: always prefer this lesson when the quiz lives here.
      if (this.isStandalone && Number(this.standaloneLessonId) > 0) {
        const standaloneId = Number(this.standaloneLessonId);
        const candidate = Number(
          this.suggestedAttachLessonId ||
            persisted ||
            this.lessonQuiz?.lessonId ||
            this.selected?.lessonId ||
            fallbackLessonId ||
            standaloneId ||
            0
        );
        if (candidate === standaloneId || candidate <= 0) {
          return standaloneId;
        }
      }
      const lessonId = Number(
        this.suggestedAttachLessonId ||
          persisted ||
          this.lessonQuiz?.lessonId ||
          this.selected?.lessonId ||
          fallbackLessonId ||
          this.standaloneLessonId ||
          0
      );
      if (lessonId <= 0) return 0;
      if (this.fromLessonOrigin || persisted > 0) return lessonId;
      if (!this.quizUsesDisposableHost()) return lessonId;
      if (this.isCourseTreeLesson(lessonId)) return lessonId;
      const row = (this.courseQuizzes || []).find(
        (quiz) => Number(quiz.id) === quizId
      );
      if (row?.lessonTitle) return lessonId;
      if (this.selectedLesson && Number(this.selectedLesson.id) === lessonId) return lessonId;
      return 0;
    },

    /**
     * Open the quiz editor for a lesson.
     * Course builder → stay in SPA. Standalone → dedicated quiz URL (separate flow).
     */
    async openLessonQuizEditor(lessonId, sectionId = null) {
      const id = Number(lessonId) || 0;
      if (id <= 0) return;

      if (this.fromQuizzes || this.isCourseBuilderSurface()) {
        await this.selectQuiz(id, sectionId);
        return;
      }

      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
        if (this.selectedLesson) {
          await this.saveLesson(this.selectedLesson, { toast: false });
        }
      }

      this.selected = { type: 'quiz', id, lessonId: id, sectionId };
      this.lessonTab = 'quiz';
      await this.loadLessonQuiz(id);
      if (!this.lessonQuiz?.id) {
        await this.createQuiz({ silent: true });
      }

      const quizId = Number(this.lessonQuiz?.id || 0);
      if (!quizId) {
        return;
      }

      const href = this.parentQuizEditorUrlFor(id, quizId, {
        originBuilder: false,
        originLesson: this.isStandalone,
      });
      if (href && href !== '#') {
        window.location.assign(href);
      }
    },

    /**
     * Open / create question editor.
     * Course builder → stay in SPA. Standalone quiz library → WP Add New Question.
     */
    async openLessonQuestionEditor() {
      if (
        !this.isCourseBuilderSurface() &&
        (this.isStandaloneQuizSurface() || (this.isStandalone && this.fromQuizzes && !this.fromQuestions))
      ) {
        this.goToWpNewQuestion();
        return;
      }

      if (this.fromQuestions && !this.isCourseBuilderSurface()) {
        // Standalone question library: independent create unless editing a linked quiz.
        const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
        const quizRow = (this.courseQuizzes || []).find((row) => Number(row.id) === quizId);
        if (quizId > 0 && this.isLinkedCourseQuiz(quizRow || { linked: false })) {
          this.addQuizQuestion('mcq', { select: true });
          return;
        }
        await this.addIndependentCourseQuestion();
        return;
      }

      // Course builder (and in-course quiz surface): create question in place.
      if (this.isCourseBuilderSurface() || (!this.fromQuizzes && !this.isStandalone)) {
        if (!this.lessonQuiz?.id && this.isCourseTreeLesson(this.selected?.lessonId || this.selectedLesson?.id || 0)) {
          await this.createQuiz({ silent: true });
        }
        if (this.lessonQuiz?.id) {
          await this.addQuizQuestion('mcq', { select: true });
          return;
        }
        await this.addIndependentCourseQuestion();
        return;
      }

      if (!this.lessonQuiz?.id) {
        if (this.isCourseTreeLesson(this.selected?.lessonId || this.selectedLesson?.id || 0)) {
          await this.createQuiz({ silent: true });
        } else {
          await this.addIndependentCourseQuestion();
          return;
        }
      }
      if (!this.lessonQuiz?.id) {
        return;
      }

      this.quizSaving = true;
      try {
        const quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions`, {
          method: 'POST',
          body: JSON.stringify(this.defaultNewQuestionCreateBody('New Question')),
        });
        this.lessonQuiz = this.normalizeQuiz(quiz);
        const created = (this.lessonQuiz.questions || [])
          .slice()
          .reverse()
          .find((item) => Number(item?.id || 0) > 0);
        const questionId = Number(created?.id || 0);
        if (!questionId) {
          window.MintLMS.toast.error('Could not create question');
          return;
        }

        const lessonId =
          this.breadcrumbParentLessonId() ||
          Number(this.selected?.lessonId || this.standaloneLessonId || 0);

        if (this.isCourseBuilderSurface()) {
          await this.selectQuestion(questionId, lessonId, this.selected?.sectionId ?? null, this.lessonQuiz.id);
          return;
        }

        const href = this.questionEditorUrlFor(lessonId, this.lessonQuiz.id, questionId);
        if (href && href !== '#') {
          window.location.assign(href);
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      } finally {
        this.quizSaving = false;
      }
    },

    questionEditorUrlFor(lessonId, quizId, questionId) {
      const lid = Number(lessonId) || 0;
      const qid = Number(quizId) || 0;
      const question = Number(questionId) || 0;
      if (lid <= 0 || question <= 0) return '#';

      if (this.isStandalone || !Number(this.courseId)) {
        const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
        const url = new URL(base, window.location.href);
        url.searchParams.set('lesson_id', String(lid));
        if (qid > 0) url.searchParams.set('quiz_id', String(qid));
        url.searchParams.set('question_id', String(question));
        url.searchParams.set('tab', 'quiz');
        url.searchParams.set('from', 'questions');
        // Prefer quiz origin so Attach to Quiz restores after Overview → Edit.
        if (this.fromQuizOrigin || this.fromQuizzes || qid > 0) {
          url.searchParams.set('origin', 'quiz');
        } else if (this.fromLessonOrigin) {
          url.searchParams.set('origin', 'lesson');
        }
        return url.toString();
      }

      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('lesson_id', String(lid));
      if (qid > 0) url.searchParams.set('quiz_id', String(qid));
      url.searchParams.set('question_id', String(question));
      url.searchParams.set('tab', 'quiz');
      url.searchParams.set('from', 'questions');
      if (this.fromBuilderOrigin) {
        url.searchParams.set('origin', 'builder');
      } else if (this.fromQuizOrigin || this.fromQuizzes || qid > 0) {
        url.searchParams.set('origin', 'quiz');
      } else if (this.fromLessonOrigin) {
        url.searchParams.set('origin', 'lesson');
      }
      return url.toString();
    },

    async selectQuestionById(questionId, quizId = null) {
      const qid = Number(questionId) || 0;
      const preferredQuizId = Number(quizId) || 0;
      if (qid <= 0) return;

      if (preferredQuizId > 0) {
        try {
          const quiz = await mintApi(`quizzes/${preferredQuizId}`);
          const lessonId = Number(quiz?.lessonId || this.standaloneLessonId || 0);
          this.rememberQuestionQuizAssociation({
            id: qid,
            quizId: preferredQuizId,
            lessonId,
          });
          this.rememberQuizLessonAssociation({
            id: preferredQuizId,
            lessonId,
            lessonTitle: quiz?.lessonTitle || '',
            linked: quiz?.linked,
            disposableHost: quiz?.disposableHost,
          });
          if (lessonId > 0) {
            await this.selectQuestion(qid, lessonId, null, preferredQuizId);
            return;
          }
        } catch (err) {
          window.MintLMS.toast.error(err.message || 'Could not open question');
          return;
        }
      }

      this.activeQuestion = this.emptyActiveQuestion();
      this.selected = {
        type: 'question',
        id: qid,
        questionId: qid,
        lessonId: Number(this.standaloneLessonId) || 0,
        quizId: preferredQuizId || null,
        sectionId: 0,
      };
    },

    async selectQuestion(questionId, lessonId, sectionId = null, quizId = null) {
      this.overviewKind = null;
      if (this.selected?.type === 'lesson') {
        this.pullEditorContent();
      }
      this.formatMenuOpen = false;
      const resolvedSectionId = this.resolveSectionIdForLesson(lessonId, sectionId);
      const knownQuizId = Number(quizId) || Number(
        this.courseQuestions.find((item) => Number(item.id) === Number(questionId))?.quizId ||
          this.selected?.quizId ||
          this.lessonQuiz?.id ||
          0
      );
      this.selected = {
        type: 'question',
        id: questionId,
        questionId,
        lessonId,
        quizId: knownQuizId || null,
        sectionId: resolvedSectionId || sectionId || 0,
      };
      if (resolvedSectionId) this.expanded[resolvedSectionId] = true;      this.expandLesson(lessonId);
      this.refreshPreviewUrl();
      this.lessonTab = 'quiz';
      await this.loadLessonQuiz(lessonId, knownQuizId || null);
      if (!this.lessonQuiz?.id && !knownQuizId && this.isCourseTreeLesson(lessonId) && !this.isStandalone && !this.fromQuestions) {
        await this.createQuiz({ silent: true });
      }
      this.expandQuiz(this.lessonQuiz?.id);

      let question = (this.lessonQuiz.questions || []).find(
        (item) => Number(item.id) === Number(questionId)
      );
      if (!question && questionId <= 0) {
        this.addQuizQuestion('mcq', { select: false });
        question = this.lessonQuiz.questions[this.lessonQuiz.questions.length - 1];
      }
      // Prefer fetching the question from courseQuestions when the loaded quiz
      // did not include it (id type mismatch / stale payload).
      if (!question && Number(questionId) > 0) {
        const fromList = (this.courseQuestions || []).find(
          (item) => Number(item.id) === Number(questionId)
        );
        if (fromList) {
          question = fromList;
        }
      }
      this.activeQuestion = question
        ? this.normalizeActiveQuestion(question)
        : this.emptyActiveQuestion();
      // Keep the requested question id even when the quiz payload omitted the row.
      if (!this.activeQuestion?.id && Number(questionId) > 0) {
        this.activeQuestion.id = Number(questionId);
      }
      this.questionAnswerReady = this.isQuestionAnswerReady(this.activeQuestion);
      const loadedQuizId = Number(this.lessonQuiz?.id || knownQuizId || 0);
      this.rememberQuestionQuizAssociation({
        id: Number(this.activeQuestion?.id || questionId || 0),
        quizId: loadedQuizId,
        lessonId: Number(lessonId || 0),
        quizTitle: this.lessonQuiz?.title || '',
        linked: this.lessonQuiz?.linked,
        questionShell: this.lessonQuiz?.questionShell,
      });
      this.syncCourseQuizTitle();
      if (this.fromQuestions || this.showCourseContentsTree()) {
        await this.loadCourseQuestions();
        this.syncCourseQuestionSidebarTitle();
      }
      this.$nextTick(() => {
        if (!this.questionAnswerReady) return;
        this.initQuestionEditor();
        this.syncQuestionEditorFromActive();
      });
      const resolvedQuestionId = Number(this.activeQuestion?.id || questionId || 0);
      this.syncBuilderSelectionUrl({
        type: 'question',
        lessonId,
        quizId: loadedQuizId,
        questionId: resolvedQuestionId,
      });
      if (this.showQuestionQuizAttachPanel()) {
        // Prefer explicit quiz id from caller/URL, then loaded quiz, then resolve helpers.
        let parentQuizId = Number(
          knownQuizId ||
            loadedQuizId ||
            this.resolveQuestionAttachQuizId(knownQuizId) ||
            0
        );
        const onLoadedQuiz =
          parentQuizId > 0 &&
          Array.isArray(this.lessonQuiz?.questions) &&
          this.lessonQuiz.questions.some(
            (item) => Number(item.id) === Number(resolvedQuestionId)
          );
        const parentIsShell =
          this.lessonQuiz?.questionShell === true ||
          (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === parentQuizId)
            ?.questionShell === true;

        // Question already on this quiz (non-shell) → force Attach/hierarchy to live owner.
        if (parentQuizId > 0 && onLoadedQuiz && !parentIsShell) {
          this.syncQuestionAttachToLiveParent(parentQuizId);
        } else if (parentQuizId > 0) {
          parentQuizId = this.resolveQuestionAttachQuizId(parentQuizId);
          const live = this.resolveLiveQuestionQuizParentId(parentQuizId);
          if (live > 0) {
            this.syncQuestionAttachToLiveParent(live);
            parentQuizId = live;
          } else if (parentQuizId > 0) {
            this.suggestedAttachQuizId = parentQuizId;
            this.fromQuizOrigin = true;
            this.persistQuestionAttachQuiz(resolvedQuestionId, parentQuizId);
          }
        }

        await this.loadAttachQuizzes();
        const liveAfterLoad = this.resolveLiveQuestionQuizParentId(parentQuizId);
        this.prefillQuestionAttachQuiz(liveAfterLoad || parentQuizId);
        if (liveAfterLoad > 0) {
          this.syncQuestionAttachToLiveParent(liveAfterLoad);
        } else if (Number(this.attach.quizId) <= 0 && parentQuizId > 0 && !parentIsShell) {
          this.syncQuestionAttachToLiveParent(parentQuizId);
        }
      }
    },

    /**
     * Quiz id to seed in Attach to Quiz when opening a question.
     * Restores association after Overview → open question.
     */
    resolveQuestionAttachQuizId(fallbackQuizId = 0) {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      const persisted = this.readPersistedQuestionAttachQuiz(questionId);
      const quizId = Number(
        this.suggestedAttachQuizId ||
          persisted ||
          this.lessonQuiz?.id ||
          this.selected?.quizId ||
          fallbackQuizId ||
          0
      );
      if (quizId <= 0) return 0;
      if (this.fromQuizOrigin || this.fromLessonOrigin || persisted > 0) return quizId;
      const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId);
      // Shell host is not a real parent — unless the question actually lives on a
      // non-shell quiz (checked below via onQuiz / linked).
      if (row?.questionShell === true || this.lessonQuiz?.questionShell === true) {
        return persisted > 0 ? persisted : 0;
      }
      if (this.isLinkedCourseQuiz(row || this.lessonQuiz)) return quizId;
      if (
        questionId > 0 &&
        Array.isArray(this.lessonQuiz?.questions) &&
        this.lessonQuiz.questions.some((question) => Number(question.id) === questionId)
      ) {
        return quizId;
      }
      if (this.lessonQuiz?.id && Number(this.lessonQuiz.id) === quizId) return quizId;
      return 0;
    },

    isBlankQuestionPrompt(prompt) {
      const text = String(prompt || '')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();
      return text === '' || text === 'New Question';
    },

    isQuestionAnswerReady(question) {
      if (!question) return false;
      const type = this.normalizeQuestionType(question.type);
      const options = Array.isArray(question.options) ? question.options : [];
      const answer = String(question.correctAnswer || '').trim();
      const answers = Array.isArray(question.correctAnswers)
        ? question.correctAnswers
        : this.extractCorrectAnswers(question);
      const flags = Array.isArray(question.settings?.tfFlags)
        ? question.settings.tfFlags
        : [];
      const hasTypeEvidence =
        type === 'essay' ||
        options.length >= 2 ||
        answer !== '' ||
        answers.length > 0 ||
        flags.some((flag) => flag === 'true' || flag === 'false');

      // Legacy drafts that never picked a type — wait until the author chooses one.
      // Ignore a stale pending flag when the question already has a real type payload
      // (common after WP editor round-trip / older saves).
      if (question.settings?.answerTypePending && !hasTypeEvidence) {
        return false;
      }
      // Type is set → editor can open. Question text can be finished later;
      // Quiz publish only requires answer type (not full question copy).
      if (type === 'essay') {
        return true;
      }
      if (answer && (options.includes(answer) || answer === 'true' || answer === 'false' || answer.startsWith('['))) {
        return true;
      }
      if (type === 'mcq_multi') {
        return answers.length > 0 || options.length >= 2;
      }
      if (type === 'true_false') {
        // All-false is a valid key. One statement is a classic True/False question.
        return options.length >= 1 && flags.some((flag) => flag === 'true' || flag === 'false');
      }
      // Default MCQ single with options is ready enough once type is chosen.
      return options.length >= 2;
    },

    normalizeActiveQuestion(question) {
      const type = this.normalizeQuestionType(question?.type);
      const correctAnswers = this.extractCorrectAnswers(question);
      const settings = this.normalizeQuestionSettings(question?.settings, Array.isArray(question?.options) ? question.options.length : 0);
      const rawPrompt = String(question.prompt || '');
      const displayTitle = (
        settings.displayTitle ||
        question.title ||
        (!this.isBlankQuestionPrompt(rawPrompt) ? rawPrompt : '') ||
        'New Question'
      ).trim();
      // Storage may keep "New Question" as API placeholder — keep the body field empty for editing.
      // Also strip title-as-prompt leftovers from older drafts (title must not fill the body).
      let prompt = this.isBlankQuestionPrompt(rawPrompt) ? '' : rawPrompt;
      if (
        settings.answerTypePending &&
        prompt &&
        displayTitle &&
        prompt.trim() === displayTitle
      ) {
        prompt = '';
      }
      const storedOptions = this.loadedQuestionOptions(type, question);
      const optionImageOnly = Array.isArray(settings.optionImageOnly) ? settings.optionImageOnly : [];
      const options = storedOptions.map((option, index) => (optionImageOnly[index] ? '' : option));
      const optionMediaIds = options.map((_, index) => {
        const raw = Array.isArray(question.optionMedia) ? question.optionMedia[index] : null;
        const id = Number(raw || 0);
        return id > 0 ? id : null;
      });
      const optionMediaUrls = options.map((_, index) => {
        const urls = Array.isArray(question.optionMediaUrls) ? question.optionMediaUrls : [];
        return String(urls[index] || '');
      });
      const optionMediaAlts = options.map((_, index) => {
        const alts = Array.isArray(question.optionMediaAlts) ? question.optionMediaAlts : [];
        return String(alts[index] || '');
      });
      const optionMediaTitles = options.map((_, index) => {
        const titles = Array.isArray(question.optionMediaTitles) ? question.optionMediaTitles : [];
        return String(titles[index] || '');
      });
      const normalizedCorrectAnswers =
        type === 'mcq_multi' || type === 'true_false'
          ? this.trueFalseCorrectAnswers(type, { ...question, options: storedOptions }, correctAnswers)
          : [];
      // Clear stale pending once options / answers prove a type was already chosen.
      if (
        settings.answerTypePending &&
        (type === 'essay' ||
          options.length >= 2 ||
          (type === 'true_false' && options.length >= 1) ||
          normalizedCorrectAnswers.length > 0 ||
          String(question.correctAnswer || '').trim() !== '')
      ) {
        settings.answerTypePending = false;
      }
      if (type === 'true_false') {
        settings.tfFlags = storedOptions.map((option) =>
          normalizedCorrectAnswers.includes(option) ? 'true' : 'false'
        );
      }
      return {
        ...question,
        title: displayTitle || 'New Question',
        type,
        prompt,
        options,
        optionKeys: storedOptions,
        optionMediaIds,
        optionMediaUrls,
        optionMediaAlts,
        optionMediaTitles,
        correctAnswer:
          type === 'mcq_multi' || type === 'true_false'
            ? ''
            : type === 'essay'
              ? ''
              : question.correctAnswer || '',
        correctAnswers: normalizedCorrectAnswers,
        featuredImageId: question.featuredImageId || null,
        featuredImageUrl: question.featuredImageUrl || '',
        status: this.normalizeMintContentStatus(question.status),
        settings,
        extraTf: this.normalizeExtraTfList(settings.extraTf || question.extraTf),
      };
    },

    normalizeExtraTfList(list) {
      if (!Array.isArray(list)) return [];
      return list.map((item, index) => ({
        _key: item._key || `ex-${Date.now()}-${index}`,
        id: item.id || null,
        prompt: item.prompt || item.questionText || '',
        correctAnswer:
          item.correctAnswer === 'true' || item.correctAnswer === true
            ? 'true'
            : item.correctAnswer === 'false' || item.correctAnswer === false
              ? 'false'
              : '',
        editorView: item.editorView === 'code' ? 'code' : 'visual',
        freePreview: !!item.freePreview,
        attachmentId: Number(item.attachmentId) || 0,
        attachmentName: item.attachmentName || '',
        attachmentUrl: item.attachmentUrl || '',
      }));
    },

    emptyExtraTfAnswer() {
      return {
        _key: `ex-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
        id: null,
        prompt: '',
        correctAnswer: '',
        editorView: 'visual',
        freePreview: false,
        attachmentId: 0,
        attachmentName: '',
        attachmentUrl: '',
      };
    },

    normalizeQuestionSettings(settings, optionCount = 2) {
      const base = {
        freePreview: false,
        attachmentId: 0,
        attachmentName: '',
        attachmentUrl: '',
        allowHtml: [],
        submitMethod: 'Text Box',
        gradingMode: 'Not Graded, No Points Awarded',
        points: 1,
        extraTf: [],
        displayTitle: '',
        answerTypePending: false,
        optionImageOnly: [],
      };
      const merged = { ...base, ...(settings && typeof settings === 'object' ? settings : {}) };
      const allowHtml = Array.isArray(merged.allowHtml) ? [...merged.allowHtml] : [];
      while (allowHtml.length < optionCount) allowHtml.push(false);
      merged.allowHtml = allowHtml.slice(0, Math.max(optionCount, allowHtml.length));
      const tfFlags = Array.isArray(merged.tfFlags) ? [...merged.tfFlags] : [];
      while (tfFlags.length < optionCount) tfFlags.push('false');
      merged.tfFlags = tfFlags.slice(0, Math.max(optionCount, tfFlags.length));
      merged.freePreview = !!merged.freePreview;
      merged.attachmentId = Number(merged.attachmentId) || 0;
      const pointsValue = Number(merged.points);
      merged.points = Number.isFinite(pointsValue) ? Math.max(0, pointsValue) : 1;
      if (merged.submitMethod !== 'Upload') merged.submitMethod = 'Text Box';
      merged.extraTf = this.normalizeExtraTfList(merged.extraTf);
      merged.displayTitle = String(merged.displayTitle || '').trim();
      merged.answerTypePending = !!merged.answerTypePending;
      const optionImageOnly = Array.isArray(merged.optionImageOnly) ? merged.optionImageOnly.map((flag) => !!flag) : [];
      while (optionImageOnly.length < optionCount) optionImageOnly.push(false);
      merged.optionImageOnly = optionImageOnly.slice(0, Math.max(optionCount, optionImageOnly.length));
      return merged;
    },

    normalizeQuestionType(type) {
      if (type === 'true_false') return 'true_false';
      if (type === 'essay') return 'essay';
      if (type === 'mcq_multi') return 'mcq_multi';
      return 'mcq';
    },

    /**
     * Keep saved options. Placeholders are only for a brand-new question with none.
     */
    loadedQuestionOptions(type, question) {
      if (type === 'essay') return [];
      if (Array.isArray(question?.options)) {
        return question.options.map((option) => String(option ?? ''));
      }
      if (Number(question?.id || 0) > 0) {
        return [];
      }
      return type === 'true_false' ? ['Option 1'] : ['Option 1', 'Option 2'];
    },

    extractCorrectAnswers(question) {
      if (!question) return [];
      if (Array.isArray(question.correctAnswers)) {
        const listed = question.correctAnswers.filter((item) => String(item || '').trim() !== '');
        if (listed.length > 0) {
          return listed;
        }
      }
      const raw = question.correctAnswer;
      if (typeof raw === 'string' && raw.trim().startsWith('[')) {
        try {
          const parsed = JSON.parse(raw);
          if (Array.isArray(parsed)) {
            return parsed.map(String).filter((item) => item.trim() !== '');
          }
        } catch {
          // fall through
        }
      }
      if (typeof raw === 'string' && raw.trim() !== '') {
        return [raw];
      }
      return [];
    },

    /**
     * Most common LMS default: MCQ Single Choice (LearnDash / Thinkific / Canvas style).
     * Author can switch type; type is pre-selected so the editor opens immediately.
     */
    defaultNewQuestionCreateBody(displayTitle = 'New Question') {
      const title = String(displayTitle || '').trim() || 'New Question';
      return {
        type: 'mcq',
        // Empty body until the author writes it — keeps WP editor empty (LD-style title vs content).
        prompt: '',
        options: ['Option 1', 'Option 2'],
        correct_answer: 'Option 1',
        settings: {
          displayTitle: title,
          answerTypePending: false,
          allowHtml: [false, false],
        },
      };
    },

    emptyActiveQuestion() {
      return {
        _key: Date.now(),
        id: null,
        title: 'New Question',
        type: 'mcq',
        prompt: '',
        options: ['Option 1', 'Option 2'],
        correctAnswer: 'Option 1',
        correctAnswers: [],
        featuredImageId: null,
        featuredImageUrl: '',
        settings: this.normalizeQuestionSettings({ answerTypePending: false }, 2),
        extraTf: [],
        sortOrder: this.lessonQuiz?.questions?.length || 0,
      };
    },

    async loadCourseQuestions() {
      if (!this.courseQuizzes.length) {
        await this.loadCourseQuizzes();
      }
      const loaded = await Promise.all(
        this.courseQuizzes.map(async (quiz) => {
          try {
            const data = await mintApi(`quizzes/${quiz.id}`);
            return { quiz, data };
          } catch {
            // Skip quizzes that fail to load.
            return null;
          }
        })
      );
      const rows = [];
      loaded.forEach((item) => {
        if (!item) return;
        const { quiz, data } = item;
        const questions = Array.isArray(data?.questions) ? data.questions : [];
        questions.forEach((question, index) => {
          const settings = question.settings && typeof question.settings === 'object' ? question.settings : {};
          const displayTitle = (settings.displayTitle || '').trim();
          rows.push({
            id: Number(question.id) || question.id,
            title: displayTitle || question.prompt || question.title || `Question ${index + 1}`,
            prompt: question.prompt || '',
            type: question.type,
            quizId: data.id || quiz.id,
            lessonId: quiz.lessonId,
            lessonTitle: quiz.lessonTitle || this.quizParentLessonTitle(quiz) || '',
            sectionId: quiz.sectionId || null,
            quizTitle: quiz.title || data.title || 'Quiz',
            linked: quiz.linked === true,
            settings,
            updatedAt: question.updatedAt || '',
            createdAt: question.createdAt || '',
          });
        });
      });
      this.courseQuestions = rows;
    },

    isCourseQuestionSelected(question) {
      if (!question || this.selected?.type !== 'question') return false;
      if (question.id && this.activeQuestion?.id) {
        return question.id === this.activeQuestion.id;
      }
      return question.id === this.selected.questionId;
    },

    questionTypeLabel(question) {
      if (!question) return 'Multiple choice';
      if (question.type === 'true_false') return 'True / False';
      if (question.type === 'essay') return 'Essay answer';
      if (question.type === 'mcq_multi') return 'MCQ · Multiple choice';
      return 'MCQ · Single choice';
    },

    quizQuestionAnswerTypePending(question) {
      return !!question?.settings?.answerTypePending;
    },

    /** Chip next to Edit on quiz question rows. */
    quizQuestionAnswerTypeLabel(question) {
      if (this.quizQuestionAnswerTypePending(question)) {
        return 'Answer type not set';
      }
      if (!question) return 'Answer type not set';
      if (question.type === 'true_false') return 'True/False';
      if (question.type === 'essay') return 'Essay Answer';
      if (question.type === 'mcq_multi') return 'MCQ · Multiple Choice';
      return 'MCQ · Single Choice';
    },

    quizQuestionListTitle(question) {
      if (!question) return 'New Question';
      const title = String(
        question.title ||
          question.settings?.displayTitle ||
          (this.isBlankQuestionPrompt(question.prompt) ? '' : question.prompt) ||
          ''
      ).trim();
      return title || 'New Question';
    },

    addNewQuestionToQuiz() {
      if (!this.lessonQuiz?.id) {
        window.MintLMS?.toast?.error?.('Save the quiz first, then add a question.');
        return;
      }
      this.quizQuestionDraftOpen = true;
      this.quizQuestionDraftTitle = '';
      this.$nextTick(() => {
        const el = document.getElementById('mint-quiz-question-draft-title');
        if (el) el.focus();
      });
    },

    cancelQuizQuestionDraft() {
      this.quizQuestionDraftOpen = false;
      this.quizQuestionDraftTitle = '';
    },

    async saveQuizQuestionDraft() {
      if (!this.lessonQuiz?.id || this.quizSaving) return;
      const title = String(this.quizQuestionDraftTitle || '').trim() || 'New Question';
      const parentQuizId = Number(this.lessonQuiz.id) || 0;
      this.fromQuizOrigin = true;
      this.suggestedAttachQuizId = parentQuizId;
      this.quizSaving = true;
      try {
        const quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions`, {
          method: 'POST',
          body: JSON.stringify(this.defaultNewQuestionCreateBody(title)),
        });
        this.lessonQuiz = this.normalizeQuiz(quiz);
        const created = (this.lessonQuiz.questions || [])[this.lessonQuiz.questions.length - 1];
        if (created?.id && parentQuizId > 0) {
          this.persistQuestionAttachQuiz(created.id, parentQuizId);
        }
        if (this.fromQuestions || this.showCourseContentsTree()) {
          await this.loadCourseQuestions();
        }
        this.quizQuestionDraftOpen = false;
        this.quizQuestionDraftTitle = '';
        window.MintLMS.toast.success('Question created');
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create question.');
      } finally {
        this.quizSaving = false;
      }
    },

    async editQuizQuestion(question) {
      const questionId = Number(question?.id || 0);
      if (!questionId) return;
      const lessonId = Number(
        this.selected?.lessonId || this.lessonQuiz?.lessonId || this.selectedLesson?.id || 0
      );
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      // Quiz → Edit question: force Attach/hierarchy to THIS quiz (not a stale prior attach).
      this.fromQuizOrigin = true;
      this.suggestedAttachQuizId = quizId;
      this.attach.quizId = quizId > 0 ? quizId : 0;
      this.persistQuestionAttachQuiz(questionId, quizId);
      const sectionId = this.selected?.sectionId ?? this.resolveSectionIdForLesson(lessonId);
      await this.selectQuestion(questionId, lessonId, sectionId, quizId || null);
      if (quizId > 0) {
        this.syncQuestionAttachToLiveParent(quizId);
      }
    },

    /**
     * Quiz → Questions list Remove — detach from quiz (not trash).
     */
    async removeQuizQuestionFromList(question) {
      const questionId = Number(question?.id || 0);
      if (!questionId) {
        // Unsaved draft — local remove only.
        if (Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter((q) => q !== question);
        }
        return;
      }
      const title =
        question?.title ||
        question?.displayTitle ||
        this.quizQuestionListTitle?.(question) ||
        (this.courseQuestions || []).find((row) => Number(row.id) === questionId)?.title ||
        '';
      const fromHost =
        this.isCourseBuilderSurface() && Number(this.courseId) > 0 ? 'course' : 'quiz';
      if (!(await this.confirmDetach(this.detachCopy('question', title, null, fromHost)))) return;
      this.clearPersistedQuestionAttachQuiz(questionId);
      this.suggestedAttachQuizId = 0;
      this.fromQuizOrigin = false;
      this.attaching = true;
      try {
        await mintApi(`questions/${questionId}/detach`, {
          method: 'POST',
          body: '{}',
        });
        if (Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter(
            (q) => Number(q.id) !== questionId
          );
        }
        this.courseQuestions = (this.courseQuestions || []).filter(
          (row) => Number(row.id) !== questionId
        );
        if (
          this.selected?.type === 'question' &&
          Number(this.selected.id) === questionId
        ) {
          this.selected = {
            type: 'quiz',
            id: Number(this.lessonQuiz?.id) || 0,
            lessonId: Number(this.lessonQuiz?.lessonId || this.selected?.lessonId || 0),
            sectionId: Number(this.selected?.sectionId) || 0,
          };
          this.activeQuestion = null;
          this.questionAnswerReady = false;
        }
        window.MintLMS.toast.success(
          fromHost === 'course'
            ? 'Question removed from course. It’s now in your Questions library.'
            : 'Question removed from quiz. Quiz is still in your Quizzes library.'
        );
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove question.');
      } finally {
        this.attaching = false;
      }
    },

    breadcrumbQuestionLabel() {
      if (!this.activeQuestion) return 'Question';
      const title = (this.activeQuestion.title || this.activeQuestion.prompt || '').trim();
      return title || 'New Question';
    },

    trueFalseCorrectAnswers(type, question, extracted) {
      if (type !== 'true_false') {
        return extracted;
      }
      const options = Array.isArray(question?.options) ? question.options : [];
      const raw = String(question?.correctAnswer || '').trim().toLowerCase();
      const listedTrueFalse =
        extracted.length === 1 && (extracted[0] === 'true' || extracted[0] === 'false')
          ? extracted[0]
          : '';
      const classic = raw === 'true' || raw === 'false' ? raw : listedTrueFalse;
      if (classic === 'true' || classic === 'false') {
        if (options.includes('True') && options.includes('False')) {
          return [classic === 'true' ? 'True' : 'False'];
        }
        if (options.length === 1) {
          return classic === 'true' ? [options[0]] : [];
        }
        return [];
      }
      return extracted.filter((item) => options.includes(item));
    },

    tfOptionFlag(index) {
      const question = this.activeQuestion;
      if (!question) return '';
      const flags = Array.isArray(question.settings?.tfFlags) ? question.settings.tfFlags : [];
      if (flags[index] === 'true' || flags[index] === 'false') {
        return flags[index];
      }
      // Explicitly cleared (re-click toggle) — neither True nor False selected.
      if (index < flags.length && (flags[index] === '' || flags[index] == null)) {
        return '';
      }
      const option = question.options?.[index];
      const answers = Array.isArray(question.correctAnswers) ? question.correctAnswers : [];
      return option && answers.includes(option) ? 'true' : 'false';
    },

    setTfOptionFlag(index, flag) {
      const question = this.activeQuestion;
      if (!question || (flag !== 'true' && flag !== 'false')) return;
      if (!question.settings) {
        question.settings = this.normalizeQuestionSettings(null, (question.options || []).length);
      }
      if (!Array.isArray(question.settings.tfFlags)) {
        question.settings.tfFlags = [];
      }
      while (question.settings.tfFlags.length < (question.options || []).length) {
        question.settings.tfFlags.push('false');
      }
      // Re-click the active True/False flag → clear (uncheck).
      question.settings.tfFlags[index] = question.settings.tfFlags[index] === flag ? '' : flag;
      question.correctAnswers = (question.options || [])
        .map((option, optionIndex) => String(option || '').trim() || String((question.optionKeys || [])[optionIndex] || '').trim())
        .filter((_, optionIndex) => question.settings.tfFlags[optionIndex] === 'true');
    },

    syncTfCorrectAnswers(question) {
      if (!question || question.type !== 'true_false') return;
      const flags = Array.isArray(question.settings?.tfFlags) ? question.settings.tfFlags : [];
      question.correctAnswers = (question.options || [])
        .map((option, index) => String(option || '').trim() || String((question.optionKeys || [])[index] || '').trim())
        .filter((_, index) => flags[index] === 'true');
    },

    optionGradingValue(question, index) {
      const typed = String((question?.options || [])[index] || '').trim();
      if (typed) {
        return typed;
      }
      const stored = String((question?.optionKeys || [])[index] || '').trim();
      if (stored) {
        return stored;
      }
      return this.generatedImageOnlyLabel(question, index);
    },

    isImageOnlyOption(question, index) {
      const text = String((question?.options || [])[index] || '').trim();
      const mediaId = Number((question?.optionMediaIds || [])[index] || 0);
      return text === '' && mediaId > 0;
    },

    generatedImageOnlyLabel(question, index) {
      if (!this.isImageOnlyOption(question, index) && !String((question?.optionKeys || [])[index] || '').trim()) {
        return '';
      }
      const alt = String((question?.optionMediaAlts || [])[index] || '').trim();
      const title = String((question?.optionMediaTitles || [])[index] || '').trim();
      const base = alt || title || this.t('imageLabelN', 'Image %d').replace('%d', String(index + 1));
      const used = (question?.options || []).map((option, optionIndex) => {
        if (optionIndex === index) return '';
        const typed = String(option || '').trim();
        if (typed) return typed;
        return String((question?.optionKeys || [])[optionIndex] || '').trim();
      });
      let label = base;
      let suffix = 2;
      while (used.includes(label)) {
        label = base + ' ' + suffix;
        suffix += 1;
      }
      return label;
    },

    syncOptionImageOnly(index) {
      const question = this.activeQuestion;
      if (!question) return;
      if (!Array.isArray(question.optionKeys)) question.optionKeys = [];
      const typed = String((question.options || [])[index] || '').trim();
      question.optionKeys[index] = typed || this.generatedImageOnlyLabel(question, index);
      if (!question.settings) question.settings = this.normalizeQuestionSettings(null, (question.options || []).length);
      if (!Array.isArray(question.settings.optionImageOnly)) question.settings.optionImageOnly = [];
      question.settings.optionImageOnly[index] = this.isImageOnlyOption(question, index);
    },

    prepareQuestionOptionsForSave(question) {
      const used = [];
      const labels = [];
      const options = [];
      const optionMedia = [];
      const optionImageOnly = [];
      const source = question.options || [];
      for (let index = 0; index < source.length; index += 1) {
        const text = String(source[index] || '').trim();
        const mediaId = Number((question.optionMediaIds || [])[index] || 0);
        if (!text && mediaId <= 0) {
          const template = this.t('optionNeedsTextOrImageN', 'Option %d needs answer text or an image.');
          window.MintLMS.toast.info(String(template).replace('%d', String(index + 1)));
          return null;
        }
        const imageOnly = !text && mediaId > 0;
        let label = text;
        if (imageOnly) {
          const alt = String((question.optionMediaAlts || [])[index] || '').trim();
          const title = String((question.optionMediaTitles || [])[index] || '').trim();
          const base = alt || title || this.t('imageLabelN', 'Image %d').replace('%d', String(index + 1));
          label = base;
          let suffix = 2;
          while (used.includes(label)) {
            label = base + ' ' + suffix;
            suffix += 1;
          }
        }
        used.push(label);
        labels.push(label);
        options.push(imageOnly ? '' : text);
        optionMedia.push(mediaId > 0 ? mediaId : null);
        optionImageOnly.push(imageOnly);
      }
      return { options, optionMedia, optionImageOnly, labels };
    },

    isMcqOptionCorrect(question, option, index) {
      if (!question) return false;
      const value = typeof index === 'number' ? this.optionGradingValue(question, index) : option;
      if (question.type === 'mcq_multi') {
        const answers = Array.isArray(question.correctAnswers) ? question.correctAnswers : [];
        return answers.includes(value);
      }
      return question.correctAnswer === value;
    },

    toggleMcqCorrect(question, option, index) {
      if (!question) return;
      if (question.type === 'mcq_multi') {
        if (!Array.isArray(question.correctAnswers)) {
          question.correctAnswers = [];
        }
        const value = typeof index === 'number' ? this.optionGradingValue(question, index) : option;
        const answerIndex = question.correctAnswers.indexOf(value);
        if (answerIndex >= 0) {
          question.correctAnswers.splice(answerIndex, 1);
        } else if (value) {
          question.correctAnswers.push(value);
        }
        return;
      }
      const value = typeof index === 'number' ? this.optionGradingValue(question, index) : option;
      // Single MCQ: re-click selected correct → clear (uncheck).
      if (value && question.correctAnswer === value) {
        question.correctAnswer = '';
        return;
      }
      if (value) {
        question.correctAnswer = value;
      }
    },

    /** Clear body text that was incorrectly seeded from the question title. */
    clearTitleSeededQuestionPrompt() {
      if (!this.activeQuestion) return;
      const title = String(
        this.activeQuestion.title || this.activeQuestion.settings?.displayTitle || ''
      ).trim();
      const prompt = String(this.activeQuestion.prompt || '').trim();
      if (!prompt || this.isBlankQuestionPrompt(prompt) || (title && prompt === title)) {
        this.activeQuestion.prompt = '';
      }
    },

    syncActiveQuestionIntoQuizList() {
      if (!this.activeQuestion || !Array.isArray(this.lessonQuiz?.questions)) return;
      const activeId = Number(this.activeQuestion.id || 0);
      const activeKey = this.activeQuestion._key;
      const index = this.lessonQuiz.questions.findIndex(
        (item) =>
          (activeId > 0 && Number(item.id) === activeId) ||
          (activeKey && item._key === activeKey)
      );
      if (index < 0) return;
      this.lessonQuiz.questions[index] = {
        ...this.lessonQuiz.questions[index],
        ...this.activeQuestion,
        settings: {
          ...(this.lessonQuiz.questions[index].settings || {}),
          ...(this.activeQuestion.settings || {}),
        },
      };
    },

    setQuestionAnswerType(kind) {
      if (!this.activeQuestion) {
        this.activeQuestion = this.emptyActiveQuestion();
      }
      if (!this.activeQuestion.settings) {
        this.activeQuestion.settings = this.normalizeQuestionSettings(null, 2);
      }
      this.clearTitleSeededQuestionPrompt();
      this.activeQuestion.settings.answerTypePending = false;

      if (kind === 'essay') {
        this.activeQuestion.type = 'essay';
        this.activeQuestion.options = [];
        this.activeQuestion.correctAnswer = '';
        this.activeQuestion.correctAnswers = [];
        this.activeQuestion.settings = this.normalizeQuestionSettings(this.activeQuestion.settings, 0);
        this.activeQuestion.settings.answerTypePending = false;
        this.questionAnswerReady = true;
        this.syncActiveQuestionIntoQuizList();
        this.$nextTick(() => {
          this.initQuestionEditor();
          this.syncQuestionEditorFromActive();
          this.focusQuestionPrompt();
        });
        return;
      }
      if (kind === 'true_false') {
        this.activeQuestion.type = 'true_false';
        if (!Array.isArray(this.activeQuestion.options) || this.activeQuestion.options.length < 1) {
          this.activeQuestion.options = ['Option 1'];
        }
        if (this.activeQuestion.options.includes('True') && this.activeQuestion.options.includes('False')) {
          this.activeQuestion.options = ['Option 1'];
        }
        this.activeQuestion.correctAnswer = '';
        this.activeQuestion.extraTf = [];
        this.activeQuestion.settings = this.normalizeQuestionSettings(
          this.activeQuestion.settings,
          this.activeQuestion.options.length
        );
        this.activeQuestion.settings.tfFlags = this.activeQuestion.options.map((_, index) => (index === 0 ? 'true' : 'false'));
        this.activeQuestion.correctAnswers = [this.activeQuestion.options[0]];
        this.activeQuestion.settings.answerTypePending = false;
        this.questionAnswerReady = true;
        this.syncActiveQuestionIntoQuizList();
        this.$nextTick(() => {
          this.initQuestionEditor();
          this.syncQuestionEditorFromActive();
          this.focusQuestionPrompt();
        });
        return;
      }
      const nextType = kind === 'mcq_multi' ? 'mcq_multi' : 'mcq';
      this.activeQuestion.type = nextType;
      if (!Array.isArray(this.activeQuestion.options) || this.activeQuestion.options.length < 2) {
        this.activeQuestion.options = ['Option 1', 'Option 2'];
      }
      if (this.activeQuestion.options.includes('True') && this.activeQuestion.options.includes('False')) {
        this.activeQuestion.options = ['Option 1', 'Option 2'];
        this.activeQuestion.correctAnswer = '';
        this.activeQuestion.correctAnswers = [];
      }
      this.activeQuestion.settings = this.normalizeQuestionSettings(
        this.activeQuestion.settings,
        this.activeQuestion.options.length
      );
      this.activeQuestion.settings.answerTypePending = false;
      if (nextType === 'mcq_multi') {
        if (!Array.isArray(this.activeQuestion.correctAnswers)) {
          this.activeQuestion.correctAnswers = [];
        }
        if (
          this.activeQuestion.correctAnswer &&
          this.activeQuestion.options.includes(this.activeQuestion.correctAnswer) &&
          this.activeQuestion.correctAnswers.length === 0
        ) {
          this.activeQuestion.correctAnswers = [this.activeQuestion.correctAnswer];
        }
        this.activeQuestion.correctAnswer = '';
      } else if (
        Array.isArray(this.activeQuestion.correctAnswers) &&
        this.activeQuestion.correctAnswers.length === 1 &&
        !this.activeQuestion.correctAnswer
      ) {
        this.activeQuestion.correctAnswer = this.activeQuestion.correctAnswers[0];
        this.activeQuestion.correctAnswers = [];
      } else if (nextType === 'mcq' && !this.activeQuestion.correctAnswer) {
        this.activeQuestion.correctAnswer = this.activeQuestion.options[0] || 'Option 1';
      }
      // Type chosen → show editor (prompt may still be empty until the author writes it).
      this.questionAnswerReady = true;
      this.syncActiveQuestionIntoQuizList();
      this.$nextTick(() => {
        this.initQuestionEditor();
        this.syncQuestionEditorFromActive();
        this.focusQuestionPrompt();
      });
    },

    focusQuestionPrompt() {
      const focus = () => {
        if (this.questionEditorView === 'visual') {
          const el = this.questionVisualEditorEl();
          if (!el) return false;
          el.scrollIntoView({ behavior: 'smooth', block: 'center' });
          el.focus({ preventScroll: true });
          return true;
        }
        const textarea = document.getElementById(this.questionEditorId());
        if (!textarea) return false;
        textarea.focus({ preventScroll: true });
        return true;
      };
      this.$nextTick?.(() => {
        if (focus()) return;
        requestAnimationFrame(() => { if (!focus()) setTimeout(focus, 50); });
      });
    },

    syncActiveQuestionTitle() {
      if (!this.activeQuestion) return;
      const title = (this.activeQuestion.title || '').trim();
      if (!this.activeQuestion.settings) {
        this.activeQuestion.settings = this.normalizeQuestionSettings(null, (this.activeQuestion.options || []).length);
      }
      this.activeQuestion.settings.displayTitle = title;
      // Title (sidebar name) and prompt (question body) stay independent.
      this.syncCourseQuestionSidebarTitle();
    },

    syncCourseQuestionSidebarTitle() {
      if (!this.activeQuestion) return;
      const title =
        (this.activeQuestion.title || '').trim() ||
        (this.activeQuestion.settings?.displayTitle || '').trim() ||
        'New Question';
      const activeId = Number(this.activeQuestion.id || 0);
      const selectedId = Number(this.selected?.questionId || 0);
      const row = this.courseQuestions.find((item) => {
        const itemId = Number(item.id || 0);
        return (activeId > 0 && itemId === activeId) || (selectedId > 0 && itemId === selectedId);
      });
      if (row) {
        row.title = title;
        if (this.activeQuestion.settings) {
          row.settings = {
            ...(row.settings || {}),
            displayTitle: title,
          };
        }
      }
    },

    async saveActiveQuestion() {
      if (!this.activeQuestion) return false;

      this.pullQuestionEditorContent();

      const title = (this.activeQuestion.title || '').trim();
      let prompt = (this.activeQuestion.prompt || '').trim();
      if (!this.activeQuestion.settings) {
        this.activeQuestion.settings = this.normalizeQuestionSettings(null, (this.activeQuestion.options || []).length);
      }
      this.activeQuestion.settings.displayTitle = title || 'New Question';

      // Never copy title into the question body (or body into title).
      if (this.isBlankQuestionPrompt(prompt)) {
        prompt = '';
        this.activeQuestion.prompt = '';
      }

      // Title/sidebar rename should save even before an answer type is chosen.
      if (!this.questionAnswerReady) {
        if (!this.activeQuestion.id) {
          window.MintLMS.toast.info('Choose an answer type first');
          this.syncCourseQuestionSidebarTitle();
          return false;
        }
        return (await this.saveQuestionTitleOnly()) === true;
      }

      if (!prompt) {
        window.MintLMS.toast.info('Write your question');
        this.focusQuestionPrompt();
        return false;
      }

      const questionSaved = (await this.saveQuizQuestion(this.activeQuestion)) === true;
      if (!questionSaved) {
        return false;
      }
      if (this.activeQuestion.type === 'true_false') {
        await this.syncExtraTfQuestions();
      }
      const preservedExtraTf = this.normalizeExtraTfList(this.activeQuestion.extraTf);
      const preservedSettings = {
        ...(this.activeQuestion.settings || {}),
        displayTitle: (this.activeQuestion.title || '').trim() || (this.activeQuestion.settings?.displayTitle || ''),
        extraTf: preservedExtraTf,
      };
      const refreshed = (this.lessonQuiz.questions || []).find(
        (item) =>
          (this.activeQuestion.id && item.id === this.activeQuestion.id) ||
          (this.activeQuestion._key && item._key === this.activeQuestion._key) ||
          (!this.activeQuestion.id && item.prompt === this.activeQuestion.prompt)
      );
      if (refreshed) {
        this.activeQuestion = this.normalizeActiveQuestion({
          ...refreshed,
          title: preservedSettings.displayTitle || this.activeQuestion.title || refreshed.prompt,
          featuredImageId: this.activeQuestion.featuredImageId,
          featuredImageUrl: this.activeQuestion.featuredImageUrl,
          settings: {
            ...(refreshed.settings || {}),
            ...preservedSettings,
          },
          extraTf: preservedExtraTf,
        });
        this.questionAnswerReady = true;
        this.selected.questionId = refreshed.id || 0;
        this.selected.id = refreshed.id || 0;
        this.refreshPreviewUrl();
        this.syncBuilderSelectionUrl({
          type: 'question',
          lessonId: this.selected?.lessonId,
          quizId: this.selected?.quizId || this.lessonQuiz?.id,
          questionId: refreshed.id,
        });
        this.$nextTick(() => {
          this.initQuestionEditor();
          this.syncQuestionEditorFromActive();
        });
      }
      this.syncCourseQuestionSidebarTitle();
      if (this.fromQuestions) {
        await this.loadCourseQuestions();
        this.syncCourseQuestionSidebarTitle();
      }
      return true;
    },

    async saveQuestionTitleOnly() {
      if (!this.activeQuestion?.id || !this.lessonQuiz?.id) return false;
      this.quizSaving = true;
      try {
        const type = this.normalizeQuestionType(this.activeQuestion.type || 'mcq');
        // Keep API prompt valid without copying the display title into the question body.
        const livePrompt = (this.activeQuestion.prompt || '').trim();
        const prompt = this.isBlankQuestionPrompt(livePrompt) ? '' : livePrompt;
        const settings = this.normalizeQuestionSettings(
          this.activeQuestion.settings,
          (this.activeQuestion.options || []).length
        );
        settings.displayTitle =
          (this.activeQuestion.title || '').trim() || settings.displayTitle || 'New Question';
        // Preserve pending answer-type drafts across title-only saves.
        settings.answerTypePending = !!this.activeQuestion.settings?.answerTypePending;

        const prepared = type === 'essay' ? null : this.prepareQuestionOptionsForSave(this.activeQuestion);
        if (type !== 'essay' && !prepared) {
          return false;
        }
        const options = prepared ? prepared.options : [];
        const optionMedia = prepared ? prepared.optionMedia : [];
        if (prepared) {
          settings.optionImageOnly = prepared.optionImageOnly;
        }

        const payload = {
          type,
          prompt,
          options,
          option_media: optionMedia,
          featured_image_id: this.activeQuestion.featuredImageId || 0,
          settings,
        };

        if (type === 'essay') {
          payload.correct_answer = '';
        } else if (type === 'true_false') {
          this.syncTfCorrectAnswers(this.activeQuestion);
          payload.correct_answer = (Array.isArray(this.activeQuestion.correctAnswers) ? this.activeQuestion.correctAnswers : []).map((answer) => {
            if (prepared.labels.includes(answer)) return answer;
            const index = (this.activeQuestion.optionKeys || []).indexOf(answer);
            return index >= 0 ? prepared.labels[index] : answer;
          });
        } else if (type === 'mcq_multi') {
          const labels = prepared ? prepared.labels : options;
          const multi = (Array.isArray(this.activeQuestion.correctAnswers) ? this.activeQuestion.correctAnswers : []).map((answer) => {
            if (labels.includes(answer)) return answer;
            const index = (this.activeQuestion.optionKeys || []).indexOf(answer);
            return index >= 0 ? labels[index] : answer;
          }).filter((item) => labels.includes(item));
          if (multi.length > 0) {
            payload.correct_answer = multi;
          }
        } else if (type === 'mcq' && prepared) {
          let correct = String(this.activeQuestion.correctAnswer || '');
          if (!prepared.labels.includes(correct)) {
            const index = (this.activeQuestion.optionKeys || []).indexOf(correct);
            correct = index >= 0 ? prepared.labels[index] : correct;
          }
          if (prepared.labels.includes(correct)) {
            payload.correct_answer = correct;
          }
        }

        const quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions/${this.activeQuestion.id}`, {
          method: 'PATCH',
          body: JSON.stringify(payload),
        });
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.syncCourseQuestionSidebarTitle();
        this.syncOverviewDatesFromLessonQuiz();
        if (this.fromQuestions) {
          await this.loadCourseQuestions();
          this.syncCourseQuestionSidebarTitle();
        }
        window.MintLMS.toast.success('Question saved');
        return true;
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        return false;
      } finally {
        this.quizSaving = false;
      }
    },

    async deleteActiveQuestion() {
      if (!this.activeQuestion) return;
      const deleted = await this.deleteQuizQuestion(this.activeQuestion);
      if (!deleted) return;
      this.activeQuestion = null;
      this.questionAnswerReady = false;
      window.MintLMS.toast.success('Moved to trash');
      this.redirectToTypeOverview('questions');
    },

    async addCourseQuestion() {
      await this.addIndependentCourseQuestion();
    },

    /**
     * Create a course-scoped question without nesting under a visible New Quiz.
     * Backend still uses a disposable host quiz until Linked Quiz is set.
     * @param {{ unassociated?: boolean }} [options] When true, Attach stays empty (Questions overview).
     */
    async addIndependentCourseQuestion(options = {}) {
      if (this.addingCourseQuiz || !Number(this.courseId)) return;
      const unassociated = options.unassociated === true;
      this.addingCourseQuiz = true;
      this.quizSaving = true;
      try {
        if (unassociated) {
          this.suggestedAttachQuizId = 0;
          this.fromQuizOrigin = false;
          this.attach.quizId = 0;
        }

        const result = await mintApi(`courses/${this.courseId}/questions`, {
          method: 'POST',
          body: '{}',
        });
        const quizPayload = result?.quiz || result;
        const questionId = Number(result?.questionId || 0);
        const quiz = this.normalizeQuiz({
          ...quizPayload,
          questionShell: true,
        });
        const lessonId = Number(quiz.lessonId || 0);
        const quizId = Number(quiz.id || 0);
        if (!questionId || !quizId || lessonId <= 0) {
          window.MintLMS.toast.error('Could not create question');
          return;
        }

        await this.loadCourseQuizzes();
        await this.loadCourseQuestions();

        // Keep Attach-to-Quiz parent only when created from a real quiz context.
        const preferredParent = unassociated ? 0 : Number(this.suggestedAttachQuizId) || 0;
        if (preferredParent > 0) {
          const parentRow = (this.courseQuizzes || []).find(
            (row) => Number(row.id) === preferredParent
          );
          if (parentRow?.questionShell !== true) {
            this.persistQuestionAttachQuiz(questionId, preferredParent);
            this.fromQuizOrigin = true;
          }
        } else {
          this.clearPersistedQuestionAttachQuiz(questionId);
          this.fromQuizOrigin = false;
          this.suggestedAttachQuizId = 0;
        }

        // Course builder: open question in place (no reload / dedicated URL).
        if (this.isCourseBuilderSurface()) {
          this.lessonQuiz = quiz;
          await this.selectQuestion(
            questionId,
            lessonId,
            0,
            unassociated ? null : preferredParent > 0 ? preferredParent : quizId
          );
          if (unassociated) {
            this.markQuestionUnassociatedAfterCreate(questionId);
          }
          return;
        }

        const href = this.questionEditorUrlFor(lessonId, quizId, questionId);
        if (href && href !== '#') {
          window.location.assign(href);
          return;
        }

        this.lessonQuiz = quiz;
        await this.selectQuestion(
          questionId,
          lessonId,
          0,
          unassociated ? null : preferredParent > 0 ? preferredParent : null
        );
        if (unassociated) {
          this.markQuestionUnassociatedAfterCreate(questionId);
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create question');
      } finally {
        this.quizSaving = false;
        this.addingCourseQuiz = false;
      }
    },

    /** After Questions-overview create: shell host stays for storage, Attach/hierarchy stay empty. */
    markQuestionUnassociatedAfterCreate(questionId) {
      this.clearPersistedQuestionAttachQuiz(questionId);
      this.attach.quizId = 0;
      this.suggestedAttachQuizId = 0;
      this.fromQuizOrigin = false;
      if (this.lessonQuiz) {
        this.lessonQuiz = {
          ...this.lessonQuiz,
          questionShell: true,
        };
      }
    },

    /**
     * Standalone lesson: every quiz on the lesson, with questions.
     * GET lessons/{id}/quiz stays the first-quiz reader for other callers.
     */
    async loadStandaloneLessonQuizzes(lesson = null) {
      const lessonId = Number(lesson?.id || this.standaloneLessonId) || 0;
      if (lessonId <= 0) {
        this.courseQuizzes = [];
        this.courseQuestions = [];
        return;
      }
      const host = lesson || this.selectedLesson || { id: lessonId, title: this.course?.title || '', courseId: 0 };
      try {
        const data = await mintApi(`lessons/${lessonId}/quizzes`);
        const items = Array.isArray(data?.items) ? data.items : [];
        const hostIsDisposable = this.isDisposableHostLesson(host);
        const quizzes = [];
        const questions = [];
        for (const quiz of items) {
          if (!quiz?.id || quiz.questionShell === true) continue;
          const quizLinked = !hostIsDisposable;
          quizzes.push({
            id: quiz.id,
            title: quiz.title,
            lessonId,
            lessonTitle: hostIsDisposable ? '' : (host.title || ''),
            courseId: Number(host.courseId) || 0,
            sectionId: 0,
            questionCount: (quiz.questions || []).length,
            linked: quizLinked,
            disposableHost: hostIsDisposable || !!quiz.disposableHost,
            questionShell: false,
            sortOrder: Number(quiz.sortOrder) || 0,
            updatedAt: quiz.updatedAt || '',
            createdAt: quiz.createdAt || '',
          });
          for (const q of quiz.questions || []) {
            const settings = q.settings && typeof q.settings === 'object' ? q.settings : {};
            const displayTitle = (settings.displayTitle || '').trim();
            questions.push({
              id: q.id,
              title: displayTitle || q.prompt || q.title || 'New Question',
              prompt: q.prompt || '',
              type: q.type,
              lessonId,
              lessonTitle: hostIsDisposable ? '' : (host.title || ''),
              quizId: quiz.id,
              quizTitle: quiz.title || 'New Quiz',
              sectionId: 0,
              status: this.normalizeMintContentStatus(q.status),
              linked: quizLinked,
              questionShell: false,
              settings,
              updatedAt: q.updatedAt || '',
              createdAt: q.createdAt || '',
            });
          }
        }
        this.courseQuizzes = quizzes;
        this.courseQuestions = questions;
      } catch {
        this.courseQuizzes = [];
        this.courseQuestions = [];
      }
    },

    async loadCourseQuizzes() {
      // Standalone / library quizzes are not course-scoped — never call courses/0.
      if (!Number(this.courseId)) {
        if (Number(this.standaloneLessonId) > 0) {
          await this.loadStandaloneLessonQuizzes();
          return;
        }
        this.syncCourseQuizSidebarRow();
        return;
      }

      try {
        const data = await mintApi(`courses/${this.courseId}/quizzes`);
        this.courseQuizzes = Array.isArray(data?.items) ? data.items : [];
      } catch (err) {
        this.courseQuizzes = [];
        window.MintLMS.toast.error(err.message);
      }
    },

    /**
     * Refresh quiz sidebar after save/delete without wiping standalone rows.
     */
    async refreshQuizSidebar() {
      if (this.isStandalone || !Number(this.courseId)) {
        if (Number(this.standaloneLessonId) > 0) {
          await this.loadStandaloneLessonQuizzes();
          return;
        }
        this.syncCourseQuizSidebarRow();
        return;
      }
      await this.loadCourseQuizzes();
    },

    isCourseQuizSelected(quiz) {
      if (!quiz || this.selected?.type !== 'quiz') return false;
      const selectedQuizId = Number(this.selected?.quizId || this.lessonQuiz?.id || 0);
      if (selectedQuizId > 0 && quiz.id) {
        return Number(quiz.id) === selectedQuizId;
      }
      return Number(quiz.lessonId) === Number(this.selected.lessonId);
    },

    syncCourseQuizTitle() {
      if (!this.lessonQuiz?.id || !this.lessonQuiz.title) return;
      const row = this.courseQuizzes.find((item) => item.id === this.lessonQuiz.id);
      if (row) {
        row.title = this.lessonQuiz.title;
        if (!row.lessonTitle) {
          row.lessonTitle = this.breadcrumbParentLessonTitle();
        }
      }
    },

    /** Keep quiz sidebar / library rows in sync when a quiz is first created or opened. */
    syncCourseQuizSidebarRow() {
      if (!this.lessonQuiz?.id) return;
      const lessonId = Number(
        this.lessonQuiz.lessonId || this.selectedLesson?.id || this.selected?.lessonId || 0
      );
      const existing = this.courseQuizzes.find((item) => Number(item.id) === Number(this.lessonQuiz.id));
      if (existing) {
        existing.title = this.lessonQuiz.title || existing.title;
        existing.lessonId = lessonId;
        existing.lessonTitle =
          existing.lessonTitle ||
          (lessonId > 0 ? this.selectedLesson?.title || '' : '');
        existing.questionCount = (this.lessonQuiz.questions || []).length;
        existing.questionShell = !!this.lessonQuiz.questionShell;
        existing.linked =
          lessonId > 0 &&
          (Number(this.lessonQuiz.courseId) > 0 || Number(this.courseId) > 0);
        existing.disposableHost = false;
        this.stampOverviewDates(existing, this.lessonQuiz);
        return;
      }
      this.courseQuizzes = [
        {
          id: this.lessonQuiz.id,
          title: this.lessonQuiz.title || 'New Quiz',
          lessonId,
          lessonTitle: lessonId > 0 ? this.selectedLesson?.title || '' : '',
          courseId: Number(this.lessonQuiz.courseId || this.courseId) || 0,
          sectionId: this.selected?.sectionId || 0,
          questionCount: (this.lessonQuiz.questions || []).length,
          linked: lessonId > 0 && Number(this.courseId) > 0,
          disposableHost: false,
          questionShell: !!this.lessonQuiz.questionShell,
          updatedAt: this.lessonQuiz.updatedAt || '',
          createdAt: this.lessonQuiz.createdAt || '',
        },
        ...this.courseQuizzes,
      ];
    },

    async addCourseQuiz() {
      if (this.addingCourseQuiz || !Number(this.courseId)) return;

      // If author is already on a real lesson, pre-select it in Attach to Lesson.
      const contextLessonId = Number(
        this.selected?.type === 'lesson' || this.selectedLesson?.id
          ? this.selectedLesson?.id || this.selected?.lessonId || 0
          : this.selected?.lessonId || 0
      );
      if (
        contextLessonId > 0 &&
        (!this.selectedLesson || !this.isDisposableHostLesson(this.selectedLesson)) &&
        this.isCourseTreeLesson(contextLessonId)
      ) {
        this.suggestedAttachLessonId = contextLessonId;
      }

      this.addingCourseQuiz = true;
      try {
        const quiz = await mintApi(`courses/${this.courseId}/quizzes`, {
          method: 'POST',
          body: JSON.stringify({ title: 'New Quiz', pass_percent: 80 }),
        });
        const quizId = Number(quiz?.id || 0);
        const lessonId = Number(quiz?.lessonId || 0);
        await this.loadCourseQuizzes();
        if (quizId > 0 && lessonId > 0) {
          await this.selectQuiz(lessonId, 0, quizId);
          this.syncCourseQuizTitle();
          window.MintLMS.toast.success('Quiz created');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      } finally {
        this.addingCourseQuiz = false;
      }
    },

    treeAddLessonLabel() {
      // Course builder: keep tree actions as lesson actions; questions use + New Question.
      if (!this.isStandalone) return 'Add lesson';
      return this.quizEditorActive ? 'Add Question' : 'Add lesson';
    },

    treeAddSectionLabel() {
      return this.quizEditorActive ? 'Add Quiz' : 'Add lesson group';
    },

    onTreeAddLesson(sectionId) {
      if (this.isStandalone && (this.quizEditorActive || this.questionEditorActive)) {
        this.addQuizQuestion('mcq', { select: true });
        return;
      }
      this.createCourseLesson(this.resolveTargetLessonGroupId(sectionId));
    },

    onTreeAddSection() {
      if (this.fromQuizzes) {
        if (this.isCourseBuilderSurface()) {
          this.addCourseQuiz();
        } else {
          this.goToWpNewQuiz();
        }
        return;
      }
      if (this.quizEditorActive) {
        this.addQuizQuestion('true_false');
        return;
      }
      this.addSection();
    },

    editorId() {
      return 'mint_lesson_content';
    },

    questionEditorId() {
      return 'mint_question_prompt';
    },

    visualEditorEl() {
      return document.getElementById('mint_lesson_content_visual');
    },

    questionVisualEditorEl() {
      return document.getElementById('mint_question_prompt_visual');
    },

    sanitizeEditorHtml(html) {
      let raw = String(html || '');
      if (!raw) return '';
      raw = raw
        .replace(/<span\b[^>]*\bdata-mce-type\s*=\s*["']?bookmark["']?[^>]*>[\s\S]*?(?:<\/span>|$)/gi, '')
        .replace(/<span\b[^>]*\bmce_SELRES_[a-z_]+[^>]*>[\s\S]*?(?:<\/span>|$)/gi, '')
        .replace(/\uFEFF/g, '')
        .replace(/&nbsp;/gi, ' ')
        .trim();
      if (/^<br\s*\/?>$/i.test(raw) || raw === '<p><br></p>') return '';
      for (let i = 0; i < 4; i += 1) {
        const next = raw.replace(
          /<(strong|b|em|i|u|h[1-6]|p|li|ul|ol|blockquote|code|pre)\b[^>]*>\s*<\/\1>/gi,
          ''
        );
        if (next === raw) break;
        raw = next;
      }
      raw = raw.trim();
      const textOnly = raw.replace(/<[^>]+>/g, '').replace(/\s+/g, '');
      const hasUsefulTags = /<(img|video|iframe|audio|embed|object|a|strong|b|em|i|u|h[1-6]|ul|ol|li|p|blockquote|code|pre)\b/i.test(raw);
      if (!textOnly && !hasUsefulTags) return '';
      return raw;
    },

    clearEditorMarks(target = 'lesson') {
      const empty = { bold: false, italic: false, h2: false, ul: false, ol: false, link: false, linkUrl: '' };
      if (target === 'question') this.questionEditorMarks = empty;
      else this.lessonEditorMarks = empty;
    },

    readDomFormatMarks() {
      let bold = false, italic = false, ul = false, ol = false, link = false, linkUrl = '', block = 'p';
      try {
        bold = !!document.queryCommandState('bold');
        italic = !!document.queryCommandState('italic');
        ul = !!document.queryCommandState('insertUnorderedList');
        ol = !!document.queryCommandState('insertOrderedList');
        link = !!document.queryCommandState('createLink');
        block = String(document.queryCommandValue('formatBlock') || 'p').toLowerCase().replace(/[<>]/g, '');
      } catch { /* ignore */ }
      if (!block || block === 'div') block = 'p';
      return { bold, italic, h2: block === 'h2', ul, ol, link, linkUrl, block };
    },

    refreshLessonEditorMarks() {
      if (this.editorView !== 'visual') { this.clearEditorMarks('lesson'); return; }
      const el = this.visualEditorEl();
      if (!el) { this.clearEditorMarks('lesson'); return; }
      const sel = window.getSelection();
      const node = sel?.anchorNode || null;
      if (node && node !== el && !el.contains(node)) return;
      const marks = this.readDomFormatMarks();
      const anchor = mintAnchorFromEditor(el);
      this.lessonEditorMarks = { bold: marks.bold, italic: marks.italic, h2: marks.h2, ul: marks.ul, ol: marks.ol, link: !!anchor || marks.link, linkUrl: anchor ? (anchor.getAttribute('href') || '') : '' };
      const opt = this.formatOptions.find((item) => item.value === marks.block);
      if (opt) this.formatLabel = opt.label;
    },

    refreshQuestionEditorMarks() {
      if (this.questionEditorView !== 'visual') { this.clearEditorMarks('question'); return; }
      const el = this.questionVisualEditorEl();
      if (!el) { this.clearEditorMarks('question'); return; }
      const sel = window.getSelection();
      const node = sel?.anchorNode || null;
      if (node && node !== el && !el.contains(node)) return;
      const marks = this.readDomFormatMarks();
      const anchor = mintAnchorFromEditor(el);
      this.questionEditorMarks = { bold: marks.bold, italic: marks.italic, h2: marks.h2, ul: marks.ul, ol: marks.ol, link: !!anchor || marks.link, linkUrl: anchor ? (anchor.getAttribute('href') || '') : '' };
      const opt = this.formatOptions.find((item) => item.value === marks.block);
      if (opt) this.questionFormatLabel = opt.label;
    },

    ensureEditorMarksListener() {
      if (this._editorMarksBound) return;
      this._editorMarksBound = true;
      document.addEventListener('selectionchange', () => {
        this.refreshLessonEditorMarks();
        this.refreshQuestionEditorMarks();
        if (typeof this.refreshQuizMaterialsLinkMark === 'function') this.refreshQuizMaterialsLinkMark();
        if (typeof this.refreshResultMessageLinkMark === 'function') this.refreshResultMessageLinkMark();
        if (typeof this.refreshMaterialsLinkMark === 'function') this.refreshMaterialsLinkMark();
      });
    },

    editorLinkTitle(marks) {
      return mintLinkButtonTitle(!!marks?.link, marks?.linkUrl || '', this.t('link', 'Link'));
    },

    refreshQuizMaterialsLinkMark() {
      if (this.quizMaterialsEditorView !== 'visual') {
        this.quizMaterialsLink = false;
        this.quizMaterialsLinkUrl = '';
        return;
      }
      const el = this.quizMaterialsVisualEl();
      const anchor = mintAnchorFromEditor(el);
      this.quizMaterialsLink = !!anchor;
      this.quizMaterialsLinkUrl = anchor ? (anchor.getAttribute('href') || '') : '';
    },

    refreshResultMessageLinkMark() {
      const rows = this.lessonQuiz?.settings?.resultMessages;
      if (!Array.isArray(rows)) {
        this.resultMessageLinkIndex = -1;
        this.resultMessageLinkUrl = '';
        return;
      }
      let found = -1;
      let url = '';
      rows.forEach((row, index) => {
        if ((row?.editorView || 'visual') !== 'visual') return;
        const el = document.getElementById('mint-result-msg-visual-' + index);
        const anchor = mintAnchorFromEditor(el);
        if (anchor) {
          found = index;
          url = anchor.getAttribute('href') || '';
        }
      });
      this.resultMessageLinkIndex = found;
      this.resultMessageLinkUrl = url;
    },

    syncVisualToTextarea(kind) {
      if (kind === 'question') {
        const el = this.questionVisualEditorEl();
        const ta = document.getElementById(this.questionEditorId());
        const html = this.sanitizeEditorHtml(el?.innerHTML || '');
        if (ta) ta.value = html;
        if (this.activeQuestion) this.activeQuestion.prompt = html;
        return html;
      }
      const el = this.visualEditorEl();
      const ta = document.getElementById(this.editorId());
      const html = this.sanitizeEditorHtml(el?.innerHTML || '');
      if (ta) ta.value = html;
      if (this.selectedLesson) this.selectedLesson.content = html;
      return html;
    },

    onLessonVisualInput() {
      if (!this.selectedLesson || this.editorView !== 'visual') return;
      this.syncVisualToTextarea('lesson');
      this.debouncedSaveLesson(this.selectedLesson);
      this.refreshLessonEditorMarks();
    },

    onLessonContentInput(event) {
      if (!this.selectedLesson) return;
      const cleaned = this.sanitizeEditorHtml(event?.target?.value || '');
      if (event?.target) event.target.value = cleaned;
      this.selectedLesson.content = cleaned;
      this.debouncedSaveLesson(this.selectedLesson);
    },

    onQuestionVisualInput() {
      if (!this.activeQuestion || this.questionEditorView !== 'visual') return;
      this.syncVisualToTextarea('question');
      this.refreshQuestionEditorMarks();
    },

    onQuestionCodeInput(event) {
      if (!this.activeQuestion) return;
      const cleaned = this.sanitizeEditorHtml(event?.target?.value || '');
      if (event?.target) event.target.value = cleaned;
      this.activeQuestion.prompt = cleaned;
    },

    focusVisualEditor() {
      const el = this.visualEditorEl();
      if (!el) return null;
      el.focus();
      return el;
    },

    focusQuestionVisualEditor() {
      const el = this.questionVisualEditorEl();
      if (!el) return null;
      el.focus();
      return el;
    },

    getClosestBlockElement(root, node) {
      if (!root) return null;
      let el = node?.nodeType === Node.TEXT_NODE ? node.parentElement : node;
      while (el && el !== root) {
        const name = String(el.tagName || '').toLowerCase();
        if (['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'blockquote', 'li', 'div'].includes(name)) return el;
        el = el.parentElement;
      }
      return null;
    },

    placeCaretIn(el, atEnd = true) {
      if (!el) return;
      const sel = window.getSelection();
      if (!sel) return;
      const range = document.createRange();
      range.selectNodeContents(el);
      range.collapse(!!atEnd);
      sel.removeAllRanges();
      sel.addRange(range);
    },

    ensureCaretInEditor(rootEl) {
      if (!rootEl) return;
      rootEl.focus();
      const sel = window.getSelection();
      const anchor = sel?.anchorNode || null;
      if (sel && anchor && (anchor === rootEl || rootEl.contains(anchor))) return;
      if (!rootEl.innerHTML.trim()) rootEl.innerHTML = '<p><br></p>';
      const target = this.getClosestBlockElement(rootEl, rootEl.firstChild) || rootEl.firstElementChild || rootEl;
      this.placeCaretIn(target, true);
    },

    replaceBlockWithTag(rootEl, tagName) {
      if (!rootEl) return;
      const sel = window.getSelection();
      const block = this.getClosestBlockElement(rootEl, sel?.anchorNode);
      const next = document.createElement(tagName);
      if (block && block !== rootEl && rootEl.contains(block) && block.tagName.toLowerCase() !== 'li') {
        while (block.firstChild) next.appendChild(block.firstChild);
        if (!next.innerHTML.trim()) next.innerHTML = '<br>';
        block.replaceWith(next);
      } else {
        const html = (rootEl.innerHTML || '').trim();
        if (!html || html === '<br>' || html === '<p><br></p>') {
          next.innerHTML = '<br>';
          rootEl.innerHTML = '';
          rootEl.appendChild(next);
        } else {
          next.innerHTML = rootEl.innerHTML;
          rootEl.innerHTML = '';
          rootEl.appendChild(next);
        }
      }
      this.placeCaretIn(next, true);
    },

    applyVisualBlockFormat(rootEl, tag = 'p') {
      if (!rootEl) return;
      const tagName = String(tag || 'p').toLowerCase().replace(/[^a-z0-9]/g, '') || 'p';
      this.ensureCaretInEditor(rootEl);
      let applied = false;
      try { applied = document.execCommand('formatBlock', false, `<${tagName}>`); } catch { applied = false; }
      if (!applied) {
        try { applied = document.execCommand('formatBlock', false, tagName); } catch { applied = false; }
      }
      const current = this.getClosestBlockElement(rootEl, window.getSelection()?.anchorNode);
      if (!current || String(current.tagName || '').toLowerCase() !== tagName) {
        this.replaceBlockWithTag(rootEl, tagName);
      }
    },

    execVisualCommand(rootEl, command) {
      if (!rootEl) return false;
      this.ensureCaretInEditor(rootEl);
      const map = {
        bold: 'bold',
        italic: 'italic',
        InsertUnorderedList: 'insertUnorderedList',
        InsertOrderedList: 'insertOrderedList',
      };
      const cmd = map[command] || command;
      try {
        document.execCommand(cmd, false, null);
        return true;
      } catch {
        return false;
      }
    },

    initQuestionEditor() {
      this.ensureEditorMarksListener();
      const content = this.sanitizeEditorHtml(this.activeQuestion?.prompt || '');
      if (this.activeQuestion) this.activeQuestion.prompt = content;
      this.questionEditorView = this.questionEditorView === 'code' ? 'code' : 'visual';
      this.questionTinyMceReady = false;
      this.questionEditorReady = true;
      this.$nextTick(() => {
        const visual = this.questionVisualEditorEl();
        const ta = document.getElementById(this.questionEditorId());
        if (visual) visual.innerHTML = content || '';
        if (ta) ta.value = content;
        this.refreshQuestionEditorMarks();
      });
    },

    pullQuestionEditorContent() {
      if (!this.activeQuestion) return;
      if (this.questionEditorView === 'visual') {
        this.syncVisualToTextarea('question');
        return;
      }
      const ta = document.getElementById(this.questionEditorId());
      if (ta) this.activeQuestion.prompt = this.sanitizeEditorHtml(ta.value);
    },

    syncQuestionEditorFromActive() {
      if (!this.activeQuestion) return;
      const content = this.sanitizeEditorHtml(this.activeQuestion.prompt || '');
      this.activeQuestion.prompt = content;
      this.$nextTick(() => {
        const visual = this.questionVisualEditorEl();
        const ta = document.getElementById(this.questionEditorId());
        if (this.questionEditorView === 'visual' && visual) visual.innerHTML = content || '';
        if (ta) ta.value = content;
        this.refreshQuestionEditorMarks();
      });
    },

    setQuestionEditorView(view) {
      this.pullQuestionEditorContent();
      this.questionEditorView = view === 'code' ? 'code' : 'visual';
      this.questionFormatMenuOpen = false;
      this.$nextTick(() => this.syncQuestionEditorFromActive());
    },

    markQuestionDirtyFromEditor() {
      if (!this.activeQuestion) return;
      this.pullQuestionEditorContent();
    },

    runQuestionEditorCommand(command) {
      if (this.questionEditorView !== 'visual') return;
      this.execVisualCommand(this.questionVisualEditorEl(), command);
      this.onQuestionVisualInput();
      this.refreshQuestionEditorMarks();
    },

    initLessonEditor() {
      this.mountLessonEditor(this.selectedLesson?.content || '');
    },

    mountLessonEditor(content = '') {
      this.ensureEditorMarksListener();
      const clean = this.sanitizeEditorHtml(content);
      if (this.selectedLesson) this.selectedLesson.content = clean;
      this.editorView = this.editorView === 'code' ? 'code' : 'visual';
      this.lessonTinyMceReady = false;
      this.$nextTick(() => {
        const visual = this.visualEditorEl();
        const ta = document.getElementById(this.editorId());
        if (visual) visual.innerHTML = clean || '';
        if (ta) ta.value = clean;
        this.refreshLessonEditorMarks();
      });
    },

    resetLessonEditorContent(content = '') {
      this.mountLessonEditor(content);
    },

    activateLessonWrittenEditor() {
      this.lessonTab = 'written';
      this.editorView = 'visual';
      this.$nextTick(() => this.mountLessonEditor(this.selectedLesson?.content || ''));
    },

    pullEditorContent() {
      const lesson = this.selectedLesson;
      if (!lesson) return;
      if (this.editorView === 'visual') {
        this.syncVisualToTextarea('lesson');
        return;
      }
      const ta = document.getElementById(this.editorId());
      if (ta) lesson.content = this.sanitizeEditorHtml(ta.value);
    },

    syncEditorFromLesson() {
      const lesson = this.selectedLesson;
      if (!lesson) return;
      this.mountLessonEditor(lesson.content || '');
    },

    syncLessonMode() {
      const lesson = this.selectedLesson;
      if (!lesson) return;
      this.lessonMode = lesson.videoUrl ? 'video' : 'text';
      this.lessonTab = lesson.videoUrl ? 'video' : 'written';
    },

    setLessonMode(mode) {
      this.lessonMode = mode;
      this.lessonTab = mode === 'video' ? 'video' : 'written';
      if (mode !== 'video') {
        this.$nextTick(() => this.mountLessonEditor(this.selectedLesson?.content || ''));
      }
    },

    setEditorView(view) {
      this.pullEditorContent();
      this.editorView = view === 'code' ? 'code' : 'visual';
      this.formatMenuOpen = false;
      this.$nextTick(() => {
        const clean = this.sanitizeEditorHtml(this.selectedLesson?.content || '');
        const visual = this.visualEditorEl();
        const ta = document.getElementById(this.editorId());
        if (this.editorView === 'visual' && visual) visual.innerHTML = clean || '';
        if (ta) ta.value = clean;
      });
    },

    markLessonDirtyFromEditor() {
      const lesson = this.selectedLesson;
      if (!lesson) return;
      this.pullEditorContent();
      this.debouncedSaveLesson(lesson);
    },

    runEditorCommand(command) {
      if (this.editorView !== 'visual') return;
      this.execVisualCommand(this.visualEditorEl(), command);
      this.onLessonVisualInput();
      this.refreshLessonEditorMarks();
    },

    applyFormat(option) {
      this.formatLabel = option.label;
      this.formatMenuOpen = false;
      if (this.editorView !== 'visual') return;
      this.applyVisualBlockFormat(this.visualEditorEl(), option?.value || 'p');
      this.onLessonVisualInput();
      this.refreshLessonEditorMarks();
    },

    async insertEditorLink() {
      const visual = this.editorView === 'visual';
      const editor = this.visualEditorEl();
      const textarea = document.getElementById(this.editorId());
      const link = visual ? mintAnchorFromEditor(editor) : null;
      const savedRange = visual ? (link ? mintSelectAnchor(link) : mintCaptureVisualRange(editor)) : null;
      const savedSel = visual ? null : mintCaptureTextareaSelection(textarea);
      const codeLink = visual ? null : mintFindTextareaLink(textarea?.value || '', savedSel.start, savedSel.end);
      const current = link ? (link.getAttribute('href') || '') : (codeLink ? codeLink.href : '');
      const url = await this.askLinkUrl(current, { allowEmpty: !!link || !!codeLink });
      if (url === null) {
        if (visual) {
          mintRestoreVisualRange(editor, savedRange);
        } else {
          mintRestoreTextareaSelection(textarea, savedSel);
        }
        return;
      }
      if (visual) {
        if ('' === url) {
          mintUnlinkVisual(editor, savedRange);
        } else {
          mintApplyVisualLink(editor, savedRange, url);
        }
        this.onLessonVisualInput();
        this.refreshLessonEditorMarks();
        return;
      }
      if (codeLink && textarea) {
        const next = '' === url
          ? mintReplaceTextareaRange(textarea.value || '', codeLink.start, codeLink.end, codeLink.inner)
          : mintReplaceTextareaRange(
            textarea.value || '',
            codeLink.start,
            codeLink.end,
            '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
          );
        const clean = this.sanitizeEditorHtml(next);
        textarea.value = clean;
        if (this.selectedLesson) {
          this.selectedLesson.content = clean;
          this.debouncedSaveLesson(this.selectedLesson);
        }
        return;
      }
      mintRestoreTextareaSelection(textarea, savedSel);
      const selected = (textarea?.value || '').slice(savedSel.start, savedSel.end);
      const parts = mintLinkWrapParts(url, selected);
      this.wrapTextareaSelection(parts.before, parts.after, savedSel);
    },

    wrapTextareaSelection(before, after = '', saved = null) {
      const textarea = document.getElementById(this.editorId());
      if (!textarea) return;
      const start = saved ? saved.start : (textarea.selectionStart ?? 0);
      const end = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const selected = (textarea.value || '').slice(start, end);
      const next = this.sanitizeEditorHtml(
        `${(textarea.value || '').slice(0, start)}${before}${selected}${after}${(textarea.value || '').slice(end)}`
      );
      textarea.value = next;
      if (this.selectedLesson) {
        this.selectedLesson.content = next;
        this.debouncedSaveLesson(this.selectedLesson);
      }
    },

    insertCodeTag(tag) {
      if (tag === 'close tags') return;
      if (tag === 'link') { this.insertEditorLink(); return; }
      if (tag === 'img') { this.addMediaToEditor(); return; }
      if (tag === 'more') { this.wrapTextareaSelection('<!--more-->', ''); return; }
      const pairs = {
        b: ['<strong>', '</strong>'],
        i: ['<em>', '</em>'],
        'b-quote': ['<blockquote>', '</blockquote>'],
        del: ['<del>', '</del>'],
        ins: ['<ins>', '</ins>'],
        ul: ['<ul>\n<li>', '</li>\n</ul>'],
        ol: ['<ol>\n<li>', '</li>\n</ol>'],
        li: ['<li>', '</li>'],
        code: ['<code>', '</code>'],
      };
      const pair = pairs[tag];
      if (pair) this.wrapTextareaSelection(pair[0], pair[1]);
    },

    addMediaToEditor() {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Add media',
        button: { text: 'Insert into lesson' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        let html = '';
        if (attachment.type === 'image') {
          html = `<img src="${attachment.url}" alt="${attachment.alt || attachment.title || ''}" />`;
        } else if (attachment.url) {
          html = `<a href="${attachment.url}">${attachment.title || attachment.filename || 'Download'}</a>`;
        }
        if (!html) return;
        this.setEditorView('visual');
        this.$nextTick(() => {
          this.focusVisualEditor();
          try { document.execCommand('insertHTML', false, html); } catch {
            const el = this.visualEditorEl();
            if (el) el.innerHTML = `${el.innerHTML || ''}${html}`;
          }
          this.onLessonVisualInput();
        });
      });
      frame.open();
    },

    totalLessonCount() {
      return this.sections.reduce((sum, section) => sum + section.lessons.length, 0);
    },

    contentsSummaryLabel() {
      const sectionCount = this.navSectionList().length;
      const lessonCount = this.totalLessonCount();
      const sectionLabel = sectionCount === 1 ? '1 lesson group' : `${sectionCount} lesson groups`;
      const lessonLabel = lessonCount === 1 ? '1 lesson' : `${lessonCount} lessons`;
      return `${sectionLabel} · ${lessonLabel}`;
    },

    contentsSearchQuery() {
      return (this.contentsSearch || '').trim().toLowerCase();
    },

    contentsSearchMode() {
      if (this.fromQuestions) return 'question';
      if (this.fromQuizzes) return 'quiz';
      return 'section_lesson';
    },

    contentsSearchPlaceholder() {
      if (this.contentsSearchMode() === 'question') return 'Search For Question';
      if (this.contentsSearchMode() === 'quiz') return 'Search For Quiz';
      return 'Search Lesson Group and Lesson';
    },

    contentsSearchEmptyLabel() {
      if (this.contentsSearchMode() === 'question') return 'No matching questions';
      if (this.contentsSearchMode() === 'quiz') return 'No matching quizzes';
      return 'No matching lesson groups or lessons';
    },

    lessonHasMatchingQuiz(lesson, q) {
      return this.sidebarQuizzesForLesson(lesson).some((quiz) =>
        (quiz.title || '').toLowerCase().includes(q)
      );
    },

    lessonHasMatchingQuestion(lesson, q) {
      return this.sidebarQuizzesForLesson(lesson).some((quiz) =>
        this.sidebarQuestionsForQuiz(quiz).some((question) =>
          (question.title || '').toLowerCase().includes(q)
        )
      );
    },

    filteredContentsSections() {
      const q = this.contentsSearchQuery();
      if (!q) return this.sections;
      const mode = this.contentsSearchMode();
      return this.sections.filter((section) => {
        if (mode === 'quiz') {
          return (section.lessons || []).some((lesson) => this.lessonHasMatchingQuiz(lesson, q));
        }
        if (mode === 'question') {
          return (section.lessons || []).some((lesson) => this.lessonHasMatchingQuestion(lesson, q));
        }
        if ((section.title || '').toLowerCase().includes(q)) return true;
        return (section.lessons || []).some((lesson) =>
          (lesson.title || '').toLowerCase().includes(q)
        );
      });
    },

    filteredLessonsForSection(section) {
      const q = this.contentsSearchQuery();
      const lessons = section?.lessons || [];
      if (!q) return lessons;
      const mode = this.contentsSearchMode();
      if (mode === 'quiz') {
        return lessons.filter((lesson) => this.lessonHasMatchingQuiz(lesson, q));
      }
      if (mode === 'question') {
        return lessons.filter((lesson) => this.lessonHasMatchingQuestion(lesson, q));
      }
      if ((section.title || '').toLowerCase().includes(q)) return lessons;
      return lessons.filter((lesson) => (lesson.title || '').toLowerCase().includes(q));
    },

    filteredQuizzesForLesson(lesson) {
      const quizzes = this.sidebarQuizzesForLesson(lesson);
      const q = this.contentsSearchQuery();
      if (!q) return quizzes;
      const mode = this.contentsSearchMode();
      if (mode === 'quiz') {
        return quizzes.filter((quiz) => (quiz.title || '').toLowerCase().includes(q));
      }
      if (mode === 'question') {
        return quizzes.filter((quiz) =>
          this.sidebarQuestionsForQuiz(quiz).some((question) =>
            (question.title || '').toLowerCase().includes(q)
          )
        );
      }
      return quizzes;
    },

    filteredQuestionsForQuiz(quiz) {
      const questions = this.sidebarQuestionsForQuiz(quiz);
      const q = this.contentsSearchQuery();
      if (!q || this.contentsSearchMode() !== 'question') return questions;
      return questions.filter((question) => (question.title || '').toLowerCase().includes(q));
    },

    isSectionVisibleInTree(sectionId) {
      if (Number(sectionId) === 0) return true;
      return this.isExpanded(sectionId) || !!this.contentsSearchQuery();
    },

    isLessonVisibleInTree(lessonId) {
      const q = this.contentsSearchQuery();
      if (!q) return this.isLessonExpanded(lessonId);
      // Quiz/question search must reveal nested matches under the lesson.
      return this.contentsSearchMode() !== 'section_lesson' || this.isLessonExpanded(lessonId);
    },

    isQuizVisibleInTree(quizId) {
      const q = this.contentsSearchQuery();
      if (!q) return this.isQuizExpanded(quizId);
      return this.contentsSearchMode() === 'question' || this.isQuizExpanded(quizId);
    },

    sectionLessonSummary() {
      const section = this.selectedSection;
      const count = section ? section.lessons.length : 0;
      if (count === 1) {
        return '1 lesson in this lesson group';
      }
      return `${count} lessons in this lesson group`;
    },

    sectionLessonCountLabel() {
      const count = Array.isArray(this.selectedSection?.lessons)
        ? this.selectedSection.lessons.length
        : 0;
      return count === 1 ? '1 lesson' : `${count} lessons`;
    },

    sectionLessonStatus(lesson) {
      // Same mapping as Publish visibility — keep chips and buttons in sync.
      return this.normalizeMintContentStatus(lesson?.status);
    },

    sectionLessonStatusChipClass(lesson) {
      const status = this.sectionLessonStatus(lesson);
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived' || status === 'trashed') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    /** Real quizzes linked to a lesson (excludes disposable hosts / question shells). */
    sectionLessonQuizCount(lesson) {
      const lessonId = Number(lesson?.id) || 0;
      if (lessonId <= 0) return 0;
      return (this.courseQuizzes || []).filter(
        (quiz) =>
          Number(quiz.lessonId) === lessonId &&
          !quiz.disposableHost &&
          !quiz.questionShell
      ).length;
    },

    sectionLessonQuizCountLabel(lesson) {
      const n = this.sectionLessonQuizCount(lesson);
      if (n <= 0) return '0 Quiz';
      if (n === 1) return '1 Quiz';
      return `${n} Quizzes`;
    },

    saveStateLabel() {
      if (this.saveStatus === 'saving') return 'Saving…';
      if (this.saveStatus === 'saved') return 'Saved';
      return '';
    },

    breadcrumbSectionTitle() {
      if (this.isStandalone) return '';
      let sectionId = Number(this.selected?.sectionId);
      // Section editor selects { type: 'section', id } — id is the lesson group.
      if (!sectionId && this.selected?.type === 'section') {
        sectionId = Number(this.selected?.id) || 0;
      }
      if (!sectionId) {
        const lessonId = Number(
          this.selected?.lessonId ||
            (this.selected?.type === 'lesson' ? this.selected.id : 0) ||
            this.selectedLesson?.id ||
            0
        );
        sectionId = this.resolveSectionIdForLesson(lessonId);
      }
      if (!sectionId) return '';
      const liveTitle = String(this.selectedSection?.title || '').trim();
      if (
        this.selected?.type === 'section' &&
        Number(this.selectedSection?.id) === sectionId &&
        liveTitle
      ) {
        return liveTitle;
      }
      const section = this.sections.find((s) => Number(s.id) === sectionId);
      const title = String(section?.title || '').trim();
      return title || '';
    },

    /** Find owning section id for a lesson (0 = ungrouped / unknown). */
    resolveSectionIdForLesson(lessonId, fallback = null) {
      const fromFallback = Number(fallback);
      if (fromFallback > 0) return fromFallback;
      const lid = Number(lessonId) || 0;
      if (lid <= 0) return 0;
      for (const section of this.sections || []) {
        const sid = Number(section.id) || 0;
        if (sid <= 0) continue;
        if ((section.lessons || []).some((lesson) => Number(lesson.id) === lid)) {
          return sid;
        }
      }
      const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.lessonId) === lid);
      const fromQuiz = Number(row?.sectionId) || 0;
      return fromQuiz > 0 ? fromQuiz : 0;
    },

    breadcrumbCourseTitle() {
      if (this.isStandalone || !Number(this.courseId)) return '';
      if (this.loading) return this.t('loadingCourse');
      const title = String(this.course?.title || '').trim();
      return title || this.t('untitledCourse');
    },

    parentCourseEditorUrl() {
      if (!Number(this.courseId)) return '#';
      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      // Course crumb opens the course overview, not the last selected item.
      const overview = this.resolveDefaultCourseOverview();
      if (overview) {
        url.searchParams.set('view', overview);
      }
      return url.toString();
    },

    breadcrumbSectionId() {
      let sectionId = Number(this.selected?.sectionId);
      if (!sectionId && this.selected?.type === 'section') {
        sectionId = Number(this.selected?.id) || 0;
      }
      if (!sectionId) {
        const lessonId = Number(
          this.selected?.lessonId ||
            (this.selected?.type === 'lesson' ? this.selected.id : 0) ||
            this.selectedLesson?.id ||
            0
        );
        sectionId = this.resolveSectionIdForLesson(lessonId);
      }
      return sectionId > 0 ? sectionId : 0;
    },

    breadcrumbFlowParams(url) {
      if (this.isQuestionsLibraryFlow()) {
        url.searchParams.set('from', 'questions');
        url.searchParams.set('origin', 'question');
        return;
      }
      if (this.isQuizzesLibraryFlow()) {
        url.searchParams.set('from', 'quizzes');
        url.searchParams.set('origin', 'quiz');
        return;
      }
      if (this.isLessonsLibraryFlow()) {
        url.searchParams.set('from', 'lessons');
        url.searchParams.set('origin', 'lesson');
        return;
      }
      if (this.isCourseBuilderSurface()) {
        url.searchParams.set('origin', 'builder');
      }
    },

    breadcrumbSectionUrl() {
      const sectionId = this.breadcrumbSectionId();
      if (!Number(this.courseId) || sectionId <= 0 || this.isLessonsLibraryFlow()) {
        return '';
      }
      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('mint_section', String(sectionId));
      this.breadcrumbFlowParams(url);
      return url.toString();
    },

    breadcrumbLessonUrl() {
      const lessonId = this.breadcrumbParentLessonId();
      if (lessonId <= 0) return '';
      if (this.isStandalone || !Number(this.courseId)) {
        return this.parentLessonEditorUrlFor(lessonId);
      }
      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('lesson_id', String(lessonId));
      this.breadcrumbFlowParams(url);
      // A lesson crumb always opens the lesson, including from Quizzes/Questions.
      if (this.isQuizzesLibraryFlow() || this.isQuestionsLibraryFlow()) {
        url.searchParams.set('from', 'lessons');
        url.searchParams.set('origin', 'lesson');
      }
      return url.toString();
    },

    breadcrumbQuizUrl() {
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      const lessonId = this.breadcrumbParentLessonId();
      if (quizId <= 0) return '';
      if (this.isStandalone || !Number(this.courseId)) {
        const href = this.parentQuizEditorUrlFor(lessonId, quizId);
        return href && href !== '#' ? href : '';
      }
      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      if (lessonId > 0) url.searchParams.set('lesson_id', String(lessonId));
      url.searchParams.set('quiz_id', String(quizId));
      url.searchParams.set('tab', 'quiz');
      this.breadcrumbFlowParams(url);
      if (this.isQuestionsLibraryFlow()) {
        url.searchParams.set('from', 'quizzes');
        url.searchParams.set('origin', 'quiz');
      }
      return url.toString();
    },

    followBreadcrumb(event, href) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!href || href === '#') return;
      window.location.assign(href);
    },

    /** Course settings panel on the builder shell (?view=settings). */
    courseSettingsUrl() {
      if (!Number(this.courseId)) return '#';
      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('view', 'settings');
      ['lesson_id', 'quiz_id', 'question_id', 'tab', 'mint_section', 'section_id'].forEach((key) => {
        url.searchParams.delete(key);
      });
      return url.toString();
    },

    /**
     * Native WP course editor. Header title uses this; back-chevron returns to the courses list.
     */
    courseHomeUrl() {
      return this.nativePostEditUrl(this.courseId);
    },

    goToCourseHome(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!Number(this.courseId)) return;
      if (
        this.isLessonsLibraryFlow() ||
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow()
      ) {
        return;
      }
      this.goToNativePostEdit(this.courseId);
    },

    goToCourseSettings(event) {
      this.goCourseShellSettings(event);
    },

    goToParentCourse(event) {
      this.clearPersistedLessonGroupSelection();
      this.followBreadcrumb(event, this.parentCourseEditorUrl());
    },

    /** Owning lesson title for quiz/question chrome (sidebar + breadcrumbs). */
    breadcrumbParentLessonTitle() {
      if (this.quizUsesDisposableHost()) return '';
      const lesson = this.selectedLesson;
      if (lesson?.title && !this.isDisposableHostLesson(lesson)) {
        return String(lesson.title).trim();
      }
      const lessonId =
        Number(this.lessonQuiz?.lessonId || this.selected?.lessonId || 0) || 0;
      if (lessonId > 0) {
        const row = this.courseQuizzes.find((item) => Number(item.lessonId) === lessonId)
          || this.courseQuizzes.find((item) => Number(item.id) === Number(this.lessonQuiz?.id || 0));
        if (row?.lessonTitle && row.disposableHost !== true) {
          return String(row.lessonTitle).trim();
        }
        for (const section of this.sections || []) {
          const found = (section.lessons || []).find((item) => Number(item.id) === lessonId);
          if (found?.title) {
            return String(found.title).trim();
          }
        }
      }
      return '';
    },

    /** Prefer lesson → quiz hierarchy; fall back to section in course builder. */
    breadcrumbQuizContextTitle() {
      return this.breadcrumbParentLessonTitle() || this.breadcrumbSectionTitle();
    },

    breadcrumbParentLessonId() {
      const candidates = [
        Number(this.selected?.lessonId || 0),
        Number(this.lessonQuiz?.lessonId || 0),
        Number(this.selectedLesson?.id || 0),
        Number(this.suggestedAttachLessonId || 0),
        Number(this.attach?.lessonId || 0),
        Number(this.standaloneLessonId || 0),
      ];
      for (const id of candidates) {
        if (id > 0) return id;
      }
      return 0;
    },

    /** Canonical admin URL back to the owning lesson editor. */
    parentLessonEditorUrl() {
      return this.parentLessonEditorUrlFor(this.breadcrumbParentLessonId());
    },

    parentLessonEditorUrlFor(lessonId) {
      const id = Number(lessonId) || 0;
      if (id <= 0) return '#';

      if (this.isStandalone || !Number(this.courseId)) {
        const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
        const url = new URL(base, window.location.href);
        url.searchParams.set('lesson_id', String(id));
        // Parent lesson always restores Lesson → Quiz → Question chrome.
        url.searchParams.set('from', 'lessons');
        url.searchParams.set('origin', 'lesson');
        return url.toString();
      }

      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      url.searchParams.set('lesson_id', String(id));
      url.searchParams.set('from', 'lessons');
      url.searchParams.set('origin', 'lesson');
      return url.toString();
    },

    parentQuizEditorUrl() {
      return this.parentQuizEditorUrlFor(
        this.breadcrumbParentLessonId(),
        Number(this.lessonQuiz?.id || 0)
      );
    },

    parentQuizEditorUrlFor(lessonId, quizId, opts = {}) {
      const lid = Number(lessonId) || 0;
      const qid = Number(quizId) || 0;
      // Unattached library quiz: quiz_id alone is enough (lesson_id may be 0).
      if (qid <= 0 && lid <= 0) return '#';

      const originBuilder =
        opts.originBuilder === true ||
        (opts.originBuilder !== false && this.fromBuilderOrigin && !this.isStandalone);
      const originLesson =
        opts.originLesson === true ||
        (opts.originLesson !== false &&
          (this.fromLessonOrigin || this.isLessonsLibraryFlow()) &&
          !originBuilder &&
          lid > 0);

      let from = 'quizzes';
      if (originLesson || this.isLessonsLibraryFlow()) {
        from = 'lessons';
      } else if (this.isQuestionsLibraryFlow() || this.fromQuestions) {
        from = 'questions';
      }

      if (this.isStandalone || !Number(this.courseId)) {
        const base = config.urls?.lessonEdit || 'admin.php?page=mint-lms-lesson-edit';
        const url = new URL(base, window.location.href);
        if (lid > 0) url.searchParams.set('lesson_id', String(lid));
        if (qid > 0) url.searchParams.set('quiz_id', String(qid));
        url.searchParams.set('tab', 'quiz');
        url.searchParams.set('from', from);
        if (originLesson) {
          url.searchParams.set('origin', 'lesson');
        } else if (from === 'quizzes') {
          url.searchParams.set('origin', 'quiz');
        }
        return url.toString();
      }

      const base = config.urls?.builder || 'admin.php?page=mint-lms-builder';
      const url = new URL(base, window.location.href);
      url.searchParams.set('course_id', String(this.courseId));
      if (lid > 0) url.searchParams.set('lesson_id', String(lid));
      if (qid > 0) url.searchParams.set('quiz_id', String(qid));
      url.searchParams.set('tab', 'quiz');
      url.searchParams.set('from', from);
      if (originBuilder) {
        url.searchParams.set('origin', 'builder');
      } else if (originLesson) {
        url.searchParams.set('origin', 'lesson');
      }
      return url.toString();
    },

    /** Show “Add to a lesson” when quiz is not linked to a real course lesson. */
    showQuizLessonAttachCard() {
      // Disposable host lessons can appear in the standalone tree; do not treat that as linked.
      return !!this.lessonQuiz?.id && !this.showSidebarLessonParent();
    },

    /** Right-rail attach panel: unlinked attach + linked change/remove. */
    showQuizLessonAttachPanel() {
      return !!this.lessonQuiz?.id;
    },

    /** Standalone lesson → Add to a course rail (right panel on lesson interface). */
    showLessonCourseAttachPanel() {
      return Boolean(
        this.isStandalone &&
          this.selected?.type === 'lesson' &&
          this.selectedLesson?.id &&
          !this.lessonSettingsView
      );
    },

    /** Standalone lesson already attached to a course (shows Remove without refresh). */
    lessonCourseIsLinked() {
      return (
        Number(this.linkedCourseId || this.selectedLesson?.courseId || 0) > 0
      );
    },

    lessonCourseAttachLabel() {
      const title = String(
        this.linkedCourseTitle || this.attachCourseLabel() || ''
      ).trim();
      return title || 'Course';
    },

    /** Course-builder lesson → Attach to Lesson Group (same rail as Quiz/Question). */
    showLessonSectionAttachPanel() {
      if (this.isStandalone) return false;
      if (!Number(this.courseId)) return false;
      return this.selected?.type === 'lesson' && !!this.selectedLesson?.id;
    },

    showSidebarSectionParent() {
      if (this.isStandalone) return false;
      const sectionId =
        Number(this.selected?.sectionId) ||
        this.resolveSectionIdForLesson(this.selectedLesson?.id || this.selected?.id) ||
        0;
      return sectionId > 0;
    },

    lessonAttachSelectedLabel() {
      if (Number(this.attach.sectionId) > 0) {
        return this.attachSectionLabel() || '';
      }
      if (this.showSidebarSectionParent()) {
        return this.breadcrumbSectionTitle() || '';
      }
      return '';
    },

    async clearLessonAttachSelection() {
      if (Number(this.attach.sectionId) > 0) {
        this.attach.sectionId = 0;
        return;
      }
      if (this.showSidebarSectionParent()) {
        await this.detachLessonFromSection();
      }
    },

    quizAttachSelectedLabel() {
      if (Number(this.attach.lessonId) > 0) {
        return this.attachLessonLabel() || this.breadcrumbParentLessonTitle() || '';
      }
      // Quizzes library hides Lesson parent chrome, but a real DB link still needs a chip label.
      if (this.showSidebarLessonParent() || this.quizHasRealLessonParent()) {
        return (
          this.breadcrumbParentLessonTitle() ||
          this.breadcrumbQuizContextTitle() ||
          this.attachLessonLabel() ||
          ''
        );
      }
      return '';
    },

    async clearQuizAttachSelection() {
      // Quizzes library hides Lesson parent chrome, but Remove must still detach a real DB link.
      // Otherwise only attach.lessonId clears locally and refresh restores the lesson from the API.
      if (this.showSidebarLessonParent() || this.quizHasRealLessonParent()) {
        await this.detachQuizFromLesson();
        return;
      }
      this.clearPersistedQuizAttachLesson(this.lessonQuiz?.id || this.selected?.quizId || 0);
      this.attach.lessonId = 0;
      this.suggestedAttachLessonId = 0;
      this.fromLessonOrigin = false;
    },

    /** Unlinked question (disposable host quiz) — needs Attach to Quiz. */
    showQuestionQuizAttachCard() {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      if (questionId <= 0) return false;
      return !this.showSidebarQuizParent();
    },

    showQuestionQuizAttachPanel() {
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      return questionId > 0;
    },

    questionAttachSelectedLabel() {
      if (Number(this.attach.quizId) > 0) {
        return this.attachQuizLabel() || this.breadcrumbQuizLabel() || '';
      }
      // Same as quiz↔lesson: real DB parent must keep a chip even when sidebar chrome is hidden.
      if (this.showSidebarQuizParent() || this.questionHasRealQuizParent()) {
        return this.breadcrumbQuizLabel() || this.attachQuizLabel() || '';
      }
      return '';
    },

    async clearQuestionAttachSelection() {
      // Mirror quiz↔lesson: detach whenever a real quiz parent exists, not only when
      // Parent Quiz chrome is visible (Quizzes library / standaloneQuiz → Question).
      if (this.showSidebarQuizParent() || this.questionHasRealQuizParent()) {
        await this.detachQuestionFromQuiz();
        return;
      }
      this.clearPersistedQuestionAttachQuiz(
        this.activeQuestion?.id || this.selected?.questionId || 0
      );
      this.attach.quizId = 0;
      this.suggestedAttachQuizId = 0;
      this.fromQuizOrigin = false;
    },

    /**
     * Quizzes library → standalone quiz editor (no course).
     * Top nav shows Quiz always; Question after a question exists.
     */
    isStandaloneQuizSurface() {
      return Boolean(this.isStandalone && this.fromQuizzes && !this.fromQuestions);
    },

    /** Questions library → standalone question editor. Top nav is Question only. */
    isStandaloneQuestionSurface() {
      return Boolean(this.isStandalone && this.fromQuestions && !this.fromQuizOrigin && !this.fromLessonOrigin);
    },

    /** Internal quiz/question host lesson — not a real Attach parent. */
    isDisposableHostLesson(lesson) {
      if (!lesson) return false;
      if (lesson.disposableHost === true) return true;
      if (lesson.disposableHost === false) return false;
      if (Number(lesson.courseId) > 0) return false;
      if (String(lesson.content || '').trim()) return false;
      if (String(lesson.videoUrl || '').trim()) return false;
      if (Number(lesson.attachmentId) > 0) return false;
      if (Number(lesson.featuredImageId) > 0) return false;
      // Match PHP: empty author lessons with a real title stay selectable.
      const title = String(lesson.title || '').trim();
      const slug = String(lesson.slug || '').trim();
      if (title === 'New Lesson' || slug.startsWith('new-lesson-')) return true;
      return false;
    },

    quizUsesDisposableHost() {
      const lessonId = Number(
        this.lessonQuiz?.lessonId || this.selected?.lessonId || this.standaloneLessonId || 0
      );
      // Unattached library quiz (no lesson parent) — treat like former disposable host for Attach UI.
      if (lessonId <= 0) return true;
      // Standalone lesson library: this lesson is the authoring parent, not a disposable host.
      if (
        this.isLessonsLibraryFlow() &&
        lessonId > 0 &&
        lessonId === Number(this.standaloneLessonId)
      ) {
        return false;
      }
      // Legacy disposable hosts may still exist until cleaned up.
      if (this.lessonQuiz?.disposableHost === true) return true;
      if (this.lessonQuiz?.linked === true) return false;
      if (this.selectedLesson && this.isDisposableHostLesson(this.selectedLesson)) return true;
      const row = (this.courseQuizzes || []).find(
        (quiz) => Number(quiz.id) === Number(this.lessonQuiz?.id || this.selected?.quizId || 0)
      );
      if (row?.linked === true) return false;
      return row?.disposableHost === true;
    },

    /**
     * Quiz sits on a real lesson (library or course) — not a disposable Create-Quiz host.
     * API `linked` only means “in a course”, so standalone lesson parents need this check.
     */
    quizHasRealLessonParent() {
      const lessonId = Number(
        this.lessonQuiz?.lessonId || this.selected?.lessonId || this.standaloneLessonId || 0
      );
      if (lessonId <= 0) return false;
      // Standalone lesson library: quiz on this lesson always has that lesson as parent.
      if (this.isLessonsLibraryFlow() && lessonId === Number(this.standaloneLessonId)) {
        return true;
      }
      if (this.quizUsesDisposableHost()) return false;
      if (this.selectedLesson && this.isDisposableHostLesson(this.selectedLesson)) return false;
      return true;
    },

    /** Show Lesson parent in quiz/question sidebar (course, or lesson→quiz flow). */
    showSidebarLessonParent() {
      // Quizzes library / standalone quiz shell: forward chrome only (Quiz → Question).
      // Association stays in Attach to Lesson — never a Lesson nav/breadcrumb jump.
      if (this.isStandaloneQuizSurface() || this.isQuizzesLibraryFlow() || (this.fromQuizzes && !this.fromQuestions)) {
        return false;
      }
      const parentLessonId = Number(
        this.lessonQuiz?.lessonId || this.selected?.lessonId || this.standaloneLessonId || 0
      );
      // Standalone lesson library: quiz on this lesson → always show Parent Lesson.
      if (
        this.isLessonsLibraryFlow() &&
        parentLessonId > 0 &&
        parentLessonId === Number(this.standaloneLessonId)
      ) {
        return true;
      }
      // Author opened quiz from a lesson editor (Add Quiz → Edit) — treat that lesson as parent
      // even when an empty new lesson matches the disposable-host heuristic.
      if (this.fromLessonOrigin && parentLessonId > 0) {
        return true;
      }
      if (this.quizUsesDisposableHost()) return false;
      // Quiz on a real lesson (library or course), including standalone lessons with no course yet.
      if (this.quizHasRealLessonParent()) return true;
      if (this.lessonQuiz?.linked === true) return true;
      if (this.isStandaloneQuizSurface() && !this.fromLessonOrigin) return false;
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      if (quizId > 0) {
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId);
        if (row && !this.isLinkedCourseQuiz(row)) {
          return false;
        }
        if (row && this.isLinkedCourseQuiz(row)) {
          return true;
        }
      }
      if (parentLessonId > 0 && this.isCourseTreeLesson(parentLessonId)) {
        return true;
      }
      return !this.isStandalone || this.fromLessonOrigin;
    },

    /**
     * Question sits on a real author quiz (not an independent “Add Question” shell).
     * API `linked` only means the quiz’s lesson is in a course.
     */
    questionHasRealQuizParent() {
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      if (quizId <= 0) return false;
      const questionId = Number(this.activeQuestion?.id || this.selected?.questionId || 0);
      // Active question already belongs to the loaded quiz — check before shell bail.
      if (questionId > 0 && Array.isArray(this.lessonQuiz?.questions)) {
        const onQuiz = this.lessonQuiz.questions.some(
          (question) => Number(question.id) === questionId
        );
        const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId);
        const isShell =
          row?.questionShell === true || this.lessonQuiz?.questionShell === true;
        if (onQuiz && !isShell) return true;
      }
      if (this.fromQuizOrigin || this.fromLessonOrigin) return true;
      if (this.readPersistedQuestionAttachQuiz(questionId) > 0) return true;
      const row = (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId);
      if (row?.questionShell === true) return false;
      return this.isLinkedCourseQuiz(row || this.lessonQuiz);
    },

    /** Show Quiz parent on question surface (course, quiz→question, or lesson→quiz→question). */
    showSidebarQuizParent() {
      const quizId = Number(
        this.suggestedAttachQuizId ||
          this.lessonQuiz?.id ||
          this.selected?.quizId ||
          this.readPersistedQuestionAttachQuiz(
            this.activeQuestion?.id || this.selected?.questionId || 0
          ) ||
          0
      );
      const row = quizId > 0
        ? (this.courseQuizzes || []).find((quiz) => Number(quiz.id) === quizId)
        : null;
      const isShell =
        row?.questionShell === true || this.lessonQuiz?.questionShell === true;

      // Disposable “New Quiz” shell is storage-only — never show as hierarchy parent
      // until the author attaches a real quiz (or opened from a real quiz editor).
      if (isShell && !this.questionHasRealQuizParent()) {
        const preferred =
          Number(this.attach.quizId) ||
          Number(this.suggestedAttachQuizId) ||
          this.readPersistedQuestionAttachQuiz(
            this.activeQuestion?.id || this.selected?.questionId || 0
          ) ||
          0;
        const preferredRow = (this.courseQuizzes || []).find(
          (quiz) => Number(quiz.id) === preferred
        );
        if (!(preferred > 0 && preferredRow && preferredRow.questionShell !== true)) {
          return false;
        }
      }

      // Author opened question from a quiz editor (Add Question → Edit).
      if (this.fromQuizOrigin && quizId > 0 && !isShell) {
        return true;
      }
      if (this.fromLessonOrigin && quizId > 0 && !isShell) {
        return true;
      }
      if (this.questionHasRealQuizParent()) {
        return true;
      }
      if (this.isStandalone && !this.fromQuizOrigin && !this.fromLessonOrigin) return false;
      if (quizId > 0) {
        if (row && !this.isLinkedCourseQuiz(row)) {
          return false;
        }
      }
      return !this.isStandalone || this.fromQuizOrigin || this.fromLessonOrigin;
    },

    goToParentLesson(event) {
      this.followBreadcrumb(event, this.breadcrumbLessonUrl());
    },

    goToParentQuiz(event) {
      if (event) {
        event.preventDefault();
      }
      const crumbHref = this.breadcrumbQuizUrl();
      if (crumbHref) {
        window.location.assign(crumbHref);
        return;
      }
      const lessonId = this.breadcrumbParentLessonId();
      const quizId = Number(this.lessonQuiz?.id || this.selected?.quizId || 0);
      if (quizId <= 0 && lessonId <= 0) return;
      this.rememberQuizLessonAssociation({
        id: quizId,
        lessonId,
        lessonTitle: this.breadcrumbParentLessonTitle() || '',
        linked: this.lessonQuiz?.linked,
        disposableHost: this.lessonQuiz?.disposableHost,
      });

      // Unattached library quiz — SPA open by quiz id (no lesson parent).
      if (lessonId <= 0 && quizId > 0) {
        this.fromQuizOrigin = true;
        this.selectQuizById(quizId);
        return;
      }

      // Course builder: stay in SPA. Standalone / library shells use dedicated URLs.
      if (!this.isCourseBuilderSurface() && (this.isStandalone || this.fromQuizzes || this.fromQuestions)) {
        const href = this.parentQuizEditorUrlFor(lessonId, quizId, {
          originLesson: (this.fromLessonOrigin || this.isStandalone) && lessonId > 0,
        });
        if (href && href !== '#') {
          window.location.assign(href);
        }
        return;
      }

      this.selectQuiz(lessonId, this.selected?.sectionId ?? null, quizId || null);
    },

    goToQuizParentLesson(quiz, event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!quiz) return;
      this.navigateToLesson(Number(quiz.lessonId) || 0, quiz.sectionId ?? null);
    },

    goToQuestionParentLesson(question, event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!question) return;
      this.navigateToLesson(Number(question.lessonId) || 0, question.sectionId ?? null);
    },

    goToQuestionParentQuiz(question, event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      if (!question) return;
      const lessonId = Number(question.lessonId || this.lessonQuiz?.lessonId || 0);
      const quizId = Number(question.quizId || this.lessonQuiz?.id || 0);
      if (quizId <= 0 && lessonId <= 0) return;
      this.rememberQuizLessonAssociation({
        id: quizId,
        lessonId,
        lessonTitle: question.lessonTitle || '',
        linked: question.linked,
        disposableHost: false,
      });

      if (lessonId <= 0 && quizId > 0) {
        this.fromQuizOrigin = true;
        this.selectQuizById(quizId);
        return;
      }

      if (!this.isCourseBuilderSurface() && (this.isStandalone || this.fromQuizzes || this.fromQuestions)) {
        const href = this.parentQuizEditorUrlFor(lessonId, quizId, {
          originLesson: (this.fromLessonOrigin || this.isStandalone) && lessonId > 0,
        });
        if (href && href !== '#') {
          window.location.assign(href);
        }
        return;
      }

      this.selectQuiz(lessonId, question.sectionId ?? null, quizId || null);
    },

    navigateToLesson(lessonId, sectionId = null) {
      const id = Number(lessonId) || this.breadcrumbParentLessonId() || 0;
      if (id <= 0) return;

      // Leaving Quiz/Question library chrome → open the parent lesson in Lesson flow.
      if (
        this.fromQuizzes ||
        this.fromQuestions ||
        this.isQuizzesLibraryFlow() ||
        this.isQuestionsLibraryFlow()
      ) {
        this.fromQuizzes = false;
        this.fromQuestions = false;
        this.fromLessons = true;
        this.fromLessonOrigin = true;
        this.fromBuilderOrigin = false;
      }
      this.openQuizEditor = false;
      this.preferredLessonTab = null;

      // Same Mint lesson shell (standalone or lessons library): SPA switch to lesson UI.
      if (this.isStandalone || this.isLessonsLibraryFlow()) {
        this.selectItem('lesson', id, sectionId || this.resolveSectionIdForLesson(id) || 0);
        this.lessonTab = 'written';
        return;
      }

      // Course builder: refuse empty chrome for lessons missing from the live tree.
      if (this.isCourseBuilderSurface() && Number(this.courseId) > 0 && !this.isCourseTreeLesson(id)) {
        window.MintLMS?.toast?.info?.(
          'That lesson is not in this course. It may be in trash.'
        );
        return;
      }

      // Course builder: stay in SPA.
      this.selectItem('lesson', id, sectionId || this.resolveSectionIdForLesson(id) || 0);
      this.lessonTab = 'written';
    },

    quizParentLessonTitle(quiz) {
      if (!quiz) return '';
      if (quiz.lessonTitle) {
        return String(quiz.lessonTitle).trim();
      }
      const lessonId = Number(quiz.lessonId || 0);
      if (lessonId <= 0) return '';
      for (const section of this.sections) {
        const lesson = (section.lessons || []).find(
          (item) => Number(item.id) === lessonId
        );
        if (lesson?.title) {
          return String(lesson.title).trim();
        }
      }
      if (
        this.isStandalone &&
        lessonId === Number(this.standaloneLessonId) &&
        this.course?.title
      ) {
        return String(this.course.title).trim();
      }
      return '';
    },

    questionParentLessonTitle(question) {
      if (!question) return '';
      if (question.lessonTitle) {
        return String(question.lessonTitle).trim();
      }
      return this.quizParentLessonTitle({
        lessonId: question.lessonId,
        lessonTitle: '',
      });
    },

    questionParentQuizTitle(question) {
      if (!question) return '';
      if (question.quizTitle) {
        return String(question.quizTitle).trim();
      }
      if (this.lessonQuiz?.title && Number(question.quizId || 0) === Number(this.lessonQuiz.id || 0)) {
        return String(this.lessonQuiz.title).trim();
      }
      return 'Quiz';
    },

    breadcrumbLessonLabel() {
      if (!this.selected || this.selected.type !== 'lesson') return '';
      if (this.isStandalone) return 'Lesson';
      let index = 0;
      for (const section of this.sections) {
        for (const lesson of section.lessons) {
          index += 1;
          if (lesson.id === this.selected.id) {
            return `Lesson ${index}`;
          }
        }
      }
      return 'Lesson';
    },

    breadcrumbQuizLabel() {
      // Global rule: show the quiz that currently owns the question (live membership).
      const preferredId =
        this.resolveLiveQuestionQuizParentId() ||
        Number(this.attach.quizId) ||
        Number(this.suggestedAttachQuizId) ||
        this.readPersistedQuestionAttachQuiz(
          this.activeQuestion?.id || this.selected?.questionId || 0
        ) ||
        0;
      if (preferredId > 0) {
        if (
          Number(this.lessonQuiz?.id) === preferredId &&
          this.lessonQuiz?.questionShell !== true &&
          this.lessonQuiz?.title
        ) {
          return this.lessonQuiz.title;
        }
        const fromAttach = (this.attachQuizzes || []).find(
          (quiz) => Number(quiz.id) === preferredId
        );
        if (fromAttach?.questionShell === true) {
          // Disposable host is not a hierarchy label.
        } else if (fromAttach?.title) {
          return fromAttach.title;
        }
        const fromCourse = (this.courseQuizzes || []).find(
          (quiz) => Number(quiz.id) === preferredId
        );
        if (fromCourse?.questionShell === true) {
          // skip shell
        } else if (fromCourse?.title) {
          return fromCourse.title;
        }
      }
      // Shell host after Questions overview create — no quiz name in hierarchy yet.
      if (this.lessonQuiz?.questionShell === true && Number(this.attach.quizId) <= 0) {
        return '';
      }
      if (!this.lessonQuiz?.title) return 'Quiz';
      return this.lessonQuiz.title;
    },

    async addFirstLesson() {
      await this.createCourseLesson();
    },

    /**
     * Create a course lesson.
     * @param {number} sectionId Lesson group id (>0 nests inside that group; 0 = unassociated).
     */
    async createCourseLesson(sectionId = 0) {
      if (this.addingLesson) return;
      this.addingLesson = true;
      const sid = this.resolveTargetLessonGroupId(sectionId);
      try {
        const body = {
          title: 'New Lesson',
          content: '',
          is_preview: false,
          section_id: sid,
        };
        const lesson = await mintApi(`courses/${this.courseId}/lessons`, {
          method: 'POST',
          body: JSON.stringify(body),
        });
        const lessonId = Number(lesson?.id || 0);
        if (!lessonId) {
          throw new Error('Could not create lesson');
        }

        // Prefer server-confirmed section association when present.
        const linkedSid = Number(lesson?.sectionId ?? lesson?.section_id ?? sid) || sid;

        // Remove from any previous bucket (defensive), then place under the target group.
        for (const bucket of this.sections || []) {
          if (!Array.isArray(bucket.lessons)) continue;
          bucket.lessons = bucket.lessons.filter((row) => Number(row.id) !== lessonId);
        }

        let section = this.sections.find((s) => Number(s.id) === linkedSid);
        if (!section) {
          section = { id: linkedSid, title: '', sortOrder: linkedSid > 0 ? 0 : -1, lessons: [] };
          if (linkedSid === 0) {
            this.sections.unshift(section);
          } else {
            this.sections.push(section);
          }
        }
        if (!Array.isArray(section.lessons)) section.lessons = [];
        section.lessons.push({
          ...lesson,
          id: lessonId,
          sectionId: linkedSid,
          status: this.sectionLessonStatus(lesson),
        });
        this.expanded = { ...this.expanded, [linkedSid]: true };
        this.attach.sectionId = linkedSid > 0 ? linkedSid : 0;

        this.selectItem('lesson', lessonId, linkedSid);
        await this.$nextTick();
        this.initSortables();
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create lesson');
      } finally {
        this.addingLesson = false;
        this.addingSection = false;
      }
    },

    
    startEdit(type, id, value) {
      this.editingKey = `${type}-${id}`;
      this.editingValue = value;
      this.$nextTick(() => {
        const input = this.$refs.editInput;
        if (input) input.focus();
      });
    },

    cancelEdit() {
      this.editingKey = '';
      this.editingValue = '';
    },

    async commitEdit(type, id) {
      if (!this.editingKey) return;
      const value = this.editingValue.trim();
      this.cancelEdit();
      if (!value) return;

      if (type === 'section') {
        const section = this.sections.find((s) => s.id === id);
        if (section) {
          section.title = value;
          await this.saveSection(section);
        }
      } else if (type === 'lesson') {
        for (const section of this.sections) {
          const lesson = section.lessons.find((l) => l.id === id);
          if (lesson) {
            lesson.title = value;
            await this.saveLesson(lesson);
            break;
          }
        }
      }
    },

    setSaving() {
      this.saveStatus = 'saving';
    },

    setSaved() {
      this.saveStatus = 'saved';
      setTimeout(() => {
        if (this.saveStatus === 'saved') this.saveStatus = '';
      }, 2000);
    },

    async addSection() {
      if (this.addingSection) return;
      this.addingSection = true;
      try {
        const section = await mintApi(`courses/${this.courseId}/sections`, {
          method: 'POST',
          body: JSON.stringify({ title: 'New Lesson Group' }),
        });
        const sectionId = Number(section?.id || 0);
        if (!sectionId) {
          throw new Error('Could not create lesson group');
        }
        this.sections.push({ ...section, id: sectionId, lessons: [] });
        this.expanded[sectionId] = false;
        // Add section → section editor only (no lesson).
        this.selectItem('section', sectionId);
        this.$nextTick(() => this.initSortables());
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create lesson group');
      } finally {
        this.addingSection = false;
      }
    },

    async addLesson(sectionId) {
      await this.createCourseLesson(this.resolveTargetLessonGroupId(sectionId));
    },

    async saveSection(section, { toast = false } = {}) {
      if (!section) return false;
      if (Number(section.id) <= 0) {
        window.MintLMS.toast.info('Ungrouped lessons have no group title to save');
        return false;
      }
      this.setSaving();
      try {
        await mintApi(`sections/${section.id}`, {
          method: 'PATCH',
          body: JSON.stringify({ title: section.title }),
        });
        this.setSaved();
        if (toast) {
          window.MintLMS.toast.success('Lesson group saved');
        }
        return true;
      } catch (err) {
        this.saveStatus = '';
        window.MintLMS.toast.error(err.message);
        return false;
      }
    },

    async saveLesson(lesson, options = {}) {
      if (!lesson?.id) return false;
      this.setSaving();
      if (this.selectedLesson?.id === lesson.id) {
        this.pullEditorContent();
      }
      try {
        const saved = await mintApi(`lessons/${lesson.id}`, {
          method: 'PATCH',
          body: JSON.stringify({
            title: lesson.title,
            content: this.sanitizeEditorHtml(lesson.content || ''),
            video_url: lesson.videoUrl || '',
            attachment_id: lesson.attachmentId || null,
            // Send 0 (not omit/null-only) so clear survives REST null handling.
            featured_image_id:
              lesson.featuredImageId && Number(lesson.featuredImageId) > 0
                ? Number(lesson.featuredImageId)
                : 0,
            is_preview: !!lesson.isPreview,
            available_after_days: lesson.availableAfterDays || null,
            settings: lesson.settings || this.emptyLessonSettings(),
          }),
        });
        // Keep local slug in sync when the API auto-refreshes placeholder slugs (ADM-02).
        if (saved?.slug) {
          lesson.slug = saved.slug;
          if (this.selectedLesson?.id === lesson.id) {
            this.selectedLesson.slug = saved.slug;
          }
          const sid = Number(lesson.sectionId);
          const section = this.sections.find((s) => Number(s.id) === sid);
          const row = section?.lessons?.find((l) => Number(l.id) === Number(lesson.id));
          if (row) row.slug = saved.slug;
        }
        this.setSaved();
        if (options.toast) {
          window.MintLMS.toast.success('Lesson saved');
        }
        return true;
      } catch (err) {
        this.saveStatus = '';
        window.MintLMS.toast.error(err.message);
        return false;
      }
    },

    trashCopy(kind, itemTitle, item = null) {
      const name = String(itemTitle || '').trim();
      const label =
        name ||
        ({
          section: 'This lesson group',
          lesson: 'This lesson',
          quiz: 'This quiz',
          question: 'This question',
        }[kind] || 'This item');
      let countLabel = '';
      if (kind === 'section') {
        countLabel = this.sectionChildCountLabel(item);
      } else if (kind === 'lesson') {
        countLabel = this.lessonChildCountLabel(item || { id: 0, title: label });
      } else if (kind === 'quiz') {
        countLabel = this.quizChildCountLabel(item || { id: 0, title: label });
      }
      if (kind === 'section') {
        return {
          title: 'Remove lesson group?',
          name: label,
          body: 'will be removed from this course. Its lessons, quizzes, and questions will be moved to trash.',
          note: 'You can restore those items later from Trash.',
          countLabel,
        };
      }
      if (kind === 'lesson') {
        return {
          title: 'Move lesson to trash?',
          name: label,
          body: 'will be moved to trash, including its quizzes and questions.',
          note: 'You can restore it later from the Lessons trash.',
          countLabel,
        };
      }
      if (kind === 'quiz') {
        return {
          title: 'Move quiz to trash?',
          name: label,
          body: 'will be moved to trash, including its questions.',
          note: 'You can restore it later from the Quizzes trash.',
          countLabel,
        };
      }
      return {
        title: 'Move question to trash?',
        name: label,
        body: 'will be moved to trash.',
        note: 'You can restore it later from the Questions trash.',
        countLabel: '',
      };
    },

    /**
     * Confirm copy for Remove / detach — oriented to the current interface.
     * Example (Quiz → Attach to Lesson Remove): "Remove this lesson from Quiz?"
     *
     * @param {string} kind What is being removed: lesson|quiz|question|course|section
     * @param {string} itemTitle Bold name in the dialog body
     * @param {object|null} item Optional row for child-count chips
     * @param {string|null} fromHost Host interface: course|lesson|quiz|question|section
     */
    detachCopy(kind, itemTitle, item = null, fromHost = null) {
      const kindKey = String(kind || '').toLowerCase();
      const hostKey = String(
        fromHost ||
          (this.isCourseBuilderSurface() && Number(this.courseId) > 0
            ? 'course'
            : kindKey === 'quiz'
              ? 'lesson'
              : kindKey === 'question'
                ? 'quiz'
                : kindKey === 'lesson'
                  ? 'section'
                  : 'course')
      ).toLowerCase();

      const kindWord =
        {
          lesson: 'lesson',
          quiz: 'quiz',
          question: 'question',
          course: 'course',
          section: 'lesson group',
        }[kindKey] || 'item';
      const hostLabel =
        {
          course: 'Course',
          lesson: 'Lesson',
          quiz: 'Quiz',
          question: 'Question',
          section: 'Lesson Group',
        }[hostKey] || 'Course';
      const hostLower =
        {
          course: 'course',
          lesson: 'lesson',
          quiz: 'quiz',
          question: 'question',
          section: 'lesson group',
        }[hostKey] || 'course';

      const name = String(itemTitle || '').trim();
      const label =
        name ||
        ({
          lesson: 'This lesson',
          quiz: 'This quiz',
          question: 'This question',
          course: 'This course',
          section: 'This lesson group',
        }[kindKey] || 'This item');

      let countLabel = '';
      if (kindKey === 'lesson') {
        countLabel = this.lessonChildCountLabel(item || { id: 0 });
      } else if (kindKey === 'quiz') {
        countLabel = this.quizChildCountLabel(item || { id: 0 });
      }

      const libraryHint =
        {
          lesson: this.t('removeHintLesson', 'It stays in your Lessons library. You can add it to a course later.'),
          quiz: this.t('removeHintQuiz', 'It stays in your Quizzes library. You can add it to a lesson later.'),
          question: this.t('removeHintQuestion', 'It stays in your Questions library. You can add it to a quiz later.'),
          course: this.t('removeHintCourse', 'The lesson stays in your Lessons library.'),
          section: this.t('removeHintSection', 'It stays in the course. You can attach it to another group later.'),
        }[kindKey] || this.t('removeHintLater', 'You can attach it again later.');

      const note =
        {
          lesson: 'This does not move the lesson to trash.',
          quiz: 'This does not move the quiz to trash.',
          question: 'This does not move the question to trash.',
          course: 'This does not move the lesson or course to trash.',
          section: 'This does not move the lesson to trash.',
        }[kindKey] || 'This does not move anything to trash.';

      return {
        title: `Remove this ${kindWord} from ${hostLabel}?`,
        name: label,
        body: `will be removed from this ${hostLower}. ${libraryHint}`,
        note,
        countLabel,
        confirmLabel: `Remove from ${hostLabel}`,
      };
    },

    confirmDetach({ title, name, body, note, countLabel, confirmLabel }) {
      return new Promise((resolve) => {
        if (this.detachConfirm?._resolver) {
          this.detachConfirm._resolver(false);
        }
        this.detachConfirm = {
          open: true,
          title: title || 'Detach?',
          name: name || '',
          body: body || '',
          note: note || '',
          countLabel: countLabel || '',
          confirmLabel: confirmLabel || 'Detach',
          busy: false,
          _resolver: resolve,
        };
      });
    },

    cancelDetachConfirm() {
      if (this.detachConfirm.busy) return;
      const resolve = this.detachConfirm._resolver;
      this.detachConfirm.open = false;
      this.detachConfirm.busy = false;
      this.detachConfirm._resolver = null;
      if (typeof resolve === 'function') resolve(false);
    },

    acceptDetachConfirm() {
      if (this.detachConfirm.busy) return;
      const resolve = this.detachConfirm._resolver;
      this.detachConfirm.busy = true;
      this.detachConfirm._resolver = null;
      this.detachConfirm.open = false;
      this.detachConfirm.busy = false;
      if (typeof resolve === 'function') resolve(true);
    },

    confirmMoveToTrash({ title, name, body, note, countLabel }) {
      return new Promise((resolve) => {
        if (this.trashConfirm?._resolver) {
          this.trashConfirm._resolver(false);
        }
        this.trashConfirm = {
          open: true,
          title: title || 'Move to trash?',
          name: name || '',
          body: body || '',
          note: note || '',
          countLabel: countLabel || '',
          busy: false,
          tossing: false,
          _resolver: resolve,
        };
      });
    },

    cancelTrashConfirm() {
      if (this.trashConfirm.busy) return;
      const resolve = this.trashConfirm._resolver;
      this.trashConfirm.open = false;
      this.trashConfirm.tossing = false;
      this.trashConfirm.busy = false;
      this.trashConfirm._resolver = null;
      if (typeof resolve === 'function') resolve(false);
    },

    acceptTrashConfirm() {
      if (this.trashConfirm.busy) return;
      const resolve = this.trashConfirm._resolver;
      this.trashConfirm.busy = true;
      this.trashConfirm.tossing = true;
      this.trashConfirm._resolver = null;
      window.setTimeout(() => {
        this.trashConfirm.open = false;
        this.trashConfirm.busy = false;
        this.trashConfirm.tossing = false;
        if (typeof resolve === 'function') resolve(true);
      }, 420);
    },

    async deleteSection(sectionId) {
      const sid = Number(sectionId) || 0;
      const removed = this.sections.find((s) => Number(s.id) === sid);
      if (!(await this.confirmMoveToTrash(this.trashCopy('section', removed?.title, removed)))) return;
      try {
        const lessonIds = new Set(
          (removed?.lessons || []).map((lesson) => Number(lesson.id)).filter((id) => id > 0)
        );
        await mintApi(`sections/${sid}`, { method: 'DELETE' });
        this.sections = this.sections.filter((s) => Number(s.id) !== sid);
        if (lessonIds.size) {
          this.courseQuizzes = (this.courseQuizzes || []).filter(
            (quiz) => !lessonIds.has(Number(quiz.lessonId))
          );
          this.courseQuestions = (this.courseQuestions || []).filter(
            (question) => !lessonIds.has(Number(question.lessonId))
          );
        }
        window.MintLMS.toast.success('Moved to trash');
        this.redirectToTypeOverview('sections');
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      }
    },

    /**
     * Course Overview / tree Remove — detach from course (library keeps the CPT).
     */
    async deleteLesson(lessonId, sectionId) {
      const lid = Number(lessonId) || 0;
      const sid = Number(sectionId);
      const section = this.sections.find((s) => Number(s.id) === sid);
      const lessonFromSection = (section?.lessons || []).find((l) => Number(l.id) === lid);
      const lesson =
        lessonFromSection ||
        (Number(this.selectedLesson?.id) === lid ? this.selectedLesson : null);
      const title = lesson?.title || this.selectedLesson?.title || '';
      if (!this.overviewLessonHasCourse(lesson || { courseId: 0 })) return;
      if (!(await this.confirmDetach(this.detachCopy('lesson', title, lesson, 'course')))) return;
      this.attaching = true;
      try {
        await mintApi(`lessons/${lid}/detach`, { method: 'POST', body: '{}' });
        if (section) {
          section.lessons = (section.lessons || []).filter((l) => Number(l.id) !== lid);
        } else {
          for (const row of this.sections || []) {
            row.lessons = (row.lessons || []).filter((l) => Number(l.id) !== lid);
          }
        }
        this.courseQuizzes = (this.courseQuizzes || []).filter(
          (quiz) => Number(quiz.lessonId) !== lid
        );
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.lessonId) !== lid
        );
        if (Number(this.selectedLesson?.id) === lid) {
          this.selectedLesson = null;
        }
        if (this.selected?.type === 'lesson' && Number(this.selected.id) === lid) {
          this.selected = null;
        }
        window.MintLMS.toast.success(
          'Lesson removed from course. It’s now in your Lessons library.'
        );
        // Stay on Lesson Group editor when removing from that screen.
        if (this.selected?.type === 'section' && Number(this.selected?.id) === sid && sid > 0) {
          this.afterLessonDeleted(sid);
        } else {
          this.redirectToTypeOverview('lessons');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not remove lesson from course.');
      } finally {
        this.attaching = false;
      }
    },

    /** Header “Move to trash” for the active lesson. */
    async trashLesson(lessonId, sectionId) {
      const lid = Number(lessonId) || 0;
      const sid = Number(sectionId);
      const section = this.sections.find((s) => Number(s.id) === sid);
      const lessonFromSection = (section?.lessons || []).find((l) => Number(l.id) === lid);
      const lesson =
        lessonFromSection ||
        (Number(this.selectedLesson?.id) === lid ? this.selectedLesson : null);
      const title = lesson?.title || this.selectedLesson?.title || '';
      if (!(await this.confirmMoveToTrash(this.trashCopy('lesson', title, lesson)))) return;
      try {
        await mintApi(`content/lessons/${lid}/trash`, { method: 'POST' });
        if (section) {
          section.lessons = (section.lessons || []).filter((l) => Number(l.id) !== lid);
        } else {
          for (const row of this.sections || []) {
            row.lessons = (row.lessons || []).filter((l) => Number(l.id) !== lid);
          }
        }
        this.courseQuizzes = (this.courseQuizzes || []).filter(
          (quiz) => Number(quiz.lessonId) !== lid
        );
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.lessonId) !== lid
        );
        window.MintLMS.toast.success('Moved to trash');
        if (this.selected?.type === 'section' && Number(this.selected?.id) === sid && sid > 0) {
          this.afterLessonDeleted(sid);
        } else {
          this.redirectToTypeOverview('lessons');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      }
    },

    /**
     * After deleting the active lesson, stay in a useful editor:
     * parent section (Add lesson) when possible — never jump to blank "Add lesson group"
     * while sections still exist.
     */
    afterLessonDeleted(sectionId) {
      const sid = Number(sectionId);
      if (sid > 0) {
        const parent = this.sections.find((s) => Number(s.id) === sid);
        if (parent) {
          this.selectItem('section', sid);
          return;
        }
      }

      // Ungrouped: prefer another remaining lesson, else any real section.
      if (sid === 0) {
        const ungrouped = this.sections.find((s) => Number(s.id) === 0);
        const nextLesson = (ungrouped?.lessons || [])[0];
        if (nextLesson?.id) {
          this.selectItem('lesson', Number(nextLesson.id), 0);
          return;
        }
      }

      const nextSection = (this.sections || []).find((s) => Number(s.id) > 0);
      if (nextSection) {
        this.selectItem('section', Number(nextSection.id));
        return;
      }

      for (const section of this.sections || []) {
        const lesson = (section.lessons || [])[0];
        if (lesson?.id) {
          this.selectItem('lesson', Number(lesson.id), Number(section.id) || 0);
          return;
        }
      }

      this.selected = null;
    },

    moveSection(index, direction) {
      const newIndex = index + direction;
      if (newIndex < 0 || newIndex >= this.sections.length) return;
      const items = [...this.sections];
      const [item] = items.splice(index, 1);
      items.splice(newIndex, 0, item);
      this.sections = items;
      this.persistSectionOrder();
    },

    moveLesson(sectionId, index, direction) {
      const section = this.sections.find((s) => s.id === sectionId);
      if (!section) return;
      const newIndex = index + direction;
      if (newIndex < 0 || newIndex >= section.lessons.length) return;
      const items = [...section.lessons];
      const [item] = items.splice(index, 1);
      items.splice(newIndex, 0, item);
      section.lessons = items;
      this.persistLessonOrder(sectionId);
    },

    async persistSectionOrder() {
      const ids = this.sections.map((s) => s.id).filter((id) => Number(id) > 0);
      if (ids.length === 0) return;
      try {
        await mintApi(`courses/${this.courseId}/sections/reorder`, {
          method: 'POST',
          body: JSON.stringify({ ids }),
        });
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        await this.loadStructure();
      }
    },

    async persistLessonOrder(sectionId) {
      const sid = Number(sectionId);
      const section = this.sections.find((s) => Number(s.id) === sid);
      if (!section) return;
      const ids = (section.lessons || []).map((l) => l.id).filter((id) => Number(id) > 0);
      if (!ids.length) return;
      try {
        if (sid === 0) {
          await mintApi(`courses/${this.courseId}/lessons/reorder`, {
            method: 'POST',
            body: JSON.stringify({ ids, section_id: 0 }),
          });
        } else {
          await mintApi(`sections/${sid}/lessons/reorder`, {
            method: 'POST',
            body: JSON.stringify({ ids }),
          });
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        await this.loadStructure();
      }
    },

    togglePreview() {
      if (!this.selectedLesson) return;
      this.selectedLesson.isPreview = !this.selectedLesson.isPreview;
      this.saveLesson(this.selectedLesson);
    },

    pickAttachment() {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Choose attachment',
        button: { text: 'Select' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        if (this.selectedLesson) {
          this.selectedLesson.attachmentId = attachment.id;
          this.saveLesson(this.selectedLesson);
        }
      });
      frame.open();
    },

    clearAttachment() {
      if (!this.selectedLesson) return;
      this.selectedLesson.attachmentId = null;
      this.saveLesson(this.selectedLesson);
    },

    pickLessonFeaturedImage() {
      if (!this.selectedLesson || !window.wp?.media) return;

      const frame = window.wp.media({
        title: 'Set featured image',
        button: { text: 'Use this image' },
        multiple: false,
        library: { type: 'image' },
      });

      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.id || !this.selectedLesson) return;

        this.selectedLesson.featuredImageId = attachment.id;
        this.selectedLesson.featuredImageUrl =
          attachment.url || attachment.sizes?.large?.url || attachment.sizes?.full?.url || '';
        this.saveLesson(this.selectedLesson);
      });

      frame.open();
    },

    clearLessonFeaturedImage() {
      if (!this.selectedLesson) return;
      this.selectedLesson.featuredImageId = null;
      this.selectedLesson.featuredImageUrl = '';
      this.saveLesson(this.selectedLesson);
    },

    countDraftLessonsInCourse() {
      let draft = 0;
      for (const section of this.sections || []) {
        for (const lesson of section.lessons || []) {
          if (lesson?.disposableHost) continue;
          const status = String(lesson?.status || 'draft').toLowerCase();
          if (status !== 'published' && status !== 'publish') {
            draft += 1;
          }
        }
      }
      return draft;
    },

    /**
     * Quiz publish gate: empty quizzes may publish.
     * Only answer-type pending on attached questions counts as incomplete.
     * Question text can be finished later — publishing the quiz is not publishing each question's copy.
     */
    countIncompleteQuizQuestions(quiz = this.lessonQuiz) {
      const questions = Array.isArray(quiz?.questions) ? quiz.questions : [];
      if (!questions.length) return { total: 0, incomplete: 0, empty: true };
      let incomplete = 0;
      for (const q of questions) {
        if (q?.settings?.answerTypePending) {
          incomplete += 1;
        }
      }
      return { total: questions.length, incomplete, empty: false };
    },

    quizIncompletePublishMessage(gate) {
      const n = Number(gate?.incomplete) || 0;
      if (n <= 0) return '';
      return n === 1
        ? 'Choose an answer type for the incomplete question before publishing.'
        : `Choose an answer type for ${n} incomplete questions before publishing.`;
    },

    showPublishSkipped(skipped) {
      const rows = Array.isArray(skipped) ? skipped : [];
      this.publishSkipped = rows;
      if (!rows.length) return;
      window.MintLMS.toast.error(
        this.t('skippedPublishItems', 'Some drafts were not published:'),
        8000
      );
      rows.forEach((item) => {
        window.MintLMS.toast.error(`${item.title || item.id}: ${item.reason || ''}`, 8000);
      });
    },

    draftCountValue(kind) {
      return Number(this.draftCounts?.[kind]) || 0;
    },

    hasDraftCounts() {
      return this.draftCountValue('lessons') > 0
        || this.draftCountValue('quizzes') > 0
        || this.draftCountValue('questions') > 0;
    },

    draftCountPhrase(kind, count) {
      const oneKey = kind === 'lessons' ? 'draftLessonOne' : (kind === 'quizzes' ? 'draftQuizOne' : 'draftQuestionOne');
      const manyKey = kind === 'lessons' ? 'draftLessonMany' : (kind === 'quizzes' ? 'draftQuizMany' : 'draftQuestionMany');
      const fallbackOne = kind === 'lessons' ? '1 lesson' : (kind === 'quizzes' ? '1 quiz' : '1 question');
      const fallbackMany = kind === 'lessons' ? `${count} lessons` : (kind === 'quizzes' ? `${count} quizzes` : `${count} questions`);
      if (count === 1) return this.t(oneKey, fallbackOne);
      return this.t(manyKey, fallbackMany).replace('%d', String(count));
    },

    draftPublishCounts() {
      const parts = [];
      const lessons = this.draftCountValue('lessons');
      const quizzes = this.draftCountValue('quizzes');
      const questions = this.draftCountValue('questions');
      if (lessons > 0) parts.push(this.draftCountPhrase('lessons', lessons));
      if (quizzes > 0) parts.push(this.draftCountPhrase('quizzes', quizzes));
      if (questions > 0) parts.push(this.draftCountPhrase('questions', questions));
      if (parts.length === 2) {
        return `${parts[0]} ${this.t('listAnd', 'and')} ${parts[1]}`;
      }
      if (parts.length > 2) {
        return `${parts.slice(0, -1).join(', ')} ${this.t('listAnd', 'and')} ${parts[parts.length - 1]}`;
      }
      return parts[0] || '';
    },

    publishConfirmFocusables() {
      const dialog = document.querySelector('.mint-move-confirm__dialog--publish');
      if (!dialog) return [];
      return Array.from(
        dialog.querySelectorAll('button, input, [href], [tabindex]:not([tabindex="-1"])')
      ).filter((el) => {
        if (el.disabled || el.getAttribute('aria-hidden') === 'true') return false;
        if (el instanceof HTMLInputElement && el.type === 'radio' && !el.checked) return false;
        return el.tabIndex !== -1;
      });
    },

    trapPublishConfirmFocus(event) {
      if (!this.publishConfirm.open || event.key !== 'Tab') return;
      const nodes = this.publishConfirmFocusables();
      if (!nodes.length) return;
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    },

    restorePublishConfirmFocus() {
      const trigger = this.publishConfirmTrigger;
      this.publishConfirmTrigger = null;
      this.$nextTick(() => {
        if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
          trigger.focus();
          return;
        }
        document.querySelector('#mint-lms-root .mint-builder-btn-publish')?.focus();
      });
    },

    cancelPublishConfirm() {
      if (!this.publishConfirm.open) return;
      this.publishConfirm.open = false;
      this.restorePublishConfirmFocus();
    },

    async confirmPublishCourse() {
      const includeDrafts = !!this.publishConfirm.includeDrafts;
      this.publishConfirm.open = false;
      this.restorePublishConfirmFocus();
      await this.runPublishCourse(includeDrafts);
    },

    async publishCourse() {
      if (!this.courseId) return;
      if (this.hasDraftCounts() && this.course?.status !== 'published') {
        this.publishConfirmTrigger = document.activeElement;
        this.publishConfirm.includeDrafts = false;
        this.publishConfirm.counts = this.draftPublishCounts();
        this.publishConfirm.open = true;
        this.$nextTick(() => {
          document.getElementById('mint-publish-option-course-only')?.focus();
        });
        return;
      }
      await this.runPublishCourse(false);
    },

    async runPublishCourse(includeDrafts) {
      this.publishing = true;
      this.publishSkipped = [];
      try {
        const course = await mintApi(`courses/${this.courseId}/publish`, {
          method: 'POST',
          body: JSON.stringify({ include_drafts: !!includeDrafts }),
        });
        this.course.status = course.status;
        this.rememberCoursesTab(course.status);
        this.rememberOriginTab(course.status);
        if (includeDrafts) {
          const published = course.summary?.published || {};
          const lessons = Number(published.lessons) || 0;
          const quizzes = Number(published.quizzes) || 0;
          const questions = Number(published.questions) || 0;
          window.MintLMS.toast.success(
            this.t('publishedDraftsSummary', 'Published %1$d lessons, %2$d quizzes and %3$d questions.')
              .replace('%1$d', String(lessons))
              .replace('%2$d', String(quizzes))
              .replace('%3$d', String(questions))
          );
          this.showPublishSkipped(course.summary?.skipped);
          await this.loadStructure({ keepLoading: true });
        } else {
          window.MintLMS.toast.success('Course is published');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      } finally {
        this.publishing = false;
      }
    },

    statusTabFor(status) {
      if (status === 'published') return 'published';
      if (status === 'archived') return 'archived';
      if (status === 'trashed') return 'trashed';
      return 'draft';
    },

    coursesTabForStatus(status) {
      return this.statusTabFor(status);
    },

    originDashboardKey() {
      if (this.fromQuestions) return 'questions';
      if (this.fromQuizzes) return 'quizzes';
      if (this.fromLessons) return 'lessons';
      return 'courses';
    },

    rememberListTab(kind, status) {
      try {
        sessionStorage.setItem(`mint_lms_${kind}_status`, this.statusTabFor(status));
      } catch {
        // Private mode / blocked storage — URL back-links still work.
      }
    },

    rememberCoursesTab(status) {
      this.rememberListTab('courses', status);
    },

    rememberOriginTab(status = null) {
      const resolved = status || this.course?.status || 'draft';
      this.rememberListTab(this.originDashboardKey(), resolved);
      // Always keep courses tab in sync too (Open builder / settings flows).
      this.rememberListTab('courses', resolved);
    },

    listDashboardUrl(kind) {
      const urls = config.urls || {};
      const map = {
        courses: urls.courses,
        lessons: urls.lessons,
        quizzes: urls.quizzes,
        questions: urls.questions,
      };
      const base = String(map[kind] || '');
      if (!base) return '#';
      const tab = this.statusTabFor(this.course?.status);
      const joiner = base.includes('?') ? '&' : '?';
      return `${base}${joiner}status=${encodeURIComponent(tab)}`;
    },

    coursesDashboardUrl() {
      return this.listDashboardUrl('courses');
    },

    headerPrimaryDisabled() {
      if (this.publishing || this.saveStatus === 'saving' || this.quizSaving) {
        return true;
      }

      if (this.selected?.type === 'lesson') {
        return !this.selectedLesson;
      }

      if (this.selected?.type === 'quiz') {
        return !this.lessonQuiz;
      }

      if (this.selected?.type === 'question') {
        return !this.activeQuestion;
      }

      return this.course.status === 'published';
    },

    headerSaveDisabled() {
      if (this.publishing || this.saveStatus === 'saving' || this.quizSaving) {
        return true;
      }
      if (this.selected?.type === 'lesson') return !this.selectedLesson;
      if (this.selected?.type === 'quiz') return !this.lessonQuiz;
      if (this.selected?.type === 'question') return !this.activeQuestion;
      // Section / course chrome: nothing required beyond loaded course.
      return !this.courseId && !this.isStandalone;
    },

    showEditorRailActions() {
      if (this.lessonSettingsView || this.quizSettingsView) {
        return false;
      }
      if (this.selected?.type === 'section') {
        return !!this.selectedSection?.id;
      }
      if (this.selected?.type === 'lesson') {
        return !!this.selectedLesson?.id;
      }
      if (this.selected?.type === 'quiz') {
        return !!this.lessonQuiz?.id;
      }
      if (this.selected?.type === 'question') {
        return !!this.activeQuestion?.id;
      }
      return false;
    },

    showHeaderDeleteButton() {
      if (this.lessonSettingsView || this.quizSettingsView) {
        return false;
      }
      if (this.selected?.type === 'section') {
        return !!this.selectedSection?.id;
      }
      if (this.selected?.type === 'lesson') {
        return !!this.selectedLesson?.id;
      }
      if (this.selected?.type === 'quiz') {
        return !!this.lessonQuiz?.id;
      }
      if (this.selected?.type === 'question') {
        return !!this.activeQuestion?.id;
      }
      return false;
    },

    headerDeleteLabel() {
      return 'Move to trash';
    },

    headerDeleteAction() {
      if (this.selected?.type === 'section' && this.selectedSection?.id) {
        this.deleteSection(this.selectedSection.id);
        return;
      }
      if (this.selected?.type === 'quiz') {
        this.deleteQuiz();
        return;
      }
      if (this.selected?.type === 'question') {
        this.deleteActiveQuestion();
        return;
      }
      if (this.selected?.type === 'lesson' && this.selectedLesson?.id) {
        this.trashLesson(this.selectedLesson.id, this.selected?.sectionId);
      }
    },

    headerLiveDisabled() {
      if (!this.headerShowsLive() && !this.railShowsPublish()) {
        return true;
      }
      if (this.publishing || this.saveStatus === 'saving' || this.quizSaving) {
        return true;
      }
      if (this.selected?.type === 'lesson') {
        return !this.selectedLesson;
      }
      if (this.selected?.type === 'quiz') {
        return !this.lessonQuiz;
      }
      if (this.selected?.type === 'question') {
        return !this.activeQuestion;
      }
      return false;
    },

    headerShowsLive() {
      // Lesson / Quiz Settings = Save only (no Publish in the settings shell).
      if (this.isLessonSettingsShell() || this.isQuizSettingsShell()) {
        return false;
      }
      if (this.isCourseSettingsShell()) {
        return this.normalizeMintContentStatus(this.course?.status) !== 'published';
      }
      // Standalone / quizzes-library shell: never use the fake course.draft chrome.
      if (this.showQuizShellSwitcher()) {
        if (this.selected?.type === 'question') {
          return this.questionPrimaryIsPublish();
        }
        return this.quizPrimaryIsPublish();
      }
      // Lesson shell top bar = Save only (Publish stays on the item rail when editing).
      if (this.showLessonShellSwitcher()) {
        return false;
      }
      if (this.selected?.type === 'lesson' || this.selected?.type === 'quiz' || this.selected?.type === 'question') {
        return this.contentPrimaryIsPublish();
      }
      // Overview / Hierarchy / no item selected → course Publish only.
      return this.normalizeMintContentStatus(this.course?.status) !== 'published';
    },

    /** Map WP/Mint status strings to Mint UI: published | draft | archived | trashed. */
    normalizeMintContentStatus(status) {
      const raw = String(status || '').toLowerCase();
      if (raw === 'publish' || raw === 'published') return 'published';
      if (raw === 'private' || raw === 'archived') return 'archived';
      if (raw === 'trash' || raw === 'trashed') return 'trashed';
      return 'draft';
    },

    /**
     * Right-rail Publish — per item type only (do not mix lesson/quiz/question/course).
     * Chip shows Draft until this succeeds, then Published.
     */
    railShowsPublish() {
      if (this.lessonSettingsView || this.quizSettingsView) {
        return false;
      }
      if (this.selected?.type === 'question') {
        return (
          !!this.activeQuestion?.id &&
          this.normalizeMintContentStatus(this.activeQuestion?.status) !== 'published'
        );
      }
      if (this.selected?.type === 'quiz') {
        return (
          !!this.lessonQuiz?.id &&
          this.normalizeMintContentStatus(this.lessonQuiz?.status) !== 'published'
        );
      }
      if (this.selected?.type === 'lesson') {
        return (
          !!this.selectedLesson?.id &&
          this.normalizeMintContentStatus(this.selectedLesson?.status) !== 'published'
        );
      }
      return false;
    },

    /**
     * Lesson Publish visibility — only this lesson’s status (not course draft).
     * WP editor Publish → Open in Mint must not keep showing Publish.
     */
    lessonPrimaryIsPublish() {
      return this.normalizeMintContentStatus(this.selectedLesson?.status) !== 'published';
    },

    /** Quiz Publish — quiz post status only. */
    quizPrimaryIsPublish() {
      return this.normalizeMintContentStatus(this.lessonQuiz?.status) !== 'published';
    },

    /** Question Publish — question post status only. */
    questionPrimaryIsPublish() {
      return this.normalizeMintContentStatus(this.activeQuestion?.status) !== 'published';
    },

    contentPrimaryIsPublish() {
      if (this.selected?.type === 'question') {
        return this.questionPrimaryIsPublish();
      }
      if (this.selected?.type === 'quiz') {
        return this.quizPrimaryIsPublish();
      }
      if (this.selected?.type === 'lesson') {
        return this.lessonPrimaryIsPublish();
      }
      return this.normalizeMintContentStatus(this.course?.status) !== 'published';
    },

    async publishContentItem(kind, id) {
      if (!id) return null;
      return mintApi(`content/${kind}/${id}/publish`, { method: 'POST' });
    },

    async headerSaveAction() {
      let saved = false;
      this.syncSettingsViewUrl();

      if (this.isCourseSettingsShell()) {
        window.dispatchEvent(new CustomEvent('mint-save-course'));
        return;
      }

      if (this.lessonSettingsView && this.selectedLesson) {
        saved = (await this.saveLessonSettings()) === true;
      } else if (this.quizSettingsView && this.lessonQuiz) {
        saved = (await this.saveQuiz()) === true;
      } else if (this.selected?.type === 'question' && this.activeQuestion) {
        saved = (await this.saveActiveQuestion()) === true;
        this.syncBuilderSelectionUrl({
          type: 'question',
          lessonId: this.selected?.lessonId,
          quizId: this.selected?.quizId || this.lessonQuiz?.id,
          questionId: this.activeQuestion?.id,
        });
      } else if (this.selected?.type === 'quiz' && this.lessonQuiz) {
        saved = (await this.saveQuiz()) === true;
        this.syncBuilderSelectionUrl({
          type: 'quiz',
          lessonId: this.selected?.lessonId,
          quizId: this.lessonQuiz?.id,
        });
      } else if (this.selected?.type === 'lesson' && this.selectedLesson) {
        saved = (await this.saveLesson(this.selectedLesson, { toast: false })) === true;
        this.syncBuilderSelectionUrl({
          type: 'lesson',
          lessonId: this.selectedLesson.id,
        });
      } else if (this.selected?.type === 'section' && this.selectedSection) {
        saved = (await this.saveSection(this.selectedSection, { toast: false })) === true;
        this.syncBuilderSelectionUrl({
          type: 'section',
          sectionId: Number(this.selectedSection.id) || Number(this.selected?.id) || 0,
        });
      } else {
        window.MintLMS.toast.info('Nothing to save here');
        return;
      }

      if (!saved) {
        return;
      }
      this.syncSettingsViewUrl();
      // Question save already shows “Question saved”.
      if (this.selected?.type === 'question') {
        return;
      }
      mintToastSaved('Changes saved');
    },

    async headerLiveAction() {
      if (!this.headerShowsLive() && !this.railShowsPublish()) return;

      if (this.isCourseSettingsShell()) {
        window.dispatchEvent(new CustomEvent('mint-publish-course'));
        return;
      }

      if (this.selected?.type === 'question' && this.activeQuestion) {
        this.publishing = true;
        try {
          this.pullQuestionEditorContent();
          // Question Publish requires student-facing text — do not show “published” without it.
          if (this.isBlankQuestionPrompt(this.activeQuestion.prompt)) {
            window.MintLMS.toast.info('Write your question');
            this.focusQuestionPrompt();
            return;
          }
          const saved = await this.saveActiveQuestion();
          if (saved !== true) {
            return;
          }
          if (this.activeQuestion?.id) {
            const published = await this.publishContentItem('questions', this.activeQuestion.id);
            if (published?.status) {
              this.activeQuestion.status = this.normalizeMintContentStatus(published.status);
              const row = (this.courseQuestions || []).find(
                (item) => Number(item.id) === Number(this.activeQuestion.id)
              );
              if (row) row.status = this.activeQuestion.status;
              if (Array.isArray(this.lessonQuiz?.questions)) {
                this.lessonQuiz.questions = this.lessonQuiz.questions.map((q) =>
                  Number(q.id) === Number(this.activeQuestion.id)
                    ? { ...q, status: this.activeQuestion.status }
                    : q
                );
              }
            }
          }
          // Question publish only — do not also publish the course.
          window.MintLMS.toast.success('Question is published');
          this.rememberOriginTab('published');
        } catch (err) {
          window.MintLMS.toast.error(err?.message || 'Could not publish question');
        } finally {
          this.publishing = false;
        }
        return;
      }

      if (this.selected?.type === 'quiz' && this.lessonQuiz) {
        this.publishing = true;
        try {
          // Flush answer-type on the open question without requiring full question text.
          const activeId = Number(this.activeQuestion?.id || 0);
          const activeOnQuiz =
            activeId > 0 &&
            (this.lessonQuiz.questions || []).some((q) => Number(q.id) === activeId);
          if (
            activeOnQuiz &&
            this.activeQuestion &&
            !this.activeQuestion.settings?.answerTypePending
          ) {
            this.syncActiveQuestionIntoQuizList();
            await this.saveQuizQuestion(this.activeQuestion);
          }
          if ((await this.saveQuiz()) !== true) return;
          const gate = this.countIncompleteQuizQuestions(this.lessonQuiz);
          // Empty quiz is allowed; only pending answer types on attached questions block publish.
          if (gate.incomplete > 0) {
            window.MintLMS.toast.error(this.quizIncompletePublishMessage(gate));
            return;
          }
          if (this.lessonQuiz?.id) {
            const published = await this.publishContentItem('quizzes', this.lessonQuiz.id);
            if (published?.status) {
              this.lessonQuiz.status = this.normalizeMintContentStatus(published.status);
              const quizRow = (this.courseQuizzes || []).find(
                (item) => Number(item.id) === Number(this.lessonQuiz.id)
              );
              if (quizRow) quizRow.status = this.lessonQuiz.status;
            }
            const skipped = Array.isArray(published?.skipped) ? published.skipped : [];
            const skippedIds = new Set(skipped.map((item) => Number(item.id)));
            // Ready draft questions go live with the quiz. Skipped drafts stay draft.
            if (Array.isArray(this.lessonQuiz.questions)) {
              this.lessonQuiz.questions = this.lessonQuiz.questions.map((q) => ({
                ...q,
                status:
                  skippedIds.has(Number(q.id)) || this.normalizeMintContentStatus(q.status) !== 'draft'
                    ? q.status
                    : 'published',
              }));
            }
            this.showPublishSkipped(skipped);
          }
          // Quiz publish only — do not also publish the course.
          window.MintLMS.toast.success('Quiz is published');
          this.rememberOriginTab('published');
        } catch (err) {
          window.MintLMS.toast.error(err?.message || 'Could not publish quiz');
        } finally {
          this.publishing = false;
        }
        return;
      }

      if (this.selected?.type === 'lesson' && this.selectedLesson) {
        this.publishing = true;
        try {
          await this.saveLesson(this.selectedLesson, { toast: false });
          if (this.selectedLesson?.id) {
            const published = await this.publishContentItem('lessons', this.selectedLesson.id);
            if (published?.status) {
              const nextStatus = this.normalizeMintContentStatus(published.status);
              this.selectedLesson.status = nextStatus;
              // Keep curriculum / sidebar chips in sync.
              (this.sections || []).forEach((section) => {
                (section.lessons || []).forEach((lesson) => {
                  if (Number(lesson.id) === Number(this.selectedLesson.id)) {
                    lesson.status = nextStatus;
                  }
                });
              });
            }
          }
          // Lesson publish only — do not also publish the course.
          window.MintLMS.toast.success('Lesson is published');
          this.rememberOriginTab('published');
        } catch (err) {
          window.MintLMS.toast.error(err?.message || 'Could not publish lesson');
        } finally {
          this.publishing = false;
        }
        return;
      }

      await this.publishCourse();
    },

    async headerPrimaryAction() {
      // Back-compat: prefer Live when shown, otherwise save.
      if (this.headerShowsLive()) {
        await this.headerLiveAction();
        return;
      }
      await this.headerSaveAction();
    },

    async loadLessonQuiz(lessonId, quizId = null) {
      this.quizLoading = true;
      this.lessonQuiz = null;
      const preferredQuizId = Number(quizId) || 0;
      try {
        let quiz = null;
        if (preferredQuizId > 0) {
          quiz = await mintApi(`quizzes/${preferredQuizId}`);
        } else {
          quiz = await mintApi(`lessons/${lessonId}/quiz`);
        }
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.syncCourseQuizSidebarRow();
        this.syncSidebarQuestionsFromLessonQuiz();
      } catch (err) {
        this.lessonQuiz = this.emptyQuizState();
      } finally {
        this.quizLoading = false;
      }
    },

    /**
     * Create another quiz on an existing lesson (supports multiple quizzes per lesson).
     */
    async addQuizToLesson(lessonId, sectionId = null) {
      const id = Number(lessonId) || 0;
      if (id <= 0 || this.addingCourseQuiz) return;
      this.suggestedAttachLessonId = id;
      this.addingCourseQuiz = true;
      try {
        const quiz = await mintApi(`lessons/${id}/quiz`, {
          method: 'POST',
          body: JSON.stringify({ title: 'New Quiz', pass_percent: 80 }),
        });
        const quizId = Number(quiz?.id || 0);
        await this.loadCourseQuizzes();
        const resolvedSectionId = this.resolveSectionIdForLesson(id, sectionId);
        await this.selectQuiz(id, resolvedSectionId || sectionId || 0, quizId || null);
        if (quizId) {
          this.syncCourseQuizTitle();
          window.MintLMS.toast.success('Quiz created');
        }
      } catch (err) {
        window.MintLMS.toast.error(err.message || 'Could not create quiz');
      } finally {
        this.addingCourseQuiz = false;
      }
    },

    /** Keep courseQuestions in sync so quiz sidebar can list Lesson → Quiz → Question. */
    syncSidebarQuestionsFromLessonQuiz() {
      if (!this.lessonQuiz?.id) return;
      const quizId = Number(this.lessonQuiz.id);
      const lessonId =
        Number(this.selected?.lessonId || this.selectedLesson?.id || this.standaloneLessonId || 0) ||
        Number(this.courseQuizzes.find((q) => Number(q.id) === quizId)?.lessonId || 0);
      const lessonTitle =
        this.breadcrumbParentLessonTitle() ||
        this.courseQuizzes.find((q) => Number(q.id) === quizId)?.lessonTitle ||
        '';
      const quizTitle = this.lessonQuiz.title || 'New Quiz';
      const sectionId = this.selected?.sectionId ?? this.courseQuizzes.find((q) => Number(q.id) === quizId)?.sectionId ?? 0;

      const quizMeta = this.courseQuizzes.find((q) => Number(q.id) === quizId);
      const isShell =
        quizMeta?.questionShell === true || this.lessonQuiz?.questionShell === true;
      const linked =
        !isShell &&
        (this.isLinkedCourseQuiz(quizMeta || { lessonId, lessonTitle, linked: false }) ||
          (this.isStandalone &&
            Number(lessonId) === Number(this.standaloneLessonId)));

      const rows = (this.lessonQuiz.questions || [])
        .filter((question) => Number(question?.id || 0) > 0)
        .map((question) => {
          const settings = question.settings && typeof question.settings === 'object' ? question.settings : {};
          const displayTitle = (settings.displayTitle || question.title || '').trim();
          const prompt = String(question.prompt || '').trim();
          return {
            id: Number(question.id),
            title:
              displayTitle ||
              (prompt && prompt !== 'New Question' ? prompt : '') ||
              'New Question',
            prompt: question.prompt || '',
            type: question.type,
            quizId,
            lessonId,
            lessonTitle: linked ? lessonTitle : '',
            quizTitle,
            sectionId: linked ? sectionId : 0,
            linked,
            questionShell: isShell,
            settings,
            updatedAt: question.updatedAt || '',
            createdAt: question.createdAt || '',
          };
        });

      // Replace rows for this quiz; keep other quizzes' questions intact.
      this.courseQuestions = [
        ...this.courseQuestions.filter((item) => Number(item.quizId) !== quizId),
        ...rows,
      ];
    },

    sidebarQuestionsForQuiz(quiz) {
      if (!quiz) return [];
      const quizId = Number(quiz.id || 0);
      if (quizId <= 0) return [];

      if (this.lessonQuiz?.id && Number(this.lessonQuiz.id) === quizId) {
        return (this.lessonQuiz.questions || [])
          .filter((question) => Number(question?.id || 0) > 0)
          .map((question) => {
            const settings = question.settings && typeof question.settings === 'object' ? question.settings : {};
            const displayTitle = (settings.displayTitle || question.title || '').trim();
            const prompt = String(question.prompt || '').trim();
            return {
              id: Number(question.id),
              title:
                displayTitle ||
                (prompt && prompt !== 'New Question' ? prompt : '') ||
                'New Question',
              type: question.type || '',
              lessonId: quiz.lessonId,
              quizId,
              sectionId: quiz.sectionId || null,
              updatedAt: question.updatedAt || '',
              createdAt: question.createdAt || '',
            };
          });
      }

      return (this.courseQuestions || []).filter((item) => Number(item.quizId) === quizId);
    },

    async openSidebarQuestion(question, quiz) {
      if (!question?.id) return;
      const lessonId = Number(
        question.lessonId || quiz?.lessonId || this.standaloneLessonId || 0
      );
      const quizId = Number(question.quizId || quiz?.id || this.lessonQuiz?.id || 0);
      const questionId = Number(question.id);
      if (quizId > 0) {
        this.fromQuizOrigin = true;
        this.suggestedAttachQuizId = quizId;
        this.persistQuestionAttachQuiz(questionId, quizId);
      }
      this.rememberQuestionQuizAssociation({
        ...question,
        quizId,
        lessonId,
      });
      this.expandLesson(lessonId);
      this.expandQuiz(quizId);

      // Same standalone lesson shell (Overview → Edit): stay in SPA so Attach parents survive.
      if (
        this.isStandalone &&
        Number(lessonId) > 0 &&
        Number(lessonId) === Number(this.standaloneLessonId)
      ) {
        await this.selectQuestion(questionId, lessonId, quiz?.sectionId ?? null, quizId || null);
        return;
      }

      // Other standalone / library shells use dedicated URLs.
      if (!this.isCourseBuilderSurface() && (this.isStandalone || this.fromQuizzes || this.fromQuestions)) {
        const href = this.questionEditorUrlFor(lessonId, quizId, questionId);
        if (href && href !== '#') {
          window.location.assign(href);
        }
        return;
      }

      await this.selectQuestion(questionId, lessonId, quiz?.sectionId ?? null, quizId || null);
    },

    sidebarQuizzesForLesson(lesson) {
      const lessonId = Number(lesson?.id || 0);
      if (lessonId <= 0) return [];
      return (this.courseQuizzes || [])
        .filter((quiz) => Number(quiz.lessonId) === lessonId)
        .slice()
        .sort((a, b) => {
          const ao = Number(a.sortOrder);
          const bo = Number(b.sortOrder);
          const aOk = Number.isFinite(ao);
          const bOk = Number.isFinite(bo);
          if (aOk && bOk && ao !== bo) return ao - bo;
          if (aOk && !bOk) return -1;
          if (!aOk && bOk) return 1;
          return Number(a.id) - Number(b.id);
        });
    },

    sidebarHierarchyQuizzes() {
      let quizzes = Array.isArray(this.courseQuizzes) ? [...this.courseQuizzes] : [];
      if (this.fromBuilderOrigin && !this.isStandalone) {
        const lessonId = this.breadcrumbParentLessonId();
        if (lessonId > 0) {
          quizzes = quizzes.filter((quiz) => Number(quiz.lessonId) === lessonId);
        }
      }
      if (quizzes.length) {
        const q = (this.questionSearch || '').trim().toLowerCase();
        if (!q || !this.fromQuestions) return quizzes;
        return quizzes.filter((quiz) => this.sidebarQuestionsForQuizFiltered(quiz).length > 0);
      }

      // Derive quiz groups from question rows when courseQuizzes is empty.
      const map = new Map();
      for (const question of this.courseQuestions || []) {
        const quizId = Number(question.quizId || 0);
        if (quizId <= 0 || map.has(quizId)) continue;
        if (this.fromBuilderOrigin && !this.isStandalone) {
          const lessonId = this.breadcrumbParentLessonId();
          if (lessonId > 0 && Number(question.lessonId) !== lessonId) continue;
        }
        map.set(quizId, {
          id: quizId,
          title: question.quizTitle || 'New Quiz',
          lessonId: question.lessonId,
          lessonTitle: question.lessonTitle || '',
          sectionId: question.sectionId || 0,
        });
      }
      return Array.from(map.values());
    },

    sidebarQuestionsForQuizFiltered(quiz) {
      const rows = this.sidebarQuestionsForQuiz(quiz);
      const q = (this.questionSearch || '').trim().toLowerCase();
      if (!q) return rows;
      return rows.filter((item) => (item.title || '').toLowerCase().includes(q));
    },

    async openSidebarQuiz(quiz, lesson, sectionId = null) {
      if (!quiz) return;
      const lessonId = Number(
        quiz.lessonId || lesson?.id || this.standaloneLessonId || 0
      );
      const quizId = Number(quiz.id || 0);
      if (quizId <= 0 && lessonId <= 0) return;

      // Unattached library quiz — open by quiz id (no lesson parent).
      if (lessonId <= 0 && quizId > 0) {
        this.fromQuizOrigin = true;
        this.fromLessonOrigin = false;
        this.suggestedAttachLessonId = 0;
        this.rememberQuizLessonAssociation({
          ...quiz,
          lessonId: 0,
          linked: false,
          disposableHost: false,
        });
        await this.selectQuizById(quizId);
        return;
      }

      this.markLessonOriginFromAttach();
      this.suggestedAttachLessonId = lessonId;
      if (quizId > 0) {
        this.persistQuizAttachLesson(quizId, lessonId);
      }
      this.rememberQuizLessonAssociation({
        ...quiz,
        lessonId,
        linked: true,
      });
      this.expandLesson(lessonId);

      // Course builder (incl. from=quizzes inside a course): switch in-page.
      if (this.isCourseBuilderSurface()) {
        await this.selectQuiz(lessonId, sectionId, quizId || null);
        return;
      }

      // Same standalone lesson shell (Overview → Edit): stay in SPA so Attach parents survive.
      if (
        this.isStandalone &&
        Number(lessonId) === Number(this.standaloneLessonId)
      ) {
        await this.selectQuiz(lessonId, sectionId, quizId || null);
        return;
      }

      // Other standalone / library shells use dedicated URLs.
      if (quizId > 0) {
        const href = this.parentQuizEditorUrlFor(lessonId, quizId, {
          originBuilder: false,
          originLesson: true,
        });
        if (href && href !== '#') {
          window.location.assign(href);
          return;
        }
      }

      await this.openLessonQuizEditor(lessonId, sectionId);
    },

    emptyQuizSettings() {
      return {
        restrictRetakes: false,
        retriesAllowed: 0,
        retriesApplicableTo: 'all',
        questionCompletion: false,
        timeLimitEnabled: false,
        timeLimitHours: '00',
        timeLimitMinutes: '00',
        timeLimitSeconds: '00',
        quizSavingEnabled: false,
        quizSavingIntervalSeconds: 20,
        releaseSchedule: 'immediately',
        releaseDaysAfterEnrollment: 0,
        releaseMonth: '',
        releaseDay: '',
        releaseYear: '',
        releaseHour: '',
        releaseMinute: '',
        releaseDate: '',
        externalQuiz: false,
        prerequisiteQuizId: 0,
        allowedRegisteredOnly: false,
        certificate: 'none',
        materialsEnabled: false,
        materialsContent: '',
        autostart: false,
        questionDisplay: 'one',
        resultsMode: 'end',
        displayBackButton: false,
        questionOverview: false,
        quizSummary: false,
        skipQuestion: false,
        customOrdering: false,
        sortByCategory: false,
        randomizeOrder: false,
        randomizeMode: 'all',
        randomizeCount: 0,
        customElements: false,
        showPointValue: false,
        showCategory: false,
        showPosition: false,
        showNumbering: false,
        numberAnswers: false,
        randomizeAnswers: false,
        showQuizTitle: true,
        resultMessagesEnabled: false,
        resultMessages: [{ from: 0, message: '', open: true, editorView: 'visual' }],
        restartButton: true,
        customResults: true,
        showAverageScore: false,
        showCategoryScore: false,
        showOverallScore: true,
        showCorrectCount: true,
        showTimeSpent: true,
        customAnswerFeedback: true,
        correctIncorrectMessages: true,
        correctIncorrectMarks: true,
        viewQuestionsButton: true,
      };
    },

    emptyQuizState() {
      return {
        id: null,
        title: 'New Quiz',
        passPercent: 80,
        questions: [],
        featuredImageId: null,
        featuredImageUrl: '',
        settings: this.emptyQuizSettings(),
        status: 'draft',
        questionShell: false,
      };
    },

    normalizeQuiz(quiz) {
      const empty = this.emptyQuizState();
      if (!quiz) return empty;
      const questions = Array.isArray(quiz.questions)
        ? quiz.questions.map((question) => {
            const type = this.normalizeQuestionType(question.type);
            return {
              ...question,
              type,
              status: this.normalizeMintContentStatus(question.status),
              correctAnswers:
                type === 'mcq_multi' || type === 'true_false'
                  ? this.extractCorrectAnswers(question)
                  : Array.isArray(question.correctAnswers)
                    ? question.correctAnswers
                    : [],
              settings: this.normalizeQuestionSettings(
                question.settings,
                Array.isArray(question.options) ? question.options.length : 0
              ),
            };
          })
        : [];
      return {
        ...empty,
        ...quiz,
        title: quiz.title || empty.title,
        passPercent: quiz.passPercent === null || quiz.passPercent === undefined || quiz.passPercent === ''
          ? empty.passPercent
          : Number(quiz.passPercent),
        questions,
        featuredImageId: quiz.featuredImageId || null,
        featuredImageUrl: quiz.featuredImageUrl || '',
        status: this.normalizeMintContentStatus(quiz.status),
        settings: this.mergeQuizSettings(quiz.settings),
        questionShell: quiz.questionShell === true,
      };
    },

    mergeQuizSettings(raw) {
      const empty = this.emptyQuizSettings();
      const incoming = raw && typeof raw === 'object' ? raw : {};
      const merged = { ...empty, ...incoming };
      if (!Array.isArray(merged.resultMessages) || merged.resultMessages.length === 0) {
        merged.resultMessages = [{ from: 0, message: '', open: true, editorView: 'visual' }];
      } else {
        // `open` / `editorView` are UI-only — always expand after load so the editor is visible.
        merged.resultMessages = merged.resultMessages.map((row) => ({
          from: Number(row?.from || 0),
          message: String(row?.message || ''),
          open: true,
          editorView: row?.editorView === 'code' ? 'code' : 'visual',
        }));
      }
      return merged;
    },

    async createQuiz(options = {}) {
      const lessonId = Number(
        this.selectedLesson?.id || this.selected?.lessonId || this.standaloneLessonId || 0
      );
      if (!lessonId) return;
      // Hint Attach-to-Lesson with the lesson this quiz was created under.
      this.suggestedAttachLessonId = lessonId;
      this.quizSaving = true;
      try {
        const quiz = await mintApi(`lessons/${lessonId}/quiz`, {
          method: 'POST',
          body: JSON.stringify({
            title: options.title || 'New Quiz',
            pass_percent: options.passPercent || 80,
          }),
        });
        const normalized = this.normalizeQuiz({
          ...quiz,
          settings: options.keepSettings ? this.lessonQuiz?.settings : this.emptyQuizSettings(),
          featuredImageId: options.keepSettings ? this.lessonQuiz?.featuredImageId : null,
          featuredImageUrl: options.keepSettings ? this.lessonQuiz?.featuredImageUrl : '',
        });

        if (options.stayOnLesson) {
          await this.loadCourseQuizzes();
          const sectionId = this.selected?.sectionId ?? this.resolveSectionIdForLesson(lessonId);
          const onDisposable = this.isDisposableHostLesson(this.selectedLesson);
          this.courseQuizzes = [
            {
              id: normalized.id,
              title: normalized.title || 'New Quiz',
              lessonId,
              lessonTitle: this.selectedLesson?.title || '',
              sectionId: sectionId || 0,
              questionCount: (normalized.questions || []).length,
              // API `linked` = in a course; still a real parent when created from a library lesson.
              linked: Number(this.selectedLesson?.courseId || this.courseId) > 0,
              disposableHost: onDisposable,
            },
            ...(this.courseQuizzes || []).filter((row) => Number(row.id) !== Number(normalized.id)),
          ];
          this.syncBuilderSelectionUrl({ type: 'lesson', lessonId });
          if (!options.silent) {
            window.MintLMS.toast.success('Quiz created');
          }
          return normalized;
        }

        this.lessonQuiz = normalized;
        this.selected = {
          ...(this.selected || {}),
          type: 'quiz',
          id: this.lessonQuiz.id,
          lessonId,
          quizId: this.lessonQuiz.id,
          sectionId: this.selected?.sectionId ?? this.resolveSectionIdForLesson(lessonId),
        };
        await this.loadCourseQuizzes();
        this.syncCourseQuizSidebarRow();
        this.syncBuilderSelectionUrl({
          type: 'quiz',
          lessonId,
          quizId: this.lessonQuiz.id,
        });
        if (!options.silent) {
          window.MintLMS.toast.success('Quiz created');
        }
        return normalized;
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        return null;
      } finally {
        this.quizSaving = false;
      }
    },

    isWholePassPercent(value) {
      if (value === '' || value === null || typeof value === 'undefined') return false;
      const number = Number(value);
      return Number.isInteger(number) && number >= 0 && number <= 100;
    },

    clearPassPercentError() {
      if (this.isWholePassPercent(this.lessonQuiz?.passPercent)) {
        this.passPercentError = '';
      }
    },

    passPercentServerError(err) {
      const params = err?.params;
      if (params && typeof params.pass_percent === 'string' && params.pass_percent !== '') {
        return params.pass_percent;
      }
      const details = err?.details;
      const field = details?.pass_percent;
      if (typeof field === 'string' && field !== '') return field;
      if (field && typeof field.message === 'string' && field.message !== '') return field.message;
      return '';
    },

    async saveQuiz() {
      if (!this.lessonQuiz?.id) {
        await this.createQuiz();
        if (!this.lessonQuiz?.id) return false;
      }
      if (!this.isWholePassPercent(this.lessonQuiz?.passPercent)) {
        const message = this.t('passPercentInvalid', 'Passing score must be a whole number from 0 to 100.');
        this.passPercentError = message;
        if (!this.quizSettingsView) {
          window.MintLMS.toast.error(message);
        }
        return false;
      }
      this.passPercentError = '';
      if (this.quizSettingsView && this.lessonQuiz?.settings?.materialsEnabled) {
        this.pullQuizMaterialsContent();
      }
      if (this.quizSettingsView && Array.isArray(this.lessonQuiz?.settings?.resultMessages)) {
        this.lessonQuiz.settings.resultMessages.forEach((row, index) => {
          if ((row?.editorView || 'visual') === 'visual') this.onResultMessageVisualInput(index);
        });
      }
      this.quizSaving = true;
      this.saveStatus = 'saving';
      try {
        const quiz = await mintApi(`quizzes/${this.lessonQuiz.id}`, {
          method: 'PATCH',
          body: JSON.stringify({
            title: this.lessonQuiz.title,
            pass_percent: this.lessonQuiz.passPercent,
            featured_image_id: this.lessonQuiz.featuredImageId || 0,
            settings: this.lessonQuiz.settings || this.emptyQuizSettings(),
          }),
        });
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.saveStatus = 'saved';
        this.syncCourseQuizTitle();
        this.syncOverviewDatesFromLessonQuiz();
        if (this.fromQuizzes) {
          await this.refreshQuizSidebar();
        }
        if (this.quizSettingsView && this.lessonQuiz?.settings?.materialsEnabled) {
          this.$nextTick(() => this.mountQuizMaterialsEditor(this.lessonQuiz.settings.materialsContent || ''));
        }
        return true;
      } catch (err) {
        this.saveStatus = 'idle';
        const fieldError = this.passPercentServerError(err);
        if (fieldError) {
          this.passPercentError = fieldError;
        } else {
          window.MintLMS.toast.error(err.message);
        }
        return false;
      } finally {
        this.quizSaving = false;
      }
    },

    async deleteQuiz() {
      if (!this.lessonQuiz?.id) return;
      const quizId = Number(this.lessonQuiz.id);
      if (!(await this.confirmMoveToTrash(this.trashCopy('quiz', this.lessonQuiz.title, this.lessonQuiz)))) return;
      try {
        await mintApi(`content/quizzes/${quizId}/trash`, { method: 'POST' });
        this.courseQuizzes = (this.courseQuizzes || []).filter((quiz) => Number(quiz.id) !== quizId);
        this.courseQuestions = (this.courseQuestions || []).filter(
          (question) => Number(question.quizId) !== quizId
        );
        this.lessonQuiz = this.emptyQuizState();
        window.MintLMS.toast.success('Moved to trash');
        this.redirectToTypeOverview('quizzes');
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      }
    },

    pickQuizFeaturedImage() {
      if (!this.lessonQuiz || !window.wp?.media) return;
      const frame = window.wp.media({
        title: 'Set quiz featured image',
        button: { text: 'Use image' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.id || !this.lessonQuiz) return;
        this.lessonQuiz.featuredImageId = attachment.id;
        this.lessonQuiz.featuredImageUrl =
          attachment.sizes?.large?.url || attachment.sizes?.full?.url || attachment.url || '';
      });
      frame.open();
    },

    clearQuizFeaturedImage() {
      if (!this.lessonQuiz) return;
      this.lessonQuiz.featuredImageId = null;
      this.lessonQuiz.featuredImageUrl = '';
    },

    pickQuestionFeaturedImage() {
      if (!this.activeQuestion || !window.wp?.media) return;
      const frame = window.wp.media({
        title: 'Set question featured image',
        button: { text: 'Use image' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.id || !this.activeQuestion) return;
        this.activeQuestion.featuredImageId = attachment.id;
        this.activeQuestion.featuredImageUrl =
          attachment.sizes?.large?.url || attachment.sizes?.full?.url || attachment.url || '';
      });
      frame.open();
    },

    clearQuestionFeaturedImage() {
      if (!this.activeQuestion) return;
      this.activeQuestion.featuredImageId = null;
      this.activeQuestion.featuredImageUrl = '';
    },

    clampTimePart(value) {
      const digits = String(value ?? '').replace(/\D/g, '').slice(0, 2);
      if (digits === '') return '00';
      return digits.padStart(2, '0');
    },

    addQuizQuestion(type = 'mcq', { select = false } = {}) {
      if (!this.lessonQuiz) this.lessonQuiz = this.emptyQuizState();
      const normalizedType = this.normalizeQuestionType(type);
      const lessonId =
        Number(this.selected?.lessonId || this.lessonQuiz.lessonId || this.selectedLesson?.id || 0) ||
        null;
      const sectionId = this.resolveSectionIdForLesson(
        lessonId,
        this.selected?.sectionId ?? null
      );
      const question = {
        _key: Date.now(),
        type: normalizedType,
        title: 'New Question',
        prompt: '',
        options: normalizedType === 'essay' ? [] : (normalizedType === 'true_false' ? ['Option 1'] : ['Option 1', 'Option 2']),
        correctAnswer: normalizedType === 'mcq' ? 'Option 1' : '',
        correctAnswers: normalizedType === 'true_false' ? ['Option 1'] : [],
        featuredImageId: null,
        featuredImageUrl: '',
        settings: this.normalizeQuestionSettings(
          { answerTypePending: false },
          normalizedType === 'essay' ? 0 : (normalizedType === 'true_false' ? 1 : 2)
        ),
        sortOrder: this.lessonQuiz.questions.length,
      };
      this.lessonQuiz.questions.push(question);
      if (select || this.fromQuestions || this.selected?.type === 'question') {
        this.selected = {
          type: 'question',
          id: 0,
          questionId: 0,
          lessonId,
          sectionId: sectionId || 0,
        };
        this.activeQuestion = this.normalizeActiveQuestion(question);
        // Type is already chosen (default MCQ Single Choice) — open the editor.
        this.questionAnswerReady = !question.settings?.answerTypePending;
      }
    },

    addMcqOption(question) {
      if (!question || question.type === 'essay') return;
      if (question.options.length >= 6) return;
      question.options.push(`Option ${question.options.length + 1}`);
      if (!Array.isArray(question.optionMediaIds)) question.optionMediaIds = [];
      if (!Array.isArray(question.optionMediaUrls)) question.optionMediaUrls = [];
      question.optionMediaIds.push(null);
      question.optionMediaUrls.push('');
      if (!question.settings) {
        question.settings = this.normalizeQuestionSettings(null, question.options.length);
      } else {
        if (!Array.isArray(question.settings.allowHtml)) question.settings.allowHtml = [];
        question.settings.allowHtml.push(false);
        if (!Array.isArray(question.settings.tfFlags)) question.settings.tfFlags = [];
        question.settings.tfFlags.push('false');
      }
    },

    removeMcqOption(question, index) {
      const minOptions = question?.type === 'true_false' ? 1 : 2;
      if (!question || question.options.length <= minOptions) return;
      const removed = question.options[index];
      question.options.splice(index, 1);
      if (Array.isArray(question.optionMediaIds)) question.optionMediaIds.splice(index, 1);
      if (Array.isArray(question.optionMediaUrls)) question.optionMediaUrls.splice(index, 1);
      if (question.settings && Array.isArray(question.settings.allowHtml)) {
        question.settings.allowHtml.splice(index, 1);
      }
      if (question.settings && Array.isArray(question.settings.tfFlags)) {
        question.settings.tfFlags.splice(index, 1);
      }
      if ((question.type === 'mcq_multi' || question.type === 'true_false') && Array.isArray(question.correctAnswers)) {
        question.correctAnswers = question.correctAnswers.filter((answer) => answer !== removed);
      } else if (question.correctAnswer === removed) {
        question.correctAnswer = '';
      }
    },

    initAnswerOptionSortable() {
      this.$nextTick(() => {
        const Sortable = window.MintLMS?.Sortable;
        const el = document.getElementById('mint-answer-options-sort');
        if (answerOptionSortable) {
          try {
            answerOptionSortable.destroy();
          } catch {
            /* ignore */
          }
          answerOptionSortable = null;
        }
        if (!Sortable || !el) {
          return;
        }
        answerOptionSortable = Sortable.create(el, {
          handle: '.mint-handle-answer',
          animation: 150,
          draggable: '.mint-qeditor__option-card',
          onEnd: () => {
            this.reorderMcqOptionsFromDom(el);
          },
        });
      });
    },

    reorderMcqOptionsFromDom(container) {
      const question = this.activeQuestion;
      if (!question || !container || !Array.isArray(question.options)) {
        return;
      }
      const order = Array.from(container.querySelectorAll('[data-option-index]'))
        .map((node) => Number(node.getAttribute('data-option-index')))
        .filter((index) => Number.isInteger(index) && index >= 0 && index < question.options.length);
      if (order.length !== question.options.length) {
        return;
      }
      question.options = order.map((index) => question.options[index]);
      if (Array.isArray(question.optionMediaIds)) {
        question.optionMediaIds = order.map((index) => question.optionMediaIds[index] || null);
      }
      if (Array.isArray(question.optionMediaUrls)) {
        question.optionMediaUrls = order.map((index) => question.optionMediaUrls[index] || '');
      }
      if (question.settings && Array.isArray(question.settings.allowHtml)) {
        while (question.settings.allowHtml.length < order.length) {
          question.settings.allowHtml.push(false);
        }
        question.settings.allowHtml = order.map((index) => !!question.settings.allowHtml[index]);
      }
      if (question.settings && Array.isArray(question.settings.tfFlags)) {
        while (question.settings.tfFlags.length < order.length) {
          question.settings.tfFlags.push('false');
        }
        question.settings.tfFlags = order.map((index) => (question.settings.tfFlags[index] === 'true' ? 'true' : 'false'));
      }
      this.syncTfCorrectAnswers(question);
    },

    moveMcqOption(question, index, direction) {
      const target = index + direction;
      if (!question?.options || target < 0 || target >= question.options.length) return;
      const options = question.options;
      const tmp = options[index];
      options[index] = options[target];
      options[target] = tmp;
      if (question.settings && Array.isArray(question.settings.allowHtml)) {
        const allow = question.settings.allowHtml;
        while (allow.length < options.length) allow.push(false);
        const allowTmp = allow[index];
        allow[index] = allow[target];
        allow[target] = allowTmp;
      }
      if (question.settings && Array.isArray(question.settings.tfFlags)) {
        const flags = question.settings.tfFlags;
        while (flags.length < options.length) flags.push('false');
        const flagTmp = flags[index];
        flags[index] = flags[target];
        flags[target] = flagTmp;
      }
      this.syncTfCorrectAnswers(question);
    },

    toggleOptionAllowHtml(index, checked) {
      if (!this.activeQuestion?.settings) return;
      if (!Array.isArray(this.activeQuestion.settings.allowHtml)) {
        this.activeQuestion.settings.allowHtml = [];
      }
      while (this.activeQuestion.settings.allowHtml.length <= index) {
        this.activeQuestion.settings.allowHtml.push(false);
      }
      this.activeQuestion.settings.allowHtml[index] = !!checked;
    },

    wrapQuestionPrompt(before, after = '', saved = null) {
      if (!this.activeQuestion) return;
      if (this.questionEditorView === 'visual') {
        this.focusQuestionVisualEditor();
        const selected = window.getSelection()?.toString() || '';
        try {
          document.execCommand('insertHTML', false, `${before}${selected}${after}`);
        } catch {
          const el = this.questionVisualEditorEl();
          if (el) el.innerHTML = `${el.innerHTML || ''}${before}${selected}${after}`;
        }
        this.onQuestionVisualInput();
        return;
      }
      const textarea = document.getElementById(this.questionEditorId());
      if (!textarea) return;
      const startPos = saved ? saved.start : (textarea.selectionStart ?? 0);
      const endPos = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const value = textarea.value || '';
      const selected = value.slice(startPos, endPos);
      const next = this.sanitizeEditorHtml(`${value.slice(0, startPos)}${before}${selected}${after}${value.slice(endPos)}`);
      textarea.value = next;
      this.activeQuestion.prompt = next;
    },

    applyQuestionFormat(option) {
      this.questionFormatLabel = option.label;
      this.questionFormatMenuOpen = false;
      if (this.questionEditorView !== 'visual') return;
      this.applyVisualBlockFormat(this.questionVisualEditorEl(), option?.value || 'p');
      this.onQuestionVisualInput();
      this.refreshQuestionEditorMarks();
    },

    async insertQuestionLink() {
      const visual = this.questionEditorView === 'visual';
      const editor = this.questionVisualEditorEl();
      const textarea = document.getElementById(this.questionEditorId());
      const link = visual ? mintAnchorFromEditor(editor) : null;
      const savedRange = visual ? (link ? mintSelectAnchor(link) : mintCaptureVisualRange(editor)) : null;
      const savedSel = visual ? null : mintCaptureTextareaSelection(textarea);
      const codeLink = visual ? null : mintFindTextareaLink(textarea?.value || '', savedSel.start, savedSel.end);
      const current = link ? (link.getAttribute('href') || '') : (codeLink ? codeLink.href : '');
      const url = await this.askLinkUrl(current, { allowEmpty: !!link || !!codeLink });
      if (url === null) {
        if (visual) {
          mintRestoreVisualRange(editor, savedRange);
        } else {
          mintRestoreTextareaSelection(textarea, savedSel);
        }
        return;
      }
      if (visual) {
        if ('' === url) {
          mintUnlinkVisual(editor, savedRange);
        } else {
          mintApplyVisualLink(editor, savedRange, url);
        }
        this.onQuestionVisualInput();
        this.refreshQuestionEditorMarks();
        return;
      }
      if (codeLink && textarea) {
        const next = '' === url
          ? mintReplaceTextareaRange(textarea.value || '', codeLink.start, codeLink.end, codeLink.inner)
          : mintReplaceTextareaRange(
            textarea.value || '',
            codeLink.start,
            codeLink.end,
            '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
          );
        const clean = this.sanitizeEditorHtml(next);
        textarea.value = clean;
        if (this.activeQuestion) this.activeQuestion.prompt = clean;
        return;
      }
      mintRestoreTextareaSelection(textarea, savedSel);
      const selected = (textarea?.value || '').slice(savedSel.start, savedSel.end);
      const parts = mintLinkWrapParts(url, selected);
      this.wrapQuestionPrompt(parts.before, parts.after, savedSel);
    },

    insertQuestionCodeTag(tag) {
      if (tag === 'close tags' || tag === 'link' && false) return;
      if (tag === 'link') { this.insertQuestionLink(); return; }
      if (tag === 'img') { this.addMediaToQuestionPrompt(); return; }
      const pairs = {
        b: ['<strong>', '</strong>'],
        i: ['<em>', '</em>'],
        'b-quote': ['<blockquote>', '</blockquote>'],
        del: ['<del>', '</del>'],
        ins: ['<ins>', '</ins>'],
        ul: ['<ul>\n<li>', '</li>\n</ul>'],
        ol: ['<ol>\n<li>', '</li>\n</ol>'],
        li: ['<li>', '</li>'],
        code: ['<code>', '</code>'],
        more: ['<!--more-->', ''],
      };
      const pair = pairs[tag];
      if (pair) this.wrapQuestionPrompt(pair[0], pair[1]);
    },

    addMediaToQuestionPrompt() {
      if (!window.wp?.media || !this.activeQuestion) return;
      const frame = window.wp.media({ title: 'Add media', button: { text: 'Insert' }, multiple: false });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.url || !this.activeQuestion) return;
        let html = '';
        if (attachment.type === 'image') {
          html = `<img src="${attachment.url}" alt="${attachment.alt || attachment.title || ''}" />`;
        } else {
          html = `<a href="${attachment.url}">${attachment.title || attachment.filename || 'Download'}</a>`;
        }
        this.setQuestionEditorView('visual');
        this.$nextTick(() => {
          this.focusQuestionVisualEditor();
          try { document.execCommand('insertHTML', false, html); } catch {
            const el = this.questionVisualEditorEl();
            if (el) el.innerHTML = `${el.innerHTML || ''}${html}`;
          }
          this.onQuestionVisualInput();
        });
      });
      frame.open();
    },

    addMediaToQuestionOption(index) {
      if (!window.wp?.media || !this.activeQuestion) return;
      const frame = window.wp.media({
        title: 'Add image to answer',
        button: { text: 'Use image' },
        multiple: false,
        library: { type: 'image' },
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.id || attachment.type !== 'image' || !this.activeQuestion?.options || this.activeQuestion.options[index] === undefined) {
          window.MintLMS.toast.error('Choose an image');
          return;
        }
        if (!Array.isArray(this.activeQuestion.optionMediaIds)) this.activeQuestion.optionMediaIds = [];
        if (!Array.isArray(this.activeQuestion.optionMediaUrls)) this.activeQuestion.optionMediaUrls = [];
        while (this.activeQuestion.optionMediaIds.length <= index) this.activeQuestion.optionMediaIds.push(null);
        while (this.activeQuestion.optionMediaUrls.length <= index) this.activeQuestion.optionMediaUrls.push('');
        this.activeQuestion.optionMediaIds[index] = Number(attachment.id);
        this.activeQuestion.optionMediaUrls[index] = attachment.sizes?.thumbnail?.url || attachment.url || '';
        if (!Array.isArray(this.activeQuestion.optionMediaAlts)) this.activeQuestion.optionMediaAlts = [];
        if (!Array.isArray(this.activeQuestion.optionMediaTitles)) this.activeQuestion.optionMediaTitles = [];
        this.activeQuestion.optionMediaAlts[index] = String(attachment.alt || '');
        this.activeQuestion.optionMediaTitles[index] = String(attachment.title || '');
        this.syncOptionImageOnly(index);
      });
      frame.open();
    },

    removeQuestionOptionImage(index) {
      if (!this.activeQuestion) return;
      if (!Array.isArray(this.activeQuestion.optionMediaIds)) this.activeQuestion.optionMediaIds = [];
      if (!Array.isArray(this.activeQuestion.optionMediaUrls)) this.activeQuestion.optionMediaUrls = [];
      this.activeQuestion.optionMediaIds[index] = null;
      this.activeQuestion.optionMediaUrls[index] = '';
      if (Array.isArray(this.activeQuestion.optionMediaAlts)) this.activeQuestion.optionMediaAlts[index] = '';
      if (Array.isArray(this.activeQuestion.optionMediaTitles)) this.activeQuestion.optionMediaTitles[index] = '';
      this.syncOptionImageOnly(index);
    },

    chooseQuestionAttachment() {
      if (!window.wp?.media || !this.activeQuestion) return;
      const frame = window.wp.media({
        title: 'Choose file',
        button: { text: 'Use file' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.id || !this.activeQuestion) return;
        this.activeQuestion.settings.attachmentId = attachment.id;
        this.activeQuestion.settings.attachmentName = attachment.filename || attachment.title || 'Attachment';
        this.activeQuestion.settings.attachmentUrl = attachment.url || '';
      });
      frame.open();
    },

    setEssaySubmitMethod(method) {
      if (!this.activeQuestion?.settings) return;
      this.activeQuestion.settings.submitMethod = method === 'Upload' ? 'Upload' : 'Text Box';
      this.essaySubmitOpen = false;
    },

    setEssayGradingMode(mode) {
      if (!this.activeQuestion?.settings) return;
      this.activeQuestion.settings.gradingMode = mode;
      this.essayGradingOpen = false;
    },

    bumpEssayPoints(delta) {
      if (!this.activeQuestion?.settings) return;
      const next = Math.max(0, (Number(this.activeQuestion.settings.points) || 0) + delta);
      this.activeQuestion.settings.points = next;
    },

    async addExtraTfAnswer() {
      if (!this.activeQuestion) return;
      if (!Array.isArray(this.activeQuestion.extraTf)) {
        this.activeQuestion.extraTf = [];
      }
      this.activeQuestion.extraTf.push(this.emptyExtraTfAnswer());
    },

    removeExtraTfAnswer(index) {
      if (!this.activeQuestion || !Array.isArray(this.activeQuestion.extraTf)) return;
      this.activeQuestion.extraTf.splice(index, 1);
    },

    deleteBaseTfAnswer() {
      if (!this.activeQuestion) return;
      const extras = Array.isArray(this.activeQuestion.extraTf) ? this.activeQuestion.extraTf : [];
      if (extras.length > 0) {
        const [next, ...remain] = extras;
        this.activeQuestion.prompt = next.prompt || '';
        this.activeQuestion.correctAnswer = next.correctAnswer || '';
        this.activeQuestion.title = (next.prompt || '').trim() || this.activeQuestion.title;
        this.activeQuestion.extraTf = remain;
        if (this.activeQuestion.settings) {
          this.activeQuestion.settings.attachmentId = next.attachmentId || 0;
          this.activeQuestion.settings.attachmentName = next.attachmentName || '';
          this.activeQuestion.settings.attachmentUrl = next.attachmentUrl || '';
          this.activeQuestion.settings.freePreview = !!next.freePreview;
        }
        this.$nextTick(() => this.syncQuestionEditorFromActive());
        return;
      }
      this.activeQuestion.correctAnswer = '';
      this.activeQuestion.prompt = '';
      this.$nextTick(() => this.syncQuestionEditorFromActive());
    },

    wrapExtraTfPrompt(index, before, after = '', saved = null) {
      const extra = this.activeQuestion?.extraTf?.[index];
      const textarea = document.getElementById(`mint-extra-tf-prompt-${index}`);
      if (!extra || !textarea) return;
      const start = saved ? saved.start : (textarea.selectionStart ?? 0);
      const end = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const value = textarea.value || '';
      const selected = value.slice(start, end);
      const next = `${value.slice(0, start)}${before}${selected}${after}${value.slice(end)}`;
      extra.prompt = next;
      textarea.value = next;
      requestAnimationFrame(() => {
        textarea.focus();
        const cursorStart = start + before.length;
        const cursorEnd = selected ? cursorStart + selected.length : cursorStart;
        textarea.setSelectionRange(cursorStart, cursorEnd);
      });
    },

    async insertExtraTfLink(index) {
      const textarea = document.getElementById(`mint-extra-tf-prompt-${index}`);
      const savedSel = mintCaptureTextareaSelection(textarea);
      const codeLink = mintFindTextareaLink(textarea?.value || '', savedSel.start, savedSel.end);
      const url = await this.askLinkUrl(codeLink ? codeLink.href : '', { allowEmpty: !!codeLink });
      if (url === null) {
        mintRestoreTextareaSelection(textarea, savedSel);
        return;
      }
      if (codeLink && textarea) {
        const next = '' === url
          ? mintReplaceTextareaRange(textarea.value || '', codeLink.start, codeLink.end, codeLink.inner)
          : mintReplaceTextareaRange(
            textarea.value || '',
            codeLink.start,
            codeLink.end,
            '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
          );
        if (this.activeQuestion?.extraTf?.[index]) {
          this.activeQuestion.extraTf[index].prompt = next;
        }
        textarea.value = next;
        mintRestoreTextareaSelection(textarea, { start: codeLink.start, end: codeLink.start });
        return;
      }
      mintRestoreTextareaSelection(textarea, savedSel);
      const selected = textarea
        ? (textarea.value || '').slice(savedSel.start, savedSel.end)
        : '';
      const parts = mintLinkWrapParts(url, selected);
      this.wrapExtraTfPrompt(index, parts.before, parts.after, savedSel);
    },

    addMediaToExtraTfPrompt(index) {
      if (!window.wp?.media || !this.activeQuestion?.extraTf?.[index]) return;
      const frame = window.wp.media({
        title: 'Add media',
        button: { text: 'Insert' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment?.url || !this.activeQuestion?.extraTf?.[index]) return;
        if (attachment.type === 'image') {
          const alt = attachment.alt || attachment.title || '';
          this.wrapExtraTfPrompt(index, `<img src="${attachment.url}" alt="${alt}" />`, '');
        } else {
          const label = attachment.title || attachment.filename || 'Download';
          this.wrapExtraTfPrompt(index, `<a href="${attachment.url}">${label}</a>`, '');
        }
      });
      frame.open();
    },

    chooseExtraTfAttachment(index) {
      if (!window.wp?.media || !this.activeQuestion?.extraTf?.[index]) return;
      const frame = window.wp.media({
        title: 'Choose file',
        button: { text: 'Use file' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        const extra = this.activeQuestion?.extraTf?.[index];
        if (!attachment?.id || !extra) return;
        extra.attachmentId = attachment.id;
        extra.attachmentName = attachment.filename || attachment.title || 'Attachment';
        extra.attachmentUrl = attachment.url || '';
      });
      frame.open();
    },

    async syncExtraTfQuestions() {
      if (!this.activeQuestion || this.activeQuestion.type !== 'true_false' || !this.lessonQuiz?.id) {
        return;
      }
      const extras = Array.isArray(this.activeQuestion.extraTf) ? this.activeQuestion.extraTf : [];
      for (let i = 0; i < extras.length; i += 1) {
        const extra = extras[i];
        const prompt = (extra.prompt || '').trim();
        if (!prompt || (extra.correctAnswer !== 'true' && extra.correctAnswer !== 'false')) {
          continue;
        }
        const payload = {
          type: 'true_false',
          prompt,
          options: ['True', 'False'],
          correct_answer: extra.correctAnswer,
        };
        try {
          let quiz;
          if (extra.id) {
            quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions/${extra.id}`, {
              method: 'PATCH',
              body: JSON.stringify(payload),
            });
          } else {
            quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions`, {
              method: 'POST',
              body: JSON.stringify(payload),
            });
          }
          this.lessonQuiz = this.normalizeQuiz(quiz);
          this.syncOverviewDatesFromLessonQuiz();
          const created = (this.lessonQuiz.questions || []).find(
            (item) =>
              item.type === 'true_false' &&
              (item.id === extra.id || (!extra.id && item.prompt === prompt))
          );
          if (created?.id) {
            extra.id = created.id;
          }
        } catch (err) {
          window.MintLMS.toast.error(err.message || 'Failed to save extra True/False answer');
        }
      }
    },

    async addExtraTrueFalseQuestion() {
      // Kept for compatibility; design adds nested TF answers instead.
      this.addExtraTfAnswer();
    },

    async saveQuizQuestion(question) {
      if (!this.lessonQuiz?.id) {
        await this.createQuiz();
      }
      if (!this.lessonQuiz?.id) return false;

      const type = this.normalizeQuestionType(question.type);
      const prepared = type === 'essay' ? null : this.prepareQuestionOptionsForSave(question);
      if (type !== 'essay' && !prepared) {
        return false;
      }
      const options = prepared ? prepared.options : [];
      const optionMedia = prepared ? prepared.optionMedia : [];
      if ((type === 'mcq' || type === 'mcq_multi') && options.length < 2) {
        window.MintLMS.toast.info('Add at least two answer options');
        return false;
      }
      if (type === 'true_false' && (options.length < 1 || options.length > 6)) {
        window.MintLMS.toast.info('Add between 1 and 6 statements');
        return false;
      }
      let correctAnswer = question.correctAnswer || '';
      if (type === 'mcq_multi') {
        const selected = Array.isArray(question.correctAnswers) ? question.correctAnswers : [];
        correctAnswer = selected.map((answer) => {
          if (prepared.labels.includes(answer)) return answer;
          const index = (question.optionKeys || []).indexOf(answer);
          return index >= 0 ? prepared.labels[index] : answer;
        }).filter((answer) => prepared.labels.includes(answer));
        if (!Array.isArray(correctAnswer) || correctAnswer.length === 0) {
          window.MintLMS.toast.info('Select at least one correct answer');
          return false;
        }
      } else if (type === 'essay') {
        correctAnswer = '';
      } else if (type === 'true_false') {
        this.syncTfCorrectAnswers(question);
        correctAnswer = (Array.isArray(question.correctAnswers) ? question.correctAnswers : []).map((answer) => {
          if (prepared.labels.includes(answer)) return answer;
          const index = (question.optionKeys || []).indexOf(answer);
          return index >= 0 ? prepared.labels[index] : answer;
        });
      } else if (!prepared.labels.includes(String(correctAnswer))) {
        const selected = (question.optionKeys || []).indexOf(String(correctAnswer));
        if (selected < 0 || !prepared.labels[selected]) {
          window.MintLMS.toast.info('Select a correct answer');
          return false;
        }
        correctAnswer = prepared.labels[selected];
      } else if (prepared.labels.includes(String(correctAnswer))) {
        correctAnswer = String(correctAnswer);
      }

      const settings = this.normalizeQuestionSettings(question.settings, (question.options || []).length);
      if (prepared) {
        settings.optionImageOnly = prepared.optionImageOnly;
      }
      settings.displayTitle =
        (question.title || '').trim() || settings.displayTitle || (question.prompt || '').trim();
      if (type === 'true_false') {
        settings.extraTf = this.normalizeExtraTfList(question.extraTf);
      }

      const payload = {
        type,
        // Keep WP post_content empty until the author writes the student-facing question.
        prompt: this.isBlankQuestionPrompt(question.prompt) ? '' : question.prompt,
        options,
        option_media: optionMedia,
        correct_answer: correctAnswer,
        featured_image_id: question.featuredImageId || 0,
        settings,
      };

      this.quizSaving = true;
      try {
        let quiz;
        if (question.id) {
          quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions/${question.id}`, {
            method: 'PATCH',
            body: JSON.stringify(payload),
          });
        } else {
          quiz = await mintApi(`quizzes/${this.lessonQuiz.id}/questions`, {
            method: 'POST',
            body: JSON.stringify(payload),
          });
        }
        this.lessonQuiz = this.normalizeQuiz(quiz);
        this.syncOverviewDatesFromLessonQuiz();
        window.MintLMS.toast.success('Question saved');
        return true;
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        return false;
      } finally {
        this.quizSaving = false;
      }
    },

    async deleteQuizQuestion(question) {
      const questionId = Number(question?.id) || 0;

      if (!questionId) {
        // Unsaved draft — local remove only.
        if (Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter((q) => q !== question);
        }
        return true;
      }

      const title =
        question?.title ||
        question?.displayTitle ||
        (this.courseQuestions || []).find((row) => Number(row.id) === questionId)?.title ||
        this.activeQuestion?.title ||
        '';
      if (!(await this.confirmMoveToTrash(this.trashCopy('question', title)))) return false;

      try {
        await mintApi(`content/questions/${questionId}/trash`, { method: 'POST' });
        if (Array.isArray(this.lessonQuiz?.questions)) {
          this.lessonQuiz.questions = this.lessonQuiz.questions.filter(
            (q) => Number(q.id) !== questionId
          );
        }
        this.courseQuestions = (this.courseQuestions || []).filter(
          (row) => Number(row.id) !== questionId
        );
        return true;
      } catch (err) {
        window.MintLMS.toast.error(err.message);
        return false;
      }
    },
  };
}

function courseEdit(courseId) {
  return {
    ...mintConfirmDialogs({
      dangerDialog: 'mint-edit-danger-dialog',
      dangerCancel: 'mint-edit-danger-cancel',
      linkDialog: 'mint-edit-link-dialog',
      linkInput: 'mint-edit-link-url',
    }),
    ...mintLinkPopover(),
    linkPopoverDomId: document.getElementById('mint-builder-link-dialog') ? 'mint-builder-course-link-popover' : 'mint-edit-link-popover',
    linkPopoverEditors: ['#mint_course_materials_visual'],
    courseId,
    /** wp_localize_script strings — use in templates: t('untitledCourse') */
    t,
    loading: true,
    error: '',
    saving: false,
    saveStatus: '',
    materialsSaving: false,
    materialsSaveStatus: '',
    featuredImageUrl: '',
    lessonCount: 0,
    woocommerceAvailable: false,
    creatingProduct: false,
    wcPrice: '',
    visibilityOpen: false,
    editPanel: 'settings',
    meta: {
      slug: '',
      authorName: '',
      publishedAt: '',
      revisionCount: 0,
    },
    commerce: {
      productId: 0,
      productUrl: '',
      editUrl: '',
      productPrice: '',
      purchaseUrl: '',
    },
    form: {
      title: '',
      description: '',
      featuredImageId: null,
      enrollmentType: 'free',
      status: 'draft',
      progression: 'linear',
      expireAccess: false,
      expireAccessDays: 30,
      prerequisitesEnabled: false,
      prerequisiteCourseIds: [],
      prerequisiteCompare: 'ANY',
      accessStartAt: '',
      accessEndAt: '',
      seatLimit: 0,
    },
    display: {
      materialsEnabled: false,
      materialsContent: '',
      lessonListVisibility: 'everyone',
      paginationEnabled: false,
      lessonsPerPage: 20,
      groupsPerPage: 20,
      completionRedirect: '',
      pointsOnComplete: 0,
    },
    materialsEditorView: 'visual',
    materialsLink: false,
    materialsLinkUrl: '',
    materialsFormatMenuOpen: false,
    materialsFormatLabel: 'Paragraph',
    materialsFormatOptions: [
      { label: 'Paragraph', value: 'p' },
      { label: 'Heading 2', value: 'h2' },
      { label: 'Heading 3', value: 'h3' },
      { label: 'Heading 4', value: 'h4' },
    ],
    materialsCodeTags: ['b', 'i', 'link', 'ul', 'ol', 'li', 'code', 'img'],
    certMenuOpen: false,
    prerequisiteChoices: [],
    /** Sticky settings sidebar: active section id (join|students|display|access|rewards|flow). */
    settingsNavId: 'join',
    settingsNavLock: false,
    _settingsNavObserver: null,
    _settingsNavOnScroll: null,
    options: [
      {
        key: 'emailOnPublish',
        label: 'Email students when I publish',
        on: true,
      },
      {
        key: 'studentComplete',
        label: 'Let students mark lessons complete',
        on: true,
      },
      {
        key: 'certificate',
        label: 'Show a certificate at the end',
        on: false,
      },
    ],

    async init() {
      this.editPanel = 'settings';
      this.bindCourseSettingsHeaderActions();
      this.bindLinkPopover();
      if (!this._materialsLinkBound) {
        this._materialsLinkBound = true;
        document.addEventListener('selectionchange', () => this.refreshMaterialsLinkMark());
      }
      await this.load();
      this.$nextTick(() => this.initSettingsNav());
    },

    refreshMaterialsLinkMark() {
      if (this.materialsEditorView !== 'visual') {
        this.materialsLink = false;
        this.materialsLinkUrl = '';
        return;
      }
      const el = this.materialsVisualEl();
      const anchor = mintAnchorFromEditor(el);
      this.materialsLink = !!anchor;
      this.materialsLinkUrl = anchor ? (anchor.getAttribute('href') || '') : '';
    },

    settingsNavIds() {
      return ['join', 'students', 'display', 'access', 'rewards', 'flow'];
    },

    /** Scrollport for settings: course shell page scroll, else settings host, else window. */
    settingsScrollRoot() {
      const shell = document.querySelector('#mint-lms-root #mint-course-builder.mint-builder-shell');
      if (shell) {
        const overflowY = window.getComputedStyle(shell).overflowY;
        if (
          shell.classList.contains('mint-builder-shell--page-scroll') ||
          overflowY === 'auto' ||
          overflowY === 'scroll'
        ) {
          return shell;
        }
      }
      return document.querySelector('#mint-lms-root .mint-builder-settings-host') || null;
    },

    initSettingsNav() {
      this.teardownSettingsNav();
      const ids = this.settingsNavIds();
      const sections = ids
        .map((id) => document.getElementById(`mint-cs-${id}`))
        .filter(Boolean);
      if (!sections.length) {
        return;
      }

      const root = this.settingsScrollRoot();
      const updateFromScroll = () => {
        if (this.settingsNavLock) {
          return;
        }
        const rootTop = root ? root.getBoundingClientRect().top : 0;
        const marker = rootTop + 96;
        let active = ids[0];
        for (const el of sections) {
          const top = el.getBoundingClientRect().top;
          if (top <= marker) {
            active = el.getAttribute('data-mint-cs-section') || active;
          }
        }
        if (active && active !== this.settingsNavId) {
          this.settingsNavId = active;
        }
      };

      this._settingsNavOnScroll = updateFromScroll;
      if (root) {
        root.addEventListener('scroll', updateFromScroll, { passive: true });
      } else {
        window.addEventListener('scroll', updateFromScroll, { passive: true });
      }
      updateFromScroll();
    },

    teardownSettingsNav() {
      if (this._settingsNavOnScroll) {
        const root = this.settingsScrollRoot();
        if (root) {
          root.removeEventListener('scroll', this._settingsNavOnScroll);
        } else {
          window.removeEventListener('scroll', this._settingsNavOnScroll);
        }
        this._settingsNavOnScroll = null;
      }
      this._settingsNavObserver = null;
    },

    goSettingsSection(id, event) {
      if (event) {
        event.preventDefault();
      }
      const el = document.getElementById(`mint-cs-${id}`);
      if (!el) {
        return;
      }
      this.settingsNavId = id;
      this.settingsNavLock = true;
      const root = this.settingsScrollRoot();
      if (root) {
        const top =
          el.getBoundingClientRect().top -
          root.getBoundingClientRect().top +
          root.scrollTop -
          20;
        root.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
      } else {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      window.setTimeout(() => {
        this.settingsNavLock = false;
      }, 700);
    },

    bindCourseSettingsHeaderActions() {
      if (this._courseHeaderBound) {
        return;
      }
      this._courseHeaderBound = true;
      window.addEventListener('mint-save-course', () => {
        this.save();
      });
      window.addEventListener('mint-publish-course', () => {
        this.publish();
      });
      window.addEventListener('mint-course-settings-shown', () => {
        this.$nextTick(() => this.initSettingsNav());
      });
    },

    setEditPanel(panel) {
      this.editPanel = 'settings';
      this.visibilityOpen = false;
      try {
        const url = new URL(window.location.href);
        url.searchParams.set('panel', 'settings');
        window.history.replaceState({}, '', url.toString());
      } catch {
        // Ignore history failures.
      }
    },

    statusBadgeLabel() {
      const map = { published: 'Published', draft: 'Draft', archived: 'Hidden' };
      return map[this.form.status] || 'Draft';
    },

    courseStatusChipClass() {
      const status = String(this.form?.status || 'draft');
      if (status === 'published') return 'mint-status-chip--published';
      if (status === 'archived') return 'mint-status-chip--archived';
      return 'mint-status-chip--draft';
    },

    statusHint() {
      const map = {
        published: 'Enrolled students can open this course.',
        draft: 'Only you can see this course right now.',
        archived: 'Current students keep access; nobody new can join.',
      };
      return map[this.form.status] || map.draft;
    },

    formatPublishDate() {
      const raw = this.meta.publishedAt || '';
      if (!raw) return '—';
      const d = new Date(raw);
      if (Number.isNaN(d.getTime())) return '—';
      const date = d.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
      const time = d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
      return `${date} • ${time}`;
    },

    applyMeta(course) {
      this.meta = {
        slug: course.slug || '',
        authorName: course.authorName || course.instructor || '',
        publishedAt: course.publishedAt || course.updatedAt || course.createdAt || '',
        revisionCount: Number(course.revisionCount) || 0,
      };
    },

    deleteHint() {
      const n = Number(this.lessonCount) || 0;
      if (n === 1) {
        return "Its 1 lesson goes too. This can't be undone.";
      }
      return `Its ${n} lessons go too. This can't be undone.`;
    },

    applyCommerce(course) {
      this.woocommerceAvailable = !!course.woocommerceAvailable;
      this.commerce = {
        productId: Number(course.productId) || 0,
        productUrl: course.productUrl || '',
        editUrl: course.editUrl || '',
        productPrice: course.productPrice || '',
        purchaseUrl: course.purchaseUrl || '',
      };
      if (course.productPrice) {
        this.wcPrice = String(course.productPrice);
      }
    },

    applyOptions(course) {
      const map = {
        emailOnPublish: course.emailOnPublish !== false,
        studentComplete: course.studentComplete !== false,
        certificate: !!course.certificate,
      };
      this.options = this.options.map((option) => ({
        ...option,
        on: Object.prototype.hasOwnProperty.call(map, option.key) ? map[option.key] : option.on,
      }));
    },

    applyAccessSettings(course) {
      const ids = Array.isArray(course.prerequisiteCourseIds)
        ? course.prerequisiteCourseIds.map((id) => Number(id)).filter((id) => id > 0)
        : [];
      this.form = {
        ...this.form,
        progression: course.progression === 'freeform' ? 'freeform' : 'linear',
        expireAccess: !!course.expireAccess,
        expireAccessDays: Number(course.expireAccessDays) > 0 ? Number(course.expireAccessDays) : 30,
        prerequisitesEnabled: !!course.prerequisitesEnabled,
        prerequisiteCourseIds: ids,
        prerequisiteCompare: course.prerequisiteCompare === 'ALL' ? 'ALL' : 'ANY',
        accessStartAt: course.accessStartAt || '',
        accessEndAt: course.accessEndAt || '',
        seatLimit: Math.max(0, Number(course.seatLimit) || 0),
      };
      this.display = {
        materialsEnabled: !!course.materialsEnabled,
        materialsContent: course.materialsContent || '',
        lessonListVisibility: course.lessonListVisibility === 'enrolled' ? 'enrolled' : 'everyone',
        paginationEnabled: !!course.paginationEnabled,
        lessonsPerPage: Math.max(1, Number(course.lessonsPerPage) || 20),
        groupsPerPage: Math.max(1, Number(course.groupsPerPage) || 20),
        completionRedirect: course.completionRedirect || '',
        pointsOnComplete: Math.max(0, Number(course.pointsOnComplete) || 0),
      };
    },

    certificateLabel() {
      return this.optionOn('certificate')
        ? t('completionCertificate')
        : t('noCertificate');
    },

    setCertificate(on) {
      this.options = this.options.map((option) =>
        option.key === 'certificate' ? { ...option, on: !!on } : option
      );
    },

    toggleStudentComplete() {
      this.options = this.options.map((option) =>
        option.key === 'studentComplete' ? { ...option, on: !option.on } : option
      );
    },

    materialsVisualEl() {
      return document.getElementById('mint_course_materials_visual');
    },

    materialsCodeEl() {
      return document.getElementById('mint_course_materials_code');
    },

    sanitizeMaterialsHtml(html) {
      const raw = String(html || '');
      if (!raw) return '';
      try {
        const doc = new DOMParser().parseFromString(raw, 'text/html');
        doc.querySelectorAll('script,style,iframe,object,embed').forEach((node) => node.remove());
        return (doc.body?.innerHTML || '').trim();
      } catch {
        return raw;
      }
    },

    mountMaterialsEditor(html = '') {
      const clean = this.sanitizeMaterialsHtml(html);
      this.display.materialsContent = clean;
      this.$nextTick(() => {
        const visual = this.materialsVisualEl();
        const code = this.materialsCodeEl();
        if (visual) visual.innerHTML = clean || '';
        if (code) code.value = clean;
      });
    },

    toggleMaterialsEnabled() {
      this.display.materialsEnabled = !this.display.materialsEnabled;
      if (this.display.materialsEnabled) {
        this.$nextTick(() => this.mountMaterialsEditor(this.display.materialsContent || ''));
      }
    },

    pullMaterialsContent() {
      if (this.materialsEditorView === 'visual') {
        const visual = this.materialsVisualEl();
        this.display.materialsContent = this.sanitizeMaterialsHtml(visual?.innerHTML || '');
      } else {
        const code = this.materialsCodeEl();
        this.display.materialsContent = this.sanitizeMaterialsHtml(code?.value || '');
      }
    },

    onMaterialsVisualInput() {
      const visual = this.materialsVisualEl();
      this.display.materialsContent = this.sanitizeMaterialsHtml(visual?.innerHTML || '');
    },

    onMaterialsCodeInput(event) {
      this.display.materialsContent = this.sanitizeMaterialsHtml(event?.target?.value || '');
    },

    setMaterialsEditorView(view) {
      this.pullMaterialsContent();
      this.materialsEditorView = view === 'code' ? 'code' : 'visual';
      this.materialsFormatMenuOpen = false;
      this.$nextTick(() => {
        const clean = this.sanitizeMaterialsHtml(this.display.materialsContent || '');
        const visual = this.materialsVisualEl();
        const code = this.materialsCodeEl();
        if (this.materialsEditorView === 'visual' && visual) visual.innerHTML = clean || '';
        if (code) code.value = clean;
      });
    },

    focusMaterialsVisual() {
      const el = this.materialsVisualEl();
      if (!el) return;
      el.focus();
    },

    runMaterialsCommand(command) {
      if (this.materialsEditorView !== 'visual') return;
      this.focusMaterialsVisual();
      try {
        document.execCommand(command, false, null);
      } catch {
        // Ignore unsupported commands.
      }
      this.onMaterialsVisualInput();
    },

    applyMaterialsFormat(option) {
      this.materialsFormatLabel = option.label;
      this.materialsFormatMenuOpen = false;
      if (this.materialsEditorView !== 'visual') return;
      this.focusMaterialsVisual();
      const tag = option?.value || 'p';
      try {
        document.execCommand('formatBlock', false, `<${tag}>`);
      } catch {
        try {
          document.execCommand('formatBlock', false, tag);
        } catch {
          // Ignore.
        }
      }
      this.onMaterialsVisualInput();
    },

    async insertMaterialsLink() {
      const visual = this.materialsEditorView === 'visual';
      const editor = this.materialsVisualEl();
      const textarea = this.materialsCodeEl();
      const link = visual ? mintAnchorFromEditor(editor) : null;
      const savedRange = visual ? (link ? mintSelectAnchor(link) : mintCaptureVisualRange(editor)) : null;
      const savedSel = visual ? null : mintCaptureTextareaSelection(textarea);
      const codeLink = visual ? null : mintFindTextareaLink(textarea?.value || '', savedSel.start, savedSel.end);
      const current = link ? (link.getAttribute('href') || '') : (codeLink ? codeLink.href : '');
      const url = await this.askLinkUrl(current, { allowEmpty: !!link || !!codeLink });
      if (url === null) {
        if (visual) {
          mintRestoreVisualRange(editor, savedRange);
        } else {
          mintRestoreTextareaSelection(textarea, savedSel);
        }
        return;
      }
      if (visual) {
        if ('' === url) {
          mintUnlinkVisual(editor, savedRange);
        } else {
          mintApplyVisualLink(editor, savedRange, url);
        }
        this.onMaterialsVisualInput();
        this.refreshMaterialsLinkMark();
        return;
      }
      if (codeLink && textarea) {
        const next = '' === url
          ? mintReplaceTextareaRange(textarea.value || '', codeLink.start, codeLink.end, codeLink.inner)
          : mintReplaceTextareaRange(
            textarea.value || '',
            codeLink.start,
            codeLink.end,
            '<a href="' + mintEscapeAttr(url) + '">' + codeLink.inner + '</a>'
          );
        textarea.value = this.sanitizeMaterialsHtml(next);
        this.display.materialsContent = textarea.value;
        return;
      }
      mintRestoreTextareaSelection(textarea, savedSel);
      const selected = (textarea?.value || '').slice(savedSel.start, savedSel.end);
      const parts = mintLinkWrapParts(url, selected);
      this.wrapMaterialsCodeSelection(parts.before, parts.after, savedSel);
    },

    wrapMaterialsCodeSelection(before, after = '', saved = null) {
      const textarea = this.materialsCodeEl();
      if (!textarea) return;
      const start = saved ? saved.start : (textarea.selectionStart ?? 0);
      const end = saved ? saved.end : (textarea.selectionEnd ?? 0);
      const value = textarea.value || '';
      const selected = value.slice(start, end);
      const next = this.sanitizeMaterialsHtml(
        `${value.slice(0, start)}${before}${selected}${after}${value.slice(end)}`
      );
      textarea.value = next;
      this.display.materialsContent = next;
    },

    insertMaterialsCodeTag(tag) {
      if (tag === 'link') {
        this.insertMaterialsLink();
        return;
      }
      if (tag === 'img') {
        this.addMediaToMaterials();
        return;
      }
      const pairs = {
        b: ['<strong>', '</strong>'],
        i: ['<em>', '</em>'],
        ul: ['<ul>\n<li>', '</li>\n</ul>'],
        ol: ['<ol>\n<li>', '</li>\n</ol>'],
        li: ['<li>', '</li>'],
        code: ['<code>', '</code>'],
      };
      const pair = pairs[tag];
      if (pair) this.wrapMaterialsCodeSelection(pair[0], pair[1]);
    },

    addMediaToMaterials() {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Add media',
        button: { text: 'Insert into materials' },
        multiple: false,
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        let html = '';
        if (attachment.type === 'image') {
          html = `<img src="${attachment.url}" alt="${attachment.alt || attachment.title || ''}" />`;
        } else if (attachment.url) {
          html = `<a href="${attachment.url}">${attachment.title || attachment.filename || 'Download'}</a>`;
        }
        if (!html) return;
        this.setMaterialsEditorView('visual');
        this.$nextTick(() => {
          this.focusMaterialsVisual();
          try {
            document.execCommand('insertHTML', false, html);
          } catch {
            const el = this.materialsVisualEl();
            if (el) el.innerHTML = `${el.innerHTML || ''}${html}`;
          }
          this.onMaterialsVisualInput();
        });
      });
      frame.open();
    },

    isPrerequisiteSelected(courseId) {
      const id = Number(courseId);
      return (this.form.prerequisiteCourseIds || []).some((value) => Number(value) === id);
    },

    togglePrerequisite(courseId) {
      const id = Number(courseId);
      if (!id) return;
      const current = (this.form.prerequisiteCourseIds || [])
        .map((value) => Number(value))
        .filter((value) => value > 0);
      const next = current.includes(id)
        ? current.filter((value) => value !== id)
        : [...current, id];
      this.form.prerequisiteCourseIds = next;
    },

    async loadPrerequisiteChoices() {
      try {
        const list = await mintApi('courses?per_page=100');
        const items = Array.isArray(list?.items)
          ? list.items
          : Array.isArray(list?.courses)
            ? list.courses
            : Array.isArray(list)
              ? list
              : [];
        this.prerequisiteChoices = items
          .map((course) => ({
            id: Number(course.id),
            title: course.title || `Course #${course.id}`,
          }))
          .filter((course) => course.id > 0 && course.id !== Number(this.courseId));
      } catch {
        this.prerequisiteChoices = [];
      }
    },

    optionOn(key) {
      const found = this.options.find((o) => o.key === key);
      return found ? !!found.on : false;
    },

    applyFeaturedImage(course) {
      const id = course.featuredImageId ? Number(course.featuredImageId) : null;
      this.form = {
        ...this.form,
        featuredImageId: id && id > 0 ? id : null,
      };
      if (course.featuredImageUrl) {
        this.featuredImageUrl = course.featuredImageUrl;
        return;
      }
      if (this.form.featuredImageId) {
        this.loadFeaturedImage(this.form.featuredImageId);
        return;
      }
      this.featuredImageUrl = '';
    },

    async load() {
      this.loading = true;
      this.error = '';
      try {
        const course = await mintApi(`courses/${this.courseId}`);
        this.form = {
          title: course.title,
          description: course.description || '',
          featuredImageId: course.featuredImageId || null,
          enrollmentType: course.enrollmentType || 'free',
          status: course.status === 'trashed' ? 'draft' : course.status,
          progression: 'linear',
          expireAccess: false,
          expireAccessDays: 30,
          prerequisitesEnabled: false,
          prerequisiteCourseIds: [],
          prerequisiteCompare: 'ANY',
          accessStartAt: '',
          accessEndAt: '',
          seatLimit: 0,
        };
        this.lessonCount = Number(course.lessonCount) || 0;
        this.applyMeta(course);
        this.applyCommerce(course);
        this.applyOptions(course);
        this.applyAccessSettings(course);
        this.applyFeaturedImage(course);
        this.rememberCoursesTab(this.form.status);
        await this.loadPrerequisiteChoices();
        if (this.display.materialsEnabled) {
          this.$nextTick(() => this.mountMaterialsEditor(this.display.materialsContent || ''));
        }
      } catch (err) {
        this.error = err.message;
        window.MintLMS.toast.error(err.message);
      } finally {
        this.loading = false;
      }
    },

    mediaUrl(id) {
      const config = getAdminConfig();
      if (config.mediaBase) {
        return joinRestUrl(config.mediaBase, String(id));
      }
      if (config.restBase) {
        const root = String(config.restBase).replace(/\/mintlms\/v1\/?$/, '');
        return `${root}/wp/v2/media/${id}`;
      }
      return `/wp-json/wp/v2/media/${id}`;
    },

    async loadFeaturedImage(id) {
      try {
        const response = await fetch(this.mediaUrl(id), {
          headers: { 'X-WP-Nonce': getAdminConfig().nonce },
        });
        if (response.ok) {
          const media = await response.json();
          this.featuredImageUrl = media.source_url || media.guid?.rendered || '';
        }
      } catch {
        // Keep existing preview if media REST is unavailable.
      }
    },

    pickImage() {
      if (typeof wp === 'undefined' || !wp.media) {
        window.MintLMS.toast.error('Media library unavailable');
        return;
      }
      const frame = wp.media({
        title: 'Choose featured image',
        button: { text: 'Select' },
        multiple: false,
        library: { type: 'image' },
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        const imageId = Number(attachment.id || attachment.ID || 0);
        if (!imageId) {
          window.MintLMS.toast.error('Could not read media ID');
          return;
        }
        this.form = {
          ...this.form,
          featuredImageId: imageId,
        };
        this.featuredImageUrl = attachment.url || attachment.sizes?.large?.url || '';
      });
      frame.open();
    },

    clearImage() {
      this.form = {
        ...this.form,
        featuredImageId: null,
      };
      this.featuredImageUrl = '';
    },

    async saveMaterials() {
      if (this.materialsSaving || this.saving) {
        return false;
      }
      this.materialsSaving = true;
      this.materialsSaveStatus = 'saving';
      try {
        if (this.display.materialsEnabled) {
          this.pullMaterialsContent();
        }
        const course = await mintApi(`courses/${this.courseId}`, {
          method: 'PATCH',
          body: JSON.stringify({
            materials_enabled: !!this.display.materialsEnabled,
            materials_content: this.display.materialsContent || '',
          }),
        });
        this.display.materialsEnabled = !!course.materialsEnabled;
        this.display.materialsContent = course.materialsContent || '';
        if (this.display.materialsEnabled) {
          this.mountMaterialsEditor(this.display.materialsContent || '');
        }
        this.materialsSaveStatus = 'saved';
        window.setTimeout(() => {
          if (this.materialsSaveStatus === 'saved') {
            this.materialsSaveStatus = '';
          }
        }, 2000);
        return true;
      } catch (err) {
        this.materialsSaveStatus = '';
        window.MintLMS.toast.error(err.message);
        return false;
      } finally {
        this.materialsSaving = false;
      }
    },

    async save(options = {}) {
      const { toastMessage = 'Settings saved', setStatus = null } = options;
      this.saving = true;
      this.saveStatus = 'saving';
      try {
        if (setStatus) {
          this.form.status = setStatus;
        }
        if (this.display.materialsEnabled) {
          this.pullMaterialsContent();
        }
        const imageId = this.form.featuredImageId ? Number(this.form.featuredImageId) : null;
        const course = await mintApi(`courses/${this.courseId}`, {
          method: 'PATCH',
          body: JSON.stringify({
            title: this.form.title,
            description: this.form.description,
            featured_image_id: imageId && imageId > 0 ? imageId : null,
            enrollment_type: this.form.enrollmentType,
            status: this.form.status,
            email_on_publish: this.optionOn('emailOnPublish'),
            student_complete: this.optionOn('studentComplete'),
            certificate: this.optionOn('certificate'),
            progression: this.form.progression === 'freeform' ? 'freeform' : 'linear',
            expire_access: !!this.form.expireAccess,
            expire_access_days: Number(this.form.expireAccessDays) || 30,
            prerequisites_enabled: !!this.form.prerequisitesEnabled,
            prerequisite_course_ids: Array.isArray(this.form.prerequisiteCourseIds)
              ? this.form.prerequisiteCourseIds
              : [],
            prerequisite_compare: this.form.prerequisiteCompare === 'ALL' ? 'ALL' : 'ANY',
            access_start_at: this.form.accessStartAt || '',
            access_end_at: this.form.accessEndAt || '',
            seat_limit: Math.max(0, Number(this.form.seatLimit) || 0),
            materials_enabled: !!this.display.materialsEnabled,
            materials_content: this.display.materialsContent || '',
            lesson_list_visibility:
              this.display.lessonListVisibility === 'enrolled' ? 'enrolled' : 'everyone',
            pagination_enabled: !!this.display.paginationEnabled,
            lessons_per_page: Math.max(1, Number(this.display.lessonsPerPage) || 20),
            groups_per_page: Math.max(1, Number(this.display.groupsPerPage) || 20),
            completion_redirect: this.display.completionRedirect || '',
            points_on_complete: Math.max(0, Number(this.display.pointsOnComplete) || 0),
          }),
        });
        this.form = {
          ...this.form,
          title: course.title,
          description: course.description || '',
          featuredImageId: course.featuredImageId || null,
          enrollmentType: course.enrollmentType || this.form.enrollmentType,
          status: course.status === 'trashed' ? 'draft' : course.status,
        };
        this.applyMeta(course);
        this.applyCommerce(course);
        this.applyOptions(course);
        this.applyAccessSettings(course);
        this.applyFeaturedImage(course);
        this.rememberCoursesTab(this.form.status);
        this.saveStatus = 'saved';
        window.MintLMS.toast.success(toastMessage);
        setTimeout(() => {
          if (this.saveStatus === 'saved') this.saveStatus = '';
        }, 2000);
        return true;
      } catch (err) {
        this.saveStatus = '';
        window.MintLMS.toast.error(err.message);
        return false;
      } finally {
        this.saving = false;
      }
    },

    async publish() {
      if (this.form.status === 'published') {
        window.MintLMS.toast.info('Course is already published');
        return;
      }
      const saved = await this.save({
        setStatus: 'published',
        toastMessage: 'Course is published',
      });
      if (!saved) return;
      try {
        const course = await mintApi(`courses/${this.courseId}/publish`, { method: 'POST' });
        this.form.status = course.status === 'trashed' ? 'draft' : course.status;
        this.rememberCoursesTab(this.form.status);
      } catch (err) {
        // Settings already saved as published; surface publish endpoint errors only.
        if (this.form.status !== 'published') {
          window.MintLMS.toast.error(err.message);
        }
      }
    },

    coursesTabForStatus(status) {
      if (status === 'published') return 'published';
      if (status === 'archived') return 'archived';
      if (status === 'trashed') return 'trashed';
      return 'draft';
    },

    rememberCoursesTab(status) {
      try {
        sessionStorage.setItem('mint_lms_courses_status', this.coursesTabForStatus(status));
      } catch {
        // Private mode / blocked storage — URL back-links still work.
      }
    },

    coursesDashboardUrl() {
      const base = String(getAdminConfig().urls?.courses || '');
      const tab = this.coursesTabForStatus(this.form?.status);
      const joiner = base.includes('?') ? '&' : '?';
      return `${base}${joiner}status=${encodeURIComponent(tab)}`;
    },

    async createWooProduct() {
      if (!this.wcPrice) {
        window.MintLMS.toast.error('Enter a price');
        return;
      }
      this.creatingProduct = true;
      try {
        // Persist paid enrollment before (or with) product create.
        if (this.form.enrollmentType !== 'paid') {
          this.form.enrollmentType = 'paid';
          await mintApi(`courses/${this.courseId}`, {
            method: 'PATCH',
            body: JSON.stringify({ enrollment_type: 'paid' }),
          });
        }
        const result = await mintApi(`courses/${this.courseId}/woocommerce-product`, {
          method: 'POST',
          body: JSON.stringify({ price: this.wcPrice }),
        });
        this.form.enrollmentType = 'paid';
        this.applyCommerce(result);
        window.MintLMS.toast.success(
          result.productId ? 'WooCommerce product linked' : 'Product created'
        );
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      } finally {
        this.creatingProduct = false;
      }
    },

    async deleteCourse() {
      const courseTitle =
        String(this.course?.title || this.form?.title || '').trim() ||
        this.t('untitledCourse', 'Untitled course');
      if (
        !(await this.confirmDanger({
          title: this.t('deleteCourseTitle', 'Delete course permanently?'),
          body: fillI18n(
            this.t(
              'deleteCourseBody',
              '%s and its lessons, quizzes, questions, student enrollments and progress will be deleted. This cannot be undone.'
            ),
            courseTitle
          ),
          confirmLabel: this.t('deleteCourseAction', 'Delete permanently'),
        }))
      ) {
        return;
      }
      try {
        await mintApi(`courses/${this.courseId}`, { method: 'DELETE' });
        window.location.href = this.coursesDashboardUrl();
      } catch (err) {
        window.MintLMS.toast.error(err.message);
      }
    },
  };
}

export { courseBuilder, courseEdit, debounce };
