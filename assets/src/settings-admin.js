/**
 * Mint LMS Settings page Alpine desk — toggles, enrollment cards, certificate designer.
 *
 * @param {Record<string, unknown>} config
 */
export function mintSettings(config = {}) {
  const cfg = config && typeof config === 'object' ? config : {};
  const incoming = cfg.certificate && typeof cfg.certificate === 'object' ? cfg.certificate : {};

  return {
    enrollment: String(cfg.enrollment || 'free'),
    emailEnroll: !!cfg.emailEnroll,
    emailComplete: !!cfg.emailComplete,
    deleteDataOnUninstall: !!cfg.deleteDataOnUninstall,
    openSelect: null,
    pages: Array.isArray(cfg.pages) ? cfg.pages : [],
    dashboardId: Number(cfg.dashboardId || 0),
    catalogId: Number(cfg.catalogId || 0),
    playerId: Number(cfg.playerId || 0),
    certTemplate: String(cfg.certTemplate || ''),
    cert: {
      mode: incoming.mode === 'custom' ? 'custom' : 'design',
      design: String(incoming.design || 'classic'),
      logo_id: Number(incoming.logo_id || 0),
      signature_id: Number(incoming.signature_id || 0),
      logo_url: String(incoming.logo_url || ''),
      signature_url: String(incoming.signature_url || ''),
      accent: String(incoming.accent || '#5FE6AE'),
      title: String(incoming.title || 'Certificate of Completion'),
      line: String(incoming.line || 'has successfully completed'),
      signed_by: String(incoming.signed_by || ''),
      role: String(incoming.role || ''),
      paper: incoming.paper === 'letter' ? 'letter' : 'a4',
      orientation: incoming.orientation === 'portrait' ? 'portrait' : 'landscape',
      custom_html: String(incoming.custom_html || cfg.certTemplate || ''),
    },
    certBusy: false,
    certStatus: '',
    previewTimer: null,
    i18n: cfg.i18n && typeof cfg.i18n === 'object' ? cfg.i18n : {},

    init() {
      document.addEventListener('click', (e) => {
        if (!this.$el.contains(e.target)) {
          this.openSelect = null;
        }
      });
      this.queuePreview();
    },

    pageLabel(id) {
      const n = Number(id || 0);
      if (!n) {
        return this.i18n.selectPage || '— Select —';
      }
      const found = this.pages.find((p) => Number(p.id) === n);
      return found ? found.title : this.i18n.selectPage || '— Select —';
    },

    toggleSelect(key) {
      this.openSelect = this.openSelect === key ? null : key;
    },

    pickPage(key, id) {
      if (key === 'dashboard') {
        this.dashboardId = Number(id);
      } else if (key === 'catalog') {
        this.catalogId = Number(id);
      } else if (key === 'player') {
        this.playerId = Number(id);
      }
      this.openSelect = null;
    },

    pickEnrollment(value) {
      this.enrollment = String(value);
    },

    toggleEmailEnroll() {
      this.emailEnroll = !this.emailEnroll;
    },

    toggleEmailComplete() {
      this.emailComplete = !this.emailComplete;
    },

    toggleDeleteDataOnUninstall() {
      this.deleteDataOnUninstall = !this.deleteDataOnUninstall;
    },

    insertCertTag(tag) {
      const token = `{{${tag}}}`;
      const el = this.$refs.certTextarea;
      const current = String(this.cert.custom_html || '');
      if (!el) {
        this.cert.custom_html = `${current}${token}`;
        this.useCustomHtml();
        return;
      }
      const start = el.selectionStart ?? current.length;
      const end = el.selectionEnd ?? start;
      this.cert.custom_html = `${current.slice(0, start)}${token}${current.slice(end)}`;
      this.useCustomHtml();
      this.$nextTick(() => {
        el.focus();
        const pos = start + token.length;
        el.setSelectionRange(pos, pos);
      });
    },

    pickDesign(design) {
      this.cert.design = String(design);
      this.cert.mode = 'design';
      this.queuePreview();
    },

    pickAccent(color) {
      this.cert.accent = String(color || '#5FE6AE');
      this.queuePreview();
    },

    setPaper(paper) {
      this.cert.paper = paper === 'letter' ? 'letter' : 'a4';
      this.queuePreview();
    },

    setOrientation(orientation) {
      this.cert.orientation = orientation === 'portrait' ? 'portrait' : 'landscape';
      this.queuePreview();
    },

    useCustomHtml() {
      this.cert.mode = 'custom';
      this.queuePreview();
    },

    clearMedia(kind) {
      if (kind === 'logo') {
        this.cert.logo_id = 0;
        this.cert.logo_url = '';
      } else {
        this.cert.signature_id = 0;
        this.cert.signature_url = '';
      }
      this.queuePreview();
    },

    pickMedia(kind) {
      if (!window.wp || !window.wp.media) {
        return;
      }
      const frame = window.wp.media({
        title: kind === 'logo' ? 'Upload logo' : 'Upload signature',
        button: { text: 'Use this image' },
        multiple: false,
        library: { type: 'image' },
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        const url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
        if (kind === 'logo') {
          this.cert.logo_id = Number(attachment.id || 0);
          this.cert.logo_url = String(url || '');
        } else {
          this.cert.signature_id = Number(attachment.id || 0);
          this.cert.signature_url = String(url || '');
        }
        this.queuePreview();
      });
      frame.open();
    },

    queuePreview() {
      if (this.previewTimer) {
        clearTimeout(this.previewTimer);
      }
      this.previewTimer = setTimeout(() => {
        this.refreshPreview();
      }, 250);
    },

    certPayload() {
      return {
        mode: this.cert.mode,
        design: this.cert.design,
        logo_id: this.cert.logo_id,
        signature_id: this.cert.signature_id,
        accent: this.cert.accent,
        title: this.cert.title,
        line: this.cert.line,
        signed_by: this.cert.signed_by,
        role: this.cert.role,
        paper: this.cert.paper,
        orientation: this.cert.orientation,
        custom_html: this.cert.custom_html,
      };
    },

    async mintFetch(path, options = {}) {
      const admin = window.mintLmsAdmin || {};
      const response = await fetch(`${admin.restBase || ''}${path}`, {
        method: options.method || 'GET',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': admin.nonce || '',
        },
        body: options.body ? JSON.stringify(options.body) : undefined,
      });
      return response;
    },

    async refreshPreview() {
      const frame = this.$refs.certPreview;
      if (!frame) {
        return;
      }
      try {
        const response = await this.mintFetch('/certificate/preview', {
          method: 'POST',
          body: this.certPayload(),
        });
        const json = await response.json();
        const html = json && json.data && json.data.html ? String(json.data.html) : '';
        frame.onload = () => this.scalePreview();
        frame.srcdoc = html;
        this.$nextTick(() => this.scalePreview());
      } catch (error) {
        this.certStatus = 'Preview could not be updated.';
      }
    },

    scalePreview() {
      const wrap = this.$refs.certPreviewFrame;
      const frame = this.$refs.certPreview;
      if (!wrap || !frame) {
        return;
      }
      const landscape = this.cert.orientation !== 'portrait';
      const pageWidth = landscape ? 1122 : 794;
      const pageHeight = landscape ? 794 : 1122;
      const available = Math.max(wrap.clientWidth, 240);
      const scale = Math.min(1, available / pageWidth);
      frame.style.width = `${pageWidth}px`;
      frame.style.height = `${pageHeight}px`;
      frame.style.transform = `scale(${scale})`;
      wrap.style.height = `${Math.ceil(pageHeight * scale)}px`;
    },

    async saveCertificate() {
      this.certBusy = true;
      this.certStatus = '';
      try {
        const response = await this.mintFetch('/certificate/settings', {
          method: 'POST',
          body: this.certPayload(),
        });
        const json = await response.json();
        if (!response.ok || !json || json.success === false) {
          throw new Error('save failed');
        }
        this.certStatus = 'Certificate saved.';
      } catch (error) {
        this.certStatus = 'Certificate could not be saved.';
      } finally {
        this.certBusy = false;
      }
    },

    async downloadSamplePdf() {
      this.certBusy = true;
      this.certStatus = '';
      try {
        const response = await this.mintFetch('/certificate/sample', {
          method: 'POST',
          body: this.certPayload(),
        });
        if (!response.ok) {
          throw new Error('sample failed');
        }
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'certificate-sample.pdf';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
      } catch (error) {
        this.certStatus = 'Sample PDF could not be downloaded.';
      } finally {
        this.certBusy = false;
      }
    },
  };
}
