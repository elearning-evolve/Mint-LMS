import { joinRestUrl, getAdminConfig, mintApi, t } from './api.js';

const AVATAR_HUES = [
  { bg: '#EFEBFF', ink: '#4B23C4' },
  { bg: '#E6F1FF', ink: '#1A5AA8' },
  { bg: '#E8F6EE', ink: '#0A6B4C' },
  { bg: '#FDEFE4', ink: '#9A4E12' },
  { bg: '#FBE9F2', ink: '#A22069' },
  { bg: '#FCF3DC', ink: '#7A5407' },
];

function initialsFromName(name) {
  const parts = String(name || '')
    .trim()
    .split(/\s+/)
    .filter(Boolean);

  if (!parts.length) {
    return '?';
  }

  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase();
  }

  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function formatJoined(dateValue) {
  const date = dateValue ? new Date(dateValue) : new Date();
  if (Number.isNaN(date.getTime())) {
    return new Date().toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
  }

  return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

async function searchUsers(query, limit = 10) {
  const config = getAdminConfig();
  const response = await fetch(
    joinRestUrl(
      config.restBase,
      `users/search?q=${encodeURIComponent(query)}&limit=${encodeURIComponent(String(limit))}`
    ),
    {
      headers: { 'X-WP-Nonce': config.nonce },
    }
  );

  if (!response.ok) {
    return [];
  }

  const payload = await response.json();
  const users = payload?.data?.users;

  return Array.isArray(users) ? users : [];
}

function exportStudentsCsv() {
  const rows = document.querySelectorAll('#mint-lms-root [data-mint-student-row]');
  if (!rows.length) {
    window.MintLMS?.toast?.error(t('studentsNoExport'));
    return;
  }

  const lines = [t('studentsCsvHeader')];
  rows.forEach((row) => {
    const name = row.dataset.mintStudentName || '';
    const email = row.dataset.mintStudentEmail || '';
    const progress = row.dataset.mintStudentProgress || '';
    const joined = row.dataset.mintStudentJoined || '';
    const escape = (value) => `"${String(value).replace(/"/g, '""')}"`;
    lines.push([name, email, progress, joined].map(escape).join(','));
  });

  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = 'mint-lms-students.csv';
  link.click();
  URL.revokeObjectURL(url);
}

/**
 * Alpine component for the in-course Students desk.
 * Owns enroll autocomplete + live list updates (no page reload).
 */
function userNumberLabel(id) {
  return t('userNumber').replace('%d', String(id || ''));
}

function courseNumberLabel(id) {
  return t('courseNumber').replace('%d', String(id || ''));
}

function studentsI18n() {
  return {
    notStarted: t('studentsNotStarted'),
    finished: t('studentsFinished'),
    inProgress: t('studentsInProgress'),
    lessonOf: t('studentsLessonOf'),
    invalidUser: t('studentsInvalidUser'),
    added: t('studentsAdded'),
    addFailed: t('studentsAddFailed'),
    removed: t('studentsRemoved'),
    removeFailed: t('studentsRemoveFailed'),
    removeStudentTitle: t('studentsRemoveTitle'),
    removeStudentBody: t('studentsRemoveBody'),
    removeStudentAction: t('studentsRemoveAction'),
    cancel: t('cancel'),
    untitledCourse: t('untitledCourse'),
    untitledStudent: t('studentsUntitled'),
    noMatch: t('studentsNoMatch'),
    userNumber: t('userNumber'),
  };
}

function progressWhere(progressPct, lessonCount) {
  const pct = Math.max(0, Math.min(100, Math.round(Number(progressPct) || 0)));
  const lessons = Math.max(0, Number(lessonCount) || 0);

  if (pct >= 100) {
    return { label: t('studentsFinished'), ink: '#0A6B4C' };
  }

  if (pct <= 0) {
    return { label: t('studentsNotStarted'), ink: '#33334A' };
  }

  if (lessons > 0) {
    const done = Math.max(1, Math.min(lessons, Math.round((pct / 100) * lessons)));
    const template = t('studentsLessonOf');
    return {
      label: template.replace('%1$d', String(done)).replace('%2$d', String(lessons)),
      ink: '#33334A',
    };
  }

  return { label: t('studentsInProgress'), ink: '#33334A' };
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

function mintCourseStudents(config = {}) {
  const i18n = studentsI18n();

  return {
    courseId: Number(config.courseId) || 0,
    courseTitle: String(config.courseTitle || ''),
    students: Array.isArray(config.students) ? config.students.slice() : [],
    enrolledCount: Number(config.enrolledCount) || 0,
    finishedCount: Number(config.finishedCount) || 0,
    lessonCount: Number(config.lessonCount) || 0,
    search: '',
    query: '',
    suggestions: [],
    selected: null,
    showSuggestions: false,
    busy: false,
    searchTimer: null,
    searchRequestId: 0,
    i18n,
    removeConfirm: {
      open: false,
      title: '',
      body: '',
      student: null,
      trigger: null,
      _resolver: null,
    },

    init() {
      // First paint may be capped at 100; pull remaining pages when needed.
      if (this.enrolledCount > this.students.length) {
        this.reloadFromServer();
      }
    },

    get filteredStudents() {
      const q = String(this.search || '')
        .trim()
        .toLowerCase();
      if (!q) {
        return this.students;
      }

      return this.students.filter((student) => {
        const name = String(student.name || '').toLowerCase();
        const email = String(student.email || '').toLowerCase();
        return name.includes(q) || email.includes(q);
      });
    },

    get canAdd() {
      return !this.busy && Boolean(String(this.query || '').trim() || this.selected?.id);
    },

    hueFor(index) {
      return AVATAR_HUES[index % AVATAR_HUES.length];
    },

    whereFor(progressPct) {
      return progressWhere(progressPct, this.lessonCount);
    },

    onQueryInput() {
      this.selected = null;
      clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => this.runUserSearch(), 180);
    },

    async runUserSearch() {
      const q = String(this.query || '').trim();
      if (!q) {
        this.suggestions = [];
        this.showSuggestions = false;
        return;
      }

      const requestId = ++this.searchRequestId;

      try {
        const users = await searchUsers(q, 10);
        if (requestId !== this.searchRequestId) {
          return;
        }

        this.suggestions = users;
        this.showSuggestions = true;

        const exact = users.find(
          (user) =>
            String(user.email || '').toLowerCase() === q.toLowerCase() ||
            String(user.id) === q
        );
        if (exact) {
          this.selected = exact;
        }
      } catch (_error) {
        if (requestId === this.searchRequestId) {
          this.suggestions = [];
          this.showSuggestions = false;
        }
      }
    },

    selectSuggestion(user) {
      this.selected = user;
      this.query = user.email || user.display_name || String(user.id);
      this.showSuggestions = false;
      this.suggestions = [];
    },

    hideSuggestionsLater() {
      window.setTimeout(() => {
        this.showSuggestions = false;
      }, 140);
    },

    mapEnrollmentToRow(enrollment, fallback = {}) {
      const name =
        enrollment?.displayName ||
        fallback.display_name ||
        fallback.name ||
        fallback.email ||
        enrollment?.email ||
        userNumberLabel(enrollment?.userId || fallback.id || '');
      const email = enrollment?.email || fallback.email || '';
      const progressPct = Math.round(Number(enrollment?.progressPct) || 0);
      const where = this.whereFor(progressPct);

      return {
        enrollmentId: Number(enrollment?.id || enrollment?.enrollmentId) || 0,
        userId: Number(enrollment?.userId || fallback.id) || 0,
        name,
        email,
        initials: initialsFromName(name || email),
        progressPct,
        whereLabel: where.label,
        whereInk: where.ink,
        enrolled: formatJoined(enrollment?.enrolledAt),
      };
    },

    upsertStudent(row) {
      if (!row?.enrollmentId) {
        return;
      }

      const existingIndex = this.students.findIndex(
        (student) =>
          Number(student.enrollmentId) === Number(row.enrollmentId) ||
          (row.email &&
            String(student.email || '').toLowerCase() === String(row.email).toLowerCase())
      );

      if (existingIndex >= 0) {
        this.students.splice(existingIndex, 1, { ...this.students[existingIndex], ...row });
        return;
      }

      this.students.unshift(row);
      this.enrolledCount = Math.max(this.students.length, Number(this.enrolledCount) + 1);
    },

    async resolveTargetUser() {
      if (this.selected?.id) {
        return {
          id: parseInt(String(this.selected.id), 10) || 0,
          user: this.selected,
        };
      }

      const input = String(this.query || '').trim();
      if (!input) {
        return { id: 0, user: null };
      }

      if (/^\d+$/.test(input)) {
        const users = await searchUsers(input, 1);
        return { id: parseInt(input, 10), user: users[0] || null };
      }

      const users = await searchUsers(input, 10);
      if (!users.length) {
        return { id: 0, user: null };
      }

      const lowered = input.toLowerCase();
      const exact = users.find(
        (user) =>
          String(user.email || '').toLowerCase() === lowered ||
          String(user.display_name || '').toLowerCase() === lowered
      );
      const match = exact || users[0];

      return {
        id: match?.id ? parseInt(String(match.id), 10) : 0,
        user: match || null,
      };
    },

    async addStudent() {
      if (!this.canAdd || !this.courseId) {
        return;
      }

      this.busy = true;
      this.showSuggestions = false;

      try {
        const match = await this.resolveTargetUser();
        if (!match.id) {
          window.MintLMS?.toast?.error(i18n.invalidUser);
          return;
        }

        const enrollment = await mintApi(`courses/${this.courseId}/enroll`, {
          method: 'POST',
          body: JSON.stringify({ user_id: match.id }),
        });

        const row = this.mapEnrollmentToRow(enrollment, match.user || {});
        this.upsertStudent(row);

        this.query = '';
        this.selected = null;
        this.suggestions = [];
        window.MintLMS?.toast?.success(i18n.added);

        // Reconcile with server list (authoritative).
        await this.reloadFromServer();
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || i18n.addFailed);
      } finally {
        this.busy = false;
      }
    },

    confirmDialogFocusables(selector) {
      const dialog = document.querySelector(selector);
      if (!dialog) {
        return [];
      }
      return Array.from(
        dialog.querySelectorAll('button, input, [href], [tabindex]:not([tabindex="-1"])')
      ).filter((el) => {
        if (el.disabled || el.getAttribute('aria-hidden') === 'true') {
          return false;
        }
        return el.tabIndex !== -1;
      });
    },

    trapRemoveConfirmFocus(event) {
      if (!this.removeConfirm.open || event.key !== 'Tab') {
        return;
      }
      const nodes = this.confirmDialogFocusables('#mint-students-remove-dialog');
      if (!nodes.length) {
        return;
      }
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

    restoreRemoveConfirmFocus(trigger) {
      this.$nextTick(() => {
        if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
          trigger.focus();
        }
      });
    },

    cancelRemoveConfirm() {
      if (!this.removeConfirm.open) {
        return;
      }
      const resolve = this.removeConfirm._resolver;
      const trigger = this.removeConfirm.trigger;
      this.removeConfirm.open = false;
      this.removeConfirm._resolver = null;
      this.removeConfirm.trigger = null;
      this.removeConfirm.student = null;
      if (typeof resolve === 'function') {
        resolve(false);
      }
      this.restoreRemoveConfirmFocus(trigger);
    },

    acceptRemoveConfirm() {
      if (!this.removeConfirm.open) {
        return;
      }
      const resolve = this.removeConfirm._resolver;
      const trigger = this.removeConfirm.trigger;
      this.removeConfirm.open = false;
      this.removeConfirm._resolver = null;
      this.removeConfirm.trigger = null;
      if (typeof resolve === 'function') {
        resolve(true);
      }
      this.restoreRemoveConfirmFocus(trigger);
    },

    confirmRemoveStudent(student) {
      const studentName =
        String(student?.name || '').trim() || i18n.untitledStudent;
      const courseTitle =
        String(this.courseTitle || '').trim() || i18n.untitledCourse;
      return new Promise((resolve) => {
        if (this.removeConfirm?._resolver) {
          this.removeConfirm._resolver(false);
        }
        this.removeConfirm = {
          open: true,
          title: i18n.removeStudentTitle,
          body: fillI18n(
            i18n.removeStudentBody,
            studentName,
            courseTitle
          ),
          student,
          trigger: document.activeElement,
          _resolver: resolve,
        };
        this.$nextTick(() => {
          document.getElementById('mint-students-remove-cancel')?.focus();
        });
      });
    },

    async removeStudent(student) {
      const enrollmentId = Number(student?.enrollmentId) || 0;
      if (!enrollmentId || this.busy) {
        return;
      }

      if (!(await this.confirmRemoveStudent(student))) {
        return;
      }

      this.busy = true;

      try {
        await mintApi(`enrollments/${enrollmentId}`, { method: 'DELETE' });
        this.students = this.students.filter(
          (entry) => Number(entry.enrollmentId) !== enrollmentId
        );
        this.enrolledCount = Math.max(0, Number(this.enrolledCount) - 1);
        window.MintLMS?.toast?.success(i18n.removed);
        await this.reloadFromServer();
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || i18n.removeFailed);
      } finally {
        this.busy = false;
      }
    },

    async fetchAllStudents() {
      const perPage = 100;
      const items = [];
      let page = 1;
      let total = Infinity;

      while (items.length < total && page <= 50) {
        const data = await mintApi(
          `courses/${this.courseId}/students?per_page=${perPage}&page=${page}`
        );
        const batch = Array.isArray(data?.items) ? data.items : [];
        total = Number(data?.total ?? items.length + batch.length) || 0;
        items.push(...batch);

        if (!batch.length || batch.length < perPage) {
          break;
        }

        page += 1;
      }

      return { items, total: Number.isFinite(total) ? total : items.length };
    },

    mapServerItem(item, index = 0) {
      const name = item.displayName || item.email || userNumberLabel(item.userId || '');
      const progressPct = Math.round(Number(item.progressPct) || 0);
      const where = this.whereFor(progressPct);

      return {
        enrollmentId: Number(item.enrollmentId) || 0,
        userId: Number(item.userId) || 0,
        name,
        email: item.email || '',
        initials: initialsFromName(name),
        progressPct,
        whereLabel: where.label,
        whereInk: where.ink,
        enrolled: formatJoined(item.enrolledAt),
        hueIdx: index,
      };
    },

    async reloadFromServer() {
      if (!this.courseId) {
        return;
      }

      try {
        const { items, total } = await this.fetchAllStudents();
        this.students = items.map((item, index) => this.mapServerItem(item, index));
        this.enrolledCount = Number(total ?? this.students.length) || 0;
      } catch (_error) {
        // Keep local state if reconcile fails.
      }
    },
  };
}

function initStudentsAdmin() {
  window.addEventListener('mint-export-students', exportStudentsCsv);
}

document.addEventListener('DOMContentLoaded', initStudentsAdmin);

function matchesQuery(haystack, query) {
  const q = String(query || '')
    .trim()
    .toLowerCase();
  if (!q) {
    return true;
  }
  return String(haystack || '')
    .toLowerCase()
    .includes(q);
}

function toggleId(list, id) {
  const value = Number(id) || 0;
  if (!value) {
    return list;
  }
  return list.includes(value) ? list.filter((item) => item !== value) : [...list, value];
}

function userLabel(user) {
  const name = String(user?.display_name || user?.name || '').trim();
  const login = String(user?.user_login || '').trim();
  if (name && login && name.toLowerCase() !== login.toLowerCase()) {
    return `${name} (${login})`;
  }
  return name || login || userNumberLabel(user?.id || '');
}

function mintCourseSettingsEnroll(config = {}) {
  const boot = config && typeof config === 'object' ? config : { courseId: config };
  return {
    courseId: Number(boot.courseId) || 0,
    canListUsers: boot.canListUsers === true,
    allUsers: [],
    assignedUsers: [],
    leftQuery: '',
    rightQuery: '',
    selectedLeft: [],
    selectedRight: [],
    busy: false,
    usersLoading: false,
    _leftSearchTimer: null,

    userLabel,

    async init() {
      if (!this.courseId) {
        return;
      }
      await this.loadAssigned();
      await this.loadUsers();
      this.$watch('leftQuery', () => {
        clearTimeout(this._leftSearchTimer);
        this._leftSearchTimer = setTimeout(() => {
          this.loadUsers();
        }, 280);
      });
    },

    availableUsers() {
      const assigned = new Set(this.assignedUsers.map((user) => Number(user.id)));
      return this.allUsers.filter((user) => !assigned.has(Number(user.id)));
    },

    filteredAvailable() {
      // Left query is server-searched via loadUsers(); keep list as returned.
      return this.availableUsers();
    },

    filteredAssigned() {
      return this.assignedUsers.filter((user) =>
        matchesQuery(`${userLabel(user)} ${user.email || ''}`, this.rightQuery)
      );
    },

    availableEmptyLabel() {
      const q = String(this.leftQuery || '').trim();
      if (this.usersLoading) {
        return t('studentsLoadingPeople');
      }
      if (q.length === 1) {
        return t('studentsSearchMinChars');
      }
      if (q.length >= 2) {
        return this.canListUsers ? t('studentsNoMatchingPeople') : t('studentsNoMatchingExactEmail');
      }
      return this.canListUsers ? t('studentsEnrollEmpty') : t('studentsEnrollEmptyExactEmail');
    },

    isLeftSelected(id) {
      return this.selectedLeft.includes(Number(id));
    },

    isRightSelected(id) {
      return this.selectedRight.includes(Number(id));
    },

    toggleLeft(id) {
      this.selectedLeft = toggleId(this.selectedLeft, id);
    },

    toggleRight(id) {
      this.selectedRight = toggleId(this.selectedRight, id);
    },

    async loadUsers() {
      this.usersLoading = true;
      try {
        const q = String(this.leftQuery || '').trim();
        const params = new URLSearchParams({
          per_page: '100',
          page: '1',
          for: 'enroll',
        });
        if (q) {
          params.set('q', q);
        }
        const data = await mintApi(`users?${params.toString()}`);
        this.allUsers = Array.isArray(data?.users) ? data.users : [];
      } catch (_error) {
        this.allUsers = [];
      } finally {
        this.usersLoading = false;
      }
    },

    async loadAssigned() {
      try {
        const data = await mintApi(`courses/${this.courseId}/students?per_page=100&page=1`);
        const items = Array.isArray(data?.items) ? data.items : [];
        this.assignedUsers = items.map((item) => ({
          id: Number(item.userId) || 0,
          enrollmentId: Number(item.enrollmentId) || 0,
          display_name: item.displayName || '',
          email: item.email || '',
          user_login: '',
        }));
      } catch (_error) {
        this.assignedUsers = [];
      }
    },

    async persistAssign(user) {
      const enrollment = await mintApi(`courses/${this.courseId}/enroll`, {
        method: 'POST',
        body: JSON.stringify({ user_id: user.id }),
      });
      this.assignedUsers = [
        ...this.assignedUsers.filter((row) => Number(row.id) !== Number(user.id)),
        {
          id: Number(user.id),
          enrollmentId: Number(enrollment?.id || enrollment?.enrollmentId) || 0,
          display_name: user.display_name || user.name || '',
          email: user.email || enrollment?.email || '',
          user_login: user.user_login || '',
        },
      ];
      this.selectedLeft = this.selectedLeft.filter((id) => id !== Number(user.id));
      await this.loadAssigned();
    },

    async persistUnassign(user) {
      const enrollmentId = Number(user?.enrollmentId) || 0;
      if (!enrollmentId) {
        return;
      }
      await mintApi(`enrollments/${enrollmentId}`, { method: 'DELETE' });
      this.assignedUsers = this.assignedUsers.filter((row) => Number(row.id) !== Number(user.id));
      this.selectedRight = this.selectedRight.filter((id) => id !== Number(user.id));
    },

    async assignOne(user) {
      if (!user?.id || this.busy) {
        return;
      }
      this.busy = true;
      try {
        await this.persistAssign(user);
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsAssignFailed'));
        await this.loadAssigned();
      } finally {
        this.busy = false;
      }
    },

    async unassignOne(user) {
      if (!user?.enrollmentId || this.busy) {
        return;
      }
      this.busy = true;
      try {
        await this.persistUnassign(user);
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsUnassignFailed'));
        await this.loadAssigned();
      } finally {
        this.busy = false;
      }
    },

    async assignSelected() {
      if (this.busy || this.selectedLeft.length === 0) {
        return;
      }
      const ids = [...this.selectedLeft];
      this.busy = true;
      try {
        for (const id of ids) {
          const user = this.availableUsers().find((row) => Number(row.id) === Number(id));
          if (user) {
            await this.persistAssign(user);
          }
        }
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsAssignFailed'));
        await this.loadAssigned();
      } finally {
        this.busy = false;
      }
    },

    async unassignSelected() {
      if (this.busy || this.selectedRight.length === 0) {
        return;
      }
      const ids = [...this.selectedRight];
      this.busy = true;
      try {
        for (const id of ids) {
          const user = this.assignedUsers.find((row) => Number(row.id) === Number(id));
          if (user) {
            await this.persistUnassign(user);
          }
        }
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsUnassignFailed'));
        await this.loadAssigned();
      } finally {
        this.busy = false;
      }
    },
  };
}

function mintUserCourseEnroll(config = {}) {
  return {
    userId: Number(config.userId) || 0,
    courses: [],
    enrolled: [],
    leftQuery: '',
    rightQuery: '',
    selectedLeft: [],
    selectedRight: [],
    busy: false,

    async init() {
      await Promise.all([this.loadCourses(), this.loadEnrolled()]);
    },

    availableCourses() {
      const enrolledIds = new Set(this.enrolled.map((row) => Number(row.courseId)));
      return this.courses.filter((course) => !enrolledIds.has(Number(course.id)));
    },

    filteredAvailable() {
      return this.availableCourses().filter((course) => matchesQuery(course.title, this.leftQuery));
    },

    filteredEnrolled() {
      return this.enrolled.filter((course) => matchesQuery(course.courseTitle, this.rightQuery));
    },

    escapeHtml(value) {
      return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    },

    leftOptionsHtml() {
      return this.filteredAvailable()
        .map((course) => {
          const id = Number(course.id);
          const title = this.escapeHtml(course.title || courseNumberLabel(id));
          return `<option value="${id}">${title}</option>`;
        })
        .join('');
    },

    rightOptionsHtml() {
      return this.filteredEnrolled()
        .map((course) => {
          const id = Number(course.courseId);
          const title = this.escapeHtml(course.courseTitle || courseNumberLabel(id));
          return `<option value="${id}">${title}</option>`;
        })
        .join('');
    },

    captureLeft() {
      this.selectedLeft = Array.from(this.$refs.leftSelect?.selectedOptions || []).map((option) => Number(option.value));
    },

    captureRight() {
      this.selectedRight = Array.from(this.$refs.rightSelect?.selectedOptions || []).map((option) => Number(option.value));
    },

    isLeftSelected(id) {
      return this.selectedLeft.includes(Number(id));
    },

    isRightSelected(id) {
      return this.selectedRight.includes(Number(id));
    },

    toggleLeft(id) {
      this.selectedLeft = toggleId(this.selectedLeft, id);
    },

    toggleRight(id) {
      this.selectedRight = toggleId(this.selectedRight, id);
    },

    async loadCourses() {
      try {
        const data = await mintApi('courses?per_page=100');
        const items = Array.isArray(data?.items) ? data.items : [];
        this.courses = items.filter((course) => course.status !== 'trashed');
      } catch (_error) {
        this.courses = [];
      }
    },

    async loadEnrolled() {
      if (!this.userId) {
        this.enrolled = [];
        return;
      }
      try {
        const data = await mintApi(`users/${this.userId}/courses?per_page=100`);
        const items = Array.isArray(data?.items) ? data.items : [];
        this.enrolled = items.map((item) => ({
          enrollmentId: Number(item.enrollmentId) || 0,
          courseId: Number(item.courseId) || 0,
          courseTitle: item.courseTitle || courseNumberLabel(item.courseId),
        }));
      } catch (_error) {
        this.enrolled = [];
      }
    },

    async persistAssign(course) {
      const enrollment = await mintApi(`courses/${course.id}/enroll`, {
        method: 'POST',
        body: JSON.stringify({ user_id: this.userId }),
      });
      this.enrolled = [
        ...this.enrolled.filter((row) => Number(row.courseId) !== Number(course.id)),
        {
          enrollmentId: Number(enrollment?.id || enrollment?.enrollmentId) || 0,
          courseId: Number(course.id),
          courseTitle: course.title || courseNumberLabel(course.id),
        },
      ];
      this.selectedLeft = this.selectedLeft.filter((id) => id !== Number(course.id));
    },

    async persistUnassign(row) {
      const enrollmentId = Number(row?.enrollmentId) || 0;
      if (!enrollmentId) {
        return;
      }
      await mintApi(`enrollments/${enrollmentId}`, { method: 'DELETE' });
      this.enrolled = this.enrolled.filter((item) => Number(item.courseId) !== Number(row.courseId));
      this.selectedRight = this.selectedRight.filter((id) => id !== Number(row.courseId));
    },

    async assignOne(course) {
      if (!course?.id || this.busy) {
        return;
      }
      this.busy = true;
      try {
        await this.persistAssign(course);
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsEnrollCourseFailed'));
        await this.loadEnrolled();
      } finally {
        this.busy = false;
      }
    },

    async unassignOne(row) {
      if (!row?.enrollmentId || this.busy) {
        return;
      }
      this.busy = true;
      try {
        await this.persistUnassign(row);
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsRemoveCourseFailed'));
        await this.loadEnrolled();
      } finally {
        this.busy = false;
      }
    },

    async assignSelected() {
      this.captureLeft();
      if (this.busy || this.selectedLeft.length === 0) {
        return;
      }
      const ids = [...this.selectedLeft];
      this.busy = true;
      try {
        for (const id of ids) {
          const course = this.availableCourses().find((row) => Number(row.id) === Number(id));
          if (course) {
            await this.persistAssign(course);
          }
        }
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsEnrollCourseFailed'));
        await this.loadEnrolled();
      } finally {
        this.busy = false;
      }
    },

    async unassignSelected() {
      this.captureRight();
      if (this.busy || this.selectedRight.length === 0) {
        return;
      }
      const ids = [...this.selectedRight];
      this.busy = true;
      try {
        for (const id of ids) {
          const course = this.enrolled.find((row) => Number(row.courseId) === Number(id));
          if (course) {
            await this.persistUnassign(course);
          }
        }
      } catch (error) {
        window.MintLMS?.toast?.error(error?.message || t('studentsRemoveCourseFailed'));
        await this.loadEnrolled();
      } finally {
        this.busy = false;
      }
    },
  };
}

export {
  mintCourseStudents,
  mintCourseSettingsEnroll,
  mintUserCourseEnroll,
  initStudentsAdmin,
  exportStudentsCsv,
  searchUsers,
};
