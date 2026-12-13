import { $, closeModal, dat, esc, imageSrc, money, setupAddressAutocomplete, validateFieldList } from '../core/dom.js';
import { PAY_DIGITAL, RECARGA_MAX } from './session-wallet-views.js';

export class CartManager {
  #cartService;
  #orderService;
  #cartStore;
  #sessionStore;
  #walletManager;
  #drawerUI;
  #apiClient;
  #toast;
  #onCatalogReload;
  #onNavigate;
  #onAskClear;
  #onOpenAuth;
  #paying = false;

  constructor({
    cartService,
    orderService,
    cartStore,
    sessionStore,
    walletManager,
    drawerUI,
    apiClient,
    toast,
    onCatalogReload = null,
    onNavigate = null,
    onAskClear = null,
    onOpenAuth = null
  }) {
    this.#cartService = cartService;
    this.#orderService = orderService;
    this.#cartStore = cartStore;
    this.#sessionStore = sessionStore;
    this.#walletManager = walletManager;
    this.#drawerUI = drawerUI;
    this.#apiClient = apiClient;
    this.#toast = toast;
    this.#onCatalogReload = onCatalogReload;
    this.#onNavigate = onNavigate;
    this.#onAskClear = onAskClear;
    this.#onOpenAuth = onOpenAuth;
    this.#bindCartBoxEvents();
  }

  #bindCartBoxEvents() {
    const box = $('#cartBox');
    if (!box) return;
    box.addEventListener('click', event => {
      const target = event.target.closest('[data-action]');
      if (!target || target.disabled) return;
      const action = target.dataset.action;
      const id = Number(target.dataset.id);
      if (action === 'go-catalog') this.#onNavigate?.('catalog');
      else if (action === 'cart-dec') this.setQuantity(id, Number(target.dataset.qty) - 1);
      else if (action === 'cart-inc') this.setQuantity(id, Number(target.dataset.qty) + 1);
      else if (action === 'cart-remove') this.setQuantity(id, 0);
      else if (action === 'cart-clear') this.#onAskClear?.();
      else if (action === 'recharge-missing') this.rechargeMissing(Number(target.dataset.amount));
    });
  }

  async refreshCart() {
    if (!this.#sessionStore.isAuthenticated()) {
      this.#cartStore.reset();
      return;
    }
    const r = await this.#cartService.fetchCart();
    if (r.success && !this.#cartStore.hasAddress()) {
      this.#cartStore.setAddress(r);
    }
    this.#cartStore.setItems(r.success ? r.data : []);
  }

  async loadCart() {
    await Promise.all([this.refreshCart(), this.#walletManager.refreshSaldo()]);
    this.paintCart();
  }

  paintCart() {
    const box = $('#cartBox');
    if (!box) return;
    const items = this.#cartStore.items;
    if (!items.length) {
      box.innerHTML = '<div class="empty" style="padding:3rem 1rem"><p style="font-size:1.1rem;margin-bottom:1rem">Tu carrito está vacío</p><button class="btn" data-action="go-catalog">Ir al catálogo</button></div>';
      return;
    }

    const total = this.#cartStore.total;
    const units = this.#cartStore.units;
    const address = this.#cartStore.address;
    const paymentMethod = this.#cartStore.paymentMethod;
    const termsAccepted = this.#cartStore.termsAccepted;

    box.innerHTML = `<div class="cartwrap"><div>
    ${items.map(i => `<div class="ci">
      <img src="${esc(imageSrc(i))}" alt="" ${dat(i)}>
      <div class="ci-t"><strong>${esc(i.nombre)}</strong><span>${esc(i.marca)} · ${esc(i.categoria)}</span><span>${money(i.precio)} c/u</span></div>
      <div class="qty"><button aria-label="Quitar una unidad" data-action="cart-dec" data-id="${+i.id_producto}" data-qty="${+i.cantidad}">−</button><span>${+i.cantidad}</span><button aria-label="Agregar una unidad" data-action="cart-inc" data-id="${+i.id_producto}" data-qty="${+i.cantidad}" ${+i.cantidad >= +i.stock ? 'disabled title="Stock máximo alcanzado"' : ''}>+</button></div>
      <div class="ci-s">${money(i.subtotal)}</div>
      <button class="x" aria-label="Quitar ${esc(i.nombre)} del carrito" data-action="cart-remove" data-id="${+i.id_producto}">✕</button>
    </div>`).join('')}
    <div class="ci-foot"><button class="btn ghost sm" data-action="go-catalog">← Seguir comprando</button><button class="btn ghost sm" data-action="cart-clear">Vaciar carrito</button></div>
  </div>
  <aside class="sum"><h3>Resumen del pedido</h3>
    <div class="line"><span>Productos (${units})</span><span>${money(total)}</span></div>
    <div class="line tot"><span>Total</span><span>${money(total)}</span></div>
    <div class="row2">
      <div class="fg"><label for="cPais">País</label><input id="cPais" maxlength="100" value="${esc(address.pais)}" required></div>
      <div class="fg"><label for="cCiudad">Ciudad</label><input id="cCiudad" maxlength="100" value="${esc(address.ciudad)}" required></div>
    </div>
    <div class="fg"><label for="cBarrio">Barrio</label><input id="cBarrio" maxlength="100" value="${esc(address.barrio)}" required></div>
    <div class="fg"><label for="cDir">Dirección</label><input id="cDir" maxlength="255" value="${esc(address.direccion)}" required></div>
    <div class="fg"><label for="cPay">Método de pago</label><select id="cPay">${[
      ['Tarjeta crédito', 'Tarjeta de crédito (simulado)'],
      ['PSE', 'PSE (simulado)'],
      ['Nequi', 'Nequi (simulado)'],
      ['Contraentrega', 'Contraentrega'],
      [PAY_DIGITAL, 'Dinero digital — Mi Billetera (simulado)']
    ].map(([val, lbl]) => `<option value="${esc(val)}" ${val === paymentMethod ? 'selected' : ''}>${esc(lbl)}</option>`).join('')}</select></div>
    <div id="payInfo" aria-live="polite"></div>
    <div class="fg chk terms-row" id="cTermsRow"><label><input type="checkbox" id="cTerms" ${termsAccepted ? 'checked' : ''}><span>He leído y acepto los <button type="button" class="linkbtn" data-terms>términos y condiciones</button></span></label></div>
    <button class="btn ok full" id="bCheckout">Confirmar pedido</button>
  </aside></div>`;

    $('#cPais').oninput = e => this.#cartStore.setAddressField('pais', e.target.value);
    $('#cCiudad').oninput = e => this.#cartStore.setAddressField('ciudad', e.target.value);
    $('#cBarrio').oninput = e => this.#cartStore.setAddressField('barrio', e.target.value);
    $('#cDir').oninput = e => this.#cartStore.setAddressField('direccion', e.target.value);
    $('#cPay').onchange = e => {
      this.#cartStore.setPaymentMethod(e.target.value);
      this.paintPayInfo();
    };
    $('#cTerms').onchange = e => this.#cartStore.setTermsAccepted(e.target.checked);
    $('#bCheckout').onclick = () => this.checkout();

    setupAddressAutocomplete('c', this.#apiClient);
    this.paintPayInfo();
  }

  async addItem(productId) {
    if (!this.#sessionStore.isAuthenticated()) {
      this.#toast.show('Inicia sesión para usar el carrito', true);
      return this.#onOpenAuth?.();
    }
    const r = await this.#cartService.addItem(productId, 1);
    if (!r.success) return this.#toast.show(r.error, true);
    await this.refreshCart();
    this.#drawerUI.flyToCart();
    setTimeout(() => this.#drawerUI.confirmAdd(productId), this.#drawerUI.flyDone ? 520 : 0);
  }

  async setQuantity(productId, quantity) {
    const r = await this.#cartService.updateQuantity(productId, quantity);
    if (!r.success) this.#toast.show(r.error, true);
    else if (quantity <= 0) this.#toast.show('Producto quitado del carrito');
    this.loadCart();
  }

  paintPayInfo() {
    const box = $('#payInfo');
    const btn = $('#bCheckout');
    if (!box || !btn) return;
    const total = this.#cartStore.total;
    if (this.#cartStore.paymentMethod !== PAY_DIGITAL) {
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
      box.innerHTML = `<div class="paybox low"><div class="line"><span>Tu saldo</span><b>${money(this.#walletManager.balance)}</b></div><div class="line"><span>Total del pedido</span><b>${money(total)}</b></div><div class="line"><span>Te faltan</span><b style="color:#ff8f86">${money(falta)}</b></div><button type="button" class="btn ghost sm" data-action="recharge-missing" data-amount="${falta}">Recargar lo que falta</button></div>`;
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
    if (this.#paying) return;
    const address = this.#cartStore.address;
    const addrOk = validateFieldList([
      [$('#cPais'), address.pais.trim().length > 0, 'Indica el país de envío.'],
      [$('#cCiudad'), address.ciudad.trim().length > 0, 'Indica la ciudad de envío.'],
      [$('#cBarrio'), address.barrio.trim().length > 0, 'Indica el barrio de envío.'],
      [$('#cDir'), address.direccion.trim().length > 0, 'Indica la dirección de entrega.']
    ]);
    if (!addrOk) return this.#toast.show('Completa los datos de envío antes de confirmar', true);

    if (!this.#cartStore.termsAccepted) {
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
    const digital = this.#cartStore.paymentMethod === PAY_DIGITAL;
    const tot = this.#cartStore.total;

    this.#paying = true;
    if (btn) {
      btn.disabled = true;
      btn.textContent = digital ? 'Procesando pago…' : 'Confirmando…';
    }

    const r = await this.#orderService.checkout({
      pais_envio: address.pais.trim(),
      ciudad_envio: address.ciudad.trim(),
      barrio_envio: address.barrio.trim(),
      direccion_envio: address.direccion.trim(),
      metodo_pago: this.#cartStore.paymentMethod
    });
    this.#paying = false;

    if (!r.success) {
      if (btn) {
        btn.disabled = false;
        btn.textContent = txt;
      }
      if (digital && /saldo/i.test(r.error || '')) {
        await this.#walletManager.refreshSaldo();
        return this.#drawerUI.notice(
          'Saldo insuficiente',
          `<p>${esc(r.error)}</p><p class="sub" style="margin-top:.5rem">No se descontó nada ni se reservó stock. Recarga tu saldo o elige otro método de pago.</p>`,
          [
            ['Elegir otro método', 'ghost', () => closeModal('mInfo')],
            ['Ir a recargar', 'ok', () => {
              closeModal('mInfo');
              this.#onNavigate?.('profile');
            }]
          ]
        );
      }
      return this.#toast.show(r.error, true);
    }

    this.#cartStore.setItems([]);
    this.#onCatalogReload?.();

    if (digital && r.comprobante) {
      this.#walletManager.setBalance(r.saldo);
      this.#drawerUI.notice(
        '¡Pago realizado!',
        `<p>Pagaste <b>${money(tot)}</b> con dinero digital. Tu pedido <b>#${r.id_pedido}</b> quedó en estado <b>PAGADO</b>.</p><p style="margin-top:.5rem">Comprobante: <b>${esc(r.comprobante)}</b><br>Saldo restante: <b>${money(r.saldo)}</b></p>${r.correo_enviado ? '' : '<p class="sub" style="margin-top:.5rem">No se pudo enviar la notificación por correo. Revisa la configuración SMTP o los permisos del destinatario.</p>'}`,
        [
          ['Ver mis pedidos', 'ghost', () => {
            closeModal('mInfo');
            this.#onNavigate?.('orders');
          }],
          ['Ver comprobante', 'ok', () => {
            closeModal('mInfo');
            this.#onNavigate?.('orders');
            this.#walletManager.verComprobante(+r.id_pedido);
          }]
        ]
      );
    } else {
      this.#drawerUI.notice(
        '¡Pedido confirmado!',
        `<p>Tu pedido <b>#${r.id_pedido}</b> por <b>${money(tot)}</b> quedó registrado. Puedes seguir su estado en “Mis pedidos”.</p>${r.correo_enviado ? '' : '<p class="sub" style="margin-top:.5rem">No se pudo enviar la notificación por correo. Revisa la configuración SMTP o los permisos del destinatario.</p>'}`
      );
    }
    this.#onNavigate?.('orders');
  }
}
