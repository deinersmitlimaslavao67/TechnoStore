import { $, closeModal, dat, esc, imageSrc, isHex, lum, money, openModal } from '../core/dom.js';
import { ORDER_STATUS_PILL } from './orders-view.js';

export class AdminPanel {
  static ORDER_FLOW = {
    PENDIENTE: ['PAGADO', 'CANCELADO'],
    PAGADO: ['ENVIADO', 'CANCELADO'],
    ENVIADO: ['ENTREGADO', 'CANCELADO']
  };

  #adminService;
  #orderService;
  #catalogView;
  #sessionStore;
  #toast;
  #onAskDelete;
  #products = [];
  #deletedCategories = [];
  #orders = [];
  #users = [];
  #orderFilter = '';
  #showDeleted = { prod: false, cat: false, usr: false };

  constructor({ adminService, orderService, catalogView, sessionStore, toast, onAskDelete = null } = {}) {
    this.#adminService = adminService;
    this.#orderService = orderService;
    this.#catalogView = catalogView;
    this.#sessionStore = sessionStore;
    this.#toast = toast;
    this.#onAskDelete = onAskDelete;
    this.#bindEvents();
  }

  #bindEvents() {
    $('#fProd')?.addEventListener('input', () => this.paintProducts());
    $('#fCat')?.addEventListener('change', () => this.paintProducts());

    $('#newProd')?.addEventListener('click', () => {
      $('#mProdTitle').textContent = 'Nuevo producto';
      this.fillProductForm();
      openModal('mProd');
    });

    $('#fProdForm')?.addEventListener('submit', async e => {
      e.preventDefault();
      const id = $('#pId').value;
      const data = {
        id_categoria: $('#pCat').value,
        nombre: $('#pNom').value.trim(),
        marca: $('#pMar').value.trim(),
        descripcion: $('#pDes').value,
        especificaciones: $('#pEsp').value,
        precio: $('#pPre').value,
        stock: $('#pSto').value,
        imagen_url: $('#pImg').value,
        destacado: $('#pDest').checked ? 1 : 0
      };
      if (id) data.id_producto = id;
      const r = await this.#adminService.saveProduct(Boolean(id), data);
      if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
      closeModal('mProd');
      this.#toast.show(id ? 'Producto actualizado' : 'Producto creado');
      this.loadProducts();
    });

    $('#newCat')?.addEventListener('click', () => {
      $('#mCatTitle').textContent = 'Nueva categoría';
      $('#cId').value = $('#cNom').value = $('#cDes').value = '';
      openModal('mCat');
    });

    $('#fCatForm')?.addEventListener('submit', async e => {
      e.preventDefault();
      const id = $('#cId').value;
      const data = {
        nombre: $('#cNom').value.trim(),
        descripcion: $('#cDes').value
      };
      if (id) data.id_categoria = id;
      const r = await this.#adminService.saveCategory(Boolean(id), data);
      if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
      closeModal('mCat');
      this.#toast.show(id ? 'Categoría actualizada' : 'Categoría creada');
      await this.#catalogView.loadCats();
      this.paintCategories();
      this.paintProducts();
    });

    $('#pedChips')?.addEventListener('click', e => {
      const chip = e.target.closest('.chip');
      if (!chip) return;
      this.#orderFilter = chip.dataset.e || '';
      this.paintOrders();
    });

    $('#fPed')?.addEventListener('input', () => this.paintOrders());

    ['tNom', 'tC1', 'tC2'].forEach(id => {
      $('#' + id)?.addEventListener('input', () => this.previewStore());
    });

    $('#fTienda')?.addEventListener('submit', async e => {
      e.preventDefault();
      const r = await this.#adminService.saveStoreSettings({
        nombre_tienda: $('#tNom').value.trim(),
        descripcion_tienda: $('#tDes').value,
        logo_url: $('#tLogo').value.trim(),
        banner_url: $('#tBan').value.trim(),
        color_primario: $('#tC1').value,
        color_secundario: $('#tC2').value,
        correo_contacto: $('#tMail').value.trim(),
        telefono_contacto: $('#tTel').value.trim()
      });
      if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
      this.#toast.show('Tienda actualizada');
      this.#catalogView.loadStore();
    });

    $('#fUsr')?.addEventListener('submit', async e => {
      e.preventDefault();
      const r = await this.#adminService.updateUser({
        id_usuario: $('#uId').value,
        nombre: $('#uNom').value.trim(),
        apellido: $('#uApe').value.trim(),
        telefono: $('#uTel').value.trim(),
        pais: $('#uPais').value.trim(),
        ciudad: $('#uCiudad').value.trim(),
        barrio: $('#uBarrio').value.trim(),
        direccion: $('#uDir').value.trim()
      });
      if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
      closeModal('mUsr');
      this.#toast.show('Usuario actualizado');
      this.loadUsers();
    });

    $('#togProd')?.addEventListener('click', async e => {
      this.#showDeleted.prod = !this.#showDeleted.prod;
      e.currentTarget.textContent = this.#showDeleted.prod ? 'Ver activos' : 'Ver eliminados';
      if ($('#newProd')) $('#newProd').hidden = this.#showDeleted.prod;
      await this.loadProducts();
    });

    $('#togCat')?.addEventListener('click', async e => {
      this.#showDeleted.cat = !this.#showDeleted.cat;
      e.currentTarget.textContent = this.#showDeleted.cat ? 'Ver activas' : 'Ver eliminados';
      if ($('#newCat')) $('#newCat').hidden = this.#showDeleted.cat;
      await this.loadCategoriesView();
    });

    $('#togUsr')?.addEventListener('click', async e => {
      this.#showDeleted.usr = !this.#showDeleted.usr;
      e.currentTarget.textContent = this.#showDeleted.usr ? 'Ver activos' : 'Ver eliminados';
      await this.loadUsers();
    });

    this.#bindTableDelegation();
  }

  #bindTableDelegation() {
    $('#prodBody')?.addEventListener('click', e => {
      const btn = e.target.closest('[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      if (btn.dataset.action === 'restore') this.restoreEntity(btn.dataset.type, id);
      else if (btn.dataset.action === 'edit-prod') this.editProduct(id);
      else if (btn.dataset.action === 'ask-delete') this.#onAskDelete?.(btn.dataset.type, id, btn.dataset.name || '');
    });

    $('#prodBody')?.addEventListener('change', e => {
      const input = e.target.closest('[data-action="save-stock"]');
      if (!input) return;
      this.saveStock(input, Number(input.dataset.id));
    });

    $('#catBody')?.addEventListener('click', e => {
      const btn = e.target.closest('[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      if (btn.dataset.action === 'restore') this.restoreEntity(btn.dataset.type, id);
      else if (btn.dataset.action === 'edit-cat') this.editCategory(id);
      else if (btn.dataset.action === 'ask-delete') this.#onAskDelete?.(btn.dataset.type, id, btn.dataset.name || '');
    });

    $('#pedBody')?.addEventListener('click', e => {
      const btn = e.target.closest('[data-action="admin-order-detail"]');
      if (!btn) return;
      this.showOrderDetail(Number(btn.dataset.id));
    });

    $('#pedBody')?.addEventListener('change', e => {
      const sel = e.target.closest('[data-action="change-order-state"]');
      if (!sel) return;
      this.handleOrderStateChange(Number(sel.dataset.id), sel);
    });

    $('#usrBody')?.addEventListener('click', e => {
      const btn = e.target.closest('[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      if (btn.dataset.action === 'restore') this.restoreEntity(btn.dataset.type, id);
      else if (btn.dataset.action === 'edit-user') this.editUser(id);
      else if (btn.dataset.action === 'ask-delete') this.#onAskDelete?.(btn.dataset.type, id, btn.dataset.name || '');
    });

    $('#usrBody')?.addEventListener('change', e => {
      const sel = e.target.closest('[data-action="set-role"]');
      if (!sel) return;
      this.setUserRole(Number(sel.dataset.id), sel.value);
    });
  }

  async loadAll() {
    await this.#catalogView.loadCats();
    await this.loadProducts();
    this.paintCategories();
    await Promise.all([
      this.loadUsers(),
      this.loadOrders(),
      this.loadStoreForm()
    ]);
  }

  /* ---------- Productos ---------- */
  async loadProducts() {
    const r = this.#showDeleted.prod
      ? await this.#adminService.listDeleted('producto')
      : await this.#adminService.listProducts();
    this.#products = r.success ? r.data : [];
    this.paintProducts();
  }

  paintProducts() {
    const q = ($('#fProd')?.value || '').toLowerCase();
    const c = $('#fCat')?.value || '';
    const del = this.#showDeleted.prod;
    const cats = this.#catalogView.categories;

    const list = this.#products.filter(p => {
      const txt = `${p.nombre} ${p.marca} ${p.categoria}`.toLowerCase();
      const cid = p.id_categoria ?? (cats.find(x => x.nombre === p.categoria) || {}).id_categoria;
      return txt.includes(q) && (!c || String(cid) === c);
    });

    const body = $('#prodBody');
    if (!body) return;

    body.innerHTML = list.length ? list.map(p => del ? `
    <tr>
      <td><img class="thumb" src="${esc(imageSrc(p))}" alt="" ${dat(p)}></td>
      <td><strong>${esc(p.nombre)}</strong><div style="color:var(--mut);font-size:.82rem">${esc(p.marca)}</div></td>
      <td>${esc(p.categoria)}${+p.cat_activa ? '' : ' <span class="pill low">Categoría eliminada</span>'}</td>
      <td>${money(p.precio)}</td><td>${+p.stock}</td><td><span class="pill">Eliminado</span></td>
      <td><button type="button" class="btn ok sm" data-action="restore" data-type="producto" data-id="${+p.id_producto}">Restaurar</button></td>
    </tr>` : `
    <tr>
      <td><img class="thumb" src="${esc(imageSrc(p))}" alt="" ${dat(p)}></td>
      <td><strong>${esc(p.nombre)}</strong><div style="color:var(--mut);font-size:.82rem">${esc(p.marca)}</div></td>
      <td>${esc(p.categoria)}</td>
      <td>${money(p.precio)}</td>
      <td><input class="stock" type="number" min="0" value="${+p.stock}" aria-label="Stock de ${esc(p.nombre)}" data-action="save-stock" data-id="${+p.id_producto}"></td>
      <td>${+p.destacado ? '<span class="pill y">Destacado</span>' : ''} ${+p.stock <= 5 ? '<span class="pill low">Stock bajo</span>' : ''}</td>
      <td><div class="acts"><button type="button" class="btn ghost sm" data-action="edit-prod" data-id="${+p.id_producto}">Editar</button><button type="button" class="btn bad sm" data-action="ask-delete" data-type="producto" data-id="${+p.id_producto}" data-name="${esc(p.nombre)}">Eliminar</button></div></td>
    </tr>`).join('') : `<tr><td colspan="7" style="text-align:center;color:var(--mut);padding:2rem">${del ? 'No hay productos eliminados.' : 'No hay productos. Crea el primero con “Nuevo producto”.'}</td></tr>`;
  }

  async saveStock(inp, idProducto) {
    const r = await this.#adminService.updateStock(idProducto, inp.value);
    if (r.success) {
      this.#toast.show('Stock actualizado');
      this.loadProducts();
    } else {
      this.#toast.show(r.error, true);
    }
  }

  fillProductForm(p = {}) {
    const cats = this.#catalogView.categories;
    $('#pId').value = p.id_producto || '';
    $('#pNom').value = p.nombre || '';
    $('#pMar').value = p.marca || '';
    $('#pCat').value = p.id_categoria ?? (cats.find(x => x.nombre === p.categoria) || cats[0] || {}).id_categoria ?? '';
    $('#pDes').value = p.descripcion || '';
    $('#pEsp').value = p.especificaciones || '';
    $('#pPre').value = p.precio ?? '';
    $('#pSto').value = p.stock ?? '';
    $('#pImg').value = p.imagen_url || '';
    $('#pDest').checked = Boolean(+p.destacado);
    $('#pImg').dispatchEvent(new Event('input'));
  }

  async editProduct(id) {
    let p = this.#products.find(x => +x.id_producto === id) || {};
    const r = await this.#adminService.getProduct(id);
    if (r.success && r.data) p = { ...p, ...r.data };
    $('#mProdTitle').textContent = 'Editar producto';
    this.fillProductForm(p);
    openModal('mProd');
  }

  /* ---------- Categorías ---------- */
  async loadCategoriesView() {
    if (this.#showDeleted.cat) {
      const r = await this.#adminService.listDeleted('categoria');
      this.#deletedCategories = r.success ? r.data : [];
    }
    this.paintCategories();
  }

  paintCategories() {
    const del = this.#showDeleted.cat;
    const list = del ? this.#deletedCategories : this.#catalogView.categories;
    const body = $('#catBody');
    if (!body) return;
    body.innerHTML = list.length ? list.map(c => `
    <tr>
      <td>${esc(c.id_categoria)}</td>
      <td><strong>${esc(c.nombre)}</strong></td>
      <td>${esc(c.descripcion)}</td>
      <td>${del
        ? `<button type="button" class="btn ok sm" data-action="restore" data-type="categoria" data-id="${+c.id_categoria}">Restaurar</button>`
        : `<div class="acts"><button type="button" class="btn ghost sm" data-action="edit-cat" data-id="${+c.id_categoria}">Editar</button><button type="button" class="btn bad sm" data-action="ask-delete" data-type="categoria" data-id="${+c.id_categoria}" data-name="${esc(c.nombre)}">Eliminar</button></div>`}</td>
    </tr>`).join('') :
      `<tr><td colspan="4" style="text-align:center;color:var(--mut);padding:2rem">${del ? 'No hay categorías eliminadas.' : 'Sin categorías. Crea una para poder registrar productos.'}</td></tr>`;
  }

  editCategory(id) {
    const c = this.#catalogView.categories.find(x => +x.id_categoria === id);
    if (!c) return;
    $('#mCatTitle').textContent = 'Editar categoría';
    $('#cId').value = c.id_categoria;
    $('#cNom').value = c.nombre;
    $('#cDes').value = c.descripcion || '';
    openModal('mCat');
  }

  /* ---------- Pedidos ---------- */
  async loadOrders() {
    const r = await this.#orderService.listAdminOrders();
    this.#orders = r.success ? r.data : [];
    this.paintOrders();
  }

  paintOrders() {
    const estados = ['PENDIENTE', 'PAGADO', 'ENVIADO', 'ENTREGADO', 'CANCELADO'];
    const n = e => this.#orders.filter(o => !e || o.estado === e).length;
    if ($('#pedChips')) {
      $('#pedChips').innerHTML = ['', ...estados]
        .map(e => `<button type="button" class="chip ${e === this.#orderFilter ? 'on' : ''}" data-e="${e}">${e ? e[0] + e.slice(1).toLowerCase() : 'Todos'} (${n(e)})</button>`)
        .join('');
    }
    const q = ($('#fPed')?.value || '').toLowerCase().trim();
    const list = this.#orders.filter(o =>
      (!this.#orderFilter || o.estado === this.#orderFilter) &&
      (!q || `${o.id_pedido} ${o.nombre} ${o.apellido} ${o.correo}`.toLowerCase().includes(q))
    );
    const body = $('#pedBody');
    if (!body) return;
    body.innerHTML = list.length ? list.map(o => {
      const sig = AdminPanel.ORDER_FLOW[o.estado] || [];
      return `<tr>
      <td>#${esc(o.id_pedido)}</td>
      <td><strong>${esc(o.nombre + ' ' + o.apellido)}</strong><div class="sub">${esc(o.correo)}</div></td>
      <td>${esc(o.fecha_creacion)}</td><td>${esc(o.metodo_pago || '—')}</td><td>${money(o.total)}</td>
      <td><span class="pill ${ORDER_STATUS_PILL[o.estado] || ''}">${esc(o.estado)}</span></td>
      <td><div class="acts"><button type="button" class="btn ghost sm" data-action="admin-order-detail" data-id="${+o.id_pedido}">Ver detalle</button>
        ${sig.length ? `<select class="stock" style="width:auto" aria-label="Cambiar estado del pedido ${+o.id_pedido}" data-action="change-order-state" data-id="${+o.id_pedido}"><option value="">Cambiar a…</option>${sig.map(x => `<option value="${x}">${x}</option>`).join('')}</select>` : ''}
      </div></td></tr>`;
    }).join('') : '<tr><td colspan="7" style="text-align:center;color:var(--mut);padding:2rem">No hay pedidos con esos criterios.</td></tr>';
  }

  handleOrderStateChange(id, sel) {
    const estado = sel.value;
    if (!estado) return;
    if (estado === 'CANCELADO') {
      sel.value = '';
      return this.#onAskDelete?.('pedido_admin', id, '');
    }
    this.setOrderStatus(id, estado);
  }

  async setOrderStatus(id, estado) {
    const r = await this.#orderService.changeStatus(id, estado);
    if (!r.success) this.#toast.show(r.error, true);
    else if (r.correo_enviado) this.#toast.show(`Pedido #${id}: ${estado}; correo enviado`);
    else this.#toast.show(`Pedido #${id}: ${estado}, pero no se pudo enviar el correo. Revisa la configuración y el log de Apache.`, true);
    this.loadOrders();
  }

  async showOrderDetail(id) {
    const o = this.#orders.find(x => +x.id_pedido === id) || {};
    const r = await this.#orderService.getDetail(id);
    if (!r.success) return this.#toast.show(r.error, true);
    $('#ordTitle').textContent = 'Pedido #' + id;
    const shippingAddress = [o.direccion_envio, o.barrio_envio, o.ciudad_envio, o.pais_envio].filter(Boolean).join(', ');
    $('#ordInfo').innerHTML = `<div><b>${esc(o.nombre)} ${esc(o.apellido)}</b> · ${esc(o.correo)}${o.telefono ? ' · ' + esc(o.telefono) : ''}</div>
    <div>Envío a: ${esc(shippingAddress || '—')}</div><div>Pago: ${esc(o.metodo_pago || '—')} · Total: <b>${money(o.total)}</b></div>`;
    $('#ordDet').innerHTML = r.data.map(d => `<tr><td>${esc(d.producto)}<div class="sub">${esc(d.marca)} · ${money(d.precio_unitario)} c/u</div></td><td>${esc(d.cantidad)}</td><td>${money(d.subtotal)}</td></tr>`).join('');
    openModal('mOrd');
  }

  /* ---------- Personalización de tienda ---------- */
  previewStore() {
    const c1 = $('#tC1').value;
    const c2 = $('#tC2').value;
    $('#tPrev').style.background = c1;
    $('#tPrevSw').style.background = c2;
    $('#tPrevName').textContent = $('#tNom').value || 'Tu tienda';
    $('#tWarn').hidden = lum(c1) < 0.6;
  }

  async loadStoreForm() {
    const r = await this.#adminService.getStoreSettings();
    const d = r.success && r.data;
    if (d) {
      $('#tNom').value = d.nombre_tienda || '';
      $('#tDes').value = d.descripcion_tienda || '';
      $('#tLogo').value = d.logo_url || '';
      $('#tBan').value = d.banner_url || '';
      if (isHex(d.color_primario)) $('#tC1').value = d.color_primario.toLowerCase();
      if (isHex(d.color_secundario)) $('#tC2').value = d.color_secundario.toLowerCase();
      $('#tMail').value = d.correo_contacto || '';
      $('#tTel').value = d.telefono_contacto || '';
      $('#tLogo').dispatchEvent(new Event('input'));
      $('#tBan').dispatchEvent(new Event('input'));
    }
    this.previewStore();
  }

  /* ---------- Usuarios ---------- */
  async loadUsers() {
    const r = this.#showDeleted.usr
      ? await this.#adminService.listDeleted('usuario')
      : await this.#adminService.listUsers();
    this.#users = r.success ? r.data : [];
    const del = this.#showDeleted.usr;
    const body = $('#usrBody');
    if (!body) return;
    body.innerHTML = this.#users.length ? this.#users.map(u => {
      const me = this.#sessionStore.user && +u.id_usuario === +this.#sessionStore.user.id_usuario;
      const nom = `<strong>${esc(u.nombre + ' ' + (u.apellido || ''))}</strong>${me ? ' <span class="pill">Tú</span>' : ''}`;
      if (del) {
        return `<tr><td>${nom}</td><td>${esc(u.correo)}</td><td>${esc(u.telefono || '—')}</td><td><span class="pill">${esc(u.rol)}</span></td>
      <td><button type="button" class="btn ok sm" data-action="restore" data-type="usuario" data-id="${+u.id_usuario}">Restaurar</button></td></tr>`;
      }
      const isClient = u.rol === 'CLIENTE';
      return `<tr><td>${nom}</td><td>${esc(u.correo)}</td><td>${esc(u.telefono || '—')}</td>
    <td><select class="stock" style="width:auto" ${me || !isClient ? 'disabled' : ''} data-action="set-role" data-id="${+u.id_usuario}">
      ${['CLIENTE', 'ADMINISTRADOR'].map(x => `<option ${u.rol === x ? 'selected' : ''}>${x}</option>`).join('')}</select></td>
    <td><div class="acts">${isClient && !me ? `<button type="button" class="btn ghost sm" data-action="edit-user" data-id="${+u.id_usuario}">Editar datos no sensibles</button><button type="button" class="btn bad sm" data-action="ask-delete" data-type="usuario" data-id="${+u.id_usuario}" data-name="${esc(u.nombre)}">Eliminar</button>` : '<span class="sub">Cuenta protegida</span>'}</div></td></tr>`;
    }).join('') : `<tr><td colspan="5" style="text-align:center;color:var(--mut);padding:2rem">${del ? 'No hay usuarios eliminados.' : 'No hay usuarios registrados.'}</td></tr>`;
  }

  editUser(id) {
    const u = this.#users.find(x => +x.id_usuario === id);
    if (!u) return;
    $('#uId').value = u.id_usuario;
    $('#uNom').value = u.nombre || '';
    $('#uApe').value = u.apellido || '';
    $('#uMail').value = u.correo || '';
    $('#uTel').value = u.telefono || '';
    $('#uPais').value = u.pais || '';
    $('#uCiudad').value = u.ciudad || '';
    $('#uBarrio').value = u.barrio || '';
    $('#uDir').value = u.direccion || '';
    openModal('mUsr');
  }

  async setUserRole(id, rol) {
    const r = await this.#adminService.changeRole(id, rol);
    r.success ? this.#toast.show('Rol actualizado') : this.#toast.show(r.error, true);
    this.loadUsers();
  }

  /* ---------- Restauración ---------- */
  async restoreEntity(tipo, id) {
    const r = await this.#adminService.restore(tipo, id);
    if (!r.success) return this.#toast.show(r.error || 'No se pudo restaurar', true);
    this.#toast.show(tipo[0].toUpperCase() + tipo.slice(1) + (tipo === 'categoria' ? ' restaurada' : ' restaurado'));
    if (tipo === 'producto') {
      this.loadProducts();
      this.#catalogView.loadList('listar_catalogo');
    } else if (tipo === 'categoria') {
      await this.#catalogView.loadCats();
      await this.loadCategoriesView();
    } else {
      this.loadUsers();
    }
  }
}
