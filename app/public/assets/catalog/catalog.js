
    // Every store lives under its own path. Browser storage is shared by the
    // whole domain, so each store also needs its own keys: otherwise one
    // shop's cart would show up in another.
    const storeBase = document.documentElement.dataset.storeBase || "";
    const storeKey = (name) => `${storeBase}:${name}`;
    if (document.documentElement.hasAttribute("data-default-store")) {
      // Carts and details saved before stores had their own address.
      for (const name of ["racik_cart_v3", "racik_prof_v2"]) {
        const old = localStorage.getItem(name);
        if (old !== null && localStorage.getItem(storeKey(name)) === null) localStorage.setItem(storeKey(name), old);
        localStorage.removeItem(name);
      }
    }

    // --- Data Initializer ---
    const fmt = (n) => "Rp" + Number(n || 0).toLocaleString("id-ID");
    document.getElementById("footerYear").textContent = new Date().getFullYear();
    let products = [];
    let deliveryFeeConfigured = 0;
    let storeName = "Toko";
    let storeIsOpen = true;
    let storeStatusMessage = "";
    let storeStatusLabel = "Buka setiap hari";
    let currentDeliveryQuote = null; // Store the current delivery quote for breakdown display
    let deliveryQuoteTimeout = null; // Debounce timeout for quote API calls
    const defaultCheckoutHint = "Pesanan akan disimpan terlebih dahulu, lalu WhatsApp terbuka untuk mengirim rincian ke toko.";

    function applyStoreStatus(config) {
      storeIsOpen = config.is_open !== false;
      storeStatusMessage = config.status_message || (storeIsOpen ? "" : "Toko sedang tutup.");
      storeStatusLabel = config.status_label || (storeIsOpen ? "Buka" : "Tutup");

      const badge = document.getElementById("statusBadge");
      if (badge) {
        badge.textContent = storeStatusLabel;
        badge.classList.toggle("badge-closed", !storeIsOpen);
        badge.title = storeStatusMessage;
      }

      updateCartUI();
    }

    async function loadStoreConfig() {
      try {
        const response = await fetch(`${storeBase}/api/store-config`, { headers: { Accept: "application/json" } });
        if (!response.ok) return null;
        const config = await response.json();

        storeName = config.store_name || storeName;
        // The platform's front page offers returning customers their store.
        try { localStorage.setItem("last_store", JSON.stringify({ name: storeName, path: storeBase })); } catch {}
        deliveryFeeConfigured = Number(config.delivery_fee) || 0;
        const originCard = document.getElementById("storeOriginCard");
        const originName = document.getElementById("storeOriginName");
        const originAddress = document.getElementById("storeOriginAddress");
        const originMap = document.getElementById("storeOriginMap");
        const originMapFrame = document.getElementById("storeOriginMapFrame");
        const originMapEmbed = document.getElementById("storeOriginMapEmbed");
        const isOwnerViewing = Boolean(document.querySelector(".admin-bar"));
        if (originName) originName.textContent = storeName;
        const hasAddress = Boolean(config.store_address && String(config.store_address).trim() !== "");
        const hasLat = config.store_latitude !== null && config.store_latitude !== undefined && String(config.store_latitude).trim() !== "";
        const hasLng = config.store_longitude !== null && config.store_longitude !== undefined && String(config.store_longitude).trim() !== "";
        const latitude = hasLat ? Number(config.store_latitude) : NaN;
        const longitude = hasLng ? Number(config.store_longitude) : NaN;
        const hasCoordinates = Number.isFinite(latitude) && Number.isFinite(longitude)
          && latitude >= -90 && latitude <= 90 && longitude >= -180 && longitude <= 180;
        const hasMapsUrl = Boolean(config.store_maps_url && String(config.store_maps_url).trim() !== "");

        if (originAddress) {
          originAddress.textContent = hasAddress
            ? config.store_address
            : "Alamat & titik peta toko belum diatur.";
        }
        if (hasCoordinates && originMapFrame && originMapEmbed) {
          const delta = 0.008;
          const bbox = [longitude - delta, latitude - delta, longitude + delta, latitude + delta].join(",");
          originMapEmbed.src = `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(bbox)}&layer=mapnik&marker=${encodeURIComponent(`${latitude},${longitude}`)}`;
          const mapFallbackLink = document.getElementById("mapFallbackLink");
          const fallbackUrl = config.store_maps_url || `https://www.google.com/maps?q=${encodeURIComponent(`${latitude},${longitude}`)}`;
          if (mapFallbackLink) mapFallbackLink.href = fallbackUrl;
          originMapFrame.hidden = false;
          if (originMap) {
            originMap.href = fallbackUrl;
            originMap.hidden = false;
          }
        } else if (originMap && hasMapsUrl) {
          originMap.href = config.store_maps_url;
          originMap.hidden = false;
        } else if (originCard) {
          if (!hasAddress && !isOwnerViewing) {
            originCard.hidden = true;
          } else {
            originCard.classList.add("is-unconfigured");
            if (isOwnerViewing && originMap && !hasAddress) {
              originMap.href = "/admin?tab=pengaturan";
              originMap.textContent = "Atur alamat & peta toko →";
              originMap.removeAttribute("target");
              originMap.removeAttribute("rel");
              originMap.hidden = false;
            }
          }
        }
        document.getElementById("brandTitle").textContent = config.store_name;
        document.getElementById("footerStoreName").textContent = config.store_name;
        document.getElementById("footerCopyrightName").textContent = config.store_name;
        document.getElementById("footerStoreTagline").textContent = config.store_tagline || "Menu dan pemesanan";
        const footerAddress = document.getElementById("footerStoreAddress");
        if (footerAddress && config.store_address) {
          footerAddress.textContent = config.store_address;
          footerAddress.style.display = "";
        }
        const footerMark = document.getElementById("footerMark");
        footerMark.textContent = [...config.store_name][0] || "R";
        if (config.logo_url) {
          const footerLogo = document.createElement("img");
          footerLogo.src = config.logo_url;
          footerLogo.alt = "";
          footerLogo.className = "footer-logo";
          footerMark.replaceWith(footerLogo);
        }
        const brandMark = document.getElementById("brandMark");
        if (config.logo_url) {
          const logo = document.createElement("img");
          logo.className = "brand-logo";
          logo.src = config.logo_url;
          logo.alt = `Logo ${config.store_name}`;
          brandMark.replaceWith(logo);
          const favicon = document.createElement("link");
          favicon.rel = "icon";
          favicon.href = config.logo_url;
          document.head.append(favicon);
        } else {
          brandMark.textContent = [...config.store_name][0] || "R";
        }
        document.getElementById("brandTagline").textContent = config.store_tagline || "";
        const heading = document.getElementById("heroHeading");
        heading.textContent = config.hero_heading;
        // Themes size the headline from its length so it fills the width.
        heading.style.setProperty("--chars", Math.max(6, [...config.hero_heading].length));
        heading.style.setProperty("--word", Math.max(5, ...config.hero_heading.split(/\s+/).map((w) => [...w].length)));
        renderTicker(config);
        document.getElementById("heroDescription").textContent = String(config.hero_description || "").trim().replace(/\s*\n\s*/g, "\n");
        document.title = `${config.store_name} — Menu & Pesanan`;
        const badges = document.getElementById("heroBadges");
        badges.replaceChildren(...(config.marketing_badges || []).map(text => {
          const item = document.createElement("span");
          item.className = "badge-item";
          item.textContent = text;
          return item;
        }));
        badges.hidden = !(config.marketing_badges || []).length;

        applyStoreStatus(config);
        return config;
      } catch {
        return null;
      }
    }
    loadStoreConfig();
    fetch(`${storeBase}/api/products`).then(r => r.ok ? r.json() : []).then(rows => { products = rows.filter((r) => !(r.available === false || r.available === 0 || r.available === "0" || r.available == null)).map(p => ({ id:p.id, name:p.name, category:p.category_name || p.category, desc:p.desc || "", price:Number(p.price), available:true, tone:p.tone || "green", icon:p.icon || "", imageUrl:p.image_url || "", labels:p.labels || [], groups:p.groups || [], isRecommended:Boolean(p.is_recommended), soldQuantity:Number(p.sold_quantity || 0), isBestSeller:Boolean(p.is_best_seller), bestSellerRank:p.best_seller_rank == null ? null : Number(p.best_seller_rank), viewCount:Number(p.view_count || 0), views7d:Number(p.views_7d || 0), views30d:Number(p.views_30d || 0) })); renderCategories(); renderSpecialFilters(); renderHeroPhotos(); renderCategoryTiles(); renderProducts(); }).catch(() => { products = []; renderCategories(); renderSpecialFilters(); renderHeroPhotos(); renderCategoryTiles(); renderProducts(); });
    const grid = document.getElementById("productGrid");
    if (grid && !products.length) { grid.innerHTML = Array.from({length:8}, () => `<div class="product-skeleton" aria-hidden="true"></div>`).join(""); }
    localStorage.removeItem("racik_cart_v2");
    let cart = JSON.parse(localStorage.getItem(storeKey("racik_cart_v3")) || "[]");
    localStorage.removeItem("racik_orders_v2");
    let profile = JSON.parse(localStorage.getItem(storeKey("racik_prof_v2")) || '{"name":"","phone":"","address":"","srv":"Ambil Sendiri"}');
    let activeCategory = "Semua";
    let searchQuery = "";
    let specialFilter = "all"; // "all" | "recommended" | "best_seller" | "most_viewed"
    let viewPeriod = "7d"; // "7d" | "30d" — only relevant when specialFilter === "most_viewed"
    let sortMode = "featured"; // "featured" | "name_asc" | "price_asc" | "price_desc"
    let service = profile.srv || "Ambil Sendiri";
    let currentCustomItem = null;
    let currentCustomOpts = {};
    let currentCustomQty = 1;
    let editingCartIndex = null;
    let removingCartIndex = null;
    let checkoutInFlight = false;
    const activeLayers = [];
    const layerReturnFocus = new WeakMap();

    function openLayer(layer, focusTarget) {
      if (activeLayers.includes(layer)) return;

      const previousLayer = activeLayers[activeLayers.length - 1];
      if (previousLayer) previousLayer.inert = true;
      else document.querySelector(".shell").inert = true;

      layerReturnFocus.set(layer, document.activeElement);
      layer.inert = false;
      layer.classList.add("active");
      layer.setAttribute("aria-hidden", "false");
      activeLayers.push(layer);
      document.body.classList.add("has-overlay");

      if (layer.id === "cartDrawer") {
        document.getElementById("cartBackdrop").classList.add("active");
      }
      if (layer.id === "historyDrawer") {
        historyBackdrop.classList.add("active");
      }

      requestAnimationFrame(() => {
        const target = focusTarget || layer.querySelector(
          'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        );
        if (target && !target.disabled) target.focus({ preventScroll: true });
      });
    }

    function resetCatalog() {
      activeCategory = "Semua";
      searchQuery = "";
      specialFilter = "all";
      sortMode = "featured";
      document.getElementById("searchInput").value = "";
      const sortControl = document.getElementById("productSort");
      if (sortControl) sortControl.value = sortMode;
      renderCategories();
      renderSpecialFilters();
      renderProducts();
    }

    function renderSpecialFilters() {
      const container = document.getElementById("specialFilters");
      if (!container) return;
      const filters = [
        { value: "recommended", label: "Rekomendasi" },
        { value: "best_seller", label: "Terlaris" },
        ...(products.some((product) => product.views7d > 0) ? [{ value: "most_viewed", label: "Paling Dilihat" }] : []),
      ];
      container.innerHTML = filters
        .map(
          (f) =>
            `<button type="button" class="special-filter-btn ${specialFilter === f.value ? "active" : ""}" data-filter="${esc(f.value)}" aria-pressed="${specialFilter === f.value}">${esc(f.label)}</button>`
        )
        .join("");

      // If "most_viewed" is active, add a period selector (7 hari / 30 hari)
      if (specialFilter === "most_viewed") {
        const periodSelector = document.createElement("div");
        periodSelector.className = "view-period-selector";
        periodSelector.innerHTML = `
          <span class="period-label">Periode:</span>
          <div class="period-toggle" role="group" aria-label="Pilih periode popularitas">
            <button type="button" class="period-btn ${viewPeriod === "7d" ? "active" : ""}" data-period="7d" aria-pressed="${viewPeriod === "7d"}">7 hari</button>
            <button type="button" class="period-btn ${viewPeriod === "30d" ? "active" : ""}" data-period="30d" aria-pressed="${viewPeriod === "30d"}">30 hari</button>
          </div>
        `;
        container.appendChild(periodSelector);
        periodSelector.querySelectorAll(".period-btn").forEach((btn) => {
          btn.addEventListener("click", () => {
            viewPeriod = btn.dataset.period;
            renderSpecialFilters();
            renderProducts();
          });
        });
      }

      container.querySelectorAll("[data-filter]").forEach((b) => {
        b.onclick = () => {
          // Tapping the active filter again clears it.
          specialFilter = specialFilter === b.dataset.filter ? "all" : b.dataset.filter;
          renderSpecialFilters();
          renderProducts();
        };
      });
    }

    function closeLayer(layer) {
      const layerIndex = activeLayers.indexOf(layer);
      layer.classList.remove("active");
      layer.setAttribute("aria-hidden", "true");
      layer.inert = true;
      if (layer.id === "cartDrawer") {
        document.getElementById("cartBackdrop").classList.remove("active");
      }
      if (layer.id === "historyDrawer") {
        document.getElementById("historyBackdrop").classList.remove("active");
      }
      if (layerIndex < 0) return;

      activeLayers.splice(layerIndex, 1);
      const previousLayer = activeLayers[activeLayers.length - 1];
      const returnFocus = layerReturnFocus.get(layer);
      if (previousLayer) {
        previousLayer.inert = false;
      } else {
        document.querySelector(".shell").inert = false;
        document.body.classList.remove("has-overlay");
      }

      requestAnimationFrame(() => {
        if (returnFocus && returnFocus.isConnected && !returnFocus.disabled) {
          returnFocus.focus({ preventScroll: true });
        } else if (previousLayer) {
          previousLayer.querySelector(
            'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
          )?.focus({ preventScroll: true });
        } else {
          document.getElementById("topCartBtn")?.focus({ preventScroll: true });
        }
      });
    }

    function closeActiveLayer() {
      const layer = activeLayers[activeLayers.length - 1];
      if (!layer) return;
      const closeById = {
        cartDrawer: closeCart,
        historyDrawer: closeHistory,
        customModal: closeCustomize,
        clearCartModal: closeClearCart,
        removeCartItemModal: closeRemoveCartItem,
      };
      closeById[layer.id]?.();
    }

    document.addEventListener("keydown", (event) => {
      const layer = activeLayers[activeLayers.length - 1];
      if (!layer) return;

      if (event.key === "Escape") {
        event.preventDefault();
        closeActiveLayer();
        return;
      }

      if (event.key !== "Tab") return;
      const focusable = [...layer.querySelectorAll(
        'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      )].filter((element) => element.getClientRects().length > 0);
      if (!focusable.length) {
        event.preventDefault();
        layer.focus();
        return;
      }

      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && (document.activeElement === first || !layer.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (document.activeElement === last || !layer.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
      }
    });

    const saveAll = () => {
      localStorage.setItem(storeKey("racik_cart_v3"), JSON.stringify(cart));
      localStorage.setItem(storeKey("racik_prof_v2"), JSON.stringify(profile));
    };

    // --- Render Navigation & Menu ---
    function init() {
      renderCategories();
      renderProducts();
      updateCartUI();
      populateProfile();
    }

    function renderCategories() {
      const cats = ["Semua", ...new Set(products.map((p) => p.category))];
      const nav = document.getElementById("categoryNav");
      nav.innerHTML = cats.map((c) => `<button type="button" class="cat-btn ${c === activeCategory ? "active" : ""}" data-cat="${esc(c)}" aria-pressed="${c === activeCategory}">${esc(capitalize(c))}</button>`).join("");
      nav.querySelectorAll("[data-cat]").forEach((b) => {
        b.onclick = () => {
          activeCategory = b.dataset.cat;
          renderCategories();
          renderProducts();
        };
      });
    }

    const capitalize = (s) => { const t = String(s || "Lainnya"); return t.charAt(0).toLocaleUpperCase("id-ID") + t.slice(1); };

    // Recommended products first, then the best sellers.
    function topProducts() {
      return products
        .filter((p) => p.isRecommended || p.isBestSeller)
        .sort((a, b) => b.isRecommended - a.isRecommended || (a.bestSellerRank ?? Infinity) - (b.bestSellerRank ?? Infinity));
    }

    // The hero shows the store's own photos, one per category where possible.
    function renderHeroPhotos() {
      const box = document.getElementById("heroPhotos");
      const pool = [...new Set([...topProducts(), ...products])].filter((p) => p.imageUrl);
      const firstPerCategory = pool.filter((p, i) => pool.findIndex((x) => x.category === p.category) === i);
      const picks = [...new Set([...firstPerCategory, ...pool])].slice(0, 3);
      box.hidden = !picks.length;
      box.dataset.count = picks.length;
      box.closest(".hero").classList.toggle("no-photos", !picks.length);
      box.innerHTML = picks.map((p) => `<button class="hero-photo" type="button" data-id="${esc(p.id)}" aria-label="Lihat ${esc(p.name)}, ${fmt(p.price)}">
        <img src="${esc(p.imageUrl)}" alt=""><span><span class="hero-photo-name">${esc(p.name)}</span><b>${fmt(p.price)}</b></span></button>`).join("");
      box.querySelectorAll("[data-id]").forEach((b) => { b.onclick = () => openCustomize(b.dataset.id); });
    }

    function renderTicker(config) {
      const items = [config.store_tagline, ...(config.marketing_badges || [])].filter(Boolean);
      const ticker = document.getElementById("ticker");
      ticker.hidden = !items.length;
      if (!items.length) return;
      // Fill at least one screen, then double it for a seamless loop.
      const filled = Array.from({ length: Math.ceil(10 / items.length) }, () => items).flat();
      ticker.innerHTML = `<div class="ticker-track">${[...filled, ...filled].map((t) => `<span>${esc(t)}</span>`).join("")}</div>`;
    }

    function renderCategoryTiles() {
      const box = document.getElementById("categoryTiles");
      const tiles = [...new Set(products.map((p) => p.category))].map((category) => {
        const items = products.filter((p) => p.category === category);
        const photos = items.filter((p) => p.imageUrl);
        // The last photo differs from the one the hero usually picks.
        return { category, count: items.length, photo: photos[photos.length - 1]?.imageUrl };
      }).filter((t) => t.photo).slice(0, 4);
      box.hidden = tiles.length < 2;
      box.innerHTML = tiles.map((t) => `<button class="cat-tile" type="button" data-cat="${esc(t.category)}"><span><img src="${esc(t.photo)}" alt="" loading="lazy"></span>${esc(capitalize(t.category))}<small>${t.count} item</small></button>`).join("");
      box.querySelectorAll("[data-cat]").forEach((b) => {
        b.onclick = () => {
          activeCategory = b.dataset.cat;
          renderCategories();
          renderProducts();
          document.getElementById("productGrid").scrollIntoView({ block: "start" });
        };
      });
    }

    function renderProducts() {
      const grid = document.getElementById("productGrid");
      const featuredSection = document.getElementById("featuredSection");
      const featuredGrid = document.getElementById("featuredGrid");
      const query = searchQuery.trim().toLocaleLowerCase("id-ID");
      const hasRefinement = Boolean(query) || activeCategory !== "Semua" || specialFilter !== "all";
      let featured = !hasRefinement && sortMode === "featured"
        ? topProducts().slice(0, 4)
        : [];
      let filtered = products.filter((p) => {
        if (specialFilter === "recommended" && !p.isRecommended) return false;
        if (specialFilter === "best_seller" && !p.isBestSeller) return false;
        if (specialFilter === "most_viewed") {
            const viewKey = viewPeriod === "30d" ? "views30d" : "views7d";
            if (!(p[viewKey] > 0)) return false;
        }
        if (activeCategory !== "Semua" && p.category !== activeCategory) return false;
        if (query && ![p.name, p.desc, p.category].some((value) => String(value || "").toLocaleLowerCase("id-ID").includes(query))) return false;
        return true;
      });

      // Explicit sort always wins; special filters only choose the subset.
      if (sortMode === "name_asc") {
        filtered.sort((a, b) => a.name.localeCompare(b.name, "id"));
      } else if (sortMode === "price_asc") {
        filtered.sort((a, b) => a.price - b.price || a.name.localeCompare(b.name, "id"));
      } else if (sortMode === "price_desc") {
        filtered.sort((a, b) => b.price - a.price || a.name.localeCompare(b.name, "id"));
      } else if (sortMode === "most_viewed" || specialFilter === "most_viewed") {
        const viewKey = viewPeriod === "30d" ? "views30d" : "views7d";
        filtered.sort((a, b) => (b[viewKey] || 0) - (a[viewKey] || 0) || a.name.localeCompare(b.name, "id"));
      } else if (sortMode === "best_seller" || specialFilter === "best_seller") {
        filtered.sort((a, b) => (a.bestSellerRank ?? Infinity) - (b.bestSellerRank ?? Infinity) || a.name.localeCompare(b.name, "id"));
      }

      if (featuredSection && featuredGrid) {
        featuredSection.hidden = featured.length === 0;
        featuredGrid.innerHTML = featured.map((p) => renderProductCard(p)).join("");
      }
      const tools = document.getElementById("catalogTools");
      if (tools) tools.hidden = products.length === 0;

      const count = document.getElementById("catalogCount");
      if (count) count.textContent = `${filtered.length} item`;
      const heading = document.querySelector(".catalog-section-heading");
      if (heading) heading.hidden = products.length === 0;

      if (!filtered.length) {
        const isOwnerViewing = Boolean(document.querySelector(".admin-bar"));
        if (!products.length) {
          grid.innerHTML = `<div class="catalog-empty" role="status">
      <div class="catalog-empty-mark" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1-5h16l1 5"/><path d="M5 9v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9"/><path d="M9 21V13h6v8"/></svg></div>
      <b>${isOwnerViewing ? "Tokomu Siap Diisi Produk" : "Katalog Sedang Disiapkan"}</b>
      <p>${isOwnerViewing ? "Tambahkan produk atau menu pertama beserta foto dan harga agar pelanggan bisa langsung memesan lewat WhatsApp." : "Pemilik toko sedang menyiapkan daftar produk terbaiknya. Cek lagi sebentar lagi ya!"}</p>
      ${isOwnerViewing ? '<div class="catalog-empty-actions"><a class="hero-action-primary" href="/admin?tab=menu">＋ Tambah Produk Pertama</a><a class="btn-sec-action" href="/admin?tab=pengaturan">Atur Profil &amp; Lokasi</a></div>' : ""}
    </div>`;
        } else {
          grid.innerHTML = `<div class="catalog-empty" role="status">
      <div class="catalog-empty-mark" aria-hidden="true">⌕</div>
      <b>Produk Tidak Ditemukan</b>
      <p>Coba kata kunci lain atau reset pencarian dan kategori.</p>
      <button class="btn-sec-action" type="button" onclick="resetCatalog()">Tampilkan Semua Produk</button>
    </div>`;
        }
        return;
      }

      const categories = [...new Set(filtered.map((p) => p.category))];
      const grouped = !hasRefinement && sortMode === "featured" && categories.length > 1;
      grid.innerHTML = grouped
        ? categories.map((c) => `<h3 class="cat-heading">${esc(capitalize(c))}</h3>` + filtered.filter((p) => p.category === c).map(renderProductCard).join("")).join("")
        : filtered.map(renderProductCard).join("");
    }

    function renderProductCard(p) {
          const inCartQty = cart.filter((c) => c.id === p.id).reduce((s, x) => s + x.qty, 0);
          const badges = [];
          if ((p.labels || [])[0]) badges.push(`<span class="product-badge">${esc(p.labels[0])}</span>`);
          if (p.isBestSeller && p.bestSellerRank != null && p.bestSellerRank <= 3) badges.push(`<span class="product-badge product-badge--bestseller">Terlaris #${p.bestSellerRank}</span>`);
          const badgeHtml = badges.length ? `<div class="product-badges">${badges.join("")}</div>` : "";
          const isAvailable = p.available !== false;
      return `<article class="product ${isAvailable ? "" : "product-unavailable"}">
      <div class="prod-media">
      <div class="prod-art ${p.imageUrl ? "has-photo" : ""} ${isAvailable ? "clickable" : ""}" role="button" aria-label="${esc(p.name)}" tabindex="0" onclick="openCustomize('${esc(p.id)}')" onkeydown="(event.key==='Enter'||event.key===' ')&&openCustomize('${esc(p.id)}')">
        ${p.imageUrl ? `<img class="prod-photo" src="${esc(p.imageUrl)}" alt="${esc(p.name)}" loading="lazy">` : ""}
        ${p.imageUrl ? "" : `<span class="prod-initial" aria-hidden="true">${esc(p.icon || [...p.name][0])}</span>`}
        ${badgeHtml}
      </div>
          <div class="card-actions">
            ${isAvailable
              ? `
              ${inCartQty > 0
                ? `
                <div class="card-stepper">
                  <button type="button" aria-label="Kurangi ${esc(p.name)}" onclick="decrementProduct('${esc(p.id)}')">−</button>
                  <span aria-label="Jumlah dalam keranjang ${inCartQty}">${inCartQty}</span>
                  <button type="button" aria-label="Tambah ${esc(p.name)}" onclick="quickAddProduct('${esc(p.id)}')">+</button>
                </div>
              `
                : `
                <button class="btn-add" type="button" onclick="quickAddProduct('${esc(p.id)}')" aria-label="Tambah ${esc(p.name)} ke pesanan">
                  <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M10 3v14M3 10h14" /></svg>
                </button>
              `
              }
            `
              : `
              <span class="btn-disabled-hint" aria-hidden="true">Stok Habis</span>
            `
            }
          </div>
      </div>
      <div class="prod-body">
        <div>
          <h3 class="prod-title">
            <button class="prod-title-button" type="button" onclick="openCustomize('${esc(p.id)}')" aria-label="Lihat pilihan ${esc(p.name)}">${esc(p.name)}</button>
          </h3>
          <p class="desc">${esc(p.desc)}</p>
        </div>
        <div class="prod-foot">
          <span class="price">${fmt(p.price)}</span>
          ${isAvailable && (p.groups || []).some((g) => g.options.length > 1) ? `<button class="btn-opt" type="button" onclick="openCustomize('${esc(p.id)}')" aria-label="Atur pilihan ${esc(p.name)}">Atur</button>` : ""}
        </div>
      </div>
    </article>`;
    }

    // --- Cart Logic & Steppers ---
    function quickAddProduct(id) {
      const p = products.find((x) => x.id === id);
      if (!p || !p.available) return;

      const defaultOpts = (p.groups || []).map((g) => g.options[0].label);
      const key = p.id + "|" + defaultOpts.join("|");
      const found = cart.find((x) => x.id === p.id && (x.options || []).join("|") === defaultOpts.join("|") && !x.note);
      if (found) {
        found.qty++;
      } else {
        cart.unshift({ key: key + "|", id: p.id, name: p.name, price: p.price, qty: 1, options: defaultOpts, note: "" });
      }
      saveAll();
      updateCartUI();
      renderProducts();
      toast(`${p.name} ditambahkan ke pesanan.`);
    }

    function decrementProduct(id) {
      const idx = cart.findIndex((x) => x.id === id);
      if (idx >= 0) {
        cart[idx].qty--;
        if (cart[idx].qty < 1) cart.splice(idx, 1);
        saveAll();
        updateCartUI();
        renderProducts();
      }
    }

    // --- Delivery Quote Functions ---
    async function fetchDeliveryQuote(address) {
      if (!address.trim()) return null;
      
      try {
        const response = await fetch(`${storeBase}/api/delivery-quote`, {
          method: "POST",
          headers: { 
            "Content-Type": "application/json",
            "Accept": "application/json"
          },
          body: JSON.stringify({ address: address.trim() }),
        });
        
        if (!response.ok) {
          const error = await response.json();
          console.warn("Delivery quote failed:", error.message);
          return null;
        }
        
        const quote = await response.json();
        return quote;
      } catch (error) {
        console.warn("Delivery quote error:", error);
        return null;
      }
    }

    function formatDeliveryBreakdown(quote) {
      if (!quote) return "";
      
      const distanceKm = quote.distance_km;
      const fee = quote.fee;
      const baseFee = quote.base_fee;
      const includedKm = quote.included_km;
      const feePerKm = quote.fee_per_km;
      const billableKm = quote.billable_km;
      const isEstimate = quote.is_estimate;
      const isBaseFee = quote.is_base_fee;
      
      if (isBaseFee || distanceKm === null) {
        return `Ongkir estimasi: ${fmt(baseFee)}`;
      }
      
      // Format: "Jarak ~5.2 km • Ongkir: Rp 5.000 (Rp 3.000 + 2.2km × Rp 1.000)"
      let breakdown = `Jarak ~${distanceKm} km • Ongkir: ${fmt(fee)}`;
      
      if (includedKm > 0 || feePerKm > 0) {
        const additionalKm = billableKm > 0 ? billableKm : Math.max(0, distanceKm - includedKm);
        if (additionalKm > 0 && feePerKm > 0) {
          breakdown += ` (${fmt(baseFee)} + ${additionalKm}km × ${fmt(feePerKm)})`;
        } else if (distanceKm <= includedKm) {
          breakdown += ` (termasuk ${includedKm} km pertama)`;
        }
      }
      
      if (isEstimate) {
        breakdown += " • Estimasi";
      }
      
      return breakdown;
    }

    function updateDeliveryBreakdownDisplay(quote) {
      const deliveryRow = document.getElementById("deliveryRow");
      const deliveryDistanceLabel = document.getElementById("deliveryDistanceLabel");
      const deliveryFeeTotal = document.getElementById("deliveryFeeTotal");
      const deliveryBreakdown = document.getElementById("deliveryBreakdown");
      const deliveryBreakdownText = document.getElementById("deliveryBreakdownText");
      const deliveryEstimateNote = document.getElementById("deliveryEstimateNote");
      
      if (!quote) {
        deliveryDistanceLabel.textContent = "";
        deliveryFeeTotal.textContent = fmt(deliveryFeeConfigured);
        deliveryBreakdown.style.display = "none";
        return;
      }
      
      // Update distance label
      if (quote.distance_km !== null) {
        deliveryDistanceLabel.textContent = `(~${quote.distance_km} km)`;
      } else {
        deliveryDistanceLabel.textContent = "";
      }
      
      // Update fee total
      deliveryFeeTotal.textContent = fmt(quote.fee);
      
      // Update breakdown
      const breakdownText = formatDeliveryBreakdown(quote);
      if (breakdownText) {
        deliveryBreakdownText.textContent = breakdownText;
        deliveryBreakdown.style.display = "block";
      } else {
        deliveryBreakdown.style.display = "none";
      }
      
      // Show estimate note
      if (quote.is_estimate) {
        deliveryEstimateNote.textContent = "(Estimasi)";
      } else {
        deliveryEstimateNote.textContent = "";
      }
    }

    function updateCartUI() {
      const count = cart.reduce((s, x) => s + x.qty, 0);
      const subtotal = cart.reduce((s, x) => s + x.price * x.qty, 0);
      // Use quoted fee if available, otherwise fall back to configured fee
      const deliveryFee = service === "Antar" ? (currentDeliveryQuote?.fee ?? deliveryFeeConfigured) : 0;
      const grandTotal = subtotal + deliveryFee;

      // Top header button
      const topCount = document.getElementById("topCartCount");
      if (count > 0) {
        topCount.textContent = count;
        topCount.style.display = "inline";
      } else {
        topCount.style.display = "none";
      }

      // Floating bottom bar
      const floatBar = document.getElementById("floatingCart");
      if (count > 0 && document.getElementById("viewPublic").style.display !== "none") {
        floatBar.style.display = "flex";
        document.getElementById("floatBadge").textContent = count;
        document.getElementById("floatSub").textContent = `${count} menu`;
        document.getElementById("floatTotal").textContent = fmt(grandTotal);
      } else {
        floatBar.style.display = "none";
      }

      // Drawer totals
      document.getElementById("cartDrawerSubtitle").textContent = `${count} menu di pesanan`;
      document.getElementById("cartSubtotal").textContent = fmt(subtotal);
      document.getElementById("cartGrandTotal").textContent = fmt(grandTotal);
      document.getElementById("btnCheckoutTotal").textContent = fmt(grandTotal);
      document.getElementById("deliveryRow").style.display = service === "Antar" ? "flex" : "none";
      
      // Update delivery breakdown display
      updateDeliveryBreakdownDisplay(service === "Antar" ? currentDeliveryQuote : null);
      
      const checkoutButton = document.getElementById("btnCheckoutWA");
      checkoutButton.disabled = checkoutInFlight || count === 0 || !storeIsOpen;
      const checkoutHint = document.getElementById("checkoutHint");
      if (checkoutHint) {
        checkoutHint.textContent = !storeIsOpen ? (storeStatusMessage || "Toko sedang tutup.") : defaultCheckoutHint;
      }
      document.getElementById("btnCheckoutTotal").textContent = fmt(grandTotal);
      document.getElementById("btnCopyOrder").disabled = count === 0;
      document.getElementById("btnClearCart").disabled = count === 0;

      // Items list in drawer
      const listEl = document.getElementById("cartItemsList");
      if (!cart.length) {
        listEl.innerHTML = `<div style="text-align:center;padding:30px 10px;color:var(--muted)">
      <b>Keranjang Masih Kosong</b>
      <p style="font-size:15px;margin-top:4px">Pilih menu favoritmu untuk mulai memesan.</p>
      <button class="btn-sec-action" type="button" onclick="closeCart(); document.getElementById('productGrid').scrollIntoView({behavior:'smooth',block:'start'})" style="margin:12px auto 0">Jelajahi Menu</button>
    </div>`;
      } else {
        listEl.innerHTML = cart
          .map(
            (item, idx) => `
      ${(() => { const product = products.find((p) => p.id === item.id); return `<div class="cart-line${product?.imageUrl ? " has-image" : ""}">${product?.imageUrl ? `<img class="cart-line-image" src="${esc(product.imageUrl)}" alt="${esc(item.name)}">` : ""}`; })()}
        <div>
          <div class="cart-line-title">${esc(item.name)}</div>
          <div class="cart-line-opts">${esc(item.options.join(" · "))}</div>
          ${item.note ? `<div class="cart-line-note">Catatan: "${esc(item.note)}"</div>` : ""}
          <div class="cart-line-actions">
            <div class="cart-stepper-row">
              <button class="btn-sm-step" aria-label="Kurangi ${esc(item.name)}" onclick="changeQty(${idx}, -1)">−</button>
              <span style="font-weight:700;font-size:15px;width:24px;text-align:center" aria-label="Jumlah ${item.qty}">${item.qty}</span>
              <button class="btn-sm-step" aria-label="Tambah ${esc(item.name)}" onclick="changeQty(${idx}, 1)">+</button>
            </div>
            <button class="btn-edit-line" type="button" onclick="editCartItem(${idx})">Ubah pilihan</button>
            <button class="btn-remove" type="button" onclick="removeCartItem(${idx})">Hapus</button>
          </div>
        </div>
        <div style="font-weight:700;font-size:15px;font-variant-numeric:tabular-nums">${fmt(item.price * item.qty)}</div>
      </div>
    `,
          )
          .join("");
      }
    }

    function editCartItem(index) {
      const item = cart[index];
      if (!item) return;
      openCustomize(item.id, index);
    }

    function changeQty(index, delta) {
      cart[index].qty += delta;
      if (cart[index].qty < 1) cart.splice(index, 1);
      saveAll();
      updateCartUI();
      renderProducts();
    }

    function removeCartItem(index) {
      const item = cart[index];
      if (!item) return;
      removingCartIndex = index;
      document.getElementById("removeCartItemText").textContent = `Hapus “${item.name}” dari keranjang?`;
      openLayer(document.getElementById("removeCartItemModal"), document.getElementById("btnCancelRemoveCartItem"));
    }

    function closeRemoveCartItem() {
      closeLayer(document.getElementById("removeCartItemModal"));
      removingCartIndex = null;
    }

    function confirmRemoveCartItem() {
      if (removingCartIndex == null || !cart[removingCartIndex]) return;
      const [item] = cart.splice(removingCartIndex, 1);
      saveAll();
      updateCartUI();
      renderProducts();
      closeRemoveCartItem();
      toast(`${item.name} dihapus dari pesanan.`);
    }

    document.getElementById("btnCloseRemoveCartItem").onclick = closeRemoveCartItem;
    document.getElementById("btnCancelRemoveCartItem").onclick = closeRemoveCartItem;
    document.getElementById("btnConfirmRemoveCartItem").onclick = confirmRemoveCartItem;
    document.getElementById("removeCartItemModal").onclick = (event) => {
      if (event.target.id === "removeCartItemModal") closeRemoveCartItem();
    };

    // --- Customization Modal ---
    function openCustomize(id, cartIndex = null) {
      const p = products.find((x) => x.id === id);
      if (!p) return;
      if (!p._viewTracked) {
        p._viewTracked = true;
        // Generate or retrieve session ID for view deduplication
        let sessionId = localStorage.getItem('catalog_session_id');
        if (!sessionId) {
          sessionId = crypto.randomUUID();
          localStorage.setItem('catalog_session_id', sessionId);
        }
        fetch(`${storeBase}/api/products/view`, {
          method: 'POST',
          headers: { 
            'Content-Type': 'application/json', 
            'Accept': 'application/json',
            'X-Session-ID': sessionId
          },
          body: JSON.stringify({ product_id: p.id }),
          keepalive: true,
        }).catch(() => {});
        p.viewCount = (p.viewCount || 0) + 1;
        p.views7d = (p.views7d || 0) + 1;
        p.views30d = (p.views30d || 0) + 1;
        renderSpecialFilters();
      }

      currentCustomItem = p;
      if (specialFilter === "most_viewed") renderProducts();
      editingCartIndex = cartIndex;
      const editingItem = cartIndex == null ? null : cart[cartIndex];
      currentCustomQty = editingItem ? editingItem.qty : 1;
      currentCustomOpts = {};
      (p.groups || []).forEach((g) => {
        const savedOption = (editingItem?.options || []).find((label) => g.options.some((option) => option.label === label));
        currentCustomOpts[g.name] = savedOption || g.options[0].label;
      });

      document.getElementById("modalDrinkTitle").textContent = p.name;
      document.getElementById("modalDrinkDesc").textContent = p.desc;
      const modalImage = document.getElementById("modalDrinkImage");
      if (modalImage) {
        modalImage.replaceChildren();
        if (p.imageUrl) {
          const image = document.createElement("img");
          image.src = p.imageUrl;
          image.alt = p.name;
          modalImage.append(image);
          modalImage.hidden = false;
        } else {
          modalImage.hidden = true;
        }
      }
      document.getElementById("modalQtyVal").textContent = currentCustomQty;
      document.getElementById("customItemNote").value = editingItem?.note || "";

      const btnConfirm = document.getElementById("btnConfirmCustom");
      const btnConfirmText = btnConfirm.querySelector("span:first-child");
      const modalTotalPrice = document.getElementById("modalTotalPrice");
      const modalQtyMinus = document.getElementById("modalQtyMinus");
      const modalQtyPlus = document.getElementById("modalQtyPlus");
      const customItemNote = document.getElementById("customItemNote");

      // Handle unavailable products
      const isAvailable = currentCustomItem.available !== false;
      if (!isAvailable) {
        btnConfirm.disabled = true;
        btnConfirm.classList.add("btn-disabled");
        modalQtyMinus.disabled = true;
        modalQtyPlus.disabled = true;
        customItemNote.disabled = true;
        // Show "Habis" badge in modal
        const existingBadge = btnConfirm.querySelector(".habis-badge");
        if (!existingBadge) {
          const badge = document.createElement("span");
          badge.className = "habis-badge";
          badge.textContent = " Habis";
          badge.style.cssText = "background: var(--rose); color: white; padding: 2px 8px; border-radius: 99px; font-size: 11px; font-weight: 600; margin-left: 8px;";
          btnConfirmText.appendChild(badge);
        }
      } else {
        btnConfirm.disabled = false;
        btnConfirm.classList.remove("btn-disabled");
        modalQtyMinus.disabled = false;
        modalQtyPlus.disabled = false;
        customItemNote.disabled = false;
        // Remove "Habis" badge if exists
        const existingBadge = btnConfirm.querySelector(".habis-badge");
        if (existingBadge) existingBadge.remove();
      }

      // Update button text with total price
      recalcModalPrice();
      if (editingItem) {
        btnConfirmText.textContent = "Simpan Perubahan";
      } else {
        btnConfirmText.textContent = "Tambah";
      }

      renderModalOptions();

      openLayer(document.getElementById("customModal"), document.getElementById("btnCloseModal"));
    }

    function renderModalOptions() {
      const body = document.getElementById("modalOptionsBody");
      body.innerHTML = (currentCustomItem.groups || [])
        .map(
          (g) => `
    <div class="modal-group">
      <div class="group-title">
        <span>${esc(g.name)}</span>
        <span class="group-req">Wajib</span>
      </div>
      <div class="group-options">
        <div class="group-option-list" role="group" aria-label="${esc(g.name)}">
        ${g.options
              .map(
                (opt) => `
          <button type="button" class="btn-opt-card ${currentCustomOpts[g.name] === opt.label ? "selected" : ""}" aria-pressed="${currentCustomOpts[g.name] === opt.label}" onclick="pickCustomOpt('${esc(g.name)}','${esc(opt.label)}')">
            <span>${esc(opt.label)}</span>
            ${opt.price > 0 ? `<small>+${fmt(opt.price)}</small>` : ""}
          </button>
        `,
              )
              .join("")}
        </div>
      </div>
    </div>
  `,
        )
        .join("");
    }

    function pickCustomOpt(group, label) {
      currentCustomOpts[group] = label;
      renderModalOptions();
      recalcModalPrice();
    }

    function recalcModalPrice() {
      if (!currentCustomItem) return;
      let unit = currentCustomItem.price;
      (currentCustomItem.groups || []).forEach((g) => {
        const sel = currentCustomOpts[g.name];
        const found = g.options.find((o) => o.label === sel);
        if (found) unit += found.price;
      });
      const total = unit * currentCustomQty;
      const totalFormatted = fmt(total);
      document.getElementById("modalTotalPrice").textContent = totalFormatted;
    }

    document.getElementById("modalQtyMinus").onclick = () => {
      if (currentCustomQty > 1) {
        currentCustomQty--;
        document.getElementById("modalQtyVal").textContent = currentCustomQty;
        recalcModalPrice();
      }
    };
    document.getElementById("modalQtyPlus").onclick = () => {
      currentCustomQty++;
      document.getElementById("modalQtyVal").textContent = currentCustomQty;
      recalcModalPrice();
    };

    document.getElementById("btnConfirmCustom").onclick = () => {
      if (!currentCustomItem) return;
      let unit = currentCustomItem.price;
      const optLabels = [];
      const itemNote = document.getElementById("customItemNote").value.trim();
      (currentCustomItem.groups || []).forEach((g) => {
        const sel = currentCustomOpts[g.name];
        optLabels.push(sel);
        const found = g.options.find((o) => o.label === sel);
        if (found) unit += found.price;
      });

      const key = currentCustomItem.id + "|" + optLabels.join("|") + "|" + itemNote;
      if (editingCartIndex != null && cart[editingCartIndex]) {
        cart[editingCartIndex] = {
          ...cart[editingCartIndex],
          key,
          id: currentCustomItem.id,
          name: currentCustomItem.name,
          price: unit,
          qty: currentCustomQty,
          options: optLabels,
          note: itemNote,
        };
      } else {
        const found = cart.find((x) =>
          x.id === currentCustomItem.id &&
          (x.options || []).join("|") === optLabels.join("|") &&
          (x.note || "") === itemNote,
        );
        if (found) {
          found.qty += currentCustomQty;
        } else {
          cart.unshift({
            key,
            id: currentCustomItem.id,
            name: currentCustomItem.name,
            price: unit,
            qty: currentCustomQty,
            options: optLabels,
            note: itemNote,
          });
        }
      }

      const itemName = currentCustomItem.name;
      const wasEditing = editingCartIndex != null;
      saveAll();
      updateCartUI();
      renderProducts();
      closeCustomize();
      toast(wasEditing ? `${itemName} berhasil diperbarui.` : `${itemName} ditambahkan ke pesanan.`);
    };

    function closeCustomize() {
      const m = document.getElementById("customModal");
      closeLayer(m);
      editingCartIndex = null;
    }

    document.getElementById("btnCloseModal").onclick = closeCustomize;
    document.getElementById("customModal").onclick = (e) => {
      if (e.target.id === "customModal") closeCustomize();
    };

    // --- Drawer Toggles ---
    function openCart() {
      openLayer(document.getElementById("cartDrawer"), document.getElementById("btnCloseCart"));
    }
    function closeCart() {
      closeLayer(document.getElementById("cartDrawer"));
    }
    document.getElementById("topCartBtn").onclick = openCart;
    document.getElementById("floatingCart").onclick = openCart;
    document.getElementById("btnCloseCart").onclick = closeCart;
    document.getElementById("cartBackdrop").onclick = closeCart;

    // --- Order History Drawer (only rendered when phone lookup is enabled) ---
    if (document.getElementById("historyDrawer")) {
    const historyDrawer = document.getElementById("historyDrawer");
    const historyBackdrop = document.getElementById("historyBackdrop");
    const btnCloseHistory = document.getElementById("btnCloseHistory");
    const historyPhone = document.getElementById("historyPhone");
    const historyOtp = document.getElementById("historyOtp");
    const otpField = document.getElementById("otpField");
    const btnFindHistory = document.getElementById("btnFindHistory");
    const btnRequestOtp = document.getElementById("btnRequestOtp");
    const historyRefresh = document.getElementById("historyRefresh");
    const historyList = document.getElementById("historyList");
    const historyHint = document.getElementById("historyHint");
    let lastHistoryPhone = "";
    let otpRequested = false;

    function openHistory() {
      openLayer(historyDrawer, historyPhone);
      resetOtpFlow();
      if (profile.phone) {
        historyPhone.value = profile.phone;
        // Don't auto-search, wait for user to request OTP
        historyHint.textContent = "Klik 'Kirim Kode OTP' untuk menerima kode verifikasi.";
      } else {
        historyHint.textContent = "Masukkan nomor WhatsApp kamu untuk melihat pesanan.";
      }
    }

    function closeHistory() {
      closeLayer(historyDrawer);
    }

    function resetOtpFlow() {
      otpRequested = false;
      otpField.style.display = 'none';
      historyOtp.value = '';
      btnRequestOtp.style.display = 'inline-flex';
      btnFindHistory.style.display = 'none';
      historyRefresh.style.display = 'none';
    }

    function showOtpField() {
      otpRequested = true;
      otpField.style.display = 'block';
      btnRequestOtp.style.display = 'none';
      btnFindHistory.style.display = 'inline-flex';
      historyRefresh.style.display = 'inline-flex';
      historyOtp.focus();
    }

    btnCloseHistory.onclick = closeHistory;
    historyBackdrop.onclick = closeHistory;
    document.getElementById("navOrderHistory").onclick = (event) => {
        event.preventDefault();
        openHistory();
    };
    document.getElementById("footerOrderHistory").onclick = openHistory;

    btnRequestOtp.onclick = requestOtp;
    btnFindHistory.onclick = findHistory;
    historyRefresh.onclick = () => {
      if (!lastHistoryPhone) {
        historyHint.textContent = "Cari pesanan terlebih dahulu.";
        return;
      }
      resetOtpFlow();
      historyPhone.value = lastHistoryPhone;
      historyHint.textContent = "Klik 'Kirim Kode OTP' untuk menerima kode verifikasi.";
    };
    historyPhone.addEventListener("input", () => { 
      historyHint.textContent = "";
      if (otpRequested) resetOtpFlow();
    });
    historyOtp.addEventListener("input", () => { historyHint.textContent = ""; });

    async function requestOtp() {
      const phone = normalizeIndonesianPhone(historyPhone.value.trim());

      if (!phone) {
        historyHint.textContent = "Masukkan nomor WhatsApp Indonesia yang valid, contoh 0812 3456 7890.";
        historyPhone.focus();
        return;
      }

      lastHistoryPhone = phone;
      historyHint.textContent = "Mengirim kode OTP...";
      btnRequestOtp.disabled = true;

      try {
        const response = await fetch(`${storeBase}/api/orders/lookup/otp`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "Accept": "application/json" },
          body: JSON.stringify({ phone }),
        });

        const data = await response.json();

        if (!response.ok) {
          throw new Error(data.message || "Gagal mengirim kode OTP.");
        }

        // In development, OTP code is returned for testing
        if (data.otp_code) {
          historyHint.textContent = `Kode OTP (dev): ${data.otp_code}. Masukkan di kolom di bawah.`;
        } else {
          historyHint.textContent = "Kode OTP telah dikirim ke WhatsApp Anda. Masukkan kode di kolom di bawah.";
        }
        
        showOtpField();
      } catch (error) {
        historyHint.textContent = error.message || "Gagal mengirim kode OTP. Coba lagi.";
      } finally {
        btnRequestOtp.disabled = false;
      }
    }

    async function findHistory() {
      const phone = normalizeIndonesianPhone(historyPhone.value.trim());
      const otpCode = historyOtp.value.trim();

      if (!phone) {
        historyHint.textContent = "Masukkan nomor WhatsApp Indonesia yang valid, contoh 0812 3456 7890.";
        historyPhone.focus();
        return;
      }

      if (!otpRequested) {
        historyHint.textContent = "Klik 'Kirim Kode OTP' terlebih dahulu.";
        return;
      }

      if (!otpCode || otpCode.length !== 6) {
        historyHint.textContent = "Masukkan kode OTP 6 digit.";
        historyOtp.focus();
        return;
      }

      lastHistoryPhone = phone;
      historyHint.textContent = "Mencari pesanan...";
      historyList.innerHTML = "";
      btnFindHistory.disabled = true;

      try {
        const response = await fetch(`${storeBase}/api/orders/lookup`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "Accept": "application/json" },
          body: JSON.stringify({ phone, otp_code: otpCode }),
        });

        const data = await response.json();

        if (!response.ok) {
          throw new Error(data.message || "Gagal mencari pesanan.");
        }

        renderHistory(data.orders || []);
      } catch (error) {
        historyHint.textContent = error.message || "Gagal mencari pesanan. Coba lagi.";
      } finally {
        btnFindHistory.disabled = false;
      }
    }

    function renderHistory(orders) {
      const processing = orders.filter((o) => o.status === "pending" || o.status === "processing");
      const history = orders.filter((o) => o.status === "completed" || o.status === "cancelled");

      historyHint.textContent = "";

      if (!orders.length) {
        historyList.innerHTML = `<p class="history-empty">Belum ada pesanan untuk nomor ini.</p>`;
        return;
      }

      const groups = [];

      if (processing.length) {
        groups.push({ title: "Sedang diproses", items: processing });
      }

      if (history.length) {
        groups.push({ title: "Riwayat", items: history });
      }

      historyList.innerHTML = groups.map((group) => `
        <div class="history-group">
          <h3 class="history-group-title">${esc(group.title)}</h3>
          ${group.items.map(renderOrderCard).join("")}
        </div>
      `).join("");
    }

    function renderOrderCard(order) {
      // The phone lookup response deliberately carries no line items and no
      // tracking token (privacy), so the card only shows what it may show and
      // points the customer at the WhatsApp link for the full detail.
      return `
        <div class="history-card">
          <div class="history-card-head">
            <span class="history-code">#${esc(order.code)}</span>
            <span class="history-time">${esc(formatTime(order.created_at))}</span>
          </div>
          <div class="history-card-body">
            <div class="history-card-row">
              <span class="history-service">${esc(order.service)}</span>
              <span class="history-badge history-badge-${esc(order.status)}">${esc(order.status_label)}</span>
            </div>
            <div class="history-total">Total: ${fmt(order.total)}</div>
            <p class="history-hint">Rincian menu dan pelacakan tersedia di tautan yang dikirim melalui WhatsApp.</p>
            <a class="history-detail-toggle" href="${storeBase}/track">Lacak pakai tautan WhatsApp</a>
          </div>
        </div>
      `;
    }

    function formatTime(value) {
      if (!value) return "";
      const d = new Date(String(value).replace(" ", "T"));
      if (isNaN(d.getTime())) return String(value);
      return d.toLocaleString("id-ID", { dateStyle: "short", timeStyle: "short" });
    }
    }

    // --- Service Switcher (Ambil Sendiri / Antar) ---
    document.getElementById("srvPickup").onclick = () => setService("Ambil Sendiri");
    document.getElementById("srvDelivery").onclick = () => setService("Antar");
    function setService(srv) {
      service = srv;
      profile.srv = srv;
      document.getElementById("srvPickup").classList.toggle("active", srv === "Ambil Sendiri");
      document.getElementById("srvDelivery").classList.toggle("active", srv === "Antar");
      document.getElementById("srvPickup").setAttribute("aria-pressed", String(srv === "Ambil Sendiri"));
      document.getElementById("srvDelivery").setAttribute("aria-pressed", String(srv === "Antar"));
      document.getElementById("fieldAddress").style.display = srv === "Antar" ? "block" : "none";
      saveAll();
      updateCartUI();
    }

    function normalizeIndonesianPhone(value) {
      let digits = value.replace(/\D/g, "");
      if (digits.startsWith("62")) digits = "0" + digits.slice(2);
      else if (digits.startsWith("8")) digits = "0" + digits;
      return /^08\d{8,11}$/.test(digits) ? digits : null;
    }

    function showCheckoutFeedback(message) {
      document.getElementById("checkoutFeedback").textContent = message;
    }

    function clearPhoneError() {
      document.getElementById("fieldPhone").classList.remove("has-error");
      document.getElementById("phoneError").textContent = "";
      document.getElementById("inputPhone").removeAttribute("aria-invalid");
    }

    function clearNameError() {
      document.getElementById("fieldName").classList.remove("has-error");
      const el = document.getElementById("nameError");
      if (el) el.textContent = "";
      const input = document.getElementById("inputName");
      if (input) input.removeAttribute("aria-invalid");
    }

    function clearAddressError() {
      document.getElementById("fieldAddress").classList.remove("has-error");
      const el = document.getElementById("addressError");
      if (el) el.textContent = "";
    }

    document.getElementById("inputPhone").addEventListener("input", () => {
      clearPhoneError();
      showCheckoutFeedback("");
    });

    document.getElementById("inputName").addEventListener("input", () => {
      clearNameError();
      showCheckoutFeedback("");
    });

    document.getElementById("inputAddress").addEventListener("input", () => {
      clearAddressError();
      
      // Debounce delivery quote API call
      clearTimeout(deliveryQuoteTimeout);
      deliveryQuoteTimeout = setTimeout(async () => {
        const address = document.getElementById("inputAddress").value.trim();
        if (service === "Antar" && address) {
          const quote = await fetchDeliveryQuote(address);
          currentDeliveryQuote = quote;
          updateDeliveryBreakdownDisplay(quote);
          // Recalculate total with new delivery fee
          const subtotal = cart.reduce((s, x) => s + x.price * x.qty, 0);
          const deliveryFee = quote?.fee ?? deliveryFeeConfigured;
          const grandTotal = subtotal + deliveryFee;
          document.getElementById("cartGrandTotal").textContent = fmt(grandTotal);
          document.getElementById("btnCheckoutTotal").textContent = fmt(grandTotal);
          document.getElementById("floatTotal").textContent = fmt(grandTotal);
        } else {
          currentDeliveryQuote = null;
          updateDeliveryBreakdownDisplay(null);
        }
      }, 800); // 800ms debounce
      
      updateCartUI();
    });

    function populateProfile() {
      if (profile.name) document.getElementById("inputName").value = profile.name;
      if (profile.phone) document.getElementById("inputPhone").value = profile.phone;
      if (profile.address) document.getElementById("inputAddress").value = profile.address;
      setService(profile.srv || "Ambil Sendiri");
    }

    // --- Checkout to WhatsApp ---
    function createCheckoutToken(signature) {
      const storageKey = storeKey("racik_checkout_token");
      try {
        const stored = JSON.parse(localStorage.getItem(storageKey) || "null");
        if (stored && stored.signature === signature && stored.token) return stored.token;
      } catch {}

      const token = (globalThis.crypto?.randomUUID?.()) || `co-${Date.now()}-${Math.random().toString(36).slice(2)}`;
      try { localStorage.setItem(storageKey, JSON.stringify({ token, signature })); } catch {}
      return token;
    }

    function clearCheckoutToken() {
      try { localStorage.removeItem(storeKey("racik_checkout_token")); } catch {}
    }

    document.getElementById("btnCheckoutWA").onclick = async () => {
      if (checkoutInFlight) return;

      if (!storeIsOpen) {
        showCheckoutFeedback(storeStatusMessage || "Toko sedang tutup. Coba lagi saat jam buka.");
        return;
      }

      if (!cart.length) {
        toast("Keranjang masih kosong!");
        return;
      }
      const name = document.getElementById("inputName").value.trim();
      const phone = document.getElementById("inputPhone").value.trim();
      const addr = document.getElementById("inputAddress").value.trim();
      const note = document.getElementById("inputNote").value.trim();

      if (!name) {
        showCheckoutFeedback("Isi nama pemesan terlebih dahulu.");
        document.getElementById("fieldName").classList.add("has-error");
        const nameErr = document.getElementById("nameError");
        if (nameErr) nameErr.textContent = "Nama pemesan wajib diisi.";
        document.getElementById("inputName").setAttribute("aria-invalid", "true");
        document.getElementById("inputName").focus();
        return;
      }

      const normalizedPhone = normalizeIndonesianPhone(phone);
      if (!normalizedPhone) {
        document.getElementById("fieldPhone").classList.add("has-error");
        document.getElementById("phoneError").textContent = "Masukkan nomor WhatsApp Indonesia yang valid, contoh 0812 3456 7890.";
        document.getElementById("inputPhone").setAttribute("aria-invalid", "true");
        showCheckoutFeedback("");
        document.getElementById("inputPhone").focus();
        return;
      }

      if (service === "Antar" && !addr) {
        showCheckoutFeedback("Isi alamat lengkap agar pesanan antar memiliki tujuan yang jelas.");
        document.getElementById("fieldAddress").classList.add("has-error");
        const addrErr = document.getElementById("addressError");
        if (addrErr) addrErr.textContent = "Alamat pengantaran wajib diisi untuk layanan Antar.";
        document.getElementById("inputAddress").focus();
        return;
      }
      clearPhoneError();
      showCheckoutFeedback("");

      // Save profile for future 1-click orders
      profile.name = name;
      profile.phone = normalizedPhone;
      profile.address = addr;
      profile.srv = service;
      saveAll();

      const itemsPayload = cart.map(item => ({
        product_id: item.id,
        quantity: item.qty,
        note: item.note || null,
        options: Object.fromEntries((products.find(product => product.id === item.id)?.groups || []).map((group, index) => [group.name, item.options[index]])),
      }));
      const signature = JSON.stringify({ name, phone: normalizedPhone, service, address: addr, note, items: itemsPayload });
      const clientToken = createCheckoutToken(signature);

      checkoutInFlight = true;
      const checkoutButton = document.getElementById("btnCheckoutWA");
      const buttonLabel = checkoutButton.querySelector("span");
      const originalLabel = buttonLabel?.textContent || "Kirim Pesanan via WhatsApp";
      if (buttonLabel) buttonLabel.textContent = "Menyimpan…";
      updateCartUI();

      // Open the WhatsApp tab synchronously, while the click still counts as a
      // user gesture. Its destination is filled in once the order is saved;
      // opening it after the await would be blocked by popup blockers.
      const whatsappWindow = window.open("about:blank", "_blank");

      let savedOrder;
      try {
        const response = await fetch(`${storeBase}/api/orders`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "Accept": "application/json" },
          body: JSON.stringify({
            name,
            phone: normalizedPhone,
            address: addr,
            service,
            note,
            client_token: clientToken,
            items: itemsPayload,
          }),
        });
        savedOrder = await response.json();
        if (!response.ok) {
          const message = savedOrder.message || "Pesanan gagal disimpan.";
          if (/tutup/i.test(message)) loadStoreConfig();
          throw new Error(message);
        }
      } catch (error) {
        if (whatsappWindow && !whatsappWindow.closed) whatsappWindow.close();
        const message = error.message || "Pesanan gagal disimpan. Coba lagi.";
        showCheckoutFeedback(message);
        toast(message);
        return;
      } finally {
        checkoutInFlight = false;
        if (buttonLabel) buttonLabel.textContent = originalLabel;
        updateCartUI();
      }

      clearCheckoutToken();
      closeCart();
      cart = [];
      saveAll();
      updateCartUI();
      renderProducts();

      const trackingToken = savedOrder.tracking_token;
      const trackingUrl = trackingToken
        ? `${storeBase}/track/${encodeURIComponent(trackingToken)}`
        : `${storeBase}/track`;

      // The order is already saved, so the hand-off can never lose it:
      // WhatsApp opens in a new tab, this tab becomes the order detail page.
      const waUrl = savedOrder.whatsapp_url;
      if (waUrl) {
        if (whatsappWindow && !whatsappWindow.closed) {
          whatsappWindow.location.href = waUrl;
        } else {
          // Popup blocked: fall back to the confirmation page, which carries
          // the same WhatsApp link as a plain anchor.
          window.location.href = trackingToken
            ? `${storeBase}/checkout/success/${encodeURIComponent(trackingToken)}`
            : trackingUrl;
          return;
        }
      } else if (whatsappWindow && !whatsappWindow.closed) {
        whatsappWindow.close();
      }

      toast(`Pesanan ${savedOrder.code} tersimpan.`);
      window.location.href = trackingUrl;
    };

    // Copy format
    document.getElementById("btnCopyOrder").onclick = async () => {
      if (!cart.length) return;
      const name = document.getElementById("inputName").value.trim() || "Pelanggan";
      const phone = document.getElementById("inputPhone").value.trim();
      const addr = document.getElementById("inputAddress").value.trim();
      const note = document.getElementById("inputNote").value.trim();
      const subtotal = cart.reduce((s, x) => s + x.price * x.qty, 0);
      const delivery = service === "Antar" ? deliveryFeeConfigured : 0;
      const items = cart.map((item, i) =>
        `${i + 1}. ${item.qty}x ${item.name} (${item.options.join(", ")}) — ${fmt(item.price * item.qty)}${item.note ? `\n   Catatan: ${item.note}` : ""}`,
      ).join("\n");
      const text = `PESANAN ${storeName}\nPemesan: ${name}\n${phone ? `WhatsApp: ${phone}\n` : ""}Layanan: ${service}${service === "Antar" && addr ? `\nAlamat: ${addr}` : ""}\n\n${items}\n\nSubtotal: ${fmt(subtotal)}\n${service === "Antar" ? `Ongkos antar: ${fmt(delivery)}\n` : ""}Total: ${fmt(subtotal + delivery)}${note ? `\nCatatan umum: ${note}` : ""}`;
      try {
        if (navigator.clipboard?.writeText) {
          try {
            await navigator.clipboard.writeText(text);
          } catch {
            if (!copyTextFallback(text)) throw new Error("Clipboard API and fallback both failed.");
          }
        } else if (!copyTextFallback(text)) {
          throw new Error("Clipboard copy was rejected.");
        }
        toast("Rincian pesanan disalin.");
      } catch (error) {
        showCheckoutFeedback("Tidak dapat menyalin otomatis. Rincian pesanan tetap terlihat di keranjang untuk disalin manual.");
      }
    };

    function copyTextFallback(text) {
      const copyField = document.createElement("textarea");
      copyField.value = text;
      copyField.setAttribute("readonly", "");
      copyField.style.position = "fixed";
      copyField.style.opacity = "0";
      document.body.append(copyField);
      try {
        copyField.select();
        return document.execCommand("copy");
      } finally {
        copyField.remove();
      }
    }

    document.getElementById("btnClearCart").onclick = () => {
      openLayer(document.getElementById("clearCartModal"), document.getElementById("btnCancelClearCart"));
    };
    function closeClearCart() {
      closeLayer(document.getElementById("clearCartModal"));
    }
    document.getElementById("btnCloseClearCart").onclick = closeClearCart;
    document.getElementById("btnCancelClearCart").onclick = closeClearCart;
    document.getElementById("clearCartModal").onclick = (event) => {
      if (event.target.id === "clearCartModal") closeClearCart();
    };
    document.getElementById("btnConfirmClearCart").onclick = () => {
      cart = [];
      saveAll();
      updateCartUI();
      renderProducts();
      closeClearCart();
      toast("Keranjang dikosongkan.");
    };

    // Search and sort listeners
    document.getElementById("searchInput").addEventListener("input", (e) => {
      searchQuery = e.target.value;
      renderProducts();
    });
    document.getElementById("productSort")?.addEventListener("change", (event) => {
      sortMode = event.target.value;
      renderProducts();
    });

    // Toast notification helper
    function toast(msg) {
      const root = document.getElementById("toastRoot");
      root.innerHTML = `<div class="toast"><span>${esc(msg)}</span></div>`;
      setTimeout(() => {
        if (root.firstChild) root.firstChild.remove();
      }, 3000);
    }

    function esc(s) {
      return String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
    }

    // Kickstart
    init();

