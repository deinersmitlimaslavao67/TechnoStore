/* ---------- Pedidos de usuario y panel de administración (clases ES6 conectadas a ApiClient) ---------- */

const ESTADO = {
  PENDIENTE: 'y',
  PAGADO: 'ok',
  ENVIADO: 'ok',
  ENTREGADO: 'ok',
  CANCELADO: 'low'
};

class OrdersView {
  /**
   * Gestiona la vista de historial y detalle de pedidos del usuario autenticado.
   */
  #apiClient;
  #authManager;
  #toast;

  constructor({ apiClient, authManager, toast } = {}) {
    this.#apiClient = apiClient;
    this.#authManager = authManager;
    this.#toast = toast;
  }

  async loadOrders() {
    const user = this.#authManager.user;
    if (!user) return;
    const r = await this.#apiClient.get('pedidos_usuario', { id_usuario: user.id_usuario });
    const rows = (r.success ? r.data : []).filter(o => o.estado !== 'CARRITO');
    $('#ordersBody').innerHTML = rows.length ? rows.map(o => `
    <tr><td>#${esc(o.id_pedido)}</td><td><span class="pill ${ESTADO[o.estado] || ''}">${esc(o.estado)}</span></td><td>${esc(o.fecha_creacion)}</td>
    <td>${esc(o.metodo_pago || 'Pendiente')}</td><td>${money(o.total)}</td>
    <td><div class="acts"><button class="btn ghost sm" onclick="orderDetail(${+o.id_pedido})">Ver detalle</button>${o.metodo_pago === PAY_DIGITAL ? `<button class="btn ghost sm" onclick="TechnoStore.walletManager.verComprobante(${+o.id_pedido})">Comprobante</button>` : ''}${o.estado === 'PENDIENTE' ? `<button class="btn bad sm" onclick="askDelete('pedido',${+o.id_pedido},'')">Cancelar</button>` : ''}</div></td></tr>`).join('') :
      '<tr><td colspan="6" style="text-align:center;color:var(--mut);padding:2rem">Aún no tienes pedidos.</td></tr>';
  }

  async showDetail(id) {
    const r = await this.#apiClient.get('detalle_pedido', { id_pedido: id });
    if (!r.success) return this.#toast.show(r.error, true);
    $('#ordTitle').textContent = 'Pedido #' + id;
    $('#ordInfo').innerHTML = '';
    $('#ordDet').innerHTML = r.data.map(d => `<tr><td>${esc(d.producto)}<div class="m" style="color:var(--mut);font-size:.8rem">${esc(d.marca)} · ${money(d.precio_unitario)} c/u</div></td><td>${esc(d.cantidad)}</td><td>${money(d.subtotal)}</td></tr>`).join('');
    open('mOrd');
  }
}

class AdminPanel {
  /**
   * Gestiona los módulos administrativos: productos, categorías, pedidos, tienda, usuarios y restauraciones.
   */
  static ORDER_FLOW = {
    PENDIENTE: ['PAGADO', 'CANCELADO'],
    PAGADO: ['ENVIADO', 'CANCELADO'],
    ENVIADO: ['ENTREGADO', 'CANCELADO']
  };

  #apiClient;
  #authManager;
  #catalogView;
  #toast;
  #products = [];
  #deletedCategories = [];
  #orders = [];
  #users = [];
  #orderFilter = '';
  #showDeleted = { prod: false, cat: false, usr: false };

  constructor({ apiClient, authManager, catalogView, toast } = {}) {
    this.#apiClient = apiClient;
    this.#authManager = authManager;
    this.#catalogView = catalogView;
    this.#toast = toast;
    this.#bindEvents();
  }

  #bindEvents() {
    const fProd = $('#fProd');
    if (fProd) fProd.oninput = () => this.paintProducts();

    const fCat = $('#fCat');
    if (fCat) fCat.onchange = () => this.paintProducts();

    const newProd = $('#newProd');
    if (newProd) {
      newProd.onclick = () => {
        $('#mProdTitle').textContent = 'Nuevo producto';
        this.fillProductForm();
        open('mProd');
      };
    }

    const fProdForm = $('#fProdForm');
    if (fProdForm) {
      fProdForm.onsubmit = async e => {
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
        const r = await this.#apiClient.post(id ? 'actualizar_producto' : 'crear_producto', data);
        if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
        close('mProd');
        this.#toast.show(id ? 'Producto actualizado' : 'Producto creado');
        this.loadProducts();
      };
    }

    const newCat = $('#newCat');
    if (newCat) {
      newCat.onclick = () => {
        $('#mCatTitle').textContent = 'Nueva categoría';
        $('#cId').value = $('#cNom').value = $('#cDes').value = '';
        open('mCat');
      };
    }

    const fCatForm = $('#fCatForm');
    if (fCatForm) {
      fCatForm.onsubmit = async e => {
        e.preventDefault();
        const id = $('#cId').value;
        const data = {
          nombre: $('#cNom').value.trim(),
          descripcion: $('#cDes').value
        };
        if (id) data.id_categoria = id;
        const r = await this.#apiClient.post(id ? 'actualizar_categoria' : 'crear_categoria', data);
        if (!r.success) return this.#toast.show(r.error || 'No se pudo guardar', true);
        close('mCat');
        this.#toast.show(id ? 'Categoría actualizada' : 'Categoría creada');
        await this.#catalogView.loadCats();
        this.paintCategories();
        this.paintProducts();
      };
    }

    const pedChips = $('#pedChips');
    if (pedChips) {
      pedChips.onclick = e => {
        const b = e.target.closest('.chip');
        if (b) {
          this.#orderFilter = b.dataset.e;
          this.paintOrders();
        }
      };
    }

    const fPed = $('#fPed');
    if (fPed) fPed.oninput = () => this.paintOrders();

    ['tNom', 'tC1', 'tC2'].forEach(id => {
      const el = $('#' + id);
      if (el) el.addEventListener('input', () => this.previewStore());
    });

    const fTienda = $('#fTienda');
    if (fTienda) {
      fTienda.onsubmit = async e => {
        e.preventDefault();
        const r = await this.#apiClient.post('guardar_tienda', {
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
      };
    }

    const fUsr = $('#fUsr');
    if (fUsr) {
      fUsr.onsubmit = async e => {
        e.preventDefault();
        const r = await this.#apiClient.post('admin_actualizar_usuario', {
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
        close('mUsr');
        this.#toast.show('Usuario actualizado');
        this.loadUsers();
      };
    }

    const togProd = $('#togProd');
    if (togProd) {
      togProd.onclick = async () => {
        this.#showDeleted.prod = !this.#showDeleted.prod;
        togProd.textContent = this.#showDeleted.prod ? 'Ver activos' : 'Ver eliminados';
        $('#newProd').hidden = this.#showDeleted.prod;
        await this.loadProducts();
      };
    }

    const togCat = $('#togCat');
    if (togCat) {
      togCat.onclick = async () => {
        this.#showDeleted.cat = !this.#showDeleted.cat;
        togCat.textContent = this.#showDeleted.cat ? 'Ver activas' : 'Ver eliminados';
        $('#newCat').hidden = this.#showDeleted.cat;
        await this.loadCategoriesView();
      };
    }

    const togUsr = $('#togUsr');
    if (togUsr) {
      togUsr.onclick = async () => {
        this.#showDeleted.usr = !this.#showDeleted.usr;
        togUsr.textContent = this.#showDeleted.usr ? 'Ver activos' : 'Ver eliminados';
        await this.loadUsers();
      };
    }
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
      ? await this.#apiClient.get('listar_eliminados', { tipo: 'producto' })
      : await this.#apiClient.get('admin_productos');
    this.#products = r.success ? r.data : [];
    this.paintProducts();
  }

  paintProducts() {
    const q = $('#fProd').value.toLowerCase();
    const c = $('#fCat').value;
    const del = this.#showDeleted.prod;
    const cats = this.#catalogView.categories;

    const list = this.#products.filter(p => {
      const txt = `${p.nombre} ${p.marca} ${p.categoria}`.toLowerCase();
      const cid = p.id_categoria ?? (cats.find(x => x.nombre === p.categoria) || {}).id_categoria;
      return txt.includes(q) && (!c || String(cid) === c);
    });

    $('#prodBody').innerHTML = list.length ? list.map(p => del ? `
    <tr>
      <td><img class="thumb" src="${esc(imageSrc(p))}" alt="" ${dat(p)}></td>
      <td><strong>${esc(p.nombre)}</strong><div style="color:var(--mut);font-size:.82rem">${esc(p.marca)}</div></td>
      <td>${esc(p.categoria)}${+p.cat_activa ? '' : ' <span class="pill low">Categoría eliminada</span>'}</td>
      <td>${money(p.precio)}</td><td>${+p.stock}</td><td><span class="pill">Eliminado</span></td>
      <td><button class="btn ok sm" onclick="restaurar('producto',${+p.id_producto})">Restaurar</button></td>
    </tr>` : `
    <tr>
      <td><img class="thumb" src="${esc(imageSrc(p))}" alt="" ${dat(p)}></td>
      <td><strong>${esc(p.nombre)}</strong><div style="color:var(--mut);font-size:.82rem">${esc(p.marca)}</div></td>
      <td>${esc(p.categoria)}</td>
      <td>${money(p.precio)}</td>
      <td><input class="stock" type="number" min="0" value="${+p.stock}" aria-label="Stock de ${esc(p.nombre)}" onchange="saveStock(this,'${esc(p.nombre).replace(/'/g, '&#39;')}')"></td>
      <td>${+p.destacado ? '<span class="pill y">Destacado</span>' : ''} ${+p.stock <= 5 ? '<span class="pill low">Stock bajo</span>' : ''}</td>
      <td><div class="acts"><button class="btn ghost sm" onclick="editProd(${+p.id_producto})">Editar</button><button class="btn bad sm" onclick="askDelete('producto',${+p.id_producto},'${esc(p.nombre).replace(/'/g, '&#39;')}')">Eliminar</button></div></td>
    </tr>`).join('') : `<tr><td colspan="7" style="text-align:center;color:var(--mut);padding:2rem">${del ? 'No hay productos eliminados.' : 'No hay productos. Crea el primero con “Nuevo producto”.'}</td></tr>`;
  }

  async saveStock(inp, nombre) {
    const r = await this.#apiClient.post('actualizar_stock', {
      nombre_producto: nombre,
      nuevo_stock: inp.value
    });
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
    $('#pDest').checked = !!+p.destacado;
    $('#pImg').dispatchEvent(new Event('input'));
  }

  async editProduct(id) {
    let p = this.#products.find(x => +x.id_producto === id) || {};
    const r = await this.#apiClient.get('obtener_producto', { id_producto: id });
    if (r.success && r.data) p = { ...p, ...r.data };
    $('#mProdTitle').textContent = 'Editar producto';
    this.fillProductForm(p);
    open('mProd');
  }

  /* ---------- Categorías ---------- */
  async loadCategoriesView() {
    if (this.#showDeleted.cat) {
      const r = await this.#apiClient.get('listar_eliminados', { tipo: 'categoria' });
      this.#deletedCategories = r.success ? r.data : [];
    }
    this.paintCategories();
  }

  paintCategories() {
    const del = this.#showDeleted.cat;
    const list = del ? this.#deletedCategories : this.#catalogView.categories;
    $('#catBody').innerHTML = list.length ? list.map(c => `
    <tr><td>${esc(c.id_categoria)}</td><td><strong>${esc(c.nombre)}</strong></td><td>${esc(c.descripcion)}</td>
    <td>${del ? `<button class="btn ok sm" onclick="restaurar('categoria',${+c.id_categoria})">Restaurar</button>` : `<div class="acts"><button class="btn ghost sm" onclick="editCat(${+c.id_categoria})">Editar</button>
    <button class="btn bad sm" onclick="askDelete('categoria',${+c.id_categoria},'${esc(c.nombre).replace(/'/g, '&#39;')}')">Eliminar</button></div>`}</td></tr>`).join('') :
      `<tr><td colspan="4" style="text-align:center;color:var(--mut);padding:2rem">${del ? 'No hay categorías eliminadas.' : 'Sin categorías. Crea una para poder registrar productos.'}</td></tr>`;
  }

  editCategory(id) {
    const c = this.#catalogView.categories.find(x => +x.id_categoria === id);
    if (!c) return;
    $('#mCatTitle').textContent = 'Editar categoría';
    $('#cId').value = c.id_categoria;
    $('#cNom').value = c.nombre;
    $('#cDes').value = c.descripcion || '';
    open('mCat');
  }

  /* ---------- Pedidos ---------- */
  async loadOrders() {
    const r = await this.#apiClient.get('admin_pedidos');
    this.#orders = r.success ? r.data : [];
    this.paintOrders();
  }

  paintOrders() {
    const estados = ['PENDIENTE', 'PAGADO', 'ENVIADO', 'ENTREGADO', 'CANCELADO'];
    const n = e => this.#orders.filter(o => !e || o.estado === e).length;
    $('#pedChips').innerHTML = ['', ...estados]
      .map(e => `<button class="chip ${e === this.#orderFilter ? 'on' : ''}" data-e="${e}">${e ? e[0] + e.slice(1).toLowerCase() : 'Todos'} (${n(e)})</button>`)
      .join('');
    const q = $('#fPed').value.toLowerCase().trim();
    const list = this.#orders.filter(o =>
      (!this.#orderFilter || o.estado === this.#orderFilter) &&
      (!q || `${o.id_pedido} ${o.nombre} ${o.apellido} ${o.correo}`.toLowerCase().includes(q))
    );
    $('#pedBody').innerHTML = list.length ? list.map(o => {
      const sig = AdminPanel.ORDER_FLOW[o.estado] || [];
      return `<tr>
      <td>#${esc(o.id_pedido)}</td>
      <td><strong>${esc(o.nombre + ' ' + o.apellido)}</strong><div class="sub">${esc(o.correo)}</div></td>
      <td>${esc(o.fecha_creacion)}</td><td>${esc(o.metodo_pago || '—')}</td><td>${money(o.total)}</td>
      <td><span class="pill ${ESTADO[o.estado] || ''}">${esc(o.estado)}</span></td>
      <td><div class="acts"><button class="btn ghost sm" onclick="adminOrderDetail(${+o.id_pedido})">Ver detalle</button>
        ${sig.length ? `<select class="stock" style="width:auto" aria-label="Cambiar estado del pedido ${+o.id_pedido}" onchange="changeOrderState(${+o.id_pedido},this)"><option value="">Cambiar a…</option>${sig.map(x => `<option value="${x}">${x}</option>`).join('')}</select>` : ''}
      </div></td></tr>`;
    }).join('') : '<tr><td colspan="7" style="text-align:center;color:var(--mut);padding:2rem">No hay pedidos con esos criterios.</td></tr>';
  }

  handleOrderStateChange(id, sel) {
    const estado = sel.value;
    if (!estado) return;
    if (estado === 'CANCELADO') {
      sel.value = '';
      return askDelete('pedido_admin', id, '');
    }
    this.setOrderStatus(id, estado);
  }

  async setOrderStatus(id, estado) {
    const r = await this.#apiClient.post('cambiar_estado_pedido', { id_pedido: id, estado });
    if (!r.success) this.#toast.show(r.error, true);
    else if (r.correo_enviado) this.#toast.show(`Pedido #${id}: ${estado}; correo enviado`);
    else this.#toast.show(`Pedido #${id}: ${estado}, pero no se pudo enviar el correo. Revisa la configuración y el log de Apache.`, true);
    this.loadOrders();
  }

  async showOrderDetail(id) {
    const o = this.#orders.find(x => +x.id_pedido === id) || {};
    const r = await this.#apiClient.get('detalle_pedido', { id_pedido: id });
    if (!r.success) return this.#toast.show(r.error, true);
    $('#ordTitle').textContent = 'Pedido #' + id;
    const shippingAddress = [o.direccion_envio, o.barrio_envio, o.ciudad_envio, o.pais_envio].filter(Boolean).join(', ');
    $('#ordInfo').innerHTML = `<div><b>${esc(o.nombre)} ${esc(o.apellido)}</b> · ${esc(o.correo)}${o.telefono ? ' · ' + esc(o.telefono) : ''}</div>
    <div>Envío a: ${esc(shippingAddress || '—')}</div><div>Pago: ${esc(o.metodo_pago || '—')} · Total: <b>${money(o.total)}</b></div>`;
    $('#ordDet').innerHTML = r.data.map(d => `<tr><td>${esc(d.producto)}<div class="sub">${esc(d.marca)} · ${money(d.precio_unitario)} c/u</div></td><td>${esc(d.cantidad)}</td><td>${money(d.subtotal)}</td></tr>`).join('');
    open('mOrd');
  }

  /* ---------- Personalización de tienda ---------- */
  previewStore() {
    const c1 = $('#tC1').value;
    const c2 = $('#tC2').value;
    $('#tPrev').style.background = c1;
    $('#tPrevSw').style.background = c2;
    $('#tPrevName').textContent = $('#tNom').value || 'Tu tienda';
    $('#tWarn').hidden = lum(c1) < .6;
  }

  async loadStoreForm() {
    const r = await this.#apiClient.get('tienda_admin');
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
      ? await this.#apiClient.get('listar_eliminados', { tipo: 'usuario' })
      : await this.#apiClient.get('listar_usuarios');
    this.#users = r.success ? r.data : [];
    const del = this.#showDeleted.usr;
    $('#usrBody').innerHTML = this.#users.length ? this.#users.map(u => {
      const me = this.#authManager.user && +u.id_usuario === +this.#authManager.user.id_usuario;
      const nom = `<strong>${esc(u.nombre + ' ' + (u.apellido || ''))}</strong>${me ? ' <span class="pill">Tú</span>' : ''}`;
      if (del) {
        return `<tr><td>${nom}</td><td>${esc(u.correo)}</td><td>${esc(u.telefono || '—')}</td><td><span class="pill">${esc(u.rol)}</span></td>
      <td><button class="btn ok sm" onclick="restaurar('usuario',${+u.id_usuario})">Restaurar</button></td></tr>`;
      }
      const isClient = u.rol === 'CLIENTE';
      return `<tr><td>${nom}</td><td>${esc(u.correo)}</td><td>${esc(u.telefono || '—')}</td>
    <td><select class="stock" style="width:auto" ${me || !isClient ? 'disabled' : ''} onchange="setRole(${+u.id_usuario},this.value)">
      ${['CLIENTE', 'ADMINISTRADOR'].map(x => `<option ${u.rol === x ? 'selected' : ''}>${x}</option>`).join('')}</select></td>
    <td><div class="acts">${isClient && !me ? `<button class="btn ghost sm" onclick="editUser(${+u.id_usuario})">Editar datos no sensibles</button><button class="btn bad sm" onclick="askDelete('usuario',${+u.id_usuario},'${esc(u.nombre).replace(/'/g, '&#39;')}')">Eliminar</button>` : '<span class="sub">Cuenta protegida</span>'}</div></td></tr>`;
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
    open('mUsr');
  }

  async setUserRole(id, rol) {
    const r = await this.#apiClient.post('cambiar_rol', { id_usuario: id, rol });
    r.success ? this.#toast.show('Rol actualizado') : this.#toast.show(r.error, true);
    this.loadUsers();
  }

  /* ---------- Restauración ---------- */
  async restoreEntity(tipo, id) {
    const r = await this.#apiClient.post('restaurar', { tipo, id });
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

/* ---------- Instancias y puentes globales de compatibilidad ---------- */
const ordersView = new OrdersView({
  apiClient,
  authManager,
  toast: toastManager
});

const adminPanel = new AdminPanel({
  apiClient,
  authManager,
  catalogView,
  toast: toastManager
});

const loadOrders = () => ordersView.loadOrders();
const orderDetail = id => ordersView.showDetail(id);

const loadAdmin = () => adminPanel.loadAll();
const loadProds = () => adminPanel.loadProducts();
const paintProds = () => adminPanel.paintProducts();
const saveStock = (inp, nombre) => adminPanel.saveStock(inp, nombre);
const editProd = id => adminPanel.editProduct(id);
const loadCatsView = () => adminPanel.loadCategoriesView();
const paintCats = () => adminPanel.paintCategories();
const editCat = id => adminPanel.editCategory(id);
const loadAdminOrders = () => adminPanel.loadOrders();
const changeOrderState = (id, sel) => adminPanel.handleOrderStateChange(id, sel);
const setOrderState = (id, estado) => adminPanel.setOrderStatus(id, estado);
const adminOrderDetail = id => adminPanel.showOrderDetail(id);
const loadTiendaForm = () => adminPanel.loadStoreForm();
const loadUsers = () => adminPanel.loadUsers();
const editUser = id => adminPanel.editUser(id);
const setRole = (id, rol) => adminPanel.setUserRole(id, rol);
const restaurar = (tipo, id) => adminPanel.restoreEntity(tipo, id);

Object.assign(window.TechnoStore, {
  OrdersView,
  AdminPanel,
  ordersView,
  adminPanel
});
