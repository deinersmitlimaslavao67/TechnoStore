export class CatalogService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  getStore() {
    return this.#api.get('obtener_tienda');
  }

  getCategories() {
    return this.#api.get('listar_categorias');
  }

  listProducts(action, params = {}) {
    return this.#api.get(action, params);
  }

  getFeatured() {
    return this.#api.get('obtener_destacados');
  }

  getProductDetail(id) {
    return this.#api.get('detalle_producto', { id_producto: id });
  }
}

export class CartService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  fetchCart() {
    return this.#api.get('ver_carrito');
  }

  addItem(productId, quantity = 1) {
    return this.#api.post('agregar_carrito', { id_producto: productId, cantidad: quantity });
  }

  updateQuantity(productId, quantity) {
    return this.#api.post('actualizar_carrito', { id_producto: productId, cantidad: quantity });
  }

  clear() {
    return this.#api.post('vaciar_carrito', {});
  }
}

export class OrderService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  checkout(payload) {
    return this.#api.post('confirmar_pedido', payload);
  }

  listUserOrders(userId) {
    return this.#api.get('pedidos_usuario', { id_usuario: userId });
  }

  getDetail(orderId) {
    return this.#api.get('detalle_pedido', { id_pedido: orderId });
  }

  cancelOrder(orderId) {
    return this.#api.post('cancelar_pedido', { id_pedido: orderId });
  }

  listAdminOrders() {
    return this.#api.get('admin_pedidos');
  }

  changeStatus(orderId, estado) {
    return this.#api.post('cambiar_estado_pedido', { id_pedido: orderId, estado });
  }
}

export class WalletService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  getBalance() {
    return this.#api.get('saldo_digital');
  }

  recharge(monto) {
    return this.#api.post('recargar_saldo', { monto });
  }

  getMovements() {
    return this.#api.get('movimientos_saldo');
  }

  getReceipt(orderId) {
    return this.#api.get('obtener_comprobante', { id_pedido: orderId });
  }
}

export class AuthService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  getSession() {
    return this.#api.get('sesion');
  }

  login(correo, password) {
    return this.#api.post('login', { correo, password });
  }

  logout() {
    return this.#api.post('logout', {});
  }

  register(payload) {
    return this.#api.post('registrar', payload);
  }

  forgotPassword(correo) {
    return this.#api.post('forgot_password', { correo });
  }

  resetPassword(payload) {
    return this.#api.post('reset_password', payload);
  }
}

export class ProfileService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  getProfile() {
    return this.#api.get('perfil_obtener');
  }

  updateProfile(payload) {
    return this.#api.post('perfil_actualizar', payload);
  }

  changePassword(payload) {
    return this.#api.post('cambiar_password', payload);
  }
}

export class AdminService {
  #api;

  constructor(apiClient) {
    this.#api = apiClient;
  }

  listProducts() {
    return this.#api.get('admin_productos');
  }

  getProduct(id) {
    return this.#api.get('obtener_producto', { id_producto: id });
  }

  saveProduct(isUpdate, data) {
    return this.#api.post(isUpdate ? 'actualizar_producto' : 'crear_producto', data);
  }

  deleteProduct(id) {
    return this.#api.post('eliminar_producto', { id_producto: id });
  }

  updateStock(nombreProducto, nuevoStock) {
    return this.#api.post('actualizar_stock', { nombre_producto: nombreProducto, nuevo_stock: nuevoStock });
  }

  saveCategory(isUpdate, data) {
    return this.#api.post(isUpdate ? 'actualizar_categoria' : 'crear_categoria', data);
  }

  deleteCategory(id) {
    return this.#api.post('eliminar_categoria', { id_categoria: id });
  }

  getStoreSettings() {
    return this.#api.get('tienda_admin');
  }

  saveStoreSettings(data) {
    return this.#api.post('guardar_tienda', data);
  }

  listUsers() {
    return this.#api.get('listar_usuarios');
  }

  updateUser(data) {
    return this.#api.post('admin_actualizar_usuario', data);
  }

  changeRole(idUsuario, rol) {
    return this.#api.post('cambiar_rol', { id_usuario: idUsuario, rol });
  }

  deleteUser(idUsuario) {
    return this.#api.post('eliminar_usuario', { id_usuario: idUsuario });
  }

  listDeleted(tipo) {
    return this.#api.get('listar_eliminados', { tipo });
  }

  restore(tipo, id) {
    return this.#api.post('restaurar', { tipo, id });
  }

  uploadImage(archivo, destino) {
    return this.#api.post('subir_imagen', { archivo, destino });
  }

  fetchReport(tipo) {
    return this.#api.fetchResource('backend/endpoints/reporte.php?tipo=' + encodeURIComponent(tipo));
  }
}
