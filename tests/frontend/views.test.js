import { beforeEach, describe, expect, it, vi } from 'vitest';
import { CartStore } from '../../frontend/assets/js/stores/cart-store.js';
import { SessionStore } from '../../frontend/assets/js/stores/session-store.js';
import { CatalogView } from '../../frontend/assets/js/views/catalog-view.js';
import { DrawerUI } from '../../frontend/assets/js/views/drawer-ui.js';

function createElement(initial = {}) {
  const listeners = new Map();
  const classes = new Set();
  const el = {
    innerHTML: '',
    textContent: '',
    value: '',
    hidden: false,
    disabled: false,
    dataset: {},
    style: {},
    classList: {
      add: (...c) => c.forEach(x => classes.add(x)),
      remove: (...c) => c.forEach(x => classes.delete(x)),
      toggle: (c, force) => (force ? classes.add(c) : classes.delete(c)),
      contains: c => classes.has(c)
    },
    attributes: {},
    setAttribute(name, val) {
      this.attributes[name] = String(val);
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatchEvent(event) {
      for (const fn of listeners.get(event.type) || []) fn(event);
    },
    ...initial
  };
  return el;
}

describe('ES6 Frontend Views (delegation and shared CartStore)', () => {
  let elements;

  beforeEach(() => {
    const storage = new Map();
    globalThis.localStorage = {
      getItem: key => (storage.has(key) ? storage.get(key) : null),
      setItem: (key, value) => storage.set(key, String(value)),
      removeItem: key => storage.delete(key)
    };
    globalThis.matchMedia = vi.fn(() => ({ matches: false }));

    elements = {
      '#cartBadge': createElement(),
      '#navCart': createElement(),
      '#drawer': createElement(),
      '#scrim': createElement(),
      '#dBody': createElement(),
      '#dFoot': createElement(),
      '#dClose': createElement(),
      '#chips': createElement(),
      '#sortSel': createElement(),
      '#count': createElement(),
      '#productGrid': createElement()
    };

    globalThis.document = {
      querySelector: sel => elements[sel] || null,
      querySelectorAll: () => [],
      addEventListener: vi.fn()
    };
  });

  it('renders CatalogView cards without inline onclick and delegates card actions', async () => {
    const catalogService = {
      listProducts: vi.fn(async () => ({
        success: true,
        data: [
          {
            id_producto: 42,
            nombre: 'Monitor OLED',
            marca: 'LG',
            categoria: 'Monitores',
            precio: 1500000,
            stock: 4,
            imagen_url: 'img.jpg',
            destacado: 1
          }
        ]
      }))
    };
    const onShowProduct = vi.fn();
    const onAddCart = vi.fn();

    const view = new CatalogView({
      catalogService,
      toast: { show: vi.fn() },
      onShowProduct,
      onAddCart
    });

    await view.loadList('listar_catalogo');
    const html = elements['#productGrid'].innerHTML;
    expect(html).not.toMatch(/onclick=/i);
    expect(html).toContain('data-action="show-product"');
    expect(html).toContain('data-action="add-cart"');
    expect(html).toContain('data-id="42"');

    elements['#productGrid'].dispatchEvent({
      type: 'click',
      target: {
        closest: sel => (sel === '[data-action]' ? { dataset: { action: 'show-product', id: '42' } } : null)
      }
    });
    expect(onShowProduct).toHaveBeenCalledWith(42);

    elements['#productGrid'].dispatchEvent({
      type: 'click',
      target: {
        closest: sel => (sel === '[data-action]' ? { dataset: { action: 'add-cart', id: '42' }, disabled: false } : null)
      }
    });
    expect(onAddCart).toHaveBeenCalledWith(42);
  });

  it('keeps DrawerUI synchronized with CartStore and delegates quantity controls', () => {
    const cartStore = new CartStore();
    const sessionStore = new SessionStore();
    sessionStore.setUser({ id_usuario: 1, rol: 'CLIENTE' });

    const onQuantity = vi.fn();
    const drawer = new DrawerUI({ cartStore, sessionStore });
    drawer.setQuantityHandler(onQuantity);

    cartStore.setItems([
      {
        id_producto: 9,
        nombre: 'Audífonos',
        marca: 'Sony',
        categoria: 'Audio',
        precio: 300000,
        cantidad: 2,
        stock: 5,
        subtotal: 600000,
        imagen_url: 'aud.jpg'
      }
    ]);

    expect(String(elements['#cartBadge'].textContent)).toBe('2');
    expect(elements['#dBody'].innerHTML).not.toMatch(/onclick=/i);
    expect(elements['#dBody'].innerHTML).toContain('data-action="cart-inc"');
    expect(elements['#dBody'].innerHTML).toContain('data-action="cart-dec"');

    elements['#drawer'].dispatchEvent({
      type: 'click',
      target: {
        closest: sel => (sel === '[data-action]'
          ? { dataset: { action: 'cart-inc', id: '9', qty: '2' }, disabled: false }
          : null)
      }
    });
    expect(onQuantity).toHaveBeenCalledWith(9, 3);

    elements['#drawer'].dispatchEvent({
      type: 'click',
      target: {
        closest: sel => (sel === '[data-action]'
          ? { dataset: { action: 'cart-dec', id: '9', qty: '2' }, disabled: false }
          : null)
      }
    });
    expect(onQuantity).toHaveBeenCalledWith(9, 1);
  });
});
