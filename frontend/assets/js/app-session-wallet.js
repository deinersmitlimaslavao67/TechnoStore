    /* ---------- Dinero digital (saldo simulado, NO es dinero real) ---------- */
    const PAY_DIGITAL = 'Dinero digital'; // debe coincidir con METODO_DIGITAL del backend
    const RECARGA_MAX = 10000000; // mismo tope por recarga que el backend
    const SALDO_MAX = 15000000; // tope de saldo acumulado para estabilidad UI (H-05)
    const WALLET_PAGE_SIZE = 5;
    let saldo = null; // null = aún no se ha consultado
    let recargando = false;
    let walletMovs = [];
    let walletMovsPage = 1;
    const fechaCorta = f => f ? String(f).slice(0, 16).replace('T', ' ') : '';

    function setWalletBusy(on) {
      recargando = on;
      const wBtn = $('#wBtn');
      if (wBtn) wBtn.disabled = on;
      $$('#wQuick [data-m]').forEach(b => {
        b.disabled = on;
        if (on) b.setAttribute('title', 'Procesando recarga…');
        else b.removeAttribute('title');
      });
    }

    function paintSaldo() {
      $('#navWallet').hidden = !user;
      const txt = saldo === null ? '…' : money(saldo);
      $('#walletAmt').textContent = txt;
      $('#wBig').textContent = saldo === null ? '—' : txt;
      if (typeof paintPayInfo === 'function') paintPayInfo();
    }
    async function refreshSaldo() {
      if (!user) {
        saldo = null;
        paintSaldo();
        return null;
      }
      const r = await api('saldo_digital');
      if (r.success) {
        const antes = saldo;
        saldo = +r.saldo;
        if (antes !== null && antes !== saldo) {
          const b = $('#wBig');
          b.classList.remove('bump');
          void b.offsetWidth;
          b.classList.add('bump');
        }
      }
      paintSaldo();
      return saldo;
    }
    async function recargar(monto, fromForm = false) {
      if (recargando) return false;
      monto = Math.round(+monto);
      if (!(monto > 0)) {
        if (fromForm) showFieldError($('#wMonto'), 'Escribe un monto mayor a $0.');
        toast('Escribe un monto válido', true);
        return false;
      }
      if (monto > RECARGA_MAX) {
        const msg = 'La recarga máxima por operación es ' + money(RECARGA_MAX);
        if (fromForm) showFieldError($('#wMonto'), msg);
        toast(msg, true);
        return false;
      }
      if (saldo !== null && saldo + monto > SALDO_MAX) {
        const disp = Math.max(0, SALDO_MAX - saldo);
        const msg = disp > 0
          ? `El saldo máximo permitido es ${money(SALDO_MAX)}. Puedes recargar hasta ${money(disp)}.`
          : `Ya alcanzaste el saldo máximo permitido (${money(SALDO_MAX)}).`;
        if (fromForm) showFieldError($('#wMonto'), msg);
        toast(msg, true);
        return false;
      }
      clearFieldError($('#wMonto'));
      setWalletBusy(true);
      try {
        const r = await api('recargar_saldo', {
          monto
        }, true);
        if (!r.success) {
          toast(r.error || 'No se pudo recargar', true);
          return false;
        }
        saldo = +r.saldo;
        paintSaldo();
        toast(`Recarga de ${money(monto)} realizada`);
        if ($('#v-profile').classList.contains('on')) loadMovs();
        return true;
      } finally {
        setWalletBusy(false);
      }
    }
    const MOV = {
      RECARGA: ['Recarga', 'ok', 'in'],
      REEMBOLSO: ['Reembolso', 'ok', 'in'],
      PAGO: ['Pago de pedido', 'y', 'out']
    };
    function renderMovsPage() {
      const total = walletMovs.length;
      const totalPages = Math.max(1, Math.ceil(total / WALLET_PAGE_SIZE));
      if (walletMovsPage > totalPages) walletMovsPage = totalPages;
      if (walletMovsPage < 1) walletMovsPage = 1;
      const start = (walletMovsPage - 1) * WALLET_PAGE_SIZE;
      const pageRows = walletMovs.slice(start, start + WALLET_PAGE_SIZE);
      $('#wMovs').innerHTML = pageRows.length ? pageRows.map(m => {
        const [nom, pill, dir] = MOV[m.tipo] || [m.tipo, '', 'in'];
        return `<tr><td>${esc(fechaCorta(m.fecha))}</td>
      <td><span class="pill ${pill}">${esc(nom)}</span>${m.id_pedido ? ` <span class="sub">pedido #${+m.id_pedido}</span>` : ''}</td>
      <td class="mv ${dir}">${dir === 'in' ? '+' : '−'}${money(m.monto)}</td><td>${money(m.saldo_posterior)}</td>
      <td>${m.comprobante ? `<button class="btn ghost sm" onclick="verComprobante(${+m.id_pedido})">${esc(m.comprobante)}</button>` : '—'}</td></tr>`;
      }).join('') : '<tr><td colspan="5" style="text-align:center;color:var(--mut);padding:2rem">Aún no tienes movimientos.</td></tr>';
      const pager = $('#wMovsPager');
      if (!pager) return;
      if (total <= WALLET_PAGE_SIZE) {
        pager.hidden = true;
        pager.innerHTML = '';
        return;
      }
      pager.hidden = false;
      pager.innerHTML = `<span class="wpager-info">Mostrando ${start + 1}–${Math.min(start + WALLET_PAGE_SIZE, total)} de ${total} movimientos (Página ${walletMovsPage} de ${totalPages})</span>
        <div class="wpager-btns">
          <button type="button" class="btn ghost sm" id="wPrev" ${walletMovsPage <= 1 ? 'disabled title="Estás en la primera página"' : ''}>Anterior</button>
          <button type="button" class="btn ghost sm" id="wNext" ${walletMovsPage >= totalPages ? 'disabled title="Estás en la última página"' : ''}>Siguiente</button>
        </div>`;
      $('#wPrev').onclick = () => { walletMovsPage--; renderMovsPage(); };
      $('#wNext').onclick = () => { walletMovsPage++; renderMovsPage(); };
    }
    async function loadMovs() {
      const r = await api('movimientos_saldo');
      walletMovs = r.success ? r.data : [];
      walletMovsPage = 1;
      renderMovsPage();
    }
    async function verComprobante(idPedido) {
      const r = await api('obtener_comprobante', {
        id_pedido: idPedido
      });
      if (!r.success) return toast(r.error || 'No se pudo cargar el comprobante', true);
      const c = r.data;
      $('#compBody').innerHTML = `<div class="rcpt-h"><b>${esc($('#storeTitle').textContent)}</b><span class="sub">Comprobante de pago virtual · dinero digital</span><div class="rcpt-n">${esc(c.numero)}</div></div>
    <div class="rcpt-i"><div><span>Cliente:</span> ${esc(c.cliente)}</div><div><span>Correo:</span> ${esc(c.correo)}</div><div><span>Pedido:</span> #${+c.id_pedido} · <span class="pill ${ESTADO[c.estado] || ''}">${esc(c.estado)}</span></div><div><span>Fecha:</span> ${esc(fechaCorta(c.fecha_emision))}</div><div><span>Método de pago:</span> ${esc(c.metodo_pago)}</div></div>
    <div class="tw"><table style="min-width:0"><thead><tr><th>Producto</th><th>Cant.</th><th>Subtotal</th></tr></thead><tbody>${c.items.map(i => `<tr><td>${esc(i.producto)}<div class="sub">${money(i.precio_unitario)} c/u</div></td><td>${+i.cantidad}</td><td>${money(i.subtotal)}</td></tr>`).join('')}</tbody></table></div>
    <div class="rcpt-t"><span>Total pagado</span><span>${money(c.monto)}</span></div>
    <p class="rcpt-w">Documento simulado con fines académicos. No tiene validez fiscal.</p>`;
      open('mComp');
    }
    $('#compPrint').onclick = () => window.print();
    $('#navWallet').onclick = () => show('profile');
    $('#wQuick').onclick = e => {
      const b = e.target.closest('[data-m]');
      if (b && !b.disabled) recargar(b.dataset.m, false);
    };
    $('#fRecarga').onsubmit = async e => {
      e.preventDefault();
      if (await recargar($('#wMonto').value, true)) $('#fRecarga').reset();
    };

    /* ---------- Navegación ---------- */
    function show(v) {
      if (v === 'admin' && !(user && user.rol === 'ADMINISTRADOR')) return toast('Solo los administradores pueden entrar al panel', true);
      if ((v === 'cart' || v === 'orders' || v === 'profile') && !user) return openAuth();
      $('#home').hidden = v !== 'catalog';
      scrollTo(0, 0);
      $$('.view').forEach(s => s.classList.toggle('on', s.id === 'v-' + v));
      $$('nav [data-v]').forEach(b => b.classList.toggle('on', b.dataset.v === v));
      const jobs = [sleep(250)]; // el círculo se ve al menos un instante al cambiar de sección
      if (v === 'orders') jobs.push(loadOrders());
      if (v === 'profile') jobs.push(loadProfile(), refreshSaldo(), loadMovs());
      if (v === 'cart') jobs.push(loadCart());
      if (v === 'admin') jobs.push(loadAdmin());
      Loader.track(Promise.all(jobs), 'Cargando…', 0);
    }
    $$('nav [data-v]').forEach(b => b.onclick = () => show(b.dataset.v));
    $$('.tabs [data-t]').forEach(b => b.onclick = () => {
      $$('#v-admin .tabs button').forEach(x => x.classList.toggle('on', x === b));
      $$('.panel').forEach(p => p.classList.toggle('on', p.id === 't-' + b.dataset.t));
    });

    /* ---------- Sesión ---------- */
    function paintUser() {
      $('#navLogin').hidden = !!user;
      $('#navReg').hidden = !!user;
      $('#navLogout').hidden = !user;
      $('#navOrders').hidden = !user;
      $('#navProfile').hidden = !user;
      $('#navAdmin').hidden = !(user && user.rol === 'ADMINISTRADOR');
      $('#navWallet').hidden = !user;
    }

    function authTab(t) {
      $$('#authTabs button').forEach(b => b.classList.toggle('on', b.dataset.a === t));
      $('#authTabs').hidden = t === 'forgot' || t === 'reset';
      $('#fAuth').hidden = t !== 'login';
      $('#fReg').hidden = t !== 'reg';
      $('#fForgot').hidden = t !== 'forgot';
      $('#fReset').hidden = t !== 'reset';
      $('.auth-card').classList.toggle('auth-long', t === 'reg');
    }

    function openAuth(t = 'login') {
      authTab(t);
      open('mAuth');
    }
    $$('#authTabs button').forEach(b => b.onclick = () => authTab(b.dataset.a));
    $('#navLogin').onclick = () => openAuth('login');
    $('#navReg').onclick = () => openAuth('reg');
    $('#forgotLink').onclick = () => {
      $('#forgotEmail').value = $('#lEmail').value.trim();
      authTab('forgot');
    };
    $$('[data-auth-back]').forEach(b => b.onclick = () => authTab('login'));

    const resetToken = new URLSearchParams(location.search).get('reset');
    if (resetToken) {
      openAuth('reset');
    }

    $('#navLogout').onclick = async () => {
      await api('logout', {}, true);
      user = null;
      cart = [];
      cartAddress = {
        pais: '',
        ciudad: '',
        barrio: '',
        direccion: ''
      };
      saldo = null;
      paintSaldo();
      paintBadge();
      localStorage.removeItem('currentUser');
      paintUser();
      show('catalog');
      toast('Sesión cerrada');
    };

    function startSession(u) {
      user = u;
      localStorage.setItem('currentUser', JSON.stringify(u));
      close('mAuth');
      paintUser();
      refreshCart();
      refreshSaldo();
      toast(`¡Bienvenido, ${u.nombre}!`);
    }

    async function doLogin(correo, password) {
      const r = await Loader.track(api('login', { correo, password }, true), 'Iniciando sesión…');
      if (!r.success) {
        toast(r.error || 'Correo o contraseña incorrectos', true);
        return false;
      }
      startSession(r.user);
      return true;
    }

    const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    $('#fAuth').onsubmit = e => {
      e.preventDefault();
      const emailEl = $('#lEmail'), passEl = $('#lPass');
      const ok = validateFieldList([
        [emailEl, EMAIL_RE.test(emailEl.value.trim()), 'Ingresa un correo electrónico válido.'],
        [passEl, passEl.value.length > 0, 'Ingresa tu contraseña.']
      ]);
      if (!ok) return;
      busy($('#fAuth button:not([data-close])'), doLogin(emailEl.value.trim(), passEl.value));
    };

    $('#fForgot').onsubmit = async e => {
      e.preventDefault();
      const emailEl = $('#forgotEmail');
      if (!validateFieldList([[emailEl, EMAIL_RE.test(emailEl.value.trim()), 'Ingresa un correo electrónico válido.']])) return;
      const btn = $('#fForgot button[type="submit"]');
      const r = await busy(btn, api('forgot_password', {
        correo: emailEl.value.trim()
      }, true));
      if (!r.success) return toast(r.error || 'No se pudo solicitar el enlace', true);
      $('#fForgot').reset();
      clearFormErrors($('#fForgot'));
      toast(r.message || 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.');
      authTab('login');
    };

    $('#fReset').onsubmit = async e => {
      e.preventDefault();
      const p1 = $('#resetPass'), p2 = $('#resetPassConfirm');
      const ok = validateFieldList([
        [p1, p1.value.length >= 6, 'La nueva contraseña debe tener al menos 6 caracteres.'],
        [p2, p2.value === p1.value && p2.value.length > 0, 'Las contraseñas no coinciden.']
      ]);
      if (!ok) return;
      const btn = $('#fReset button[type="submit"]');
      const r = await busy(btn, api('reset_password', {
        token: resetToken,
        password: p1.value,
        password_confirmacion: p2.value
      }, true));
      if (!r.success) return toast(r.error || 'No se pudo cambiar la contraseña', true);
      $('#fReset').reset();
      clearFormErrors($('#fReset'));
      history.replaceState(null, '', location.pathname + location.hash);
      authTab('login');
      toast(r.message || 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.');
    };

    $('#fReg').onsubmit = async e => {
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
        toast('Debes leer y aceptar los términos y condiciones', true);
        return openTerms(true);
      }

      const correo = emailEl.value.trim();
      const password = p1.value;
      const btn = $('#fReg button:not([data-close])');
      const r = await busy(btn, Loader.track(api('registrar', {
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
      }, true), 'Creando tu cuenta…'));
      if (!r.success) return toast(r.error || 'No se pudo crear la cuenta', true);

      $('#fReg').reset();
      clearFormErrors($('#fReg'));
      toast('Cuenta creada');
      if (r.user) startSession(r.user);
      else await doLogin(correo, password);
    };

            $('#rTerms').onclick = e => {
              if (e.target.checked) {
                e.preventDefault();
                openTerms();
              }
            }; // para marcarla hay que leer
