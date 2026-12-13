import {
  $,
  $$,
  busy,
  clearFieldError,
  clearFormErrors,
  closeModal,
  esc,
  money,
  openModal,
  showFieldError,
  validateFieldList
} from '../core/dom.js';

export const PAY_DIGITAL = 'Dinero digital';
export const RECARGA_MAX = 10000000;
const SALDO_MAX = 15000000;
const WALLET_PAGE_SIZE = 5;
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const ORDER_STATE_PILL = {
  PENDIENTE: 'y',
  PAGADO: 'ok',
  ENVIADO: 'ok',
  ENTREGADO: 'ok',
  CANCELADO: 'low'
};

const fechaCorta = f => (f ? String(f).slice(0, 16).replace('T', ' ') : '');

export class WalletManager {
  #balance = null;
  #busy = false;
  #movements = [];
  #page = 1;
  #walletService;
  #sessionStore;
  #toast;
  #onBalanceChange;
  #onOpenProfile;

  constructor({ walletService, sessionStore, toast, onBalanceChange = null, onOpenProfile = null }) {
    this.#walletService = walletService;
    this.#sessionStore = sessionStore;
    this.#toast = toast;
    this.#onBalanceChange = onBalanceChange;
    this.#onOpenProfile = onOpenProfile;
    this.#bindEvents();
  }

  get balance() {
    return this.#balance;
  }

  #bindEvents() {
    const printBtn = $('#compPrint');
    if (printBtn) printBtn.onclick = () => window.print();

    const navWallet = $('#navWallet');
    if (navWallet) navWallet.onclick = () => this.#onOpenProfile?.();

    const quickBox = $('#wQuick');
    if (quickBox) {
      quickBox.onclick = event => {
        const button = event.target.closest('[data-m]');
        if (button && !button.disabled) this.recargar(button.dataset.m, false);
      };
    }

    const recargaForm = $('#fRecarga');
    if (recargaForm) {
      recargaForm.onsubmit = async event => {
        event.preventDefault();
        if (await this.recargar($('#wMonto').value, true)) recargaForm.reset();
      };
    }

    const movsBody = $('#wMovs');
    if (movsBody) {
      movsBody.addEventListener('click', event => {
        const button = event.target.closest('[data-receipt]');
        if (button) this.verComprobante(+button.dataset.receipt);
      });
    }
  }

  setBalance(balance) {
    this.#balance = balance === null ? null : +balance;
    this.paintSaldo();
  }

  clear() {
    this.#balance = null;
    this.#movements = [];
    this.#page = 1;
    this.paintSaldo();
  }

  setBusy(isBusy) {
    this.#busy = !!isBusy;
    const button = $('#wBtn');
    if (button) button.disabled = this.#busy;
    $$('#wQuick [data-m]').forEach(item => {
      item.disabled = this.#busy;
      if (this.#busy) item.setAttribute('title', 'Procesando recarga…');
      else item.removeAttribute('title');
    });
  }

  paintSaldo() {
    const navWallet = $('#navWallet');
    if (navWallet) navWallet.hidden = !this.#sessionStore.isAuthenticated();
    const text = this.#balance === null ? '…' : money(this.#balance);
    const navAmount = $('#walletAmt');
    const bigAmount = $('#wBig');
    if (navAmount) navAmount.textContent = text;
    if (bigAmount) bigAmount.textContent = this.#balance === null ? '—' : text;
    this.#onBalanceChange?.();
  }

  async refreshSaldo() {
    if (!this.#sessionStore.isAuthenticated()) {
      this.clear();
      return null;
    }
    const result = await this.#walletService.getBalance();
    if (result.success) {
      const previous = this.#balance;
      this.#balance = +result.saldo;
      if (previous !== null && previous !== this.#balance) {
        const balanceEl = $('#wBig');
        if (balanceEl) {
          balanceEl.classList.remove('bump');
          void balanceEl.offsetWidth;
          balanceEl.classList.add('bump');
        }
      }
    }
    this.paintSaldo();
    return this.#balance;
  }

  async recargar(montoRaw, fromForm = false) {
    if (this.#busy) return false;
    const monto = Math.round(+montoRaw);
    if (!(monto > 0)) {
      if (fromForm) showFieldError($('#wMonto'), 'Escribe un monto mayor a $0.');
      this.#toast.show('Escribe un monto válido', true);
      return false;
    }
    if (monto > RECARGA_MAX) {
      const message = 'La recarga máxima por operación es ' + money(RECARGA_MAX);
      if (fromForm) showFieldError($('#wMonto'), message);
      this.#toast.show(message, true);
      return false;
    }
    if (this.#balance !== null && this.#balance + monto > SALDO_MAX) {
      const available = Math.max(0, SALDO_MAX - this.#balance);
      const message = available > 0
        ? `El saldo máximo permitido es ${money(SALDO_MAX)}. Puedes recargar hasta ${money(available)}.`
        : `Ya alcanzaste el saldo máximo permitido (${money(SALDO_MAX)}).`;
      if (fromForm) showFieldError($('#wMonto'), message);
      this.#toast.show(message, true);
      return false;
    }
    clearFieldError($('#wMonto'));
    this.setBusy(true);
    try {
      const result = await this.#walletService.recharge(monto);
      if (!result.success) {
        this.#toast.show(result.error || 'No se pudo recargar', true);
        return false;
      }
      this.setBalance(result.saldo);
      this.#toast.show(`Recarga de ${money(monto)} realizada`);
      if ($('#v-profile')?.classList.contains('on')) this.loadMovs();
      return true;
    } finally {
      this.setBusy(false);
    }
  }

  renderMovsPage() {
    const total = this.#movements.length;
    const totalPages = Math.max(1, Math.ceil(total / WALLET_PAGE_SIZE));
    this.#page = Math.min(Math.max(this.#page, 1), totalPages);
    const start = (this.#page - 1) * WALLET_PAGE_SIZE;
    const pageRows = this.#movements.slice(start, start + WALLET_PAGE_SIZE);
    const mov = {
      RECARGA: ['Recarga', 'ok', 'in'],
      REEMBOLSO: ['Reembolso', 'ok', 'in'],
      PAGO: ['Pago de pedido', 'y', 'out']
    };
    const body = $('#wMovs');
    if (body) {
      body.innerHTML = pageRows.length ? pageRows.map(m => {
        const [name, pill, direction] = mov[m.tipo] || [m.tipo, '', 'in'];
        return `<tr><td>${esc(fechaCorta(m.fecha))}</td>
        <td><span class="pill ${pill}">${esc(name)}</span>${m.id_pedido ? ` <span class="sub">pedido #${+m.id_pedido}</span>` : ''}</td>
        <td class="mv ${direction}">${direction === 'in' ? '+' : '−'}${money(m.monto)}</td><td>${money(m.saldo_posterior)}</td>
        <td>${m.comprobante ? `<button type="button" class="btn ghost sm" data-receipt="${+m.id_pedido}">${esc(m.comprobante)}</button>` : '—'}</td></tr>`;
      }).join('') : '<tr><td colspan="5" style="text-align:center;color:var(--mut);padding:2rem">Aún no tienes movimientos.</td></tr>';
    }

    const pager = $('#wMovsPager');
    if (!pager) return;
    if (total <= WALLET_PAGE_SIZE) {
      pager.hidden = true;
      pager.innerHTML = '';
      return;
    }
    pager.hidden = false;
    pager.innerHTML = `<span class="wpager-info">Mostrando ${start + 1}–${Math.min(start + WALLET_PAGE_SIZE, total)} de ${total} movimientos (Página ${this.#page} de ${totalPages})</span>
      <div class="wpager-btns">
        <button type="button" class="btn ghost sm" id="wPrev" ${this.#page <= 1 ? 'disabled title="Estás en la primera página"' : ''}>Anterior</button>
        <button type="button" class="btn ghost sm" id="wNext" ${this.#page >= totalPages ? 'disabled title="Estás en la última página"' : ''}>Siguiente</button>
      </div>`;
    $('#wPrev').onclick = () => { this.#page--; this.renderMovsPage(); };
    $('#wNext').onclick = () => { this.#page++; this.renderMovsPage(); };
  }

  async loadMovs() {
    const result = await this.#walletService.getMovements();
    this.#movements = result.success ? result.data : [];
    this.#page = 1;
    this.renderMovsPage();
  }

  async verComprobante(idPedido) {
    const result = await this.#walletService.getReceipt(idPedido);
    if (!result.success) return this.#toast.show(result.error || 'No se pudo cargar el comprobante', true);
    const c = result.data;
    $('#compBody').innerHTML = `<div class="rcpt-h"><b>${esc($('#storeTitle').textContent)}</b><span class="sub">Comprobante de pago virtual · dinero digital</span><div class="rcpt-n">${esc(c.numero)}</div></div>
    <div class="rcpt-i"><div><span>Cliente:</span> ${esc(c.cliente)}</div><div><span>Correo:</span> ${esc(c.correo)}</div><div><span>Pedido:</span> #${+c.id_pedido} · <span class="pill ${ORDER_STATE_PILL[c.estado] || ''}">${esc(c.estado)}</span></div><div><span>Fecha:</span> ${esc(fechaCorta(c.fecha_emision))}</div><div><span>Método de pago:</span> ${esc(c.metodo_pago)}</div></div>
    <div class="tw"><table style="min-width:0"><thead><tr><th>Producto</th><th>Cant.</th><th>Subtotal</th></tr></thead><tbody>${c.items.map(i => `<tr><td>${esc(i.producto)}<div class="sub">${money(i.precio_unitario)} c/u</div></td><td>${+i.cantidad}</td><td>${money(i.subtotal)}</td></tr>`).join('')}</tbody></table></div>
    <div class="rcpt-t"><span>Total pagado</span><span>${money(c.monto)}</span></div>
    <p class="rcpt-w">Documento simulado con fines académicos. No tiene validez fiscal.</p>`;
    openModal('mComp');
  }
}

export class AuthManager {
  #resetToken = null;
  #authService;
  #sessionStore;
  #loader;
  #toast;
  #onSessionStart;
  #onSessionClear;
  #onOpenTerms;
  #onNavigateCatalog;

  constructor({
    authService,
    sessionStore,
    loader,
    toast,
    onSessionStart = null,
    onSessionClear = null,
    onOpenTerms = null,
    onNavigateCatalog = null
  }) {
    this.#authService = authService;
    this.#sessionStore = sessionStore;
    this.#loader = loader;
    this.#toast = toast;
    this.#onSessionStart = onSessionStart;
    this.#onSessionClear = onSessionClear;
    this.#onOpenTerms = onOpenTerms;
    this.#onNavigateCatalog = onNavigateCatalog;
    this.#resetToken = new URLSearchParams(location.search).get('reset');
    this.#sessionStore.subscribe(() => this.paintUser());
    this.#bindEvents();
    if (this.#resetToken) this.open('reset');
  }

  paintUser() {
    const user = this.#sessionStore.user;
    $('#navLogin').hidden = !!user;
    $('#navReg').hidden = !!user;
    $('#navLogout').hidden = !user;
    $('#navOrders').hidden = !user;
    $('#navProfile').hidden = !user;
    $('#navAdmin').hidden = !(user && user.rol === 'ADMINISTRADOR');
    $('#navWallet').hidden = !user;
  }

  switchTab(tab) {
    $$('#authTabs button').forEach(b => b.classList.toggle('on', b.dataset.a === tab));
    $('#authTabs').hidden = tab === 'forgot' || tab === 'reset';
    $('#fAuth').hidden = tab !== 'login';
    $('#fReg').hidden = tab !== 'reg';
    $('#fForgot').hidden = tab !== 'forgot';
    $('#fReset').hidden = tab !== 'reset';
    $('.auth-card').classList.toggle('auth-long', tab === 'reg');
  }

  open(tab = 'login') {
    this.switchTab(tab);
    openModal('mAuth');
  }

  async syncSession() {
    const result = await this.#authService.getSession();
    this.#sessionStore.setUser(result.success ? result.user : null);
    if (this.#sessionStore.isAuthenticated()) {
      this.#onSessionStart?.(this.#sessionStore.user);
    } else {
      this.#onSessionClear?.();
    }
  }

  async startSession(user) {
    this.#sessionStore.setUser(user);
    closeModal('mAuth');
    this.#onSessionStart?.(user);
    this.#toast.show(`¡Bienvenido, ${user.nombre}!`);
  }

  async login(correo, password) {
    const result = await this.#loader.track(
      this.#authService.login(correo, password),
      'Iniciando sesión…'
    );
    if (!result.success) {
      this.#toast.show(result.error || 'Correo o contraseña incorrectos', true);
      return false;
    }
    await this.startSession(result.user);
    return true;
  }

  async logout() {
    await this.#authService.logout();
    this.#sessionStore.setUser(null);
    this.#onSessionClear?.();
    this.#onNavigateCatalog?.();
    this.#toast.show('Sesión cerrada');
  }

  #bindEvents() {
    $$('#authTabs button').forEach(b => { b.onclick = () => this.switchTab(b.dataset.a); });
    const navLogin = $('#navLogin');
    const navReg = $('#navReg');
    const navLogout = $('#navLogout');
    const forgotLink = $('#forgotLink');
    if (navLogin) navLogin.onclick = () => this.open('login');
    if (navReg) navReg.onclick = () => this.open('reg');
    if (navLogout) navLogout.onclick = () => this.logout();
    if (forgotLink) {
      forgotLink.onclick = () => {
        $('#forgotEmail').value = $('#lEmail').value.trim();
        this.switchTab('forgot');
      };
    }
    $$('[data-auth-back]').forEach(b => { b.onclick = () => this.switchTab('login'); });

    const fAuth = $('#fAuth');
    const fForgot = $('#fForgot');
    const fReset = $('#fReset');
    const fReg = $('#fReg');
    const rTerms = $('#rTerms');
    if (fAuth) fAuth.onsubmit = e => this.#handleLoginSubmit(e);
    if (fForgot) fForgot.onsubmit = e => this.#handleForgotSubmit(e);
    if (fReset) fReset.onsubmit = e => this.#handleResetSubmit(e);
    if (fReg) fReg.onsubmit = e => this.#handleRegisterSubmit(e);
    if (rTerms) {
      rTerms.onclick = e => {
        if (e.target.checked) {
          e.preventDefault();
          this.#onOpenTerms?.();
        }
      };
    }
  }

  #handleLoginSubmit(e) {
    e.preventDefault();
    const emailEl = $('#lEmail');
    const passEl = $('#lPass');
    const ok = validateFieldList([
      [emailEl, EMAIL_RE.test(emailEl.value.trim()), 'Ingresa un correo electrónico válido.'],
      [passEl, passEl.value.length > 0, 'Ingresa tu contraseña.']
    ]);
    if (!ok) return;
    busy($('#fAuth button:not([data-close])'), this.login(emailEl.value.trim(), passEl.value));
  }

  async #handleForgotSubmit(e) {
    e.preventDefault();
    const emailEl = $('#forgotEmail');
    if (!validateFieldList([[emailEl, EMAIL_RE.test(emailEl.value.trim()), 'Ingresa un correo electrónico válido.']])) return;
    const btn = $('#fForgot button[type="submit"]');
    const r = await busy(btn, this.#authService.forgotPassword(emailEl.value.trim()));
    if (!r.success) return this.#toast.show(r.error || 'No se pudo solicitar el enlace', true);
    $('#fForgot').reset();
    clearFormErrors($('#fForgot'));
    this.#toast.show(r.message || 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.');
    this.switchTab('login');
  }

  async #handleResetSubmit(e) {
    e.preventDefault();
    const p1 = $('#resetPass');
    const p2 = $('#resetPassConfirm');
    const ok = validateFieldList([
      [p1, p1.value.length >= 6, 'La nueva contraseña debe tener al menos 6 caracteres.'],
      [p2, p2.value === p1.value && p2.value.length > 0, 'Las contraseñas no coinciden.']
    ]);
    if (!ok) return;
    const btn = $('#fReset button[type="submit"]');
    const r = await busy(btn, this.#authService.resetPassword({
      token: this.#resetToken,
      password: p1.value,
      password_confirmacion: p2.value
    }));
    if (!r.success) return this.#toast.show(r.error || 'No se pudo cambiar la contraseña', true);
    $('#fReset').reset();
    clearFormErrors($('#fReset'));
    history.replaceState(null, '', location.pathname + location.hash);
    this.#resetToken = null;
    this.switchTab('login');
    this.#toast.show(r.message || 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.');
  }

  async #handleRegisterSubmit(e) {
    e.preventDefault();
    const nom = $('#rNom');
    const ape = $('#rApe');
    const emailEl = $('#rEmail');
    const p1 = $('#rPass');
    const p2 = $('#rPass2');
    const tel = $('#rTel');
    const telVal = tel.value.trim();
    const ok = validateFieldList([
      [nom, nom.value.trim().length > 0, 'Ingresa tu nombre.'],
      [ape, ape.value.trim().length > 0, 'Ingresa tu apellido.'],
      [emailEl, EMAIL_RE.test(emailEl.value.trim()), 'Ingresa un correo electrónico válido.'],
      [p1, p1.value.length >= 6, 'La contraseña debe tener al menos 6 caracteres.'],
      [p2, p2.value === p1.value && p2.value.length > 0, 'Las contraseñas no coinciden.'],
      [tel, !telVal || /^[+\d\s()-]{7,20}$/.test(telVal), 'Ingresa un teléfono válido (7 a 20 dígitos).']
    ]);
    if (!ok) return;
    if (!$('#rTerms').checked) {
      this.#toast.show('Debes leer y aceptar los términos y condiciones', true);
      return this.#onOpenTerms?.();
    }

    const correo = emailEl.value.trim();
    const password = p1.value;
    const btn = $('#fReg button:not([data-close])');
    const r = await busy(btn, this.#loader.track(this.#authService.register({
      nombre: nom.value.trim(),
      apellido: ape.value.trim(),
      correo,
      password,
      telefono: telVal,
      pais: $('#rPais').value.trim(),
      ciudad: $('#rCiudad').value.trim(),
      barrio: $('#rBarrio').value.trim(),
      direccion: $('#rDir').value.trim(),
      terminos: 1
    }), 'Creando tu cuenta…'));
    if (!r.success) return this.#toast.show(r.error || 'No se pudo crear la cuenta', true);

    $('#fReg').reset();
    clearFormErrors($('#fReg'));
    this.#toast.show('Cuenta creada');
    if (r.user) await this.startSession(r.user);
    else await this.login(correo, password);
  }
}
