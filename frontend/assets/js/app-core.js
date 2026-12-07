/* ---------- Núcleo compartido: ApiClient, LoadingOverlay, ToastManager y utilidades ---------- */

class ApiClient {
  /**
   * Centraliza las peticiones HTTP GET y POST hacia el endpoint principal de la tienda.
   */
  constructor({ endpoint = 'backend/endpoints/api.php', loader = null, silentActions = [] } = {}) {
    this.endpoint = endpoint;
    this.loader = loader;
    this.silentActions = new Set(silentActions);
  }

  async request(action, params = {}, method = 'GET') {
    const spin = this.loader && !this.silentActions.has(action);
    if (spin) this.loader.start(null, 250); // solo aparece si la respuesta tarda más de 250 ms
    try {
      const options = {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      };
      let url = this.endpoint;
      if (method === 'GET') {
        const query = new URLSearchParams({ action });
        Object.entries(params || {}).forEach(([key, value]) => {
          if (value !== undefined && value !== null) query.append(key, value);
        });
        url += '?' + query;
      } else {
        const body = new FormData();
        body.append('action', action);
        Object.entries(params || {}).forEach(([key, value]) => {
          if (value !== undefined && value !== null) body.append(key, value);
        });
        options.body = body;
      }

      const response = await this.fetchResource(url, options);
      const result = await response.json();
      if (!response.ok && result.success !== false) {
        return { success: false, error: result.error || 'HTTP ' + response.status };
      }
      return result;
    } catch (error) {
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

  call(action, params = {}, post = false) {
    return post ? this.post(action, params) : this.get(action, params);
  }

  fetchResource(url, options = {}) {
    return fetch(url, { credentials: 'same-origin', ...options });
  }
}

class LoadingOverlay {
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

class ToastManager {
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

/* ---------- Instancias núcleo y namespace controlado ---------- */
const Loader = new LoadingOverlay();
const toastManager = new ToastManager();
const apiClient = new ApiClient({
  loader: Loader,
  silentActions: ['obtener_ciudades', 'sesion']
});
const api = (action, params = {}, post = false) => apiClient.call(action, params, post);
const toast = (message, isError = false) => toastManager.show(message, isError);

window.TechnoStore = {
  ApiClient,
  LoadingOverlay,
  ToastManager,
  apiClient,
  Loader,
  toastManager
};

/* ---------- Utilidades DOM, formato y asincronía ---------- */
const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;'
}[c]));
const money = n => '$' + Number(n || 0).toLocaleString('es-CO');
const sleep = ms => new Promise(r => setTimeout(r, ms));

/* Botón con círculo giratorio mientras dura una promesa */
async function busy(btn, p) {
  if (btn) {
    btn.classList.add('loading');
    btn.disabled = true;
  }
  try {
    return await p;
  } finally {
    if (btn) {
      btn.classList.remove('loading');
      btn.disabled = false;
    }
  }
}

/* ---------- Imágenes de respaldo por categoría ---------- */
const PALETA = [
  ['#1F4E79', '#3d8bd1'],
  ['#6a3fb5', '#b07cf0'],
  ['#0f8b6d', '#4cd1a3'],
  ['#c0562b', '#f2a65a'],
  ['#b0306a', '#f06fa4'],
  ['#2b3a8c', '#5a7bf0'],
  ['#2e7d8c', '#58c3d6'],
  ['#7a5c12', '#e0b84a']
];

function art(d) {
  const n = d.n || '',
    c = (d.c || '').toLowerCase();
  let k = 0;
  for (const ch of n) k = (k * 31 + ch.charCodeAt(0)) >>> 0;
  const [a, b] = PALETA[k % PALETA.length], W = 'fill="#fff" fill-opacity=".93"';
  let ic;
  if (c.includes('celular')) ic = `<rect x="155" y="38" width="90" height="190" rx="16" ${W}/><rect x="164" y="54" width="72" height="150" rx="6" fill="${a}" fill-opacity=".55"/><circle cx="200" cy="216" r="5" fill="${a}"/>`;
  else if (c.includes('comput')) ic = `<rect x="110" y="58" width="180" height="120" rx="9" ${W}/><rect x="120" y="68" width="160" height="100" rx="4" fill="${a}" fill-opacity=".55"/><path d="M80 190h240l-14 24H94z" ${W}/>`;
  else if (c.includes('audio')) ic = `<path d="M120 160a80 80 0 0 1 160 0" fill="none" stroke="#fff" stroke-opacity=".93" stroke-width="14" stroke-linecap="round"/><rect x="104" y="150" width="34" height="68" rx="14" ${W}/><rect x="262" y="150" width="34" height="68" rx="14" ${W}/>`;
  else if (c.includes('gaming')) ic = `<rect x="105" y="85" width="190" height="105" rx="46" ${W}/><path d="M146 120v36M128 138h36" stroke="${a}" stroke-width="9" stroke-linecap="round"/><circle cx="246" cy="128" r="9" fill="${a}"/><circle cx="268" cy="150" r="9" fill="${b}"/>`;
  else if (c.includes('hogar')) ic = `<path d="M110 150l90-72 90 72v78H110z" ${W}/><rect x="176" y="170" width="48" height="58" rx="6" fill="${a}" fill-opacity=".6"/>`;
  else ic = `<path d="M120 100l80-38 80 38v90l-80 38-80-38z" ${W}/><path d="M120 100l80 38 80-38M200 138v90" stroke="${a}" stroke-width="6" fill="none"/>`;
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient></defs><rect width="400" height="300" fill="url(#g)"/><circle cx="335" cy="45" r="90" fill="#fff" fill-opacity=".07"/><circle cx="55" cy="285" r="110" fill="#fff" fill-opacity=".06"/>${ic}<text x="200" y="274" text-anchor="middle" font-family="Arial,sans-serif" font-size="22" font-weight="700" fill="#fff" fill-opacity=".92">${esc(d.m || '')}</text></svg>`;
  return 'data:image/svg+xml,' + encodeURIComponent(svg);
}
const dat = p => `data-n="${esc(p.nombre)}" data-c="${esc(p.categoria)}" data-m="${esc(p.marca)}"`;
const imageSrc = p => p.imagen_url || art({ n: p.nombre, c: p.categoria, m: p.marca });
document.addEventListener('error', e => {
  const i = e.target;
  if (i.tagName === 'IMG' && i.dataset.n !== undefined && !i.dataset.fb) {
    i.dataset.fb = 1;
    i.src = art(i.dataset);
  }
}, true);

/* ---------- Validación inline accesible (ARIA) ---------- */
function clearFieldError(input) {
  if (!input) return;
  input.removeAttribute('aria-invalid');
  const errId = input.dataset.errId;
  if (errId) {
    const old = document.getElementById(errId);
    if (old) old.remove();
    input.removeAttribute('aria-describedby');
    delete input.dataset.errId;
  }
}

function showFieldError(input, msg) {
  if (!input) return;
  clearFieldError(input);
  const id = 'err-' + (input.id || Math.random().toString(36).slice(2, 8));
  const el = document.createElement('div');
  el.className = 'field-err';
  el.id = id;
  el.setAttribute('role', 'alert');
  el.textContent = msg;
  input.setAttribute('aria-invalid', 'true');
  input.setAttribute('aria-describedby', id);
  input.dataset.errId = id;
  const host = input.closest('.fg') || input.closest('.wrow') || input.parentElement;
  if (host && host.classList.contains('wrow')) host.insertAdjacentElement('afterend', el);
  else if (host) host.appendChild(el);
  else input.insertAdjacentElement('afterend', el);
  if (!input.dataset.errBound) {
    input.dataset.errBound = '1';
    input.addEventListener('input', () => clearFieldError(input));
    input.addEventListener('change', () => clearFieldError(input));
  }
}

function clearFormErrors(form) {
  if (!form) return;
  form.querySelectorAll('[aria-invalid="true"]').forEach(clearFieldError);
  form.querySelectorAll('.field-err').forEach(el => el.remove());
}

function validateFieldList(checks) {
  let firstBad = null;
  for (const [el, ok, msg] of checks) {
    if (!el) continue;
    if (!ok) {
      showFieldError(el, msg);
      if (!firstBad) firstBad = el;
    } else {
      clearFieldError(el);
    }
  }
  if (firstBad) firstBad.focus();
  return !firstBad;
}

/* ---------- Autocompletado de país y ciudad ---------- */
let countryOptions = null;
const cityOptionsCache = new Map();

async function loadCountries() {
  if (countryOptions) return countryOptions;
  const codes = 'AF AL DZ AD AO AG AR AM AU AT AZ BS BD BB BY BE BZ BJ BT BO BA BW BR BN BG BF BI CV KH CM CA CF TD CL CN CO KM CG CR CI HR CU CY CZ DK DJ DM DO EC EG SV GQ ER EE SZ ET FJ FI FR GA GM GE DE GH GR GD GT GN GW GY HT HN HU IS IN ID IR IQ IE IL IT JM JP JO KZ KE KI KP KR KW KG LA LV LB LS LR LY LI LT LU MG MW MY MV ML MT MH MR MU MX FM MD MC MN ME MA MZ MM NA NR NP NL NZ NI NE NG MK NO OM PK PW PA PG PY PE PH PL PT QA RO RU RW KN LC VC WS SM ST SA SN RS SC SL SG SK SI SB SO ZA SS ES LK SD SR SE CH SY TJ TZ TH TL TG TO TT TN TR TM TV UG UA AE GB US UY UZ VU VA VE VN YE ZM ZW';
  const displayNames = new Intl.DisplayNames(['es'], { type: 'region' });
  countryOptions = codes.split(' ').map(code => {
    try {
      return displayNames.of(code);
    } catch (e) {
      return code;
    }
  }).filter(Boolean).sort((a, b) => a.localeCompare(b, 'es'));
  return countryOptions;
}

async function loadCities(country, query = '') {
  if (!country || !query.trim()) return [];
  const key = country + '\0' + query.trim().toLowerCase();
  if (cityOptionsCache.has(key)) return cityOptionsCache.get(key);
  const r = await api('obtener_ciudades', {
    pais: country,
    q: query.trim()
  });
  const cities = r.success ? r.data : [];
  cityOptionsCache.set(key, cities);
  return cities;
}

function bindAddressAutocomplete(input, getOptions, countryInput = null, clearOnCountryChange = false) {
  if (!input || input.dataset.autocompleteBound) return;
  input.dataset.autocompleteBound = '1';
  input.parentElement.classList.add('autocomplete');
  const list = document.createElement('div');
  list.className = 'autocomplete-list';
  list.hidden = true;
  input.parentElement.appendChild(list);
  let active = -1;
  let options = [];
  let lastCountry = countryInput ? countryInput.value : '';

  const closeList = () => {
    list.hidden = true;
    active = -1;
  };
  const showList = values => {
    options = values.slice(0, 12);
    active = -1;
    list.innerHTML = options.map(value => `<button type="button">${esc(value)}</button>`).join('');
    list.hidden = options.length === 0;
    [...list.children].forEach((button, index) => {
      button.onmousedown = e => e.preventDefault();
      button.onclick = () => selectOption(index);
    });
  };
  const selectOption = index => {
    if (!options[index]) return;
    input.value = options[index];
    closeList();
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const refreshList = async () => {
    const query = input.value.trim().toLowerCase();
    const values = await getOptions();
    showList(values.filter(value => !query || value.toLowerCase().includes(query)));
  };
  input.addEventListener('input', refreshList);
  input.addEventListener('focus', refreshList);
  input.onkeydown = e => {
    const buttons = [...list.children];
    if (!buttons.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      active += e.key === 'ArrowDown' ? 1 : -1;
      if (active < 0) active = buttons.length - 1;
      if (active >= buttons.length) active = 0;
      buttons.forEach((button, index) => button.classList.toggle('active', index === active));
      buttons[active].scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter' && active >= 0) {
      e.preventDefault();
      selectOption(active);
    } else if (e.key === 'Escape') closeList();
  };
  input.onblur = () => setTimeout(closeList, 120);

  if (countryInput && clearOnCountryChange) {
    countryInput.addEventListener('input', () => {
      if (lastCountry !== countryInput.value) {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        lastCountry = countryInput.value;
      }
    });
  }
}

function setupAddressAutocomplete(prefix) {
  const country = $('#' + prefix + 'Pais');
  const city = $('#' + prefix + 'Ciudad');
  if (!country || !city) return;
  bindAddressAutocomplete(country, loadCountries);
  bindAddressAutocomplete(city, async () => loadCities(country.value.trim(), city.value.trim()), country, true);
}

setupAddressAutocomplete('r');
setupAddressAutocomplete('mp');
setupAddressAutocomplete('u');

/* ---------- Modales ---------- */
const open = id => $('#' + id).classList.add('on');
const close = id => $('#' + id).classList.remove('on');
$$('[data-close]').forEach(b => b.onclick = () => b.closest('.modal').classList.remove('on'));
$$('.modal').forEach(m => m.addEventListener('mousedown', e => {
  if (e.target === m) m.classList.remove('on');
}));
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') $$('.modal.on').forEach(m => m.classList.remove('on'));
});
