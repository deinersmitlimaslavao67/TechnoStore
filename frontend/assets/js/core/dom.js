export const $ = selector => document.querySelector(selector);
export const $$ = selector => [...document.querySelectorAll(selector)];

export const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;'
}[char]));

export const money = amount => '$' + Number(amount || 0).toLocaleString('es-CO');
export const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

export const isHex = hex => /^#[0-9a-fA-F]{6}$/.test(hex || '');

export function shade(hex, factor) {
  const n = parseInt(hex.slice(1), 16);
  return '#' + [n >> 16, (n >> 8) & 255, n & 255]
    .map(v => Math.round(factor < 0 ? v * (1 + factor) : v + (255 - v) * factor).toString(16).padStart(2, '0'))
    .join('');
}

export const lum = hex => {
  const n = parseInt(hex.slice(1), 16);
  return (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;
};

export async function busy(button, promise) {
  if (button) {
    button.classList.add('loading');
    button.disabled = true;
  }
  try {
    return await promise;
  } finally {
    if (button) {
      button.classList.remove('loading');
      button.disabled = false;
    }
  }
}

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

export function art(data) {
  const name = data.n || '';
  const category = (data.c || '').toLowerCase();
  let hash = 0;
  for (const ch of name) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
  const [a, b] = PALETA[hash % PALETA.length];
  const white = 'fill="#fff" fill-opacity=".93"';
  let icon;

  if (category.includes('celular')) {
    icon = `<rect x="155" y="38" width="90" height="190" rx="16" ${white}/><rect x="164" y="54" width="72" height="150" rx="6" fill="${a}" fill-opacity=".55"/><circle cx="200" cy="216" r="5" fill="${a}"/>`;
  } else if (category.includes('comput')) {
    icon = `<rect x="110" y="58" width="180" height="120" rx="9" ${white}/><rect x="120" y="68" width="160" height="100" rx="4" fill="${a}" fill-opacity=".55"/><path d="M80 190h240l-14 24H94z" ${white}/>`;
  } else if (category.includes('audio')) {
    icon = `<path d="M120 160a80 80 0 0 1 160 0" fill="none" stroke="#fff" stroke-opacity=".93" stroke-width="14" stroke-linecap="round"/><rect x="104" y="150" width="34" height="68" rx="14" ${white}/><rect x="262" y="150" width="34" height="68" rx="14" ${white}/>`;
  } else if (category.includes('gaming')) {
    icon = `<rect x="105" y="85" width="190" height="105" rx="46" ${white}/><path d="M146 120v36M128 138h36" stroke="${a}" stroke-width="9" stroke-linecap="round"/><circle cx="246" cy="128" r="9" fill="${a}"/><circle cx="268" cy="150" r="9" fill="${b}"/>`;
  } else if (category.includes('hogar')) {
    icon = `<path d="M110 150l90-72 90 72v78H110z" ${white}/><rect x="176" y="170" width="48" height="58" rx="6" fill="${a}" fill-opacity=".6"/>`;
  } else {
    icon = `<path d="M120 100l80-38 80 38v90l-80 38-80-38z" ${white}/><path d="M120 100l80 38 80-38M200 138v90" stroke="${a}" stroke-width="6" fill="none"/>`;
  }

  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient></defs><rect width="400" height="300" fill="url(#g)"/><circle cx="335" cy="45" r="90" fill="#fff" fill-opacity=".07"/><circle cx="55" cy="285" r="110" fill="#fff" fill-opacity=".06"/>${icon}<text x="200" y="274" text-anchor="middle" font-family="Arial,sans-serif" font-size="22" font-weight="700" fill="#fff" fill-opacity=".92">${esc(data.m || '')}</text></svg>`;
  return 'data:image/svg+xml,' + encodeURIComponent(svg);
}

export const dat = product => `data-n="${esc(product.nombre)}" data-c="${esc(product.categoria)}" data-m="${esc(product.marca)}"`;
export const imageSrc = product => product.imagen_url || art({ n: product.nombre, c: product.categoria, m: product.marca });

export function bindImageFallbacks() {
  document.addEventListener('error', event => {
    const img = event.target;
    if (img.tagName === 'IMG' && img.dataset.n !== undefined && !img.dataset.fb) {
      img.dataset.fb = '1';
      img.src = art(img.dataset);
    }
  }, true);
}

export function clearFieldError(input) {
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

export function showFieldError(input, message) {
  if (!input) return;
  clearFieldError(input);
  const id = 'err-' + (input.id || Math.random().toString(36).slice(2, 8));
  const el = document.createElement('div');
  el.className = 'field-err';
  el.id = id;
  el.setAttribute('role', 'alert');
  el.textContent = message;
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

export function clearFormErrors(form) {
  if (!form) return;
  form.querySelectorAll('[aria-invalid="true"]').forEach(clearFieldError);
  form.querySelectorAll('.field-err').forEach(el => el.remove());
}

export function validateFieldList(checks) {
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

let countryOptions = null;
const cityOptionsCache = new Map();

async function loadCountries() {
  if (countryOptions) return countryOptions;
  const codes = 'AF AL DZ AD AO AG AR AM AU AT AZ BS BD BB BY BE BZ BJ BT BO BA BW BR BN BG BF BI CV KH CM CA CF TD CL CN CO KM CG CR CI HR CU CY CZ DK DJ DM DO EC EG SV GQ ER EE SZ ET FJ FI FR GA GM GE DE GH GR GD GT GN GW GY HT HN HU IS IN ID IR IQ IE IL IT JM JP JO KZ KE KI KP KR KW KG LA LV LB LS LR LY LI LT LU MG MW MY MV ML MT MH MR MU MX FM MD MC MN ME MA MZ MM NA NR NP NL NZ NI NE NG MK NO OM PK PW PA PG PY PE PH PL PT QA RO RU RW KN LC VC WS SM ST SA SN RS SC SL SG SK SI SB SO ZA SS ES LK SD SR SE CH SY TJ TZ TH TL TG TO TT TN TR TM TV UG UA AE GB US UY UZ VU VA VE VN YE ZM ZW';
  const displayNames = new Intl.DisplayNames(['es'], { type: 'region' });
  countryOptions = codes.split(' ').map(code => {
    try {
      return displayNames.of(code);
    } catch {
      return code;
    }
  }).filter(Boolean).sort((a, b) => a.localeCompare(b, 'es'));
  return countryOptions;
}

async function loadCities(apiClient, country, query = '') {
  if (!country || !query.trim()) return [];
  const key = country + '\0' + query.trim().toLowerCase();
  if (cityOptionsCache.has(key)) return cityOptionsCache.get(key);
  const r = await apiClient.get('obtener_ciudades', { pais: country, q: query.trim() });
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
    } else if (e.key === 'Escape') {
      closeList();
    }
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

export function setupAddressAutocomplete(prefix, apiClient) {
  const country = $('#' + prefix + 'Pais');
  const city = $('#' + prefix + 'Ciudad');
  if (!country || !city) return;
  bindAddressAutocomplete(country, loadCountries);
  bindAddressAutocomplete(city, async () => loadCities(apiClient, country.value.trim(), city.value.trim()), country, true);
}

export const openModal = id => $('#' + id)?.classList.add('on');
export const closeModal = id => $('#' + id)?.classList.remove('on');

export function bindModalDismiss() {
  $$('[data-close]').forEach(button => {
    button.onclick = () => button.closest('.modal')?.classList.remove('on');
  });
  $$('.modal').forEach(modal => {
    modal.addEventListener('mousedown', event => {
      if (event.target === modal) modal.classList.remove('on');
    });
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') $$('.modal.on').forEach(modal => modal.classList.remove('on'));
  });
}
