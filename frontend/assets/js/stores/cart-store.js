export class CartStore {
  #items = [];
  #address = { pais: '', ciudad: '', barrio: '', direccion: '' };
  #paymentMethod = 'Tarjeta crédito';
  #termsAccepted = false;
  #listeners = new Set();

  get items() {
    return this.#items;
  }

  get total() {
    return this.#items.reduce((sum, item) => sum + Number(item.subtotal || 0), 0);
  }

  get units() {
    return this.#items.reduce((sum, item) => sum + Number(item.cantidad || 0), 0);
  }

  get address() {
    return { ...this.#address };
  }

  get paymentMethod() {
    return this.#paymentMethod;
  }

  get termsAccepted() {
    return this.#termsAccepted;
  }

  findItem(productId) {
    return this.#items.find(item => Number(item.id_producto) === Number(productId)) || null;
  }

  hasAddress() {
    return Object.values(this.#address).some(Boolean);
  }

  setItems(items) {
    this.#items = Array.isArray(items) ? items : [];
    this.#notify();
  }

  setAddress(address) {
    this.#address = {
      pais: address?.pais || '',
      ciudad: address?.ciudad || '',
      barrio: address?.barrio || '',
      direccion: address?.direccion || ''
    };
  }

  setAddressField(field, value) {
    if (field in this.#address) {
      this.#address[field] = value;
    }
  }

  setPaymentMethod(method) {
    this.#paymentMethod = method;
  }

  setTermsAccepted(accepted) {
    this.#termsAccepted = Boolean(accepted);
  }

  reset() {
    this.#items = [];
    this.setAddress({});
    this.#notify();
  }

  subscribe(listener) {
    this.#listeners.add(listener);
    return () => this.#listeners.delete(listener);
  }

  #notify() {
    this.#listeners.forEach(listener => listener(this));
  }
}
