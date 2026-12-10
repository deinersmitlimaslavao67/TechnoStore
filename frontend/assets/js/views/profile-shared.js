import { $, $$, clearFormErrors, closeModal, dat, esc, imageSrc, money, openModal, validateFieldList } from '../core/dom.js';

export class ProfileManager {
  #profile = null;
  #profileService;
  #sessionStore;
  #cartStore;
  #toast;

  constructor({ profileService, sessionStore, cartStore, toast } = {}) {
    this.#profileService = profileService;
    this.#sessionStore = sessionStore;
    this.#cartStore = cartStore;
    this.#toast = toast;
    this.#bindEvents();
  }

  get profile() {
    return this.#profile ? { ...this.#profile } : null;
  }

  #bindEvents() {
    $('#fPerfil')?.addEventListener('submit', event => {
      event.preventDefault();
      this.updateProfile();
    });

    $('#fPass')?.addEventListener('submit', event => {
      event.preventDefault();
      this.changePassword();
    });
  }

  async loadProfile() {
    const result = await this.#profileService.getProfile();
    if (!(result.success && result.data)) {
      return this.#toast.show(result.error || 'No se pudo cargar tu perfil', true);
    }
    this.#profile = result.data;
    const profile = this.#profile;
    $('#mpMail').value = profile.correo || '';
    $('#mpNom').value = profile.nombre || '';
    $('#mpApe').value = profile.apellido || '';
    $('#mpTel').value = profile.telefono || '';
    $('#mpPais').value = profile.pais || '';
    $('#mpCiudad').value = profile.ciudad || '';
    $('#mpBarrio').value = profile.barrio || '';
    $('#mpDir').value = profile.direccion || '';
    $('#mpAct').value = $('#mpNew').value = $('#mpNew2').value = '';
    clearFormErrors($('#fPerfil'));
    clearFormErrors($('#fPass'));
  }

  async updateProfile() {
    const name = $('#mpNom');
    const surname = $('#mpApe');
    const phone = $('#mpTel');
    const phoneValue = phone.value.trim();
    const valid = validateFieldList([
      [name, name.value.trim().length > 0, 'Ingresa tu nombre.'],
      [surname, surname.value.trim().length > 0, 'Ingresa tu apellido.'],
      [phone, !phoneValue || /^[+\d\s()-]{7,20}$/.test(phoneValue), 'Ingresa un teléfono válido (7 a 20 dígitos).']
    ]);
    if (!valid) return;

    const address = {
      pais: $('#mpPais').value.trim(),
      ciudad: $('#mpCiudad').value.trim(),
      barrio: $('#mpBarrio').value.trim(),
      direccion: $('#mpDir').value.trim()
    };

    const result = await this.#profileService.updateProfile({
      nombre: name.value.trim(),
      apellido: surname.value.trim(),
      telefono: phoneValue,
      ...address
    });
    if (!result.success) return this.#toast.show(result.error || 'No se pudo guardar', true);

    this.#sessionStore.setUser(result.user);
    this.#profile = { ...this.#profile, ...address };
    this.#cartStore?.setAddress(address);
    this.#toast.show('Perfil actualizado');
  }

  async changePassword() {
    const current = $('#mpAct');
    const next = $('#mpNew');
    const confirmation = $('#mpNew2');
    const valid = validateFieldList([
      [current, current.value.length > 0, 'Ingresa tu contraseña actual.'],
      [next, next.value.length >= 6, 'La nueva contraseña debe tener al menos 6 caracteres.'],
      [confirmation, confirmation.value === next.value && confirmation.value.length > 0, 'Las contraseñas nuevas no coinciden.']
    ]);
    if (!valid) return;

    const result = await this.#profileService.changePassword({
      password_actual: current.value,
      password_nueva: next.value
    });
    if (!result.success) return this.#toast.show(result.error || 'No se pudo cambiar la contraseña', true);

    current.value = next.value = confirmation.value = '';
    clearFormErrors($('#fPass'));
    this.#toast.show('Contraseña actualizada');
  }
}

export class ProductDetailModal {
  #catalogService;
  #toast;
  #onAddCart;

  constructor({ catalogService, toast, onAddCart = null } = {}) {
    this.#catalogService = catalogService;
    this.#toast = toast;
    this.#onAddCart = onAddCart;
    $('#pdBody')?.addEventListener('click', event => {
      const btn = event.target.closest('[data-action="add-cart"]');
      if (!btn || btn.disabled) return;
      closeModal('mProdDet');
      this.#onAddCart?.(Number(btn.dataset.id));
    });
  }

  async show(id) {
    const r = await this.#catalogService.getProductDetail(id);
    if (!(r.success && r.data)) return this.#toast.show(r.error || 'Este producto ya no está disponible', true);
    const p = r.data;
    const raw = String(p.especificaciones || '');
    const specs = raw.split(raw.includes('\n') ? /\n/ : /,\s*/).map(x => x.trim()).filter(Boolean);
    $('#pdBody').innerHTML = `<div class="pd">
      <img src="${esc(imageSrc(p))}" alt="${esc(p.nombre)}" ${dat(p)}>
      <div>
        <div class="brand">${esc(p.marca)}</div><h3>${esc(p.nombre)}</h3>
        <div class="price">${money(p.precio)}</div>
        <div class="mut">${esc(p.categoria)} · ${+p.stock > 0 ? p.stock + ' disponibles' : 'Agotado'}</div>
        ${p.descripcion ? `<p class="pdesc">${esc(p.descripcion)}</p>` : ''}
        ${specs.length ? `<h4>Especificaciones</h4><ul>${specs.map(x => `<li>${esc(x)}</li>`).join('')}</ul>` : ''}
        <button type="button" class="btn ok full" ${+p.stock > 0 ? '' : 'disabled title="Producto agotado"'} data-action="add-cart" data-id="${+p.id_producto}">${+p.stock > 0 ? 'Agregar al carrito' : 'Agotado'}</button>
      </div></div>`;
    openModal('mProdDet');
  }
}

export class ConfirmDeleteModal {
  #cartService;
  #orderService;
  #adminService;
  #toast;
  #handlers;
  #pending = null;

  constructor({ cartService, orderService, adminService, toast, handlers = {} } = {}) {
    this.#cartService = cartService;
    this.#orderService = orderService;
    this.#adminService = adminService;
    this.#toast = toast;
    this.#handlers = handlers;
    $('#delOk')?.addEventListener('click', () => this.confirm());
  }

  ask(tipo, id, nombre = '') {
    this.#pending = { tipo, id };
    $('#delMsg').textContent = tipo === 'carrito' ? '¿Vaciar todo el carrito?' :
      tipo === 'pedido' || tipo === 'pedido_admin' ? `¿Cancelar el pedido #${id}? Los productos volverán al inventario.` :
        `¿Eliminar ${tipo} “${nombre}”? Podrás restaurarlo después desde “Ver eliminados”.`;
    $('#delOk').textContent = tipo === 'carrito' ? 'Vaciar' : tipo === 'pedido' || tipo === 'pedido_admin' ? 'Cancelar pedido' : 'Eliminar';
    openModal('mDel');
  }

  async confirm() {
    if (!this.#pending) return;
    const { tipo, id } = this.#pending;
    let r;
    if (tipo === 'carrito') r = await this.#cartService.clear();
    else if (tipo === 'pedido') r = await this.#orderService.cancelOrder(id);
    else if (tipo === 'pedido_admin') r = await this.#orderService.changeStatus(id, 'CANCELADO');
    else if (tipo === 'producto') r = await this.#adminService.deleteProduct(id);
    else if (tipo === 'categoria') r = await this.#adminService.deleteCategory(id);
    else r = await this.#adminService.deleteUser(id);

    if (!r.success) return this.#toast.show(r.error || 'No se pudo completar la acción', true);
    closeModal('mDel');

    if (tipo === 'pedido_admin') {
      this.#toast.show(r.correo_enviado
        ? `Pedido #${id} cancelado; stock devuelto y correo enviado`
        : `Pedido #${id} cancelado y stock devuelto, pero no se pudo enviar el correo. Revisa la configuración y el log de Apache.`,
        !r.correo_enviado);
      await this.#handlers.onAdminOrderCancelled?.();
      return;
    }
    if (tipo === 'carrito') {
      this.#toast.show('Carrito vaciado');
      await this.#handlers.onCartCleared?.();
      return;
    }
    if (tipo === 'pedido') {
      this.#toast.show(r.correo_enviado ? 'Pedido cancelado' : 'Pedido cancelado; no se pudo enviar el correo. Revisa SMTP y los permisos del destinatario.', !r.correo_enviado);
      await this.#handlers.onUserOrderCancelled?.();
      return;
    }

    this.#toast.show(tipo[0].toUpperCase() + tipo.slice(1) + (tipo === 'categoria' ? ' eliminada' : ' eliminado') + '. Puedes restaurarlo en “Ver eliminados”.');
    await this.#handlers.onEntityDeleted?.(tipo);
  }
}

export class ImageUploader {
  #adminService;
  #toast;

  constructor({ adminService, toast } = {}) {
    this.#adminService = adminService;
    this.#toast = toast;
    this.#bind();
  }

  #bind() {
    $$('input[type=file][data-target]').forEach(input => {
      const target = $('#' + input.dataset.target);
      const previewImg = input.parentElement?.querySelector('img');
      if (!target || !previewImg) return;

      const updatePreview = () => {
        if (target.value) {
          previewImg.style.visibility = 'visible';
          previewImg.src = target.value;
        } else {
          previewImg.removeAttribute('src');
          previewImg.style.visibility = 'hidden';
        }
      };

      previewImg.onerror = () => {
        previewImg.style.visibility = 'hidden';
      };
      target.addEventListener('input', updatePreview);
      updatePreview();

      input.onchange = async () => {
        if (input.files?.[0]) await this.upload(input.files[0], input.dataset.target);
        input.value = '';
      };
    });
  }

  async upload(file, inputId) {
    if (file.size > 2 * 1024 * 1024) return this.#toast.show('La imagen supera el máximo de 2 MB', true);
    const destino = inputId === 'tBan' ? 'banner' : 'logo';
    const r = await this.#adminService.uploadImage(file, destino);
    if (!r.success) return this.#toast.show(r.error || 'No se pudo subir la imagen', true);
    const target = $('#' + inputId);
    target.value = r.ruta;
    target.dispatchEvent(new Event('input', { bubbles: true }));
    this.#toast.show('Imagen subida');
  }
}

export class ReportDownloader {
  #adminService;
  #toast;

  constructor({ adminService, toast } = {}) {
    this.#adminService = adminService;
    this.#toast = toast;
    this.#bind();
  }

  #bind() {
    $$('[data-rep]').forEach(btn => {
      btn.addEventListener('click', () => this.download(btn));
    });
  }

  async download(btn) {
    const txt = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Generando…';
    try {
      const res = await this.#adminService.fetchReport(btn.dataset.rep);
      if ((res.headers.get('Content-Type') || '').includes('application/json')) {
        const r = await res.json();
        return this.#toast.show(r.error || 'No se pudo generar el reporte', true);
      }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const nombre = ((res.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/) || [])[1] || 'reporte.xlsx';
      const url = URL.createObjectURL(await res.blob());
      const a = document.createElement('a');
      a.href = url;
      a.download = nombre;
      document.body.append(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      this.#toast.show('Reporte descargado');
    } catch {
      this.#toast.show('No se pudo descargar el reporte', true);
    } finally {
      btn.disabled = false;
      btn.textContent = txt;
    }
  }
}
