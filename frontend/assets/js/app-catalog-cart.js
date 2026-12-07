/* ---------- Catálogo público y carrito (clases ES6 conectadas a ApiClient) ---------- */

const isHex = h => /^#[0-9a-fA-F]{6}$/.test(h || '');

function shade(hex, f) { // f < 0 oscurece, f > 0 aclara
  const n = parseInt(hex.slice(1), 16);
  return '#' + [n >> 16, (n >> 8) & 255, n & 255]
    .map(v => Math.round(f < 0 ? v * (1 + f) : v + (255 - v) * f).toString(16).padStart(2, '0'))
    .join('');
}

const lum = hex => {
  const n = parseInt(hex.slice(1), 16);
  return (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;
};

class CatalogView {
  /**
   * Gestiona la personalización visual de la tienda, categorías, búsqueda, filtros y grilla del catálogo.
   */
  #apiClient;
  #toast;
  #categories = [];
  #products = [];
  #currentCategory = '';

  constructor({ apiClient, toast } = {}) {
    this.#apiClient = apiClient;
    this.#toast = toast;
    this.#bindEvents();
  }

  get categories() {
    return this.#categories;
  }

  get products() {
    return this.#products;
  }

  #bindEvents() {
    const chips = $('#chips');
    if (chips) {
      chips.onclick = e => {
        const b = e.target.closest('.chip');
        if (b) {
          this.#currentCategory = b.dataset.c;
          this.renderCatalog();
        }
      };
    }

    const sortSel = $('#sortSel');
    if (sortSel) sortSel.onchange = () => this.renderCatalog();

    const goCat = $('#goCat');
    if (goCat) {
      goCat.onclick = () => $('#v-catalog').scrollIntoView({ behavior: 'smooth' });
    }

    const goFeat = $('#goFeat');
    if (goFeat) {
      goFeat.onclick = () => {
        $('#bFeat').click();
        $('#v-catalog').scrollIntoView({ behavior: 'smooth' });
      };
    }

    const bSearch = $('#bSearch');
    if (bSearch) {
      bSearch.onclick = () => this.loadList('buscar_productos', { q: $('#searchInput').value });
    }

    const searchInput = $('#searchInput');
    if (searchInput) {
      searchInput.onkeydown = e => {
        if (e.key === 'Enter') $('#bSearch').click();
      };
    }

    const bAll = $('#bAll');
    if (bAll) bAll.onclick = () => this.loadList('obtener_vista_catalogo');

    const bFeat = $('#bFeat');
    if (bFeat) bFeat.onclick = () => this.loadList('obtener_destacados');
  }

  async loadStore() {
    const r = await this.#apiClient.get('obtener_tienda');
    if (!(r.success && r.data)) return;
    const d = r.data;
    const root = document.documentElement.style;
    const hero = $('.hero');
    $('#storeTitle').textContent = $('#bannerTitle').textContent = d.nombre_tienda;
    $('#bannerDesc').textContent = d.descripcion_tienda || '';
    $('#footName').textContent = d.nombre_tienda;
    $('#footContact').textContent = [d.correo_contacto, d.telefono_contacto].filter(Boolean).join(' · ');
    document.title = d.nombre_tienda + ' · Catálogo';

    const c1 = isHex(d.color_primario) ? d.color_primario : '#1F4E79';
    const c2 = isHex(d.color_secundario) ? d.color_secundario : '#FFF2CC';
    root.setProperty('--brand', c1);
    root.setProperty('--brand-d', shade(c1, -.25));
    root.setProperty('--brand-dd', shade(c1, -.45));
    root.setProperty('--brand-l', shade(c1, .25));
    root.setProperty('--sand', c2);
    root.setProperty('--accent', c2);
    root.setProperty('--acc', lum(c1) > .5 ? c1 : shade(c1, .55));

    const lg = $('#storeLogo');
    lg.onerror = () => {
      lg.hidden = true;
    };
    if (d.logo_url) {
      lg.src = d.logo_url;
      lg.hidden = false;
    } else {
      lg.hidden = true;
    }

    const ban = d.banner_url && !/["'()\\\s]/.test(d.banner_url) ? d.banner_url : '';
    hero.style.backgroundImage = ban ? `linear-gradient(135deg, ${shade(c1, -.45)}e6, ${c1}b3), url("${ban}")` : '';
    hero.style.backgroundSize = ban ? 'cover' : '';
    hero.style.backgroundPosition = ban ? 'center' : '';
  }

  async loadCats() {
    const r = await this.#apiClient.get('listar_categorias');
    this.#categories = r.success ? r.data : [];
    const opts = this.#categories.map(c => `<option value="${esc(c.id_categoria)}">${esc(c.nombre)}</option>`).join('');
    $('#pCat').innerHTML = opts;
    $('#fCat').innerHTML = '<option value="">Todas las categorías</option>' + opts;
  }

  renderCatalog() {
    const cs = [...new Set(this.#products.map(p => p.categoria).filter(Boolean))];
    $('#chips').innerHTML = ['', ...cs]
      .map(c => `<button class="chip ${c === this.#currentCategory ? 'on' : ''}" data-c="${esc(c)}">${c ? esc(c) : 'Todos'}</button>`)
      .join('');
    const s = $('#sortSel').value;
    const list = this.#products
      .filter(p => !this.#currentCategory || p.categoria === this.#currentCategory)
      .sort(
        s === 'asc' ? (a, b) => a.precio - b.precio
          : s === 'desc' ? (a, b) => b.precio - a.precio
            : s === 'name' ? (a, b) => a.nombre.localeCompare(b.nombre)
              : () => 0
      );
    $('#count').textContent = list.length + (list.length === 1 ? ' producto' : ' productos');
    $('#productGrid').innerHTML = list.length ? list.map((p, ix) => `
    <article class="card" style="--i:${Math.min(ix, 12)}">
      <div class="ph" onclick="showProduct(${+p.id_producto})">
        <img src="${esc(imageSrc(p))}" alt="${esc(p.nombre)}" width="400" height="300" loading="lazy" decoding="async" ${dat(p)}>
        ${+p.destacado ? '<span class="tag">Destacado</span>' : ''}${+p.stock > 0 && +p.stock <= 5 ? '<span class="tag low">Últimas unidades</span>' : ''}
      </div>
      <div class="b">
        <div class="m">${esc(p.marca)}</div>
        <h3 onclick="showProduct(${+p.id_producto})">${esc(p.nombre)}</h3>
        <div class="p">${money(p.precio)}</div>
        <div class="m">${esc(p.categoria)} · ${+p.stock > 0 ? p.stock + ' disponibles' : 'Agotado'}</div>
      </div>
      <div class="f"><button class="btn ghost full" onclick="showProduct(${+p.id_producto})">Ver detalles</button><button class="btn ok full" ${+p.stock > 0 ? '' : 'disabled title="Producto agotado"'} onclick="addCart(${+p.id_producto})">${+p.stock > 0 ? 'Agregar al carrito' : 'Agotado'}</button></div>
    </article>`).join('') : '<div class="empty">No encontramos productos con esos criterios.</div>';
  }

  renderCatalogSkeleton(n = 8) {
    const grid = $('#productGrid');
    if (!grid) return;
    grid.innerHTML = Array.from({ length: n }, () => `
    <article class="card skel" aria-hidden="true">
      <div class="skel-box skel-img"></div>
      <div class="b">
        <div class="skel-box skel-line w40"></div>
        <div class="skel-box skel-line w90"></div>
        <div class="skel-box skel-line w70"></div>
      </div>
      <div class="f">
        <div class="skel-box skel-line btn-h"></div>
        <div class="skel-box skel-line btn-h"></div>
      </div>
    </article>`).join('');
  }

  async loadList(action, params = {}) {
    this.renderCatalogSkeleton();
    const r = await this.#apiClient.get(action, params);
    if (!r.success) {
      $('#productGrid').innerHTML = '<div class="empty">No se pudieron cargar los productos. Intenta nuevamente.</div>';
      return this.#toast.show(r.error || 'Error al cargar productos', true);
    }
    this.#products = r.data;
    this.#currentCategory = '';
    this.renderCatalog();
  }

  renderHeroArt(list = []) {
    $('#heroArt').innerHTML = list.slice(0, 3)
      .map((p, i) => `<div class="hc hc${i}"><img src="${esc(imageSrc(p))}" alt="" ${dat(p)}><div><b>${esc(p.nombre)}</b><span>${money(p.precio)}</span></div></div>`)
      .join('');
  }
}

class CartManager {
  /**
   * Gestiona el estado del carrito, sincronización con backend, panel de pago y checkout.
   */
  #apiClient;
  #authManager;
  #walletManager;
  #toast;
  #getDrawer;
  #onCatalogReload;
  #onNavigate;
  #items = [];
  #address = { pais: '', ciudad: '', barrio: '', direccion: '' };
  #paymentMethod = 'Tarjeta crédito';
  #termsAccepted = false;
  #paying = false;

  constructor({
    apiClient,
    authManager,
    walletManager,
    toast,
    getDrawer = null,
    onCatalogReload = null,
    onNavigate = null
  } = {}) {
    this.#apiClient = apiClient;
    this.#authManager = authManager;
    this.#walletManager = walletManager;
    this.#toast = toast;
    this.#getDrawer = getDrawer;
    this.#onCatalogReload = onCatalogReload;
    this.#onNavigate = onNavigate;
  }

  get items() {
    return this.#items;
  }

  get termsAccepted() {
    return this.#termsAccepted;
  }

  set termsAccepted(value) {
    this.#termsAccepted = Boolean(value);
  }

  get paymentMethod() {
    return this.#paymentMethod;
  }

  set paymentMethod(value) {
    this.#paymentMethod = value;
  }

  setAddress(address) {
    this.#address = {
      pais: address?.pais || '',
      ciudad: address?.ciudad || '',
      barrio: address?.barrio || '',
      direccion: address?.direccion || ''
    };
  }

  paintBadge() {
    const n = this.#items.reduce((s, i) => s + +i.cantidad, 0);
    const b = $('#cartBadge');
    if (b) {
      b.textContent = n;
      b.hidden = !n;
    }
    this.#getDrawer?.()?.render(this.#items);
  }

  resetState() {
    this.#items = [];
    this.setAddress({});
    this.paintBadge();
  }

  async refreshCart() {
    if (!this.#authManager.isAuthenticated()) {
      this.#items = [];
      this.paintBadge();
      return;
    }
    const r = await this.#apiClient.get('ver_carrito');
    this.#items = r.success ? r.data : [];
    if (r.success && !Object.values(this.#address).some(Boolean)) {
      this.setAddress(r);
    }
    this.paintBadge();
  }

  async loadCart() {
    await Promise.all([this.refreshCart(), this.#walletManager.refreshSaldo()]);
    this.paintCart();
  }

  paintCart() {
    const box = $('#cartBox');
    if (!box) return;
    if (!this.#items.length) {
      box.innerHTML = '<div class="empty" style="padding:3rem 1rem"><p style="font-size:1.1rem;margin-bottom:1rem">Tu carrito está vacío</p><button class="btn" onclick="show(\'catalog\')">Ir al catálogo</button></div>';
      return;
    }
    const total = this.#items.reduce((s, i) => s + +i.subtotal, 0);
    const units = this.#items.reduce((s, i) => s + +i.cantidad, 0);
    box.innerHTML = `<div class="cartwrap"><div>
    ${this.#items.map(i => `<div class="ci">
      <img src="${esc(imageSrc(i))}" alt="" ${dat(i)}>
      <div class="ci-t"><strong>${esc(i.nombre)}</strong><span>${esc(i.marca)} · ${esc(i.categoria)}</span><span>${money(i.precio)} c/u</span></div>
      <div class="qty"><button aria-label="Quitar una unidad" onclick="setQty(${+i.id_producto},${+i.cantidad - 1})">−</button><span>${+i.cantidad}</span><button aria-label="Agregar una unidad" onclick="setQty(${+i.id_producto},${+i.cantidad + 1})" ${+i.cantidad >= +i.stock ? 'disabled title="Stock máximo alcanzado"' : ''}>+</button></div>
      <div class="ci-s">${money(i.subtotal)}</div>
      <button class="x" aria-label="Quitar ${esc(i.nombre)} del carrito" onclick="setQty(${+i.id_producto},0)">✕</button>
    </div>`).join('')}
    <div class="ci-foot"><button class="btn ghost sm" onclick="show('catalog')">← Seguir comprando</button><button class="btn ghost sm" onclick="askDelete('carrito',0,'')">Vaciar carrito</button></div>
  </div>
  <aside class="sum"><h3>Resumen del pedido</h3>
    <div class="line"><span>Productos (${units})</span><span>${money(total)}</span></div>
    <div class="line tot"><span>Total</span><span>${money(total)}</span></div>
    <div class="row2">
      <div class="fg"><label for="cPais">País</label><input id="cPais" maxlength="100" value="${esc(this.#address.pais)}" required></div>
      <div class="fg"><label for="cCiudad">Ciudad</label><input id="cCiudad" maxlength="100" value="${esc(this.#address.ciudad)}" required></div>
    </div>
    <div class="fg"><label for="cBarrio">Barrio</label><input id="cBarrio" maxlength="100" value="${esc(this.#address.barrio)}" required></div>
    <div class="fg"><label for="cDir">Dirección</label><input id="cDir" maxlength="255" value="${esc(this.#address.direccion)}" required></div>
    <div class="fg"><label for="cPay">Método de pago</label><select id="cPay">${[
      ['Tarjeta crédito', 'Tarjeta de crédito (simulado)'],
      ['PSE', 'PSE (simulado)'],
      ['Nequi', 'Nequi (simulado)'],
      ['Contraentrega', 'Contraentrega'],
      [PAY_DIGITAL, 'Dinero digital — Mi Billetera (simulado)']
    ].map(([val, lbl]) => `<option value="${esc(val)}" ${val === this.#paymentMethod ? 'selected' : ''}>${esc(lbl)}</option>`).join('')}</select></div>
    <div id="payInfo" aria-live="polite"></div>
    <div class="fg chk terms-row" id="cTermsRow"><label><input type="checkbox" id="cTerms" ${this.#termsAccepted ? 'checked' : ''}><span>He leído y acepto los <button type="button" class="linkbtn" data-terms>términos y condiciones</button></span></label></div>
    <button class="btn ok full" id="bCheckout">Confirmar pedido</button>
  </aside></div>`;

    $('#cPais').oninput = e => { this.#address.pais = e.target.value; };
    $('#cCiudad').oninput = e => { this.#address.ciudad = e.target.value; };
    $('#cBarrio').oninput = e => { this.#address.barrio = e.target.value; };
    $('#cDir').oninput = e => { this.#address.direccion = e.target.value; };
    $('#cPay').onchange = e => {
      this.#paymentMethod = e.target.value;
      this.paintPayInfo();
    };
    $('#cTerms').onchange = e => { this.#termsAccepted = e.target.checked; };
    $('#bCheckout').onclick = () => this.checkout();

    setupAddressAutocomplete('c');
    this.paintPayInfo();
  }

  async addItem(productId) {
    if (!this.#authManager.isAuthenticated()) {
      this.#toast.show('Inicia sesión para usar el carrito', true);
      return this.#authManager.open();
    }
    const r = await this.#apiClient.post('agregar_carrito', {
      id_producto: productId,
      cantidad: 1
    });
    if (!r.success) return this.#toast.show(r.error, true);
    await this.refreshCart();
    const drawer = this.#getDrawer?.();
    drawer?.flyToCart();
    setTimeout(() => drawer?.confirmAdd(productId), drawer?.flyDone ? 520 : 0);
  }

  async setQuantity(productId, quantity) { // quantity <= 0 quita el producto
    const r = await this.#apiClient.post('actualizar_carrito', {
      id_producto: productId,
      cantidad: quantity
    });
    if (!r.success) this.#toast.show(r.error, true);
    else if (quantity <= 0) this.#toast.show('Producto quitado del carrito');
    this.loadCart();
  }

  paintPayInfo() {
    const box = $('#payInfo');
    const btn = $('#bCheckout');
    if (!box || !btn) return;
    const total = this.#items.reduce((s, i) => s + +i.subtotal, 0);
    if (this.#paymentMethod !== PAY_DIGITAL) {
      box.innerHTML = '';
      btn.disabled = false;
      btn.textContent = 'Confirmar pedido';
      return;
    }
    if (this.#walletManager.balance === null) {
      box.innerHTML = '<div class="paybox"><span class="sub">Consultando tu saldo…</span></div>';
      btn.disabled = true;
      return;
    }
    const falta = total - this.#walletManager.balance;
    if (falta > 0) {
      box.innerHTML = `<div class="paybox low"><div class="line"><span>Tu saldo</span><b>${money(this.#walletManager.balance)}</b></div><div class="line"><span>Total del pedido</span><b>${money(total)}</b></div><div class="line"><span>Te faltan</span><b style="color:#ff8f86">${money(falta)}</b></div><button type="button" class="btn ghost sm" onclick="recargarFalta(${falta})">Recargar lo que falta</button></div>`;
      btn.disabled = true;
      btn.textContent = 'Saldo insuficiente';
    } else {
      box.innerHTML = `<div class="paybox ok"><div class="line"><span>Tu saldo</span><b>${money(this.#walletManager.balance)}</b></div><div class="line"><span>Total del pedido</span><b>− ${money(total)}</b></div><div class="line"><span>Saldo después de pagar</span><b>${money(this.#walletManager.balance - total)}</b></div></div>`;
      btn.disabled = false;
      btn.textContent = `Pagar ${money(total)} con dinero digital`;
    }
  }

  async rechargeMissing(falta) {
    await this.#walletManager.recargar(Math.min(RECARGA_MAX, Math.ceil(falta / 1000) * 1000));
  }

  async checkout() {
    if (this.#paying) return; // evita doble clic (el backend también lo bloquea)
    const addrOk = validateFieldList([
      [$('#cPais'), this.#address.pais.trim().length > 0, 'Indica el país de envío.'],
      [$('#cCiudad'), this.#address.ciudad.trim().length > 0, 'Indica la ciudad de envío.'],
      [$('#cBarrio'), this.#address.barrio.trim().length > 0, 'Indica el barrio de envío.'],
      [$('#cDir'), this.#address.direccion.trim().length > 0, 'Indica la dirección de entrega.']
    ]);
    if (!addrOk) return this.#toast.show('Completa los datos de envío antes de confirmar', true);

    if (!this.#termsAccepted) { // los términos son obligatorios para confirmar
      const row = $('#cTermsRow');
      if (row) {
        row.classList.remove('shake');
        void row.offsetWidth;
        row.classList.add('shake');
        $('#cTerms').focus();
      }
      return this.#toast.show('Acepta los términos y condiciones para confirmar el pedido', true);
    }

    const btn = $('#bCheckout');
    const txt = btn ? btn.textContent : '';
    const digital = this.#paymentMethod === PAY_DIGITAL;
    const tot = this.#items.reduce((s, i) => s + +i.subtotal, 0);

    this.#paying = true;
    if (btn) {
      btn.disabled = true;
      btn.textContent = digital ? 'Procesando pago…' : 'Confirmando…';
    }

    const r = await this.#apiClient.post('confirmar_pedido', {
      pais_envio: this.#address.pais.trim(),
      ciudad_envio: this.#address.ciudad.trim(),
      barrio_envio: this.#address.barrio.trim(),
      direccion_envio: this.#address.direccion.trim(),
      metodo_pago: this.#paymentMethod
    });
    this.#paying = false;

    const drawer = this.#getDrawer?.();
    if (!r.success) {
      if (btn) {
        btn.disabled = false;
        btn.textContent = txt;
      }
      if (digital && /saldo/i.test(r.error || '')) {
        await this.#walletManager.refreshSaldo();
        return drawer?.notice('Saldo insuficiente', `<p>${esc(r.error)}</p><p class="sub" style="margin-top:.5rem">No se descontó nada ni se reservó stock. Recarga tu saldo o elige otro método de pago.</p>`, [
          ['Elegir otro método', 'ghost', () => close('mInfo')],
          ['Ir a recargar', 'ok', () => {
            close('mInfo');
            this.#onNavigate?.('profile');
          }]
        ]);
      }
      return this.#toast.show(r.error, true);
    }

    this.#items = [];
    this.paintBadge();
    this.#onCatalogReload?.();

    if (digital && r.comprobante) {
      this.#walletManager.setBalance(r.saldo);
      drawer?.notice('¡Pago realizado!', `<p>Pagaste <b>${money(tot)}</b> con dinero digital. Tu pedido <b>#${r.id_pedido}</b> quedó en estado <b>PAGADO</b>.</p><p style="margin-top:.5rem">Comprobante: <b>${esc(r.comprobante)}</b><br>Saldo restante: <b>${money(r.saldo)}</b></p>${r.correo_enviado ? '' : '<p class="sub" style="margin-top:.5rem">No se pudo enviar la notificación por correo. Revisa la configuración SMTP o los permisos del destinatario.</p>'}`, [
        ['Ver mis pedidos', 'ghost', () => {
          close('mInfo');
          this.#onNavigate?.('orders');
        }],
        ['Ver comprobante', 'ok', () => {
          close('mInfo');
          this.#onNavigate?.('orders');
          this.#walletManager.verComprobante(+r.id_pedido);
        }]
      ]);
    } else {
      drawer?.notice('¡Pedido confirmado!', `<p>Tu pedido <b>#${r.id_pedido}</b> por <b>${money(tot)}</b> quedó registrado. Puedes seguir su estado en “Mis pedidos”.</p>${r.correo_enviado ? '' : '<p class="sub" style="margin-top:.5rem">No se pudo enviar la notificación por correo. Revisa la configuración SMTP o los permisos del destinatario.</p>'}`);
    }
    this.#onNavigate?.('orders');
  }
}

/* ---------- Instancias y puentes globales de compatibilidad ---------- */
const catalogView = new CatalogView({
  apiClient,
  toast: toastManager
});

const cartManager = new CartManager({
  apiClient,
  authManager,
  walletManager,
  toast: toastManager,
  getDrawer: () => window.TechnoStore.drawerUI || null,
  onCatalogReload: () => catalogView.loadList('listar_catalogo'),
  onNavigate: view => show(view)
});

const loadStore = () => catalogView.loadStore();
const loadCats = () => catalogView.loadCats();
const renderCatalog = () => catalogView.renderCatalog();
const loadList = (action, params) => catalogView.loadList(action, params);
const heroArt = list => catalogView.renderHeroArt(list);

const paintBadge = () => cartManager.paintBadge();
const resetCartState = () => cartManager.resetState();
const setCartAddress = address => cartManager.setAddress(address);
const refreshCart = () => cartManager.refreshCart();
const loadCart = () => cartManager.loadCart();
const paintCart = () => cartManager.paintCart();
const addCart = id => cartManager.addItem(id);
const setQty = (id, n) => cartManager.setQuantity(id, n);
const paintPayInfo = () => cartManager.paintPayInfo();
const recargarFalta = falta => cartManager.rechargeMissing(falta);
const checkout = () => cartManager.checkout();

Object.assign(window.TechnoStore, {
  CatalogView,
  CartManager,
  catalogView,
  cartManager
});
