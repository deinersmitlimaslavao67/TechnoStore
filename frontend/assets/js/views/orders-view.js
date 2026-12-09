import { $, esc, money, openModal } from '../core/dom.js';
import { PAY_DIGITAL } from './session-wallet-views.js';

export const ORDER_STATUS_PILL = {
  PENDIENTE: 'y',
  PAGADO: 'ok',
  ENVIADO: 'ok',
  ENTREGADO: 'ok',
  CANCELADO: 'low'
};

export class OrdersView {
  #orderService;
  #sessionStore;
  #walletManager;
  #toast;
  #onAskDelete;

  constructor({ orderService, sessionStore, walletManager, toast, onAskDelete = null } = {}) {
    this.#orderService = orderService;
    this.#sessionStore = sessionStore;
    this.#walletManager = walletManager;
    this.#toast = toast;
    this.#onAskDelete = onAskDelete;
    this.#bindEvents();
  }

  #bindEvents() {
    const body = $('#ordersBody');
    if (!body) return;
    body.addEventListener('click', event => {
      const btn = event.target.closest('[data-action]');
      if (!btn) return;
      const action = btn.dataset.action;
      const id = Number(btn.dataset.id);
      if (action === 'order-detail') this.showDetail(id);
      else if (action === 'order-receipt') this.#walletManager?.verComprobante(id);
      else if (action === 'order-cancel') this.#onAskDelete?.('pedido', id, '');
    });
  }

  async loadOrders() {
    const user = this.#sessionStore?.user;
    if (!user) return;
    const r = await this.#orderService.listUserOrders(user.id_usuario);
    const rows = (r.success ? r.data : []).filter(o => o.estado !== 'CARRITO');
    const body = $('#ordersBody');
    if (!body) return;

    body.innerHTML = rows.length ? rows.map(o => `
      <tr>
        <td>#${esc(o.id_pedido)}</td>
        <td><span class="pill ${ORDER_STATUS_PILL[o.estado] || ''}">${esc(o.estado)}</span></td>
        <td>${esc(o.fecha_creacion)}</td>
        <td>${esc(o.metodo_pago || 'Pendiente')}</td>
        <td>${money(o.total)}</td>
        <td>
          <div class="acts">
            <button type="button" class="btn ghost sm" data-action="order-detail" data-id="${+o.id_pedido}">Ver detalle</button>
            ${o.metodo_pago === PAY_DIGITAL ? `<button type="button" class="btn ghost sm" data-action="order-receipt" data-id="${+o.id_pedido}">Comprobante</button>` : ''}
            ${o.estado === 'PENDIENTE' ? `<button type="button" class="btn bad sm" data-action="order-cancel" data-id="${+o.id_pedido}">Cancelar</button>` : ''}
          </div>
        </td>
      </tr>`).join('') : '<tr><td colspan="6" style="text-align:center;color:var(--mut);padding:2rem">Aún no tienes pedidos.</td></tr>';
  }

  async showDetail(id) {
    const r = await this.#orderService.getDetail(id);
    if (!r.success) return this.#toast.show(r.error, true);
    $('#ordTitle').textContent = 'Pedido #' + id;
    $('#ordInfo').innerHTML = '';
    $('#ordDet').innerHTML = r.data.map(d => `
      <tr>
        <td>${esc(d.producto)}<div class="m" style="color:var(--mut);font-size:.8rem">${esc(d.marca)} · ${money(d.precio_unitario)} c/u</div></td>
        <td>${esc(d.cantidad)}</td>
        <td>${money(d.subtotal)}</td>
      </tr>`).join('');
    openModal('mOrd');
  }
}
