/* ---------- Dinero digital (saldo simulado, NO es dinero real) ---------- */
const PAY_DIGITAL = 'Dinero digital'; // debe coincidir con METODO_DIGITAL del backend
const RECARGA_MAX = 10000000; // mismo tope por recarga que el backend
const SALDO_MAX = 15000000; // tope de saldo acumulado para estabilidad UI (H-05)
const WALLET_PAGE_SIZE = 5;
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const fechaCorta = f => f ? String(f).slice(0, 16).replace('T', ' ') : '';

class WalletManager {
  /**
   * Gestiona el saldo simulado, recargas, historial paginado de movimientos y comprobantes.
   */
  #balance = null;
  #busy = false;
  #movements = [];
  #page = 1;
  #apiClient;
  #toast;
  #getUser;
  #onBalanceChange;
  #onOpenProfile;

  constructor({ apiClient, toast, getUser, onBalanceChange = null, onOpenProfile = null } = {}) {
    this.#apiClient = apiClient;
    this.#toast = toast;
    this.#getUser = getUser || (() => null);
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

  setBusy(busy) {
    this.#busy = !!busy;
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
    if (navWallet) navWallet.hidden = !this.#getUser();
    const text = this.#balance === null ? '…' : money(this.#balance);
    const navAmount = $('#walletAmt');
    const bigAmount = $('#wBig');
    if (navAmount) navAmount.textContent = text;
    if (bigAmount) bigAmount.textContent = this.#balance === null ? '—' : text;
    this.#onBalanceChange?.();
  }

  async refreshSaldo() {
    if (!this.#getUser()) {
      this.clear();
      return null;
    }
    const result = await this.#apiClient.get('saldo_digital');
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

  async recargar(monto, fromForm = false) {
    if (this.#busy) return false;
    monto = Math.round(+monto);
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
      const result = await this.#apiClient.post('recargar_saldo', { monto });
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
    $('#wMovs').innerHTML = pageRows.length ? pageRows.map(m => {
      const [name, pill, direction] = mov[m.tipo] || [m.tipo, '', 'in'];
      return `<tr><td>${esc(fechaCorta(m.fecha))}</td>
      <td><span class="pill ${pill}">${esc(name)}</span>${m.id_pedido ? ` <span class="sub">pedido #${+m.id_pedido}</span>` : ''}</td>
      <td class="mv ${direction}">${direction === 'in' ? '+' : '−'}${money(m.monto)}</td><td>${money(m.saldo_posterior)}</td>
      <td>${m.comprobante ? `<button type="button" class="btn ghost sm" data-receipt="${+m.id_pedido}">${esc(m.comprobante)}</button>` : '—'}</td></tr>`;
    }).join('') : '<tr><td colspan="5" style="text-align:center;color:var(--mut);padding:2rem">Aún no tienes movimientos.</td></tr>';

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
    const result = await this.#apiClient.get('movimientos_saldo');
    this.#movements = result.success ? result.data : [];
    this.#page = 1;
    this.renderMovsPage();
  }

  async verComprobante(idPedido) {
    const result = await this.#apiClient.get('obtener_comprobante', { id_pedido: idPedido });
    if (!result.success) return this.#toast.show(result.error || 'No se pudo cargar el comprobante', true);
    const c = result.data;
    $('#compBody').innerHTML = `<div class="rcpt-h"><b>${esc($('#storeTitle').textContent)}</b><span class="sub">Comprobante de pago virtual · dinero digital</span><div class="rcpt-n">${esc(c.numero)}</div></div>
    <div class="rcpt-i"><div><span>Cliente:</span> ${esc(c.cliente)}</div><div><span>Correo:</span> ${esc(c.correo)}</div><div><span>Pedido:</span> #${+c.id_pedido} · <span class="pill ${ESTADO[c.estado] || ''}">${esc(c.estado)}</span></div><div><span>Fecha:</span> ${esc(fechaCorta(c.fecha_emision))}</div><div><span>Método de pago:</span> ${esc(c.metodo_pago)}</div></div>
    <div class="tw"><table style="min-width:0"><thead><tr><th>Producto</th><th>Cant.</th><th>Subtotal</th></tr></thead><tbody>${c.items.map(i => `<tr><td>${esc(i.producto)}<div class="sub">${money(i.precio_unitario)} c/u</div></td><td>${+i.cantidad}</td><td>${money(i.subtotal)}</td></tr>`).join('')}</tbody></table></div>
    <div class="rcpt-t"><span>Total pagado</span><span>${money(c.monto)}</span></div>
    <p class="rcpt-w">Documento simulado con fines académicos. No tiene validez fiscal.</p>`;
    open('mComp');
  }
}

class AuthManager {
  /**
   * Gestiona la sesión del usuario, modales de autenticación y formularios de acceso/registro/recuperación.
   */
  #user = null;
  #resetToken = null;
  #apiClient;
  #loader;
  #toast;
  #onSessionStart;
  #onSessionClear;

  constructor({ apiClient, loader, toast, onSessionStart = null, onSessionClear = null } = {}) {
    this.#apiClient = apiClient;
    this.#loader = loader;
    this.#toast = toast;
    this.#onSessionStart = onSessionStart;
    this.#onSessionClear = onSessionClear;
    this.#resetToken = new URLSearchParams(location.search).get('reset');
    this.#bindEvents();
    if (this.#resetToken) this.open('reset');
  }

  get user() {
    return this.#user;
  }

  isAuthenticated() {
    return !!this.#user;
  }

  isAdmin() {
    return !!(this.#user && this.#user.rol === 'ADMINISTRADOR');
  }

  setUser(user) {
    this.#user = user || null;
    try {
      if (this.#user) localStorage.setItem('currentUser', JSON.stringify(this.#user));
      else localStorage.removeItem('currentUser');
    } catch {}
    this.paintUser();
  }

  paintUser() {
    const user = this.#user;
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
    open('mAuth');
  }

  async syncSession() {
    const result = await this.#apiClient.get('sesion');
    this.setUser(result.success ? result.user : null);
    if (this.#user) {
      this.#onSessionStart?.(this.#user);
    } else {
      this.#onSessionClear?.();
    }
  }

  async startSession(user) {
    this.setUser(user);
    close('mAuth');
    this.#onSessionStart?.(user);
    this.#toast.show(`¡Bienvenido, ${user.nombre}!`);
  }

  async login(correo, password) {
    const result = await this.#loader.track(
      this.#apiClient.post('login', { correo, password }),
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
    await this.#apiClient.post('logout', {});
    this.setUser(null);
    this.#onSessionClear?.();
    show('catalog');
    this.#toast.show('Sesión cerrada');
  }

  #bindEvents() {
    $$('#authTabs button').forEach(b => b.onclick = () => this.switchTab(b.dataset.a));
    $('#navLogin').onclick = () => this.open('login');
    $('#navReg').onclick = () => this.open('reg');
    $('#navLogout').onclick = () => this.logout();
    $('#forgotLink').onclick = () => {
      $('#forgotEmail').value = $('#lEmail').value.trim();
      this.switchTab('forgot');
    };
    $$('[data-auth-back]').forEach(b => b.onclick = () => this.switchTab('login'));

    $('#fAuth').onsubmit = e => this.#handleLoginSubmit(e);
    $('#fForgot').onsubmit = e => this.#handleForgotSubmit(e);
    $('#fReset').onsubmit = e => this.#handleResetSubmit(e);
    $('#fReg').onsubmit = e => this.#handleRegisterSubmit(e);
    $('#rTerms').onclick = e => {
      if (e.target.checked) {
        e.preventDefault();
        openTerms();
      }
    }; // para marcarla hay que leer
  }

  #handleLoginSubmit(e) {
    e.preventDefault();
    const emailEl = $('#lEmail'), passEl = $('#lPass');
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
    const r = await busy(btn, this.#apiClient.post('forgot_password', {
      correo: emailEl.value.trim()
    }));
    if (!r.success) return this.#toast.show(r.error || 'No se pudo solicitar el enlace', true);
    $('#fForgot').reset();
    clearFormErrors($('#fForgot'));
    this.#toast.show(r.message || 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.');
    this.switchTab('login');
  }

  async #handleResetSubmit(e) {
    e.preventDefault();
    const p1 = $('#resetPass'), p2 = $('#resetPassConfirm');
    const ok = validateFieldList([
      [p1, p1.value.length >= 6, 'La nueva contraseña debe tener al menos 6 caracteres.'],
      [p2, p2.value === p1.value && p2.value.length > 0, 'Las contraseñas no coinciden.']
    ]);
    if (!ok) return;
    const btn = $('#fReset button[type="submit"]');
    const r = await busy(btn, this.#apiClient.post('reset_password', {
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
    const nom = $('#rNom'), ape = $('#rApe'), emailEl = $('#rEmail'), p1 = $('#rPass'), p2 = $('#rPass2'), tel = $('#rTel');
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
      return openTerms();
    }

    const correo = emailEl.value.trim();
    const password = p1.value;
    const btn = $('#fReg button:not([data-close])');
    const r = await busy(btn, this.#loader.track(this.#apiClient.post('registrar', {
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

/* ---------- Instancias y navegación ---------- */
const walletManager = new WalletManager({
  apiClient,
  toast: toastManager,
  getUser: () => authManager.user,
  onBalanceChange: () => {
    if (typeof paintPayInfo === 'function') paintPayInfo();
  },
  onOpenProfile: () => show('profile')
});

const authManager = new AuthManager({
  apiClient,
  loader: Loader,
  toast: toastManager,
  onSessionStart: () => {
    if (typeof refreshCart === 'function') refreshCart();
    walletManager.refreshSaldo();
  },
  onSessionClear: () => {
    if (typeof resetCartState === 'function') resetCartState();
    walletManager.clear();
  }
});

function show(v) {
  if (v === 'admin' && !authManager.isAdmin()) return toast('Solo los administradores pueden entrar al panel', true);
  if ((v === 'cart' || v === 'orders' || v === 'profile') && !authManager.isAuthenticated()) return authManager.open();
  $('#home').hidden = v !== 'catalog';
  scrollTo(0, 0);
  $$('.view').forEach(s => s.classList.toggle('on', s.id === 'v-' + v));
  $$('nav [data-v]').forEach(b => b.classList.toggle('on', b.dataset.v === v));
  const jobs = [sleep(250)]; // el círculo se ve al menos un instante al cambiar de sección
  if (v === 'orders') jobs.push(loadOrders());
  if (v === 'profile') jobs.push(profileManager.loadProfile(), walletManager.refreshSaldo(), walletManager.loadMovs());
  if (v === 'cart') jobs.push(loadCart());
  if (v === 'admin') jobs.push(loadAdmin());
  Loader.track(Promise.all(jobs), 'Cargando…', 0);
}

$$('nav [data-v]').forEach(b => b.onclick = () => show(b.dataset.v));
$$('.tabs [data-t]').forEach(b => b.onclick = () => {
  $$('#v-admin .tabs button').forEach(x => x.classList.toggle('on', x === b));
  $$('.panel').forEach(p => p.classList.toggle('on', p.id === 't-' + b.dataset.t));
});

Object.assign(window.TechnoStore, {
  AuthManager,
  WalletManager,
  authManager,
  walletManager,
  show
});
