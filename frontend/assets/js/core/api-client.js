export class ApiClient {
  /**
   * Centraliza las peticiones HTTP GET y POST hacia el endpoint principal de la tienda.
   */
  constructor({ endpoint = 'backend/endpoints/api.php', loader = null, silentActions = [] } = {}) {
    this.endpoint = endpoint;
    this.loader = loader;
    this.silentActions = new Set(silentActions);
    this.csrfToken = window.__TECHNOSTORE_CSRF__ || null;
  }

  async ensureCsrfToken() {
    if (this.csrfToken) return this.csrfToken;
    try {
      const res = await this.fetchResource(`${this.endpoint}?action=csrf_token`, {
        method: 'GET',
        headers: { Accept: 'application/json' }
      });
      const data = await res.json();
      if (data && data.csrf_token) {
        this.csrfToken = data.csrf_token;
        window.__TECHNOSTORE_CSRF__ = data.csrf_token;
      }
    } catch {
      // Silencioso: el backend responderá 403 si falta CSRF
    }
    return this.csrfToken;
  }

  async request(action, params = {}, method = 'GET') {
    const spin = this.loader && !this.silentActions.has(action);
    if (spin) this.loader.start(null, 250);
    try {
      const headers = { Accept: 'application/json' };
      const options = {
        method,
        credentials: 'same-origin',
        headers
      };
      let url = this.endpoint;
      if (method === 'GET') {
        const query = new URLSearchParams({ action });
        Object.entries(params || {}).forEach(([key, value]) => {
          if (value !== undefined && value !== null) query.append(key, value);
        });
        url += '?' + query;
      } else {
        const token = await this.ensureCsrfToken();
        if (token) headers['X-CSRF-Token'] = token;
        const body = new FormData();
        body.append('action', action);
        Object.entries(params || {}).forEach(([key, value]) => {
          if (value !== undefined && value !== null) body.append(key, value);
        });
        options.body = body;
      }

      const response = await this.fetchResource(url, options);
      const result = await response.json();
      if (result && result.csrf_token) {
        this.csrfToken = result.csrf_token;
        window.__TECHNOSTORE_CSRF__ = result.csrf_token;
      }
      if (!response.ok && result.success !== false) {
        return { success: false, error: result.error || 'HTTP ' + response.status };
      }
      return result;
    } catch {
      return { success: false, error: 'No se pudo conectar con el servidor.' };
    } finally {
      if (spin) this.loader.stop();
    }
  }

  get(action, params = {}) {
    return this.request(action, params, 'GET');
  }

  post(action, params = {}) {
    return this.request(action, params, 'POST');
  }

  fetchResource(url, options = {}) {
    return fetch(url, { credentials: 'same-origin', ...options });
  }
}

export class LoadingOverlay {
  /**
   * Controla el indicador global de carga con retardo inicial y duración mínima visible.
   */
  #count = 0;
  #timer = null;
  #shownAt = 0;
  #boxSelector;
  #msgSelector;
  #defaultMessage;

  constructor({ boxSelector = '#loader', msgSelector = '#loaderMsg', defaultMessage = 'TechnoStore.' } = {}) {
    this.#boxSelector = boxSelector;
    this.#msgSelector = msgSelector;
    this.#defaultMessage = defaultMessage;
  }

  #box() {
    return document.querySelector(this.#boxSelector);
  }

  #paint(on) {
    const box = this.#box();
    if (!box) return;
    box.classList.toggle('on', on);
    box.setAttribute('aria-hidden', on ? 'false' : 'true');
  }

  start(message, delay = 150) {
    if (message) {
      const msgEl = document.querySelector(this.#msgSelector);
      if (msgEl) msgEl.textContent = message;
    }
    if (++this.#count === 1) {
      this.#timer = setTimeout(() => {
        this.#shownAt = Date.now();
        this.#paint(true);
      }, delay);
    }
  }

  stop() {
    if (this.#count > 0) this.#count--;
    if (this.#count > 0) return;
    clearTimeout(this.#timer);
    this.#timer = null;
    const box = this.#box();
    if (box && box.classList.contains('on')) {
      setTimeout(() => {
        if (this.#count === 0) {
          this.#paint(false);
          const msgEl = document.querySelector(this.#msgSelector);
          if (msgEl) msgEl.textContent = this.#defaultMessage;
        }
      }, Math.max(0, 300 - (Date.now() - this.#shownAt)));
    }
  }

  async track(promise, message, delay = 0) {
    this.start(message, delay);
    try {
      return await promise;
    } finally {
      this.stop();
    }
  }
}

export class ToastManager {
  /**
   * Renderiza notificaciones toast accesibles con rol ARIA adecuado.
   */
  #containerSelector;

  constructor({ containerSelector = '#toasts' } = {}) {
    this.#containerSelector = containerSelector;
  }

  show(message, isError = false) {
    const container = document.querySelector(this.#containerSelector);
    if (!container) return;
    const toastEl = document.createElement('div');
    toastEl.className = 'toast' + (isError ? ' err' : '');
    toastEl.setAttribute('role', isError ? 'alert' : 'status');

    const icon = document.createElement('span');
    icon.className = 'toast-ic';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = isError ? '✖' : '✔';

    const body = document.createElement('span');
    body.className = 'toast-b';
    const heading = document.createElement('strong');
    heading.textContent = isError ? 'Error:' : 'Listo:';
    body.append(heading, document.createTextNode(String(message)));

    toastEl.append(icon, body);
    container.append(toastEl);
    setTimeout(() => toastEl.remove(), isError ? 5500 : 3500);
  }
}
