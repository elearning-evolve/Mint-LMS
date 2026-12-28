export function joinRestUrl(base, path) {
  const normalizedBase = String(base || '').replace(/\/+$/, '');
  const normalizedPath = String(path || '').replace(/^\/+/, '');
  return `${normalizedBase}/${normalizedPath}`;
}

export function getAdminConfig() {
  return window.mintLmsAdmin || {
    restBase: '/wp-json/mintlms/v1',
    mediaBase: '/wp-json/wp/v2/media',
    nonce: '',
    urls: {},
    i18n: {},
  };
}

/** Translated string from wp_localize_script (mintLmsAdmin.i18n). */
export function t(key, fallback = '') {
  const bag = getAdminConfig().i18n || {};
  const value = bag[key];
  if (typeof value === 'string' && value !== '') return value;
  return fallback || key;
}

export function getStudentConfig() {
  return window.mintLmsStudent || {
    restUrl: '/wp-json/mintlms/v1',
    nonce: '',
    i18n: {},
  };
}

export async function mintApi(path, options = {}, config = getAdminConfig()) {
  const url = joinRestUrl(config.restBase, path);
  const headers = {
    'Content-Type': 'application/json',
    'X-WP-Nonce': config.nonce,
    ...(options.headers || {}),
  };

  const response = await fetch(url, { ...options, headers });
  let json = {};

  // 204 No Content (and some empty 200/201 bodies) have no JSON payload.
  if (response.status !== 204) {
    try {
      const text = await response.text();
      json = text ? JSON.parse(text) : {};
    } catch {
      json = {};
    }
  }

  if (!response.ok || json.success === false) {
    const message =
      json.error?.message ||
      json.message ||
      (typeof json.data?.message === 'string' ? json.data.message : '') ||
      response.statusText ||
      'Request failed';
    const error = new Error(message);
    error.details = json.error?.details || json.data?.details || null;
    error.params = json.data?.params || null;
    throw error;
  }

  return json.data ?? null;
}
