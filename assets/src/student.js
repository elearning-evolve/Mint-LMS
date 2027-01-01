import Alpine from 'alpinejs';
import { joinRestUrl } from './api.js';

document.addEventListener('alpine:init', () => {
  Alpine.data('mintCourseOverview', (config = {}) => ({
    sections: Array.isArray(config.sections) ? config.sections : [],
    lessonUrls: config.lessonUrls || {},
    continueUrl: config.continueUrl || '#',
    startTip:
      config.startTip ||
      'Click <b>Start course</b> to open this lesson and attempt its quiz.',
    lockedTip: config.lockedTip || 'Complete the previous lesson first.',
    // Per-node expand state — section / lesson / quiz each toggle independently.
    open: {},
    tipVisible: false,
    tipHtml: '',

    isOpen(key) {
      return !!this.open[key];
    },

    toggle(key) {
      // Immutable update so Alpine always re-renders this one node only.
      this.open = { ...this.open, [key]: !this.open[key] };
    },

    showStartTip() {
      this.tipHtml = this.startTip;
      this.tipVisible = true;
    },

    showLockedTip() {
      this.tipHtml = this.lockedTip;
      this.tipVisible = true;
    },

    lessonUrl(lesson) {
      if (!lesson?.accessible) {
        return '#';
      }
      return this.lessonUrls[lesson.id] || this.continueUrl || '#';
    },
  }));

  Alpine.data('mintCoursePlayer', (config) => ({
    courseId: config.courseId,
    lessonId: config.lessonId,
    progressPct: config.progressPct,
    isComplete: config.isComplete,
    completedIds: [...(config.completedIds || [])].map(Number),
    orderedLessonIds: [...(config.orderedLessonIds || [])].map(Number),
    isEnrolled: config.isEnrolled,
    studentPreview: !!config.studentPreview,
    draftPreview: !!config.draftPreview,
    quizRequired: config.quizRequired || false,
    hasPassedQuiz: config.hasPassedQuiz || false,
    hasQuizResult: config.hasQuizResult || false,
    /** Content-first: quiz UI opens after Start Quiz (or mint_focus=quiz / mint_quiz). */
    quizPhase: !!config.quizPhase,
    videoProgression: !!config.videoProgression,
    videoWatched: !config.videoProgression,
    watchNonce: config.watchNonce || null,
    autoComplete: !!config.autoComplete,
    nextLessonUrl: config.nextLessonUrl || '',
    completeUrl: config.completeUrl || '',
    railCollapsed: !!config.railCollapsed,
    openSectionId: config.openSectionId === null || config.openSectionId === undefined
      ? -1
      : Number(config.openSectionId),
    sidebarOpen: false,
    marking: false,
    error: '',

    lessonUnlocked(lessonId) {
      const index = this.orderedLessonIds.indexOf(Number(lessonId));
      if (index <= 0) {
        return 0 === index;
      }
      for (let i = 0; i < index; i += 1) {
        if (!this.completedIds.includes(this.orderedLessonIds[i])) {
          return false;
        }
      }
      return true;
    },

    startQuiz() {
      this.quizPhase = true;
      this.error = '';
      this.$nextTick(() => {
        window.dispatchEvent(new CustomEvent('mint-lms-quiz-start'));
        const el = this.$refs.quizPanel || document.getElementById('mint-player-quiz');
        if (el && typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    },

    showStartQuizCta() {
      return this.quizRequired && !this.hasPassedQuiz && !this.hasQuizResult && !this.quizPhase && !this.isComplete;
    },

    showMarkCompleteCta() {
      if (this.isComplete) {
        return false;
      }
      if (this.quizRequired && !this.hasPassedQuiz) {
        return false;
      }
      if (this.showStartQuizCta()) {
        return false;
      }
      return true;
    },

    showNextLessonCta() {
      // Quiz panel owns continue while open (attempt or already-passed).
      if (this.quizPhase || (this.quizRequired && (this.hasPassedQuiz || this.hasQuizResult))) {
        return false;
      }
      return this.isComplete && !!this.nextLessonUrl;
    },

    showFinishCourseCta() {
      if (this.quizPhase || (this.quizRequired && (this.hasPassedQuiz || this.hasQuizResult))) {
        return false;
      }
      return this.isComplete && !this.nextLessonUrl;
    },

    hasNextLesson() {
      return !!this.nextLessonUrl;
    },

    passContinueLabel() {
      const i18n = mintLmsStudent?.i18n || {};
      if (this.hasNextLesson()) {
        return i18n.continue || 'Continue';
      }
      return i18n.finishCourse || 'Finish course';
    },

    goNextLesson() {
      if (this.nextLessonUrl) {
        window.location.href = this.nextLessonUrl;
        return;
      }
      this.goToCourseComplete();
    },

    goToCourseComplete() {
      if (this.completeUrl) {
        window.location.href = this.completeUrl;
        return;
      }
      window.location.reload();
    },

    init() {
      if (this.quizPhase) {
        this.$nextTick(() => {
          const el = this.$refs.quizPanel || document.getElementById('mint-player-quiz');
          if (el && typeof el.scrollIntoView === 'function') {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        });
      }
      if (this.autoComplete && this.isEnrolled && !this.isComplete) {
        this.tryAutoComplete();
      }
    },

    async onVideoEnded() {
      this.videoWatched = true;
      if (!this.isEnrolled || this.studentPreview || this.isComplete || !this.watchNonce) {
        return;
      }
      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `lessons/${this.lessonId}/video-watched`),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body: JSON.stringify({
              course_id: this.courseId,
              watch_nonce: this.watchNonce,
              mint_draft_preview: this.draftPreview ? 1 : 0,
            }),
          }
        );
        const payload = await response.json();
        if (!response.ok || payload.success === false) {
          return;
        }
        this.applyCompletionPayload(payload);
      } catch {
        /* soft fail — mark-complete still gated client-side */
      }
    },

    async tryAutoComplete() {
      if (!this.isEnrolled || this.isComplete || this.marking) {
        return;
      }
      if (this.videoProgression && !this.videoWatched) {
        return;
      }
      if (this.quizRequired && !this.hasPassedQuiz) {
        return;
      }
      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `lessons/${this.lessonId}/auto-complete`),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body: JSON.stringify({
              course_id: this.courseId,
              mint_draft_preview: this.draftPreview ? 1 : 0,
            }),
          }
        );
        const payload = await response.json();
        if (!response.ok || payload.success === false) {
          return;
        }
        this.applyCompletionPayload(payload);
      } catch {
        /* ignore */
      }
    },

    applyCompletionPayload(payload) {
      if (payload?.data?.was_newly_completed) {
        this.isComplete = true;
        if (!this.completedIds.includes(this.lessonId)) {
          this.completedIds.push(this.lessonId);
        }
      }
      if (typeof payload?.data?.progress === 'number') {
        this.progressPct = payload.data.progress;
      }
      if (payload?.data?.course_just_completed) {
        this.goToCourseComplete();
      }
    },

    async markComplete() {
      if (this.studentPreview) {
        this.error = mintLmsStudent.i18n.studentPreviewNotSaved || 'Student preview does not save progress.';
        return;
      }

      if (!this.isEnrolled || this.isComplete || this.marking) {
        return;
      }

      if (this.quizRequired && !this.hasPassedQuiz) {
        this.error = mintLmsStudent.i18n.quizRequired;
        return;
      }

      if (this.videoProgression && !this.videoWatched) {
        this.error = mintLmsStudent.i18n.watchVideo || 'Watch the lesson video first.';
        return;
      }

      this.marking = true;
      this.error = '';

      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `lessons/${this.lessonId}/complete`),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body: JSON.stringify({
              course_id: this.courseId,
              mint_draft_preview: this.draftPreview ? 1 : 0,
            }),
          }
        );

        const payload = await response.json();

        if (!response.ok || payload.success === false) {
          throw new Error(payload?.error?.message || mintLmsStudent.i18n.completeError);
        }

        this.isComplete = true;

        if (!this.completedIds.includes(this.lessonId)) {
          this.completedIds.push(this.lessonId);
        }

        if (typeof payload.data?.progress === 'number') {
          this.progressPct = payload.data.progress;
        }

        if (payload.data?.course_just_completed || !this.nextLessonUrl) {
          this.goToCourseComplete();
          return;
        }

        window.location.href = this.nextLessonUrl;
      } catch (err) {
        this.error = err.message || mintLmsStudent.i18n.completeError;
      } finally {
        this.marking = false;
      }
    },
  }));

  Alpine.data('mintQuizPreview', (config) => ({
    started: !!config.startOnQuestion,
    headerKicker: config.quizKicker || 'Quiz',
    headerTitle: config.quizTitle || '',
    headerBadge: config.quizMeta || '',
    headerCrumb: config.initialCrumb || config.quizTitle || '',
    quizTitle: config.quizTitle || '',
    quizMeta: config.quizMeta || '',
    quizKicker: config.quizKicker || 'Quiz',
    questionKicker: config.questionKicker || 'Question',
    pathMode: config.pathMode || 'course',
    firstQuestionTitle: config.firstQuestionTitle || '',

    startQuiz() {
      this.started = true;
      // standalone_lesson / course: progress crumb is server-rendered (Lesson › Quiz).
      if (this.pathMode === 'standalone_quiz') {
        this.headerCrumb = this.firstQuestionTitle || this.quizTitle;
        this.headerKicker = this.questionKicker;
        if (this.firstQuestionTitle) {
          this.headerTitle = this.firstQuestionTitle;
        }
      }
    },

    onQuizProgress(detail) {
      if (!detail) {
        return;
      }
      if (detail.submitted) {
        this.headerKicker = detail.kicker || this.questionKicker;
        this.headerTitle = detail.title || this.quizTitle;
        this.headerBadge = detail.badge || this.quizMeta;
        if (this.pathMode === 'standalone_quiz' && detail.title) {
          this.headerCrumb = detail.title;
        }
        return;
      }
      this.headerKicker = this.quizKicker;
      this.headerTitle = this.quizTitle;
      this.headerBadge = this.quizMeta;
      if (this.pathMode === 'standalone_quiz') {
        // Standalone quiz: Question name while taking; Quiz name on overview.
        if (this.started && detail.title && detail.kicker === this.questionKicker) {
          this.headerCrumb = detail.title;
          this.headerKicker = this.questionKicker;
          this.headerTitle = detail.title;
        } else {
          this.headerCrumb = this.quizTitle;
        }
      }
      // course / standalone_lesson: Lesson › Quiz crumb stays in PHP markup.
    },
  }));

  Alpine.data('mintStudentDashboard', (weeks = {}) => ({
    week: 'thisWeek',
    weeks: weeks && typeof weeks === 'object' ? weeks : {},

    get active() {
      return this.weeks[this.week] || this.weeks.thisWeek || { days: [], total: 0, best: null };
    },

    get maxCount() {
      const counts = (this.active.days || []).map((d) => Number(d.count) || 0);
      const peak = Math.max(0, ...counts, 1);
      return Math.max(4, peak);
    },

    get scaleTicks() {
      const max = this.maxCount;
      const unit = 180 / max;
      const ticks = [];
      for (let v = max; v >= 0; v -= 1) {
        ticks.push({ label: String(v), y: 20 + (max - v) * unit + 5 });
      }
      return ticks.filter((_, i) => i === 0 || i === ticks.length - 1 || ticks.length <= 6 || i % Math.ceil(ticks.length / 5) === 0);
    },

    get bars() {
      const days = Array.isArray(this.active.days) ? this.active.days : [];
      const max = this.maxCount;
      const unit = 180 / max;
      const xs = [54, 142, 230, 318, 406, 494, 582];
      return days.map((day, idx) => {
        const count = Number(day.count) || 0;
        const h = Math.max(0, count * unit);
        const y = 200 - h;
        const x = xs[idx] ?? 54 + idx * 88;
        return {
          x,
          y: count > 0 ? y : 200,
          h: count > 0 ? h : 0,
          cx: x + 25,
          vy: count > 0 ? Math.max(12, y - 8) : 192,
          count,
          label: day.label || '',
          isToday: !!day.isToday,
        };
      });
    },

    get totalLabel() {
      const total = Number(this.active.total) || 0;
      return `${total} ${total === 1 ? 'lesson' : 'lessons'}`;
    },

    get bestLabel() {
      return this.active.best || '';
    },

    get chartLabel() {
      return this.week === 'lastWeek'
        ? 'Lessons finished per day last week'
        : 'Lessons finished per day this week';
    },
  }));

  Alpine.data('mintCourseComplete', (config = {}) => ({
    courseId: Number(config.courseId || 0),
    openReview: false,
    rating: 0,
    text: '',
    saving: false,
    saved: false,
    error: '',
    tipMsg: '',

    async init() {
      if (!this.courseId || typeof mintLmsStudent === 'undefined') {
        return;
      }
      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `courses/${this.courseId}/review`),
          {
            headers: { 'X-WP-Nonce': mintLmsStudent.nonce },
          }
        );
        const payload = await response.json();
        const data = payload?.data;
        if (data && Number(data.rating) > 0) {
          this.rating = Number(data.rating);
          this.text = String(data.text || '');
          this.saved = true;
        }
      } catch {
        /* ignore — form still usable */
      }
    },

    showStarTip(event) {
      const i18n = mintLmsStudent?.i18n || {};
      this.tipMsg = i18n.reviewStarsRequired || 'Select a star rating before submitting your review.';
      this.error = this.tipMsg;
      let tip = document.getElementById('mintLvTip');
      if (!tip) {
        tip = document.createElement('div');
        tip.id = 'mintLvTip';
        tip.className = 'tipbox';
        const root = document.getElementById('mint-lms-root');
        (root || document.body).appendChild(tip);
      }
      if (!(event?.currentTarget instanceof Element)) {
        return;
      }
      tip.textContent = this.tipMsg;
      tip.classList.add('show');
      tip.setAttribute('aria-hidden', 'false');
      const rect = event.currentTarget.getBoundingClientRect();
      tip.style.left = `${Math.max(8, rect.left + rect.width / 2 - tip.offsetWidth / 2)}px`;
      tip.style.top = `${Math.max(8, rect.top - tip.offsetHeight - 10)}px`;
      window.clearTimeout(this._tipTimer);
      this._tipTimer = window.setTimeout(() => {
        tip.classList.remove('show');
        tip.setAttribute('aria-hidden', 'true');
      }, 2800);
    },

    async submitReview(event) {
      if (this.saving || this.saved || !this.courseId) {
        return;
      }
      if (this.rating < 1) {
        this.showStarTip(event);
        return;
      }
      this.saving = true;
      this.error = '';
      this.tipMsg = '';
      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `courses/${this.courseId}/review`),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body: JSON.stringify({ rating: this.rating, text: this.text }),
          }
        );
        const payload = await response.json();
        if (!response.ok || payload.success === false) {
          throw new Error(
            payload?.error?.message || mintLmsStudent?.i18n?.reviewError || 'Could not save review.'
          );
        }
        this.saved = true;
        this.openReview = true;
      } catch (err) {
        this.error = err.message || mintLmsStudent?.i18n?.reviewError || 'Could not save review.';
      } finally {
        this.saving = false;
      }
    },
  }));

  Alpine.data('mintLessonQuiz', (config) => ({
    quizId: config.quizId,
    quizTitle: config.quizTitle || '',
    passPercent: config.passPercent,
    questions: Array.isArray(config.questions) ? [...config.questions] : [],
    answers: {},
    hasPassed: config.hasPassed || false,
    alreadyPassed: !!config.hasPassed,
    lessonComplete: !!config.lessonComplete,
    previewMode: !!config.previewMode,
    draftPreview: !!config.draftPreview,
    canUploadEssay: !!config.canUploadEssay,
    isEnrolled: !!config.isEnrolled,
    attemptsUsed: Math.max(0, Number(config.attemptsUsed || 0)),
    submitted: false,
    submitting: false,
    scorePercent: 0,
    pendingEssay: false,
    essaysNeedRetake: false,
    gradedCount: null,
    correctCount: null,
    review: [],
    error: '',
    currentIndex: 0,
    settings: config.settings && typeof config.settings === 'object' ? config.settings : {},
    timerSeconds: 0,
    timerDeadlineAt: 0,
    timerLabel: '',
    timerLiveLabel: '',
    timerAnnouncedMinute: null,
    timerVisible: false,
    timerId: null,
    saveTimerId: null,
    startedAt: Date.now(),
    timeSpentSeconds: 0,
    timeRanOut: false,
    attemptStarted: false,
    showReview: false,
    focusQuestionId: Number(config.focusQuestionId || 0),
    lastResult: config.lastResult && typeof config.lastResult === 'object' ? config.lastResult : null,
    uploadingQuestionId: 0,
    essayUploads: {},
    skipRestore: false,
    /** Bumped on every answer change so Next/Submit :disabled re-evaluates reliably. */
    answerVersion: 0,

    init() {
      this.startedAt = Date.now();
      this.questions = this.prepareQuestions(this.questions);
      if (this.focusQuestionId > 0) {
        const index = this.questions.findIndex((question) => Number(question.id) === this.focusQuestionId);
        if (index >= 0) {
          this.currentIndex = index;
        }
      }
      this.restoreProgress();
      (this.questions || []).forEach((question) => {
        if (question.type === 'mcq_multi' && !Array.isArray(this.answers[question.id])) {
          this.answers[question.id] = [];
        }
        if (question.type === 'true_false' && (this.answers[question.id] == null || typeof this.answers[question.id] !== 'object' || Array.isArray(this.answers[question.id]))) {
          this.answers[question.id] = {};
        }
      });
      this.attemptStarted = this.previewMode || !this.settings.timeLimitEnabled;
      this.timerVisible = false;
      this.timerDeadlineAt = 0;
      this.timerLabel = '';
      this.timerLiveLabel = '';
      this.timerAnnouncedMinute = null;
      if (!this._quizStartBound) {
        this._quizStartBound = true;
        window.addEventListener('mint-lms-quiz-start', () => {
          if (!this.submitted && !(this.hasPassed && !this.previewMode)) {
            this.beginAttempt();
          }
        });
      }
      this.startAutosave();
      if (!this.previewMode && this.lastResult) {
        this.applyGrade(this.lastResult);
      }
      this.emitProgress();
    },

    touchAnswers() {
      this.answerVersion += 1;
    },

    showNextQuestionBtn() {
      return this.settings.questionDisplay !== 'all' && this.currentIndex < (this.questions || []).length - 1;
    },

    showSubmitQuizBtn() {
      return this.settings.questionDisplay === 'all' || this.currentIndex >= (this.questions || []).length - 1;
    },

    isNextDisabled() {
      void this.answerVersion;
      return !this.canLeaveQuestion(this.currentIndex);
    },

    isSubmitDisabled() {
      void this.answerVersion;
      return this.submitting || !this.canSubmit();
    },

    canMoveOn() {
      return this.isEnrolled && !this.previewMode && (this.hasPassed || this.alreadyPassed || this.lessonComplete);
    },

    passContinueLabel() {
      const playerEl = document.querySelector('[x-data*="mintCoursePlayer"]');
      const player = playerEl && window.Alpine ? window.Alpine.$data(playerEl) : null;
      const i18n = mintLmsStudent?.i18n || {};
      if (player && typeof player.passContinueLabel === 'function') {
        return player.passContinueLabel();
      }
      if (player?.nextLessonUrl) {
        return i18n.continue || 'Continue';
      }
      return i18n.finishCourse || 'Finish course';
    },

    continueAfterPass() {
      const playerEl = document.querySelector('[x-data*="mintCoursePlayer"]');
      const player = playerEl ? window.Alpine.$data(playerEl) : null;
      if (!player) {
        return;
      }
      if (typeof player.markComplete === 'function' && !player.isComplete) {
        player.markComplete();
        return;
      }
      if (typeof player.goNextLesson === 'function') {
        player.goNextLesson();
      }
    },

    prepareQuestions(list) {
      const rows = (list || []).map((question) => this.prepareQuestion(question));
      if (this.settings.randomizeOrder) {
        rows.sort(() => Math.random() - 0.5);
      }
      return rows;
    },

    prepareQuestion(question) {
      const options = Array.isArray(question.options) ? [...question.options] : [];
      const next = { ...question, options };
      if (!this.settings.randomizeAnswers || options.length < 2) {
        if (Array.isArray(question.optionImages)) {
          next.optionImages = [...question.optionImages];
        }
        return next;
      }
      const order = this.shuffledOptionOrder(options.length);
      next.options = order.map((index) => options[index]);
      this.reorderOptionFields(next, question, order);
      if (question.settings && typeof question.settings === 'object') {
        next.settings = { ...question.settings };
        this.reorderOptionFields(next.settings, question.settings, order);
      }
      return next;
    },

    shuffledOptionOrder(length) {
      const order = Array.from({ length }, (_, index) => index);
      for (let i = order.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1));
        const swap = order[i];
        order[i] = order[j];
        order[j] = swap;
      }
      return order;
    },

    reorderOptionFields(target, source, order) {
      ['optionImages', 'optionImageOnly', 'optionMedia', 'allowHtml'].forEach((key) => {
        if (!Array.isArray(source[key])) {
          return;
        }
        target[key] = order.map((index) => source[key][index]);
      });
    },

    storageKey() {
      return `mintlms_quiz_${this.previewMode ? 'preview' : 'live'}_${this.quizId}`;
    },

    restoreProgress() {
      if (this.skipRestore || !this.settings.quizSavingEnabled || this.hasPassed) return;
      try {
        const raw = window.sessionStorage.getItem(this.storageKey());
        if (!raw) return;
        const data = JSON.parse(raw);
        if (data && typeof data === 'object' && data.answers) {
          this.answers = data.answers;
          this.currentIndex = Number(data.currentIndex || 0);
        }
      } catch {
        /* ignore */
      }
    },

    persistProgress() {
      if (!this.settings.quizSavingEnabled || this.submitted) return;
      try {
        window.sessionStorage.setItem(
          this.storageKey(),
          JSON.stringify({ answers: this.answers, currentIndex: this.currentIndex })
        );
      } catch {
        /* ignore */
      }
    },

    startAutosave() {
      if (!this.settings.quizSavingEnabled) return;
      const ms = Math.max(5, Number(this.settings.quizSavingIntervalSeconds || 20)) * 1000;
      this.saveTimerId = window.setInterval(() => this.persistProgress(), ms);
    },

    needsStartGate() {
      return !!this.settings.timeLimitEnabled && !this.previewMode && !this.attemptStarted && !this.submitted;
    },

    async beginAttempt() {
      if (this.submitted) return;
      this.attemptStarted = true;
      this.startedAt = Date.now();
      await this.startTimer();
    },

    async startTimer() {
      if (!this.settings.timeLimitEnabled || this.previewMode) return;
      const hours = Number(this.settings.timeLimitHours || 0);
      const minutes = Number(this.settings.timeLimitMinutes || 0);
      const seconds = Number(this.settings.timeLimitSeconds || 0);
      let remaining = hours * 3600 + minutes * 60 + seconds;
      if (remaining <= 0) return;

      if (this.timerId) {
        window.clearInterval(this.timerId);
        this.timerId = null;
      }

      let deadlineAt = Math.floor(Date.now() / 1000) + remaining;
      try {
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `quizzes/${this.quizId}/start`),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body: JSON.stringify({ mint_draft_preview: this.draftPreview ? 1 : 0 }),
          }
        );
        const payload = await response.json();
        if (response.ok && payload?.success !== false && payload?.data?.timed) {
          const serverDeadline = Number(payload.data.deadlineAt || 0);
          remaining = Math.max(0, Number(payload.data.remainingSeconds || 0));
          deadlineAt = serverDeadline > 0 ? serverDeadline : Math.floor(Date.now() / 1000) + remaining;
        }
      } catch {
        /* fall back to local countdown */
      }

      this.timerDeadlineAt = deadlineAt;
      this.timerAnnouncedMinute = null;
      this.syncTimerDisplay();
      this.timerVisible = true;
      if (this.timerSeconds <= 0) {
        this.submitQuiz(true);
        return;
      }
      this.timerId = window.setInterval(() => {
        this.syncTimerDisplay();
        if (this.timerSeconds <= 0) {
          window.clearInterval(this.timerId);
          this.timerId = null;
          this.submitQuiz(true);
        }
      }, 1000);
    },

    syncTimerDisplay() {
      const deadline = Number(this.timerDeadlineAt || 0);
      this.timerSeconds = deadline > 0
        ? Math.max(0, deadline - Math.floor(Date.now() / 1000))
        : Math.max(0, this.timerSeconds);
      this.timerLabel = this.formatTimer();
      const minute = Math.floor(this.timerSeconds / 60);
      if (this.timerAnnouncedMinute !== minute) {
        this.timerAnnouncedMinute = minute;
        const left = mintLmsStudent?.i18n?.quizTimeLeft || 'Time left';
        this.timerLiveLabel = `${left} ${this.timerLabel}`;
      }
    },

    formatTimer() {
      const total = Math.max(0, this.timerSeconds);
      const h = Math.floor(total / 3600);
      const m = Math.floor((total % 3600) / 60);
      const s = total % 60;
      const pad = (n) => String(n).padStart(2, '0');
      return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
    },

    answeredCount() {
      return (this.questions || []).filter((question) => this.isAnswered(question)).length;
    },

    progressAriaLabel(reviewAll = false) {
      const total = (this.questions || []).length;
      const answered = reviewAll ? total : this.answeredCount();
      const i18n = mintLmsStudent.i18n || {};
      const template = i18n.questionsAnswered || '%1$s of %2$s questions answered';
      return String(template).replace('%1$s', String(answered)).replace('%2$s', String(total));
    },

    isAnswered(question) {
      const value = this.answers[question.id];
      if (question.type === 'mcq_multi') {
        return Array.isArray(value) && value.length > 0;
      }
      if (question.type === 'true_false') {
        const map = value && typeof value === 'object' && !Array.isArray(value) ? value : {};
        return (question.options || []).every((option) => map[option] === 'true' || map[option] === 'false');
      }
      if (question.type === 'essay') {
        if (!this.isEnrolled) return true;
        return this.essayHasContent(value);
      }
      return String(value ?? '').trim() !== '';
    },

    canLeaveQuestion(index) {
      // Basic flow: must answer before Next, unless author allows skipping.
      if (this.settings.skipQuestion) {
        return true;
      }
      const question = this.questions[index];
      return question ? this.isAnswered(question) : true;
    },

    essayHasContent(raw) {
      const value = String(raw ?? '').trim();
      if (!value) return false;
      if (value.startsWith('{')) {
        try {
          const parsed = JSON.parse(value);
          if (parsed && typeof parsed === 'object') {
            return String(parsed.text || '').trim() !== '' || Number(parsed.attachmentId || 0) > 0;
          }
        } catch {
          /* plain text */
        }
      }
      return true;
    },

    essayUploadLabel(questionId) {
      return this.essayUploads[questionId] || '';
    },

    async uploadEssayFile(question, event) {
      if (this.previewMode) {
        this.error = mintLmsStudent.i18n.quizPreviewNotSaved || 'Preview only. Results are not recorded.';
        return;
      }
      if (!this.canUploadEssay) {
        this.error = mintLmsStudent.i18n.essayEnrolRequired || 'Enroll in this course to upload your essay.';
        return;
      }
      const file = event?.target?.files?.[0];
      if (!file || !question?.id) return;
      this.uploadingQuestionId = question.id;
      this.error = '';
      try {
        const body = new FormData();
        body.append('file', file);
        body.append('mint_draft_preview', this.draftPreview ? '1' : '0');
        const response = await fetch(
          joinRestUrl(mintLmsStudent.restUrl, `quizzes/${this.quizId}/questions/${question.id}/essay-upload`),
          {
            method: 'POST',
            headers: {
              'X-WP-Nonce': mintLmsStudent.nonce,
            },
            body,
          }
        );
        const payload = await response.json();
        if (!response.ok || payload.success === false) {
          throw new Error(payload?.error?.message || mintLmsStudent.i18n.uploadError || 'Upload failed.');
        }
        const data = payload.data || {};
        this.answers[question.id] = data.answer || '';
        this.essayUploads = {
          ...this.essayUploads,
          [question.id]: data.attachmentName || file.name,
        };
        this.touchAnswers();
        this.persistProgress();
      } catch (err) {
        this.error = err.message || mintLmsStudent.i18n.uploadError || 'Upload failed.';
      } finally {
        this.uploadingQuestionId = 0;
        if (event?.target) {
          event.target.value = '';
        }
      }
    },

    canSubmit() {
      // Basic flow: every question must be answered before Submit (unless skip is on).
      if (this.settings.skipQuestion) {
        return true;
      }
      return (this.questions || []).every((question) => this.isAnswered(question));
    },

    canRestart() {
      if (this.settings.restartButton === false) return false;
      // Instructor preview is ungraded — always allow restart when the button is on.
      if (this.previewMode) return true;
      // Mirror QuizService: maxAttempts = retriesAllowed + 1 (initial attempt).
      if (!this.settings.restrictRetakes) return true;
      const retriesAllowed = Math.max(0, Number(this.settings.retriesAllowed || 0));
      const maxAttempts = retriesAllowed + 1;
      return this.attemptsUsed < maxAttempts;
    },

    canViewQuestions() {
      return this.settings.viewQuestionsButton !== false;
    },

    isChoiceSelected(questionId, option) {
      return String(this.answers[questionId] ?? '') === String(option);
    },

    pickMcq(questionId, option) {
      // Re-click selected option → clear (uncheck).
      const next = { ...this.answers };
      if (String(next[questionId] ?? '') === String(option)) {
        delete next[questionId];
      } else {
        next[questionId] = option;
      }
      this.answers = next;
      this.touchAnswers();
      this.persistProgress();
      this.error = '';
    },

    goNext() {
      if (!this.canLeaveQuestion(this.currentIndex)) {
        this.error = mintLmsStudent.i18n.answerRequired || 'Answer this question before continuing.';
        return;
      }
      this.error = '';
      if (this.currentIndex < this.questions.length - 1) {
        this.currentIndex += 1;
        this.persistProgress();
        this.emitProgress();
      }
    },

    goPrev() {
      if (this.currentIndex > 0) {
        this.currentIndex -= 1;
        this.emitProgress();
      }
    },

    isMultiSelected(questionId, option) {
      const selected = this.answers[questionId];
      return Array.isArray(selected) && selected.includes(option);
    },

    classicTfStatementVisible(question) {
      const statement = String((question?.options || [])[0] || '').trim();
      const prompt = this.stripHtml(question?.prompt || '').trim();
      return statement !== '' && statement !== prompt;
    },

    isTfPicked(questionId, option, flag) {
      const map = this.answers[questionId];
      return !!(map && typeof map === 'object' && !Array.isArray(map) && map[option] === flag);
    },

    setTfAnswer(questionId, option, flag) {
      const current = this.answers[questionId] && typeof this.answers[questionId] === 'object' && !Array.isArray(this.answers[questionId])
        ? { ...this.answers[questionId] }
        : {};
      // Re-click same True/False → clear that statement.
      if (current[option] === flag) {
        delete current[option];
      } else {
        current[option] = flag;
      }
      this.answers = { ...this.answers, [questionId]: current };
      this.touchAnswers();
      this.persistProgress();
      this.error = '';
    },

    toggleMultiAnswer(questionId, option, checked) {
      const current = Array.isArray(this.answers[questionId]) ? [...this.answers[questionId]] : [];
      const index = current.indexOf(option);
      if (checked && index < 0) {
        current.push(option);
      } else if (!checked && index >= 0) {
        current.splice(index, 1);
      }
      this.answers = { ...this.answers, [questionId]: current };
      this.touchAnswers();
      this.persistProgress();
      this.error = '';
    },

    buildSubmitAnswers() {
      const payload = {};
      Object.keys(this.answers).forEach((key) => {
        const value = this.answers[key];
        const question = this.questionById(key);
        if (question?.type === 'true_false' && value && typeof value === 'object' && !Array.isArray(value)) {
          payload[key] = Object.keys(value).filter((option) => value[option] === 'true').sort();
          return;
        }
        payload[key] = Array.isArray(value) ? [...value].sort() : value;
      });
      return payload;
    },

    applyGrade(data) {
      this.scorePercent = Number(data?.scorePercent ?? 0);
      this.pendingEssay = !!data?.pendingEssay;
      this.essaysNeedRetake = !!data?.essaysNeedRetake;
      this.gradedCount = Number.isFinite(Number(data?.gradedCount)) ? Number(data.gradedCount) : null;
      this.correctCount = Number.isFinite(Number(data?.correctCount)) ? Number(data.correctCount) : null;
      const rows = Array.isArray(data?.questions) ? data.questions : [];
      // Only show review rows for questions the student actually took (ignore stray drafts).
      this.review = rows
        .filter((item) => this.questionById(item.id))
        .map((item) => {
          const question = this.questionById(item.id);
          const row = {
            ...item,
            type: item.type || question?.type || '',
          };
          row.optionRows = this.buildReviewOptionRows(row);
          return row;
        });
      if (data && Object.prototype.hasOwnProperty.call(data, 'timeSpentSeconds')) {
        this.timeSpentSeconds = Math.max(0, Number(data.timeSpentSeconds) || 0);
      }
      this.timeRanOut = !!data?.timeRanOut;
      this.timerVisible = false;
      this.submitted = true;
      this.showReview = false;
      this.hasPassed = !!data?.passed;
      if (this.hasPassed) {
        this.alreadyPassed = true;
      }
      try {
        window.sessionStorage.removeItem(this.storageKey());
      } catch {
        /* ignore */
      }
      this.emitProgress();
    },

    stripHtml(html) {
      const tmp = document.createElement('div');
      tmp.innerHTML = String(html || '');
      return (tmp.textContent || tmp.innerText || '').replace(/\s+/g, ' ').trim();
    },

    headerQuestionId() {
      if (this.submitted && (this.review || []).length === 1) {
        return this.review[0].id;
      }
      if (this.submitted) {
        return null;
      }
      if (this.settings.questionDisplay === 'all') {
        return null;
      }
      const current = (this.questions || [])[this.currentIndex];
      return current ? current.id : null;
    },

    emitProgress() {
      const i18n = mintLmsStudent.i18n || {};
      let title = this.quizTitle;
      let kicker = i18n.quizKicker || 'Quiz';
      let badge = `${this.answeredCount()}/${Math.max((this.questions || []).length, 1)}`;
      const questionId = this.headerQuestionId();
      if (questionId != null) {
        title = this.questionTitle(questionId) || title;
        kicker = i18n.questionKicker || 'Question';
        if (this.submitted && this.review[0]) {
          badge = this.reviewBadge(this.review[0]);
        } else {
          badge = `${this.answeredCount()}/${Math.max((this.questions || []).length, 1)}`;
        }
      } else if (this.submitted) {
        kicker = i18n.resultsKicker || 'Results';
        badge = i18n.completed || 'Completed';
      }
      this.$dispatch('mint-quiz-progress', {
        submitted: this.submitted,
        title,
        kicker,
        badge,
      });
    },

    resultToneClass() {
      if (this.pendingEssay && !this.hasPassed) return 'mint-s3-quiz-result--pending';
      return this.hasPassed ? 'mint-s3-quiz-result--pass' : 'mint-s3-quiz-result--fail';
    },

    resultTitle() {
      const i18n = mintLmsStudent.i18n || {};
      if (this.pendingEssay && !this.hasPassed) {
        return i18n.quizPending || 'Submitted. Essay answers need grading.';
      }
      if (this.previewMode && this.hasPassed) {
        return i18n.quizPreviewPassed || 'Preview passed. This attempt was not saved.';
      }
      if (this.hasPassed) {
        return this.lessonComplete
          ? (i18n.quizPassedOnly || 'Quiz passed.')
          : (i18n.quizPassed || 'Quiz passed.');
      }
      return i18n.quizFailed || 'Quiz not passed.';
    },

    resultStats() {
      const parts = [];
      if (this.settings.showOverallScore !== false) {
        parts.push(`${Math.round(this.scorePercent)}%`);
      }
      if (this.settings.showCorrectCount) {
        let scoredTotal;
        let scoredCorrect;
        if (this.gradedCount !== null) {
          scoredTotal = this.gradedCount;
          scoredCorrect = this.correctCount || 0;
        } else {
          const scored = (this.review || []).filter(
            (item) => !item.pending && (item.correct === true || item.correct === false)
          );
          scoredTotal = scored.length;
          scoredCorrect = scored.filter((item) => item.correct).length;
        }
        parts.push(`${scoredCorrect}/${scoredTotal}`);
      }
      if (this.settings.showTimeSpent) {
        parts.push(this.formatElapsed(this.timeSpentSeconds));
      }
      return parts.join(' · ');
    },

    resultNote() {
      const i18n = mintLmsStudent.i18n || {};
      if (this.previewMode) {
        return i18n.quizPreviewNotSaved || 'Preview only. Results are not recorded.';
      }
      if (this.essaysNeedRetake) {
        return i18n.quizEssayRetake || 'Retake the quiz to submit your essays.';
      }
      if (this.pendingEssay) {
        return i18n.quizEssayPending || 'Your essays are waiting for your instructor. You can continue once they are graded.';
      }
      if (!this.hasPassed) {
        const mark = String(Number(this.passPercent || 0));
        return String(i18n.quizNeedPass || 'You need %d% to pass.').replace('%d', mark).replace('%%', '%');
      }
      return '';
    },

    resultHighlight() {
      return [this.resultStats(), this.resultNote()].filter(Boolean).join(' · ');
    },

    attemptsUsedNotice() {
      if (this.previewMode || this.canRestart() || !this.settings.restrictRetakes) {
        return '';
      }
      const total = Math.max(0, Number(this.settings.retriesAllowed || 0)) + 1;
      return String(mintLmsStudent?.i18n?.quizAttemptsUsed || 'You have used all %d attempts.').replace('%d', String(total));
    },

    formatElapsed(total) {
      const seconds = Math.max(0, Number(total) || 0);
      const h = Math.floor(seconds / 3600);
      const m = Math.floor((seconds % 3600) / 60);
      const s = seconds % 60;
      const pad = (n) => String(n).padStart(2, '0');
      return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
    },

    questionById(id) {
      return (this.questions || []).find((question) => Number(question.id) === Number(id)) || null;
    },

    questionPrompt(id) {
      const match = this.questionById(id);
      return match?.prompt || match?.title || '';
    },

    isEssayReview(item) {
      const question = this.questionById(item.id);
      return item.type === 'essay' || question?.type === 'essay';
    },

    essayHasAnswer(item) {
      return this.essayHasContent(item?.given);
    },

    essayAnswerText(item) {
      const i18n = mintLmsStudent.i18n || {};
      if (!this.essayHasAnswer(item)) {
        return i18n.essayEmpty || 'No answer submitted.';
      }
      const raw = String(item.given);
      if (raw.trim().startsWith('{')) {
        try {
          const parsed = JSON.parse(raw);
          if (parsed && typeof parsed === 'object') {
            if (String(parsed.text || '').trim()) {
              return String(parsed.text);
            }
            if (Number(parsed.attachmentId || 0) > 0) {
              return i18n.essayFileSubmitted || 'File uploaded for review.';
            }
          }
        } catch {
          /* plain */
        }
      }
      return raw;
    },

    essayStatusClass(item) {
      if (item.pending) {
        return 'is-waiting';
      }
      return item.correct ? 'is-ok' : 'is-fail';
    },

    essayStatusTitle(item) {
      const i18n = mintLmsStudent.i18n || {};
      if (!this.isEnrolled && this.isEssayReview(item) && Number(item.pointsPossible) === 0) {
        return i18n.essayPreviewUnscored || 'Essay answers are not scored until you enroll.';
      }
      if (item.pending) {
        return i18n.essayAwaiting || 'Awaiting instructor review';
      }
      return item.correct
        ? i18n.essayGradedOk || 'Instructor marked this correct'
        : i18n.essayGradedFail || 'Instructor marked this incorrect';
    },

    essayStatusHint(item) {
      const i18n = mintLmsStudent.i18n || {};
      if (!this.isEnrolled && this.isEssayReview(item) && Number(item.pointsPossible) === 0) {
        return i18n.essayPreviewUnscoredHint || 'Enroll in this course to submit essay answers for review.';
      }
      if (item.pending) {
        return i18n.essayAwaitingHint || 'This written answer is not auto-scored. An instructor will read it and mark it.';
      }
      return i18n.essayGradedHint || 'This essay has been graded.';
    },

    answerTypeLabel(item) {
      const type = item.type || this.questionById(item.id)?.type || '';
      const i18n = mintLmsStudent.i18n || {};
      if (type === 'mcq_multi') return i18n.selectAll || 'Select all that apply.';
      if (type === 'true_false') return i18n.trueFalse || 'True / False';
      if (type === 'essay') return i18n.essay || 'Essay';
      return i18n.multipleChoice || 'Multiple choice';
    },

    asAnswerList(value) {
      if (value == null || value === '') {
        return [];
      }
      if (Array.isArray(value)) {
        return value.map((entry) => String(entry));
      }
      return [String(value)];
    },

    questionHasOptionImages(question) {
      const images = Array.isArray(question?.optionImages) ? question.optionImages : [];
      return images.some((html) => String(html || '').trim() !== '');
    },

    reviewUsesImageCards(item) {
      const question = this.questionById(item.id);
      const type = item.type || question?.type || '';
      const options = Array.isArray(question?.options) ? question.options : [];
      if (type === 'true_false' && options.length === 1) {
        return false;
      }
      return (item.optionRows || []).some((opt) => String(opt.imageHtml || '').trim() !== '');
    },

    classicTfReviewImage(item) {
      const question = this.questionById(item.id);
      const type = item.type || question?.type || '';
      const options = Array.isArray(question?.options) ? question.options : [];
      if (type !== 'true_false' || options.length !== 1) {
        return '';
      }
      return (question.optionImages || [])[0] || '';
    },

    buildReviewOptionRows(item) {
      const question = this.questionById(item.id);
      const type = item.type || question?.type || '';
      if (type === 'essay') {
        return [];
      }
      const i18n = mintLmsStudent.i18n || {};
      let options = Array.isArray(question?.options) ? question.options.map((option) => String(option)) : [];
      const optionImages = Array.isArray(question?.optionImages) ? question.optionImages : [];
      if (type === 'true_false' && options.length === 0) {
        options = [];
      }
      const given = this.asAnswerList(item.given);
      const correct = this.asAnswerList(item.correctAnswer);
      // An empty true/false key means every statement is false. Only a missing key is hidden.
      const keysHidden = item.correctAnswer == null;
      const labels = {
        true: i18n.trueLabel || 'True',
        false: i18n.falseLabel || 'False',
      };
      if (type === 'true_false' && options.length === 1) {
        const statement = options[0];
        const givenTrue = given.includes(statement);
        const correctTrue = !keysHidden && correct.includes(statement);
        return ['true', 'false'].map((flag, index) => {
          const selected = givenTrue === (flag === 'true');
          let isRight = !keysHidden && correctTrue === (flag === 'true');
          if (keysHidden && selected && item.correct === true) {
            isRight = true;
          }
          return {
            key: String.fromCharCode(65 + index),
            label: labels[flag],
            selected,
            isRight,
            isWrongPick: selected && !isRight,
            isMissed: !selected && isRight,
            state: selected && isRight ? 'is-right' : selected && !isRight ? 'is-wrong' : !selected && isRight ? 'is-missed' : '',
          };
        });
      }
      if (type === 'true_false') {
        return options.map((option, index) => {
          const selected = given.includes(option);
          const correctTrue = correct.includes(option);
          let isRight = !keysHidden;
          if (keysHidden && selected && item.correct === true) {
            isRight = true;
          }
          const verdict = correctTrue ? labels.true : labels.false;
          const imageOnly = !!(question?.optionImageOnly || [])[index];
          return {
            key: String.fromCharCode(65 + index),
            label: keysHidden ? option : option + ' · ' + verdict,
            imageOnly: false,
            imageHtml: optionImages[index] || '',
            selected,
            isRight: keysHidden ? selected && item.correct === true : isRight && selected === correctTrue,
            isWrongPick: keysHidden ? selected && item.correct !== true : selected !== correctTrue,
            isMissed: !keysHidden && selected !== correctTrue,
            state: '',
          };
        });
      }
      return options.map((option, index) => {
        const selected = given.includes(option);
        // When answer keys are withheld, fall back to the server correct flag for the selected row.
        let isRight = correct.includes(option);
        if (keysHidden && selected && item.correct === true) {
          isRight = true;
        }
        let state = '';
        if (selected && isRight) {
          state = 'is-right';
        } else if (selected && !isRight) {
          state = 'is-wrong';
        } else if (!selected && isRight) {
          state = 'is-missed';
        }
        const imageOnly = !!(question?.optionImageOnly || [])[index];
        return {
          key: String.fromCharCode(65 + index),
          label: labels[option.toLowerCase()] || option,
          imageOnly,
          imageHtml: optionImages[index] || '',
          selected,
          isRight,
          isWrongPick: selected && !isRight,
          isMissed: !selected && isRight,
          state,
        };
      });
    },

    questionTitle(id) {
      const match = (this.questions || []).find((question) => Number(question.id) === Number(id));
      const named = this.stripHtml(match?.title || '');
      if (named) {
        return named;
      }
      const i18n = mintLmsStudent.i18n || {};
      return i18n.untitledQuestion || 'Untitled question';
    },

    reviewBadge(item) {
      const i18n = mintLmsStudent.i18n || {};
      if (item.pending) return i18n.pending || 'Pending';
      return item.correct ? i18n.correct || 'Correct' : i18n.incorrect || 'Incorrect';
    },

    reviewItemClass(item) {
      if (item.pending) return 'is-pending';
      return item.correct ? 'is-correct' : 'is-incorrect';
    },

    formatAnswer(value) {
      if (value == null || value === '') return '—';
      if (Array.isArray(value)) return value.join(', ');
      return String(value);
    },

    async submitQuiz(force = false) {
      // Only block in-flight / already-graded this session. A prior pass must not
      // silently kill Submit while the take UI is still on screen (retake / reopen).
      if (this.submitting || this.submitted) {
        return;
      }
      if (!force && !this.canSubmit()) {
        this.error = mintLmsStudent.i18n.answerRequired || 'Answer every question before submitting.';
        return;
      }

      this.submitting = true;
      this.error = '';

      const path = this.previewMode
        ? `quizzes/${this.quizId}/preview-grade`
        : `quizzes/${this.quizId}/attempt`;

      try {
        const response = await fetch(joinRestUrl(mintLmsStudent.restUrl, path), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': mintLmsStudent.nonce,
          },
          body: JSON.stringify({
            answers: this.buildSubmitAnswers(),
            mint_draft_preview: this.draftPreview ? 1 : 0,
            timeSpentSeconds: Math.max(0, Math.round((Date.now() - this.startedAt) / 1000)),
            timeExpired: force ? 1 : 0,
          }),
        });

        const payload = await response.json();

        if (!response.ok || payload.success === false) {
          throw new Error(payload?.error?.message || mintLmsStudent.i18n.quizSubmitError);
        }

        const data = payload.data || {};
        this.timeSpentSeconds = Math.max(0, Math.round((Date.now() - this.startedAt) / 1000));
        const grade = data.review && Array.isArray(data.review.questions) ? data.review : data;
        if (grade && grade.timeSpentSeconds == null && data.timeSpentSeconds != null) {
          grade.timeSpentSeconds = data.timeSpentSeconds;
        }
        this.applyGrade(grade);

        if (!this.previewMode) {
          this.attemptsUsed = Math.max(0, Number(this.attemptsUsed || 0)) + 1;
        }

        if (!this.previewMode && data.passed) {
          this.hasPassed = true;
          const playerEl = document.querySelector('[x-data*="mintCoursePlayer"]');
          const player = playerEl ? Alpine.$data(playerEl) : null;
          if (player) {
            player.hasPassedQuiz = true;
            player.quizPhase = true;
            if (typeof player.tryAutoComplete === 'function') {
              player.tryAutoComplete();
            }
          }
        }
      } catch (err) {
        this.error = err.message || mintLmsStudent.i18n.quizSubmitError;
      } finally {
        this.submitting = false;
      }
    },

    retry() {
      if (!this.canRestart()) return;
      if (this.timerId) window.clearInterval(this.timerId);
      if (this.saveTimerId) window.clearInterval(this.saveTimerId);
      this.timerId = null;
      this.saveTimerId = null;
      this.submitted = false;
      this.showReview = false;
      this.pendingEssay = false;
      this.essaysNeedRetake = false;
      this.review = [];
      this.answers = {};
      this.essayUploads = {};
      this.uploadingQuestionId = 0;
      this.error = '';
      this.currentIndex = 0;
      this.hasPassed = false;
      this.lastResult = null;
      this.timeRanOut = false;
      this.timerVisible = false;
      this.timerDeadlineAt = 0;
      this.timerLabel = '';
      this.timerLiveLabel = '';
      this.attemptStarted = false;
      this.skipRestore = true;
      try {
        window.sessionStorage.removeItem(this.storageKey());
      } catch {
        /* ignore */
      }
      this.init();
      this.skipRestore = false;
      this.beginAttempt();
      this.emitProgress();
    },
  }));
});

window.Alpine = Alpine;
Alpine.start();

/** Mint student tipbox for [data-tip] (overview + course sidebar). */
(() => {
  const ensureTip = () => {
    let tip = document.getElementById('mintLvTip');
    if (tip) {
      return tip;
    }
    tip = document.createElement('div');
    tip.id = 'mintLvTip';
    tip.className = 'tipbox';
    tip.setAttribute('aria-hidden', 'true');
    document.body.appendChild(tip);
    return tip;
  };

  const hide = () => {
    const tip = document.getElementById('mintLvTip');
    if (!tip) {
      return;
    }
    tip.classList.remove('show');
    tip.setAttribute('aria-hidden', 'true');
  };

  document.addEventListener('pointerover', (event) => {
    const el = event.target instanceof Element ? event.target.closest('[data-tip]') : null;
    if (!el) {
      return;
    }
    const text = el.getAttribute('data-tip') || '';
    if (!text) {
      return;
    }
    const tip = ensureTip();
    tip.textContent = text;
    tip.classList.add('show');
    tip.setAttribute('aria-hidden', 'false');
    const rect = el.getBoundingClientRect();
    const tipW = tip.offsetWidth || 160;
    let left = rect.left + rect.width / 2 - tipW / 2;
    left = Math.max(8, Math.min(left, window.innerWidth - tipW - 8));
    tip.style.left = `${left}px`;
    tip.style.top = `${Math.max(8, rect.top - tip.offsetHeight - 8)}px`;
  });

  document.addEventListener('pointerout', (event) => {
    const el = event.target instanceof Element ? event.target.closest('[data-tip]') : null;
    if (!el) {
      return;
    }
    const related = event.relatedTarget instanceof Element ? event.relatedTarget.closest('[data-tip]') : null;
    if (related === el) {
      return;
    }
    hide();
  });

  document.addEventListener('scroll', hide, true);
})();

/** One Mint tooltip for links inside mint-rich-text. */
(() => {
  const tipId = 'mintRichLinkTip';
  const closeDelayMs = 180;
  let activeLink = null;
  let dismissedFor = null;
  let closeTimer = 0;

  const canHover = () => window.matchMedia('(hover: hover)').matches;
  const isTouchOnly = () => window.matchMedia('(hover: none)').matches;

  const richLinkFrom = (node) => {
    if (!(node instanceof Element)) {
      return null;
    }
    const link = node.closest('#mint-lms-root .mint-rich-text a[href]');
    return link instanceof HTMLAnchorElement ? link : null;
  };

  const ensureTip = () => {
    let tip = document.getElementById(tipId);
    if (tip) {
      return tip;
    }
    tip = document.createElement('div');
    tip.id = tipId;
    tip.className = 'mint-rich-link-tip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    tip.addEventListener('mouseenter', () => {
      cancelClose();
    });
    tip.addEventListener('mouseleave', (event) => {
      const related = event.relatedTarget instanceof Node ? event.relatedTarget : null;
      if (related && activeLink && (activeLink === related || activeLink.contains(related))) {
        return;
      }
      scheduleClose();
    });
    const root = document.getElementById('mint-lms-root') || document.body;
    root.appendChild(tip);
    return tip;
  };

  const cancelClose = () => {
    if (closeTimer) {
      window.clearTimeout(closeTimer);
      closeTimer = 0;
    }
  };

  const scheduleClose = () => {
    cancelClose();
    closeTimer = window.setTimeout(() => {
      closeTimer = 0;
      if (activeLink && document.activeElement === activeLink) {
        return;
      }
      dismissedFor = null;
      hideTip();
    }, closeDelayMs);
  };

  const clearDescribedBy = (link) => {
    if (!link || link.getAttribute('aria-describedby') !== tipId) {
      return;
    }
    if (link.classList.contains('mint-ext-link')) {
      link.setAttribute('aria-describedby', 'mint-lms-ext-link-note');
      return;
    }
    link.removeAttribute('aria-describedby');
  };

  const hideTip = () => {
    cancelClose();
    const tip = document.getElementById(tipId);
    clearDescribedBy(activeLink);
    activeLink = null;
    if (!tip) {
      return;
    }
    tip.hidden = true;
    tip.classList.remove('is-visible');
    tip.replaceChildren();
  };

  const placeTip = (tip, link) => {
    const rect = link.getBoundingClientRect();
    const margin = 8;
    const gap = 8;
    const tipW = tip.offsetWidth || 160;
    const tipH = tip.offsetHeight || 32;
    let left = rect.left + rect.width / 2 - tipW / 2;
    left = Math.max(margin, Math.min(left, window.innerWidth - tipW - margin));
    let top = rect.top - tipH - gap;
    if (top < margin) {
      top = rect.bottom + gap;
    }
    if (top < rect.bottom && top + tipH > rect.top) {
      top = rect.top - tipH - gap;
      if (top < margin) {
        top = rect.bottom + gap;
      }
    }
    tip.style.left = `${Math.round(left)}px`;
    tip.style.top = `${Math.round(top)}px`;
  };

  const showTip = (link) => {
    if (!link || dismissedFor === link || isTouchOnly()) {
      return;
    }
    cancelClose();
    const href = link.getAttribute('href') || '';
    if (!href) {
      return;
    }
    const tip = ensureTip();
    const i18n = (window.mintLmsStudent && window.mintLmsStudent.i18n) || {};
    const external = link.classList.contains('mint-ext-link') || link.getAttribute('target') === '_blank';
    const url = document.createElement('span');
    url.className = 'mint-rich-link-tip__url';
    url.textContent = href;
    tip.replaceChildren(url);
    if (external) {
      const note = document.createElement('span');
      note.className = 'mint-rich-link-tip__note';
      note.textContent = i18n.opensInNewTab || 'Opens in a new tab';
      tip.appendChild(note);
    }
    if (activeLink && activeLink !== link) {
      clearDescribedBy(activeLink);
    }
    activeLink = link;
    link.setAttribute('aria-describedby', tipId);
    tip.hidden = false;
    tip.classList.add('is-visible');
    placeTip(tip, link);
  };

  document.addEventListener('mouseover', (event) => {
    if (!canHover()) {
      return;
    }
    const link = richLinkFrom(event.target);
    if (!link) {
      return;
    }
    const related = event.relatedTarget instanceof Node ? event.relatedTarget : null;
    if (related && link.contains(related)) {
      return;
    }
    if (dismissedFor && dismissedFor !== link) {
      dismissedFor = null;
    }
    cancelClose();
    showTip(link);
  });

  document.addEventListener('mouseout', (event) => {
    const tip = document.getElementById(tipId);
    const fromLink = richLinkFrom(event.target);
    const fromTip = event.target instanceof Node && tip && tip.contains(event.target);
    if (!fromLink && !fromTip) {
      return;
    }
    const related = event.relatedTarget instanceof Node ? event.relatedTarget : null;
    if (related && ((fromLink && fromLink.contains(related)) || (tip && tip.contains(related)) || (activeLink && activeLink.contains(related)))) {
      return;
    }
    if (activeLink && document.activeElement === activeLink) {
      return;
    }
    scheduleClose();
  });

  document.addEventListener('focusin', (event) => {
    const link = richLinkFrom(event.target);
    if (!link || !link.matches(':focus-visible')) {
      return;
    }
    dismissedFor = null;
    showTip(link);
  });

  document.addEventListener('focusout', (event) => {
    const link = richLinkFrom(event.target);
    if (!link || link !== activeLink) {
      return;
    }
    const related = event.relatedTarget instanceof Node ? event.relatedTarget : null;
    if (related && link.contains(related)) {
      return;
    }
    dismissedFor = null;
    hideTip();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !activeLink) {
      return;
    }
    dismissedFor = activeLink;
    hideTip();
  });

  window.addEventListener('resize', () => {
    const tip = document.getElementById(tipId);
    if (tip && activeLink && !tip.hidden) {
      placeTip(tip, activeLink);
    }
  });

  document.addEventListener('scroll', () => {
    const tip = document.getElementById(tipId);
    if (tip && activeLink && !tip.hidden) {
      placeTip(tip, activeLink);
    }
  }, true);
})();
