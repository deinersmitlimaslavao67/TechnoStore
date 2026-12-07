/* ---------- Carrito lateral (DrawerUI), búsqueda del header, modales y arranque ---------- */

class DrawerUI {
  /**
   * Gestiona el cajón lateral del carrito, modales informativos, búsqueda del encabezado y animaciones de añadido.
   */
  #getCartItems;
  #isAuthenticated;
  #onOpenAuth;
  #onGoToCart;
  #onSearch;
  #lastAddBtn = null;
  #flyDone = false;
  #lastUnits = 0;

  constructor({
    getCartItems = () => [],
    isAuthenticated = () => false,
    onOpenAuth = null,
    onGoToCart = null,
    onSearch = null
  } = {}) {
    this.#getCartItems = getCartItems;
    this.#isAuthenticated = isAuthenticated;
    this.#onOpenAuth = onOpenAuth;
    this.#onGoToCart = onGoToCart;
    this.#onSearch = onSearch;
    this.#bindEvents();
  }

  get flyDone() {
    return this.#flyDone;
  }

  #reduceMotion() {
    return matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  #bindEvents() {
    const navCart = $('#navCart');
    if (navCart) navCart.onclick = () => this.open();

    const dClose = $('#dClose');
    const scrim = $('#scrim');
    if (dClose) dClose.onclick = () => this.close();
    if (scrim) scrim.onclick = () => this.close();

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') this.close();
    });

    document.addEventListener('click', e => {
      this.#lastAddBtn = e.target.closest('button');
    }, true);

    const hSearchForm = $('#hSearchForm');
    if (hSearchForm) {
      hSearchForm.onsubmit = e => {
        e.preventDefault();
        const q = $('#hSearch').value.trim();
        this.#onSearch?.(q);
      };
    }
  }

  open() {
    const drawer = $('#drawer');
    const scrim = $('#scrim');
    if (drawer) {
      drawer.classList.add('on');
      drawer.setAttribute('aria-hidden', 'false');
    }
    if (scrim) scrim.hidden = false;
  }

  close() {
    const drawer = $('#drawer');
    const scrim = $('#scrim');
    if (drawer) {
      drawer.classList.remove('on');
      drawer.setAttribute('aria-hidden', 'true');
    }
    if (scrim) scrim.hidden = true;
  }

  render(items = this.#getCartItems()) {
    const body = $('#dBody');
    const foot = $('#dFoot');
    if (!body || !foot) return;

    if (!this.#isAuthenticated()) {
      body.innerHTML = '<div class="empty">Inicia sesión para guardar productos en tu carrito.</div>';
      foot.innerHTML = '<button class="btn full" id="dLogin">Iniciar sesión</button>';
      $('#dLogin').onclick = () => {
        this.close();
        this.#onOpenAuth?.();
      };
      this.#lastUnits = 0;
      return;
    }

    if (!items.length) {
      body.innerHTML = '<div class="empty">Tu carrito está vacío.</div>';
      foot.innerHTML = '';
      this.#lastUnits = 0;
      return;
    }

    const total = items.reduce((s, i) => s + +i.subtotal, 0);
    const units = items.reduce((s, i) => s + +i.cantidad, 0);

    body.innerHTML = items.map(i => `<div class="di">
    <img src="${esc(imageSrc(i))}" alt="${esc(i.nombre)}" width="64" height="52" decoding="async" ${dat(i)}>
    <div><strong>${esc(i.nombre)}</strong><span>${money(i.precio)} c/u</span>
      <div class="qty" style="width:max-content"><button aria-label="Quitar una unidad" onclick="setQty(${+i.id_producto},${+i.cantidad - 1})">−</button><span>${+i.cantidad}</span><button aria-label="Agregar una unidad" onclick="setQty(${+i.id_producto},${+i.cantidad + 1})" ${+i.cantidad >= +i.stock ? 'disabled title="Stock máximo alcanzado"' : ''}>+</button></div></div>
    <b>${money(i.subtotal)}</b></div>`).join('');

    foot.innerHTML = `<div class="line tot"><span>Total (${units})</span><span>${money(total)}</span></div><button class="btn ok full" id="dGo">Ir a pagar</button>`;
    $('#dGo').onclick = () => {
      this.close();
      this.#onGoToCart?.();
    };

    if (units > this.#lastUnits) { // pulso del contador al sumar unidades
      ['#cartBadge', '#navCart'].forEach(sel => {
        const el = $(sel);
        if (!el) return;
        el.classList.remove('bump');
        void el.offsetWidth;
        el.classList.add('bump');
      });
    }
    this.#lastUnits = units;
  }

  notice(title, html, btns = [['Entendido', 'ok', () => close('mInfo')]]) {
    $('#infTitle').textContent = title;
    $('#infBody').innerHTML = html;
    const box = $('#infBtns');
    box.innerHTML = '';
    btns.forEach(([t, c, f]) => {
      const b = document.createElement('button');
      b.className = 'btn ' + c;
      b.textContent = t;
      b.onclick = f;
      box.append(b);
    });
    open('mInfo');
  }

  confirmAdd(productId) {
    const items = this.#getCartItems();
    const it = items.find(i => +i.id_producto === productId);
    if (!it) return;
    const total = items.reduce((s, i) => s + +i.subtotal, 0);
    this.notice(
      'Añadido al carrito',
      `<div class="addok"><img src="${esc(imageSrc(it))}" alt="" ${dat(it)}><div><strong>${esc(it.nombre)}</strong><span>${+it.cantidad} en tu carrito · Total ${money(total)}</span></div></div>`,
      [
        ['Seguir comprando', 'ghost', () => close('mInfo')],
        ['Ver carrito', 'ok', () => {
          close('mInfo');
          this.open();
        }]
      ]
    );
  }

  flyToCart() {
    this.#flyDone = false;
    const img = this.#lastAddBtn && this.#lastAddBtn.closest('.card') && this.#lastAddBtn.closest('.card').querySelector('.ph img');
    if (!img || this.#reduceMotion()) return;
    const a = img.getBoundingClientRect();
    const t = $('#navCart').getBoundingClientRect();
    const c = img.cloneNode();
    Object.assign(c.style, {
      position: 'fixed',
      left: a.left + 'px',
      top: a.top + 'px',
      width: a.width + 'px',
      height: a.height + 'px',
      objectFit: 'cover',
      borderRadius: '14px',
      zIndex: 300,
      pointerEvents: 'none',
      margin: 0
    });
    document.body.append(c);
    this.#flyDone = true;
    const dx = t.left + t.width / 2 - (a.left + a.width / 2);
    const dy = t.top + t.height / 2 - (a.top + a.height / 2);
    c.animate([
      { transform: 'none', opacity: 1 },
      { transform: `translate(${dx * .6}px,${dy * .5 - 40}px) scale(.45)`, opacity: .95, offset: .55 },
      { transform: `translate(${dx}px,${dy}px) scale(.05)`, opacity: .2 }
    ], {
      duration: 600,
      easing: 'cubic-bezier(.45,0,.75,.4)'
    }).onfinish = () => c.remove();
  }
}

/* ---------- Instancia DrawerUI y puentes globales ---------- */
const drawerUI = new DrawerUI({
  getCartItems: () => cartManager.items,
  isAuthenticated: () => authManager.isAuthenticated(),
  onOpenAuth: () => authManager.open(),
  onGoToCart: () => show('cart'),
  onSearch: q => {
    show('catalog');
    $('#searchInput').value = q;
    catalogView.loadList(q ? 'buscar_productos' : 'listar_catalogo', q ? { q } : {});
    $('#v-catalog').scrollIntoView({ behavior: 'smooth' });
  }
});

const openDrawer = () => drawerUI.open();
const closeDrawer = () => drawerUI.close();
const paintDrawer = () => drawerUI.render();
const notice = (title, html, btns) => drawerUI.notice(title, html, btns);
const confirmAdd = id => drawerUI.confirmAdd(id);
const flyToCart = () => drawerUI.flyToCart();

Object.assign(window.TechnoStore, {
  DrawerUI,
  drawerUI
});

/* ---------- Términos y condiciones ---------- */
document.addEventListener('click', e => {
  if (e.target.closest('[data-terms]')) {
    e.preventDefault();
    openTerms();
  }
});

function openTerms() {
  const contact = $('#footContact').textContent.trim() || 'el correo de contacto de la tienda';
  $$('.tcContact').forEach(el => { el.textContent = contact; });
  $('#mTerms .mc').scrollTop = 0;
  $('#tcBar').style.width = '0';
  open('mTerms');
}

$('#mTerms .mc').addEventListener('scroll', e => {
  const m = e.currentTarget;
  $('#tcBar').style.width = (m.scrollTop / Math.max(1, m.scrollHeight - m.clientHeight) * 100) + '%';
});

$('#tcAll').onclick = function() {
  const all = $$('#mTerms details');
  const openAll = all.some(d => !d.open);
  all.forEach(d => { d.open = openAll; });
  this.textContent = openAll ? 'Contraer todo' : 'Expandir todo';
};

$('#tcAccept').onclick = () => {
  cartManager.termsAccepted = true;
  $$('#rTerms,#cTerms').forEach(c => { c.checked = true; });
  close('mTerms');
  toast('Términos y condiciones aceptados');
};

/* ---------- Animaciones al hacer scroll ---------- */
let lastHeaderScroll = window.scrollY;
let headerDirection = 0;
let headerDirectionDistance = 0;

document.addEventListener('scroll', () => {
  const header = $('header');
  const current = window.scrollY;
  const mobile = matchMedia('(max-width: 860px)').matches;
  const catalogActive = $('#v-catalog').classList.contains('on');
  const modalOpen = $$('.modal.on').length > 0;
  const delta = current - lastHeaderScroll;
  const direction = Math.sign(delta);
  header.classList.toggle('stuck', current > 8);
  if (direction === headerDirection) headerDirectionDistance += Math.abs(delta);
  else {
    headerDirection = direction;
    headerDirectionDistance = Math.abs(delta);
  }
  if (!mobile || !catalogActive || modalOpen || current < 40) {
    header.classList.remove('header-hidden');
  } else if (headerDirection === 1 && headerDirectionDistance > 8 && current > 100) {
    header.classList.add('header-hidden');
  } else if (headerDirection === -1 && headerDirectionDistance > 8) {
    header.classList.remove('header-hidden');
  }
  lastHeaderScroll = current;
}, { passive: true });

if (!matchMedia('(prefers-reduced-motion: reduce)').matches && typeof IntersectionObserver === 'function') {
  const io = new IntersectionObserver(es => es.forEach(en => {
    if (!en.isIntersecting) return;
    en.target.classList.add('in');
    io.unobserve(en.target);
    en.target.addEventListener('transitionend', () => {
      en.target.style.transitionDelay = '';
    }, { once: true });
  }), { threshold: .15 });

  $$('.perks-in>div, .sh, .chips, .foot-in').forEach((el, i) => {
    el.classList.add('reveal');
    el.style.transitionDelay = (i % 4) * 80 + 'ms';
    io.observe(el);
  });
}

/* ---------- Arranque de la aplicación ---------- */
(async () => {
  Loader.start('Cargando tienda…', 0);
  try {
    await authManager.syncSession();
    catalogView.loadStore();
    await catalogView.loadCats();
    await catalogView.loadList('listar_catalogo');
  } finally {
    Loader.stop();
  }
  apiClient.get('obtener_destacados').then(r => catalogView.renderHeroArt(r.success ? r.data : []));
})();
