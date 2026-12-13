import { $, closeModal, dat, esc, imageSrc, money, openModal } from '../core/dom.js';

export class DrawerUI {
  #cartStore;
  #sessionStore;
  #onOpenAuth;
  #onGoToCart;
  #onSearch;
  #onQuantityChange = null;
  #lastAddBtn = null;
  #flyDone = false;
  #lastUnits = 0;

  constructor({
    cartStore,
    sessionStore,
    onOpenAuth = null,
    onGoToCart = null,
    onSearch = null
  }) {
    this.#cartStore = cartStore;
    this.#sessionStore = sessionStore;
    this.#onOpenAuth = onOpenAuth;
    this.#onGoToCart = onGoToCart;
    this.#onSearch = onSearch;
    this.#cartStore.subscribe(() => this.syncFromStore());
    this.#bindEvents();
  }

  get flyDone() {
    return this.#flyDone;
  }

  setQuantityHandler(handler) {
    this.#onQuantityChange = handler;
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

    document.addEventListener('keydown', event => {
      if (event.key === 'Escape') this.close();
    });

    document.addEventListener('click', event => {
      this.#lastAddBtn = event.target.closest('button');
    }, true);

    const hSearchForm = $('#hSearchForm');
    if (hSearchForm) {
      hSearchForm.onsubmit = event => {
        event.preventDefault();
        this.#onSearch?.($('#hSearch').value.trim());
      };
    }

    const drawer = $('#drawer');
    if (drawer) {
      drawer.addEventListener('click', event => {
        const target = event.target.closest('[data-action]');
        if (!target || target.disabled) return;
        const action = target.dataset.action;
        if (action === 'drawer-login') {
          this.close();
          this.#onOpenAuth?.();
        } else if (action === 'drawer-checkout') {
          this.close();
          this.#onGoToCart?.();
        } else if (action === 'cart-dec') {
          this.#onQuantityChange?.(Number(target.dataset.id), Number(target.dataset.qty) - 1);
        } else if (action === 'cart-inc') {
          this.#onQuantityChange?.(Number(target.dataset.id), Number(target.dataset.qty) + 1);
        }
      });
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

  syncFromStore() {
    const units = this.#cartStore.units;
    const badge = $('#cartBadge');
    if (badge) {
      badge.textContent = units;
      badge.hidden = !units;
    }
    this.render();
  }

  render() {
    const body = $('#dBody');
    const foot = $('#dFoot');
    if (!body || !foot) return;

    if (!this.#sessionStore.isAuthenticated()) {
      body.innerHTML = '<div class="empty">Inicia sesión para guardar productos en tu carrito.</div>';
      foot.innerHTML = '<button class="btn full" data-action="drawer-login">Iniciar sesión</button>';
      this.#lastUnits = 0;
      return;
    }

    const items = this.#cartStore.items;
    if (!items.length) {
      body.innerHTML = '<div class="empty">Tu carrito está vacío.</div>';
      foot.innerHTML = '';
      this.#lastUnits = 0;
      return;
    }

    const total = this.#cartStore.total;
    const units = this.#cartStore.units;

    body.innerHTML = items.map(i => `<div class="di">
    <img src="${esc(imageSrc(i))}" alt="${esc(i.nombre)}" width="64" height="52" decoding="async" ${dat(i)}>
    <div><strong>${esc(i.nombre)}</strong><span>${money(i.precio)} c/u</span>
      <div class="qty" style="width:max-content"><button aria-label="Quitar una unidad" data-action="cart-dec" data-id="${+i.id_producto}" data-qty="${+i.cantidad}">−</button><span>${+i.cantidad}</span><button aria-label="Agregar una unidad" data-action="cart-inc" data-id="${+i.id_producto}" data-qty="${+i.cantidad}" ${+i.cantidad >= +i.stock ? 'disabled title="Stock máximo alcanzado"' : ''}>+</button></div></div>
    <b>${money(i.subtotal)}</b></div>`).join('');

    foot.innerHTML = `<div class="line tot"><span>Total (${units})</span><span>${money(total)}</span></div><button class="btn ok full" data-action="drawer-checkout">Ir a pagar</button>`;

    if (units > this.#lastUnits) {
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

  notice(title, html, btns = [['Entendido', 'ok', () => closeModal('mInfo')]]) {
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
    openModal('mInfo');
  }

  confirmAdd(productId) {
    const it = this.#cartStore.findItem(productId);
    if (!it) return;
    const total = this.#cartStore.total;
    this.notice(
      'Añadido al carrito',
      `<div class="addok"><img src="${esc(imageSrc(it))}" alt="" ${dat(it)}><div><strong>${esc(it.nombre)}</strong><span>${+it.cantidad} en tu carrito · Total ${money(total)}</span></div></div>`,
      [
        ['Seguir comprando', 'ghost', () => closeModal('mInfo')],
        ['Ver carrito', 'ok', () => {
          closeModal('mInfo');
          this.open();
        }]
      ]
    );
  }

  flyToCart() {
    this.#flyDone = false;
    const img = this.#lastAddBtn?.closest('.card')?.querySelector('.ph img');
    if (!img || this.#reduceMotion()) return;
    const a = img.getBoundingClientRect();
    const t = $('#navCart').getBoundingClientRect();
    const clone = img.cloneNode();
    Object.assign(clone.style, {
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
    document.body.append(clone);
    this.#flyDone = true;
    const dx = t.left + t.width / 2 - (a.left + a.width / 2);
    const dy = t.top + t.height / 2 - (a.top + a.height / 2);
    clone.animate([
      { transform: 'none', opacity: 1 },
      { transform: `translate(${dx * 0.6}px,${dy * 0.5 - 40}px) scale(.45)`, opacity: 0.95, offset: 0.55 },
      { transform: `translate(${dx}px,${dy}px) scale(.05)`, opacity: 0.2 }
    ], {
      duration: 600,
      easing: 'cubic-bezier(.45,0,.75,.4)'
    }).onfinish = () => clone.remove();
  }
}
