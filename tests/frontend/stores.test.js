import { beforeEach, describe, expect, it, vi } from 'vitest';
import { CartStore } from '../../frontend/assets/js/stores/cart-store.js';
import { SessionStore } from '../../frontend/assets/js/stores/session-store.js';

describe('CartStore', () => {
  it('unifies total, units, item lookup and listener notifications', () => {
    const store = new CartStore();
    const listener = vi.fn();
    const unsubscribe = store.subscribe(listener);

    store.setItems([
      { id_producto: 1, nombre: 'Mouse', cantidad: 2, subtotal: 100000 },
      { id_producto: 2, nombre: 'Teclado', cantidad: 1, subtotal: 250000 }
    ]);

    expect(store.units).toBe(3);
    expect(store.total).toBe(350000);
    expect(store.findItem(2)?.nombre).toBe('Teclado');
    expect(listener).toHaveBeenCalledTimes(1);

    store.setAddressField('ciudad', 'Bogotá');
    store.setPaymentMethod('Dinero digital');
    store.setTermsAccepted(true);
    expect(store.address.ciudad).toBe('Bogotá');
    expect(store.paymentMethod).toBe('Dinero digital');
    expect(store.termsAccepted).toBe(true);

    store.reset();
    expect(store.items).toEqual([]);
    expect(store.units).toBe(0);
    expect(store.hasAddress()).toBe(false);

    unsubscribe();
    store.setItems([{ id_producto: 3, cantidad: 1, subtotal: 5000 }]);
    expect(listener).toHaveBeenCalledTimes(2);
  });
});

describe('SessionStore', () => {
  beforeEach(() => {
    const storage = new Map();
    globalThis.localStorage = {
      getItem: key => (storage.has(key) ? storage.get(key) : null),
      setItem: (key, value) => storage.set(key, String(value)),
      removeItem: key => storage.delete(key)
    };
  });

  it('tracks authentication, admin role and persists currentUser', () => {
    const store = new SessionStore();
    expect(store.isAuthenticated()).toBe(false);
    expect(store.isAdmin()).toBe(false);

    store.setUser({ id_usuario: 7, nombre: 'Ana', rol: 'ADMINISTRADOR' });
    expect(store.isAuthenticated()).toBe(true);
    expect(store.isAdmin()).toBe(true);
    expect(JSON.parse(globalThis.localStorage.getItem('currentUser')).id_usuario).toBe(7);

    store.setUser(null);
    expect(store.isAuthenticated()).toBe(false);
    expect(globalThis.localStorage.getItem('currentUser')).toBeNull();
  });
});
