import {
  $,
  $$,
  bindImageFallbacks,
  bindModalDismiss,
  closeModal,
  openModal,
  setupAddressAutocomplete,
  sleep
} from './core/dom.js';
import { ApiClient, LoadingOverlay, ToastManager } from './core/api-client.js';
import {
  AdminService,
  AuthService,
  CartService,
  CatalogService,
  OrderService,
  ProfileService,
  WalletService
} from './services/api-services.js';
import { CartStore } from './stores/cart-store.js';
import { SessionStore } from './stores/session-store.js';
import { AuthManager, WalletManager } from './views/session-wallet-views.js';
import { CatalogView } from './views/catalog-view.js';
import { DrawerUI } from './views/drawer-ui.js';
import { CartManager } from './views/cart-manager.js';
import { OrdersView } from './views/orders-view.js';
import { AdminPanel } from './views/admin-panel.js';
import {
  ConfirmDeleteModal,
  ImageUploader,
  ProductDetailModal,
  ProfileManager,
  ReportDownloader
} from './views/profile-shared.js';

export function bootstrapApp() {
  const loader = new LoadingOverlay();
  const toast = new ToastManager();
  const apiClient = new ApiClient({
    loader,
    silentActions: ['tienda', 'obtener_categorias', 'obtener_destacados', 'listar_ciudades']
  });

  const catalogService = new CatalogService(apiClient);
  const cartService = new CartService(apiClient);
  const orderService = new OrderService(apiClient);
  const walletService = new WalletService(apiClient);
  const authService = new AuthService(apiClient);
  const profileService = new ProfileService(apiClient);
  const adminService = new AdminService(apiClient);

  const sessionStore = new SessionStore();
  const cartStore = new CartStore();

  bindModalDismiss();
  bindImageFallbacks();
  setupAddressAutocomplete('r', apiClient);
  setupAddressAutocomplete('mp', apiClient);
  setupAddressAutocomplete('u', apiClient);

  let cartManager;
  let ordersView;
  let adminPanel;
  let profileManager;
  let walletManager;

  function show(view) {
    if (view === 'admin' && !sessionStore.isAdmin()) {
      return toast.show('Solo los administradores pueden entrar al panel', true);
    }
    if ((view === 'cart' || view === 'orders' || view === 'profile') && !sessionStore.isAuthenticated()) {
      return authManager.open();
    }
    const home = $('#home');
    if (home) home.hidden = view !== 'catalog';
    window.scrollTo(0, 0);
    $$('.view').forEach(section => section.classList.toggle('on', section.id === 'v-' + view));
    $$('nav [data-v]').forEach(btn => btn.classList.toggle('on', btn.dataset.v === view));

    const jobs = [sleep(250)];
    if (view === 'orders') jobs.push(ordersView.loadOrders());
    if (view === 'profile') {
      jobs.push(profileManager.loadProfile(), walletManager.refreshSaldo(), walletManager.loadMovs());
    }
    if (view === 'cart') jobs.push(cartManager.loadCart());
    if (view === 'admin') jobs.push(adminPanel.loadAll());
    loader.track(Promise.all(jobs), 'Cargando…', 0);
  }

  function openTerms() {
    const contact = $('#footContact')?.textContent.trim() || 'el correo de contacto de la tienda';
    $$('.tcContact').forEach(el => { el.textContent = contact; });
    const modalBody = $('#mTerms .mc');
    if (modalBody) modalBody.scrollTop = 0;
    if ($('#tcBar')) $('#tcBar').style.width = '0';
    openModal('mTerms');
  }

  walletManager = new WalletManager({
    walletService,
    sessionStore,
    toast,
    onBalanceChange: () => {
      if ($('#cPay')) cartManager.paintPayInfo();
    },
    onOpenProfile: () => show('profile')
  });

  const drawerUI = new DrawerUI({
    cartStore,
    sessionStore,
    onOpenAuth: () => authManager.open(),
    onGoToCart: () => show('cart'),
    onSearch: q => {
      show('catalog');
      if ($('#searchInput')) $('#searchInput').value = q;
      catalogView.loadList(q ? 'buscar_productos' : 'listar_catalogo', q ? { q } : {});
      $('#v-catalog')?.scrollIntoView({ behavior: 'smooth' });
    }
  });

  const authManager = new AuthManager({
    authService,
    sessionStore,
    loader,
    toast,
    onSessionStart: () => {
      cartManager.refreshCart();
      walletManager.refreshSaldo();
    },
    onSessionClear: () => {
      cartStore.reset();
      walletManager.clear();
    },
    onOpenTerms: () => openTerms(),
    onNavigateCatalog: () => show('catalog')
  });

  const productDetailModal = new ProductDetailModal({
    catalogService,
    toast,
    onAddCart: id => cartManager.addItem(id)
  });

  const catalogView = new CatalogView({
    catalogService,
    toast,
    onShowProduct: id => productDetailModal.show(id),
    onAddCart: id => cartManager.addItem(id)
  });

  const confirmDeleteModal = new ConfirmDeleteModal({
    cartService,
    orderService,
    adminService,
    toast,
    handlers: {
      onAdminOrderCancelled: async () => {
        await adminPanel.loadOrders();
        await adminPanel.loadProducts();
        await catalogView.loadList('listar_catalogo');
      },
      onCartCleared: async () => {
        await cartManager.loadCart();
      },
      onUserOrderCancelled: async () => {
        await ordersView.loadOrders();
        await catalogView.loadList('listar_catalogo');
        await walletManager.refreshSaldo();
      },
      onEntityDeleted: async tipo => {
        if (tipo === 'producto') await adminPanel.loadProducts();
        else if (tipo === 'usuario') await adminPanel.loadUsers();
        else {
          await catalogView.loadCats();
          adminPanel.paintCategories();
        }
      }
    }
  });

  cartManager = new CartManager({
    cartService,
    orderService,
    cartStore,
    sessionStore,
    walletManager,
    drawerUI,
    apiClient,
    toast,
    onCatalogReload: () => catalogView.loadList('listar_catalogo'),
    onNavigate: view => show(view),
    onAskClear: () => confirmDeleteModal.ask('carrito', 0, ''),
    onOpenAuth: () => authManager.open()
  });

  drawerUI.setQuantityHandler((productId, quantity) => cartManager.setQuantity(productId, quantity));

  ordersView = new OrdersView({
    orderService,
    sessionStore,
    walletManager,
    toast,
    onAskDelete: (tipo, id, nombre) => confirmDeleteModal.ask(tipo, id, nombre)
  });

  adminPanel = new AdminPanel({
    adminService,
    orderService,
    catalogView,
    sessionStore,
    toast,
    onAskDelete: (tipo, id, nombre) => confirmDeleteModal.ask(tipo, id, nombre)
  });

  profileManager = new ProfileManager({
    profileService,
    sessionStore,
    cartStore,
    toast
  });

  new ImageUploader({ adminService, toast });
  new ReportDownloader({ adminService, toast });

  $$('nav [data-v]').forEach(btn => {
    btn.addEventListener('click', () => show(btn.dataset.v));
  });

  $$('.tabs [data-t]').forEach(btn => {
    btn.addEventListener('click', () => {
      $$('#v-admin .tabs button').forEach(x => x.classList.toggle('on', x === btn));
      $$('.panel').forEach(panel => panel.classList.toggle('on', panel.id === 't-' + btn.dataset.t));
    });
  });

  document.addEventListener('click', e => {
    if (e.target.closest('[data-terms]')) {
      e.preventDefault();
      openTerms();
    }
  });

  $('#mTerms .mc')?.addEventListener('scroll', e => {
    const m = e.currentTarget;
    if ($('#tcBar')) {
      $('#tcBar').style.width = (m.scrollTop / Math.max(1, m.scrollHeight - m.clientHeight) * 100) + '%';
    }
  });

  $('#tcAll')?.addEventListener('click', function () {
    const all = $$('#mTerms details');
    const openAll = all.some(d => !d.open);
    all.forEach(d => { d.open = openAll; });
    this.textContent = openAll ? 'Contraer todo' : 'Expandir todo';
  });

  $('#tcAccept')?.addEventListener('click', () => {
    cartStore.setTermsAccepted(true);
    $$('#rTerms,#cTerms').forEach(c => { c.checked = true; });
    closeModal('mTerms');
    toast.show('Términos y condiciones aceptados');
  });

  initScrollEffects();

  (async () => {
    loader.start('Cargando tienda…', 0);
    try {
      await authManager.syncSession();
      catalogView.loadStore();
      await catalogView.loadCats();
      await catalogView.loadList('listar_catalogo');
    } finally {
      loader.stop();
    }
    catalogService.getFeatured().then(r => catalogView.renderHeroArt(r.success ? r.data : []));
  })();
}

function initScrollEffects() {
  let lastHeaderScroll = window.scrollY;
  let headerDirection = 0;
  let headerDirectionDistance = 0;

  document.addEventListener('scroll', () => {
    const header = $('header');
    if (!header) return;
    const current = window.scrollY;
    const mobile = matchMedia('(max-width: 860px)').matches;
    const catalogActive = $('#v-catalog')?.classList.contains('on');
    const modalOpen = $$('.modal.on').length > 0;
    const delta = current - lastHeaderScroll;
    const direction = Math.sign(delta);
    header.classList.toggle('stuck', current > 8);
    if (direction === headerDirection) headerDirectionDistance += Math.abs(delta);
    else {
      headerDirection = direction;
      headerDirectionDistance = Math.abs(delta);
    }
    if (!mobile || !catalogActive || modalOpen || current < 40) {
      header.classList.remove('header-hidden');
    } else if (headerDirection === 1 && headerDirectionDistance > 8 && current > 100) {
      header.classList.add('header-hidden');
    } else if (headerDirection === -1 && headerDirectionDistance > 8) {
      header.classList.remove('header-hidden');
    }
    lastHeaderScroll = current;
  }, { passive: true });

  if (!matchMedia('(prefers-reduced-motion: reduce)').matches && typeof IntersectionObserver === 'function') {
    const io = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('in');
      io.unobserve(entry.target);
      entry.target.addEventListener('transitionend', () => {
        entry.target.style.transitionDelay = '';
      }, { once: true });
    }), { threshold: 0.15 });

    $$('.perks-in>div, .sh, .chips, .foot-in').forEach((el, i) => {
      el.classList.add('reveal');
      el.style.transitionDelay = (i % 4) * 80 + 'ms';
      io.observe(el);
    });
  }
}

bootstrapApp();
