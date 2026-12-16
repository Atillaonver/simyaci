(function () {
  if (window.__TAO_ADMIN_STRIP_CONTROLLER_READY__) return;
  window.__TAO_ADMIN_STRIP_CONTROLLER_READY__ = true;

  const cfg = window.TAO_ADMIN_CONFIG || { activeStoreId: 0, sites: [] };
  let activeId = Number(cfg.activeStoreId ?? 0);
  let searchQuery = '';
  let isSwitchingStore = false;
  let switchTimer = null;
  let currentRender = null;

  function getMonogram(name) {
    const parts = String(name || 'S').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return 'S';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function normalizeAssetUrl(rawUrl) {
    const val = String(rawUrl || '').trim();
    if (!val) return '';
    if (/^(https?:\/\/|data:|\/|\.\.\/)/i.test(val)) return val;
    return `../${val.replace(/^\.?\//, '')}`;
  }

  function renderLogoHtml(site) {
    const monogram = escapeHtml(getMonogram(site.name));
    const logoSrc = normalizeAssetUrl(site.logo || site.image || site.icon || '');
    if (!logoSrc) {
      return `<span class="tao-site-logo">${monogram}</span>`;
    }
    return `
      <span class="tao-site-logo">
        <img
          src="${escapeHtml(logoSrc)}"
          alt="${escapeHtml(site.name)}"
          loading="lazy"
          onerror="this.parentElement.textContent='${monogram}'"
        />
      </span>
    `;
  }

  function getUserToken() {
    const params = new URLSearchParams(window.location.search);
    return params.get('user_token') || '';
  }

  function buildClickStoreUrl(storeId) {
    const token = getUserToken();
    const params = new URLSearchParams({
      route: 'common/header.clickstore',
      store_id: String(storeId)
    });
    if (token) {
      params.set('user_token', token);
    }
    return `index.php?${params.toString()}`;
  }

  function showSwitchBanner(siteName) {
    let banner = document.querySelector('#tao-store-switch-banner');
    if (!banner) {
      banner = document.createElement('div');
      banner.id = 'tao-store-switch-banner';
      banner.setAttribute('role', 'status');
      banner.setAttribute('aria-live', 'polite');
      document.body.appendChild(banner);
    }
    banner.innerHTML = `
      <i class="fa-solid fa-spinner fa-spin"></i>
      <span><strong>${escapeHtml(siteName)}</strong> için sayfa çağrılıyor...</span>
    `;
    banner.classList.add('is-visible');
  }

  function hideSwitchBanner() {
    const banner = document.querySelector('#tao-store-switch-banner');
    if (banner) {
      banner.classList.remove('is-visible');
    }
  }

  function resetSwitchState(shouldRender = true) {
    if (switchTimer) {
      clearTimeout(switchTimer);
      switchTimer = null;
    }
    isSwitchingStore = false;
    hideSwitchBanner();
    if (shouldRender && typeof currentRender === 'function') {
      currentRender();
    }
  }

  window.addEventListener('pageshow', () => {
    resetSwitchState(true);
  });

  function cleanHeaderChrome(menuBtn) {
    const header = (menuBtn && (menuBtn.closest('header') || menuBtn.closest('#header'))) || document.querySelector('#header');
    if (!header) return;

    header.querySelectorAll('a.navbar-brand, .navbar-brand, .tao-legacy-brand').forEach((el) => {
      if (!el.closest('#tao-top-strip')) {
        el.style.display = 'none';
      }
    });

    header.querySelectorAll('a, button').forEach((el) => {
      if (el.closest('#tao-top-strip')) return;
      const txt = (el.textContent || '').trim();
      if (txt === 'Mağaza' || txt === 'Store') {
        el.style.display = 'none';
      }
    });
  }

  function renderSites() {
    const listEl = document.querySelector('#tao-site-list');
    if (!listEl) return;

    const currentCfg = window.TAO_ADMIN_CONFIG || cfg;
    const sites = Array.isArray(currentCfg.sites) ? currentCfg.sites : [];
    if (!sites.length) {
      listEl.innerHTML = '';
      return;
    }

    if (
      !isSwitchingStore &&
      currentCfg.activeStoreId !== undefined &&
      currentCfg.activeStoreId !== null &&
      currentCfg.activeStoreId !== ''
    ) {
      activeId = Number(currentCfg.activeStoreId);
    }

    const activeSite = sites.find((s) => Number(s.store_id) === Number(activeId)) || sites[0];
    const remaining = sites.filter((s) => {
      if (activeSite && Number(s.store_id) === Number(activeSite.store_id)) return false;
      if (!searchQuery) return true;
      return String(s.name || '').toLocaleLowerCase('tr').includes(searchQuery);
    });

    const ordered = activeSite ? [activeSite, ...remaining] : remaining;
    listEl.innerHTML = '';

    ordered.forEach((site) => {
      const isActive = activeSite && Number(site.store_id) === Number(activeSite.store_id);
      const card = document.createElement('div');
      card.className = `tao-site-card${isActive ? ' is-active' : ''}`;
      card.dataset.storeId = String(site.store_id);
      card.title = site.name || '';
      card.setAttribute('role', 'button');
      card.tabIndex = 0;

      const showCurrency = site.type === 'store' && Boolean(site.currency);
      const currencyHtml = showCurrency
        ? `<span class="tao-site-currency">${escapeHtml(site.currency)}</span>`
        : '';

      card.innerHTML = `
        ${renderLogoHtml(site)}
        <span class="tao-site-name">${escapeHtml(site.name)}</span>
        ${currencyHtml}
        <span class="tao-site-actions">
          <button type="button" class="tao-icon-btn tao-btn-view" title="Siteyi yeni sekmede aç" aria-label="Siteyi yeni sekmede aç"><i class="fa-solid fa-eye"></i></button>
          <button type="button" class="tao-icon-btn tao-btn-setting" title="Site ayarları" aria-label="Site ayarları"><i class="fa-solid fa-gear"></i></button>
        </span>
      `;

      const selectSite = async () => {
        if (isSwitchingStore) return;
        isSwitchingStore = true;

        const nextStoreId = Number(site.store_id);
        activeId = nextStoreId;
        if (window.TAO_ADMIN_CONFIG) {
          window.TAO_ADMIN_CONFIG.activeStoreId = nextStoreId;
        }
        renderSites();

        const activeCard = listEl.querySelector(`.tao-site-card[data-store-id="${nextStoreId}"]`);
        if (activeCard) {
          activeCard.classList.add('is-switching');
          const actionsEl = activeCard.querySelector('.tao-site-actions');
          if (actionsEl) {
            actionsEl.innerHTML = `
              <span class="tao-site-status">
                <i class="fa-solid fa-spinner fa-spin"></i>
                <span>Yükleniyor...</span>
              </span>
            `;
          }
        }

        showSwitchBanner(site.name);
        document.dispatchEvent(new CustomEvent('tao:site-changed', { detail: site }));

        if (switchTimer) {
          clearTimeout(switchTimer);
        }
        switchTimer = setTimeout(() => {
          resetSwitchState(true);
        }, 5000);

        try {
          const response = await fetch(buildClickStoreUrl(nextStoreId), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (_) {
            data = null;
          }

          if (response.ok && (!data || data.success !== false)) {
            window.location.reload();
            return;
          }
        } catch (err) {
          console.error('common/header.clickstore error:', err);
        }

        resetSwitchState(true);
      };

      card.addEventListener('click', selectSite);
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          selectSite();
        }
      });

      const viewBtn = card.querySelector('.tao-btn-view');
      if (viewBtn) {
        viewBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          if (site.url) {
            window.open(site.url, '_blank', 'noopener,noreferrer');
          }
        });
      }

      const settingBtn = card.querySelector('.tao-btn-setting');
      if (settingBtn) {
        settingBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          if (site.setting_url) {
            window.location.href = site.setting_url;
          }
        });
      }

      listEl.appendChild(card);
    });
  }

  currentRender = renderSites;

  function mountTopStrip() {
    const menuBtn = document.querySelector('#button-menu');
    const searchEl = document.querySelector('#tao-site-search');
    const listEl = document.querySelector('#tao-site-list');

    if (searchEl && listEl) {
      cleanHeaderChrome(menuBtn);
      const totalCount = Array.isArray((window.TAO_ADMIN_CONFIG || cfg).sites)
        ? (window.TAO_ADMIN_CONFIG || cfg).sites.length
        : 0;
      searchEl.placeholder = `${totalCount} Sitede ara...`;
      if (!searchEl.dataset.taoBound) {
        searchEl.dataset.taoBound = '1';
        searchEl.addEventListener('input', (e) => {
          searchQuery = String(e.target.value || '').trim().toLocaleLowerCase('tr');
          renderSites();
        });
      }
      renderSites();
      return;
    }

    if (!menuBtn || document.querySelector('#tao-top-strip')) return;

    cleanHeaderChrome(menuBtn);

    const totalCount = Array.isArray((window.TAO_ADMIN_CONFIG || cfg).sites)
      ? (window.TAO_ADMIN_CONFIG || cfg).sites.length
      : 0;
    const strip = document.createElement('div');
    strip.id = 'tao-top-strip';
    strip.className = 'tao-top-strip';
    strip.innerHTML = `
      <input type="search" id="tao-site-search" class="tao-site-search" placeholder="${totalCount} Sitede ara..." aria-label="Sitelerde ara" autocomplete="off" />
      <div id="tao-site-list" class="tao-site-list"></div>
    `;

    menuBtn.insertAdjacentElement('afterend', strip);

    const searchInput = strip.querySelector('#tao-site-search');
    if (searchInput) {
      searchInput.addEventListener('input', (e) => {
        searchQuery = String(e.target.value || '').trim().toLocaleLowerCase('tr');
        renderSites();
      });
    }

    renderSites();
  }

  function mountHoverActionDrawer() {
    if (document.querySelector('#tao-edge-dock')) return;

    const candidates = Array.from(
      document.querySelectorAll('#content .page-header .float-end a, #content .page-header .float-end button, #content .page-header a, #content .page-header button')
    );

    const actionEls = candidates.filter((el) => {
      if (el.closest('#tao-edge-dock')) return false;
      const txt = (el.textContent || '').trim().toLowerCase();
      const title = (el.getAttribute('title') || el.getAttribute('data-bs-original-title') || '').trim().toLowerCase();
      const hasFormAttr = Boolean(el.getAttribute('form')) || el.type === 'submit';
      return (
        hasFormAttr ||
        txt.includes('kaydet') ||
        txt.includes('geri dön') ||
        txt.includes('save') ||
        txt.includes('back') ||
        title.includes('kaydet') ||
        title.includes('geri dön') ||
        title.includes('save') ||
        title.includes('back')
      );
    });

    if (!actionEls.length) return;

    actionEls.forEach((el) => {
      el.dataset.taoHiddenAction = '1';
      el.style.display = 'none';
    });

    const dock = document.createElement('div');
    dock.id = 'tao-edge-dock';
    dock.className = 'tao-edge-dock';

    const drawer = document.createElement('div');
    drawer.className = 'tao-edge-drawer';

    actionEls.forEach((origEl) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'tao-drawer-btn';
      const label =
        (origEl.textContent || '').trim() ||
        (origEl.getAttribute('title') || origEl.getAttribute('data-bs-original-title') || '').trim() ||
        'İşlem';
      btn.textContent = label;
      btn.addEventListener('click', () => origEl.click());
      drawer.appendChild(btn);
    });

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'tao-edge-trigger';
    trigger.setAttribute('aria-label', 'Sayfa işlemleri');
    trigger.title = 'İşlemler';
    trigger.innerHTML = '<i class="fa-solid fa-sliders"></i>';

    dock.appendChild(drawer);
    dock.appendChild(trigger);
    document.body.appendChild(dock);
  }

  function init() {
    mountTopStrip();
    mountHoverActionDrawer();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();