import { $, dat, esc, imageSrc, isHex, lum, money, shade } from '../core/dom.js';

export class CatalogView {
  #catalogService;
  #toast;
  #onShowProduct;
  #onAddCart;
  #categories = [];
  #products = [];
  #currentCategory = '';

  constructor({ catalogService, toast, onShowProduct = null, onAddCart = null }) {
    this.#catalogService = catalogService;
    this.#toast = toast;
    this.#onShowProduct = onShowProduct;
    this.#onAddCart = onAddCart;
    this.#bindEvents();
  }

  get categories() {
    return this.#categories;
  }

  get products() {
    return this.#products;
  }

  #bindEvents() {
    const chips = $('#chips');
    if (chips) {
      chips.onclick = event => {
        const chip = event.target.closest('.chip');
        if (chip) {
          this.#currentCategory = chip.dataset.c;
          this.renderCatalog();
        }
      };
    }

    const sortSel = $('#sortSel');
    if (sortSel) sortSel.onchange = () => this.renderCatalog();

    const goCat = $('#goCat');
    if (goCat) {
      goCat.onclick = () => $('#v-catalog').scrollIntoView({ behavior: 'smooth' });
    }

    const goFeat = $('#goFeat');
    if (goFeat) {
      goFeat.onclick = () => {
        $('#bFeat').click();
        $('#v-catalog').scrollIntoView({ behavior: 'smooth' });
      };
    }

    const bSearch = $('#bSearch');
    if (bSearch) {
      bSearch.onclick = () => this.loadList('buscar_productos', { q: $('#searchInput').value });
    }

    const searchInput = $('#searchInput');
    if (searchInput) {
      searchInput.onkeydown = event => {
        if (event.key === 'Enter') $('#bSearch').click();
      };
    }

    const bAll = $('#bAll');
    if (bAll) bAll.onclick = () => this.loadList('obtener_vista_catalogo');

    const bFeat = $('#bFeat');
    if (bFeat) bFeat.onclick = () => this.loadList('obtener_destacados');

    const grid = $('#productGrid');
    if (grid) {
      grid.addEventListener('click', event => {
        const target = event.target.closest('[data-action]');
        if (!target) return;
        const id = Number(target.dataset.id);
        if (target.dataset.action === 'show-product') {
          this.#onShowProduct?.(id);
        } else if (target.dataset.action === 'add-cart' && !target.disabled) {
          this.#onAddCart?.(id);
        }
      });
    }
  }

  async loadStore() {
    const r = await this.#catalogService.getStore();
    if (!(r.success && r.data)) return;
    const d = r.data;
    const root = document.documentElement.style;
    const hero = $('.hero');
    $('#storeTitle').textContent = $('#bannerTitle').textContent = d.nombre_tienda;
    $('#bannerDesc').textContent = d.descripcion_tienda || '';
    $('#footName').textContent = d.nombre_tienda;
    $('#footContact').textContent = [d.correo_contacto, d.telefono_contacto].filter(Boolean).join(' · ');
    document.title = d.nombre_tienda + ' · Catálogo';

    const c1 = isHex(d.color_primario) ? d.color_primario : '#1F4E79';
    const c2 = isHex(d.color_secundario) ? d.color_secundario : '#FFF2CC';
    root.setProperty('--brand', c1);
    root.setProperty('--brand-d', shade(c1, -0.25));
    root.setProperty('--brand-dd', shade(c1, -0.45));
    root.setProperty('--brand-l', shade(c1, 0.25));
    root.setProperty('--sand', c2);
    root.setProperty('--accent', c2);
    root.setProperty('--acc', lum(c1) > 0.5 ? c1 : shade(c1, 0.55));

    const lg = $('#storeLogo');
    lg.onerror = () => { lg.hidden = true; };
    if (d.logo_url) {
      lg.src = d.logo_url;
      lg.hidden = false;
    } else {
      lg.hidden = true;
    }

    const ban = d.banner_url && !/["'()\\\s]/.test(d.banner_url) ? d.banner_url : '';
    hero.style.backgroundImage = ban ? `linear-gradient(135deg, ${shade(c1, -0.45)}e6, ${c1}b3), url("${ban}")` : '';
    hero.style.backgroundSize = ban ? 'cover' : '';
    hero.style.backgroundPosition = ban ? 'center' : '';
  }

  async loadCats() {
    const r = await this.#catalogService.getCategories();
    this.#categories = r.success ? r.data : [];
    const opts = this.#categories.map(c => `<option value="${esc(c.id_categoria)}">${esc(c.nombre)}</option>`).join('');
    $('#pCat').innerHTML = opts;
    $('#fCat').innerHTML = '<option value="">Todas las categorías</option>' + opts;
  }

  renderCatalog() {
    const cs = [...new Set(this.#products.map(p => p.categoria).filter(Boolean))];
    $('#chips').innerHTML = ['', ...cs]
      .map(c => `<button class="chip ${c === this.#currentCategory ? 'on' : ''}" data-c="${esc(c)}">${c ? esc(c) : 'Todos'}</button>`)
      .join('');
    const s = $('#sortSel').value;
    const list = this.#products
      .filter(p => !this.#currentCategory || p.categoria === this.#currentCategory)
      .sort(
        s === 'asc' ? (a, b) => a.precio - b.precio
          : s === 'desc' ? (a, b) => b.precio - a.precio
            : s === 'name' ? (a, b) => a.nombre.localeCompare(b.nombre)
              : () => 0
      );
    $('#count').textContent = list.length + (list.length === 1 ? ' producto' : ' productos');
    $('#productGrid').innerHTML = list.length ? list.map((p, ix) => `
    <article class="card" style="--i:${Math.min(ix, 12)}">
      <div class="ph" data-action="show-product" data-id="${+p.id_producto}">
        <img src="${esc(imageSrc(p))}" alt="${esc(p.nombre)}" width="400" height="300" loading="lazy" decoding="async" ${dat(p)}>
        ${+p.destacado ? '<span class="tag">Destacado</span>' : ''}${+p.stock > 0 && +p.stock <= 5 ? '<span class="tag low">Últimas unidades</span>' : ''}
      </div>
      <div class="b">
        <div class="m">${esc(p.marca)}</div>
        <h3 data-action="show-product" data-id="${+p.id_producto}">${esc(p.nombre)}</h3>
        <div class="p">${money(p.precio)}</div>
        <div class="m">${esc(p.categoria)} · ${+p.stock > 0 ? p.stock + ' disponibles' : 'Agotado'}</div>
      </div>
      <div class="f"><button class="btn ghost full" data-action="show-product" data-id="${+p.id_producto}">Ver detalles</button><button class="btn ok full" ${+p.stock > 0 ? '' : 'disabled title="Producto agotado"'} data-action="add-cart" data-id="${+p.id_producto}">${+p.stock > 0 ? 'Agregar al carrito' : 'Agotado'}</button></div>
    </article>`).join('') : '<div class="empty">No encontramos productos con esos criterios.</div>';
  }

  renderCatalogSkeleton(n = 8) {
    const grid = $('#productGrid');
    if (!grid) return;
    grid.innerHTML = Array.from({ length: n }, () => `
    <article class="card skel" aria-hidden="true">
      <div class="skel-box skel-img"></div>
      <div class="b">
        <div class="skel-box skel-line w40"></div>
        <div class="skel-box skel-line w90"></div>
        <div class="skel-box skel-line w70"></div>
      </div>
      <div class="f">
        <div class="skel-box skel-line btn-h"></div>
        <div class="skel-box skel-line btn-h"></div>
      </div>
    </article>`).join('');
  }

  async loadList(action, params = {}) {
    this.renderCatalogSkeleton();
    const r = await this.#catalogService.listProducts(action, params);
    if (!r.success) {
      $('#productGrid').innerHTML = '<div class="empty">No se pudieron cargar los productos. Intenta nuevamente.</div>';
      return this.#toast.show(r.error || 'Error al cargar productos', true);
    }
    this.#products = r.data;
    this.#currentCategory = '';
    this.renderCatalog();
  }

  renderHeroArt(list = []) {
    $('#heroArt').innerHTML = list.slice(0, 3)
      .map((p, i) => `<div class="hc hc${i}"><img src="${esc(imageSrc(p))}" alt="" ${dat(p)}><div><b>${esc(p.nombre)}</b><span>${money(p.precio)}</span></div></div>`)
      .join('');
  }
}
