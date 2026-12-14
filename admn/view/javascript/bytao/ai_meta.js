(function () {
  if (window.__bytaoAiMetaGlobalBound) {
    return;
  }
  window.__bytaoAiMetaGlobalBound = true;

  function getUserToken() {
    if (window.BYTAO_AI_META_TOKEN) {
      return window.BYTAO_AI_META_TOKEN;
    }
    const params = new URLSearchParams(window.location.search);
    return params.get('user_token') || '';
  }

  function getEndpointUrl() {
    if (window.BYTAO_AI_META_ENDPOINT) {
      return window.BYTAO_AI_META_ENDPOINT;
    }
    const token = getUserToken();
    return 'index.php?route=bytao/ai_monitor.meta' + (token ? '&user_token=' + encodeURIComponent(token) : '');
  }

  function resolveLangId(btn) {
    if (btn.dataset.langId) {
      return btn.dataset.langId;
    }
    const langPane = btn.closest('[id^="language-"], .tab-pane[data-lang-id], [data-lang-id]');
    if (langPane) {
      if (langPane.dataset.langId) {
        return langPane.dataset.langId;
      }
      const match = (langPane.id || '').match(/(\d+)$/);
      if (match) {
        return match[1];
      }
    }
    return '';
  }

  function getTargetElement(btn, field, langId) {
    if (btn.dataset.target) {
      return document.querySelector(btn.dataset.target);
    }
    const map = {
      meta_title: document.getElementById('input-meta-title-' + langId),
      meta_description: document.getElementById('input-meta-description-' + langId),
      meta_keyword: document.getElementById('input-meta-keyword-' + langId),
      seo_url: document.getElementById('input-keyword-' + langId)
    };
    return map[field] || null;
  }

  function getTabLinkIcon(field, langId) {
    const tabMap = {
      meta_title: '#tab-meta-title-' + langId,
      meta_description: '#tab-meta-description-' + langId,
      meta_keyword: '#tab-meta-keyword-' + langId,
      seo_url: '#tab-meta-seo-' + langId
    };
    const href = tabMap[field];
    if (!href) {
      return null;
    }
    const link = document.querySelector('a[href="' + href + '"]');
    return link ? link.querySelector('i.fa-circle') : null;
  }

  function extractTitle(btn, langId, scope) {
    if (btn.dataset.titleTarget) {
      const el = document.querySelector(btn.dataset.titleTarget);
      if (el) {
        return el.value || el.textContent || '';
      }
    }
    const candidates = [
      langId ? document.getElementById('input-title-' + langId) : null,
      langId ? document.getElementById('input-name-' + langId) : null,
      scope.querySelector('input[name*="[title]"]'),
      scope.querySelector('input[name*="[name]"]'),
      document.querySelector('input[name*="title"]')
    ];
    for (const el of candidates) {
      if (el && el.value && el.value.trim() !== '') {
        return el.value.trim();
      }
    }
    return '';
  }

  function extractDescription(btn, langId, scope) {
    const descScope = btn.dataset.descScope
      ? document.querySelector(btn.dataset.descScope)
      : (langId ? (document.querySelector('.js-bytao-desc-wrap[data-lang-id="' + langId + '"]') || scope) : scope);

    const container = descScope || document;
    const blocks = container.querySelectorAll('.note-editable, .ck-editor__editable, [contenteditable="true"], textarea');
    const parts = [];
    const seen = new Set();

    blocks.forEach(function (el) {
      if (el.closest('.hidden') || el.closest('[id*="meta-description"]') || el.closest('[id*="meta-keyword"]')) {
        return;
      }
      const raw = (el.tagName === 'TEXTAREA') ? el.value : (el.innerText || el.textContent || '');
      const clean = raw.replace(/\s+/g, ' ').trim();
      if (clean && !seen.has(clean)) {
        seen.add(clean);
        parts.push(clean);
      }
    });

    return parts.join(' | ');
  }

  function resolveLanguageCode(btn) {
    const raw = (btn.dataset.langCode || '').toLowerCase().trim();
    if (raw.startsWith('en') || raw.includes('english')) {
      return 'en';
    }
    if (raw.startsWith('tr') || raw.includes('türkçe') || raw.includes('turkce')) {
      return 'tr';
    }
    return raw || 'tr';
  }

  function getEditorEndpointUrl() {
    if (window.BYTAO_AI_EDITOR_ENDPOINT) {
      return window.BYTAO_AI_EDITOR_ENDPOINT;
    }
    const token = getUserToken();
    return 'index.php?route=bytao/ai_monitor.editor' + (token ? '&user_token=' + encodeURIComponent(token) : '');
  }

  function findEditorForButton(btn) {
    if (btn.dataset.editorTarget) {
      return document.querySelector(btn.dataset.editorTarget);
    }
    const rowScope = btn.closest('.card, .row, .panel, [class*="row"], .tab-pane') || document;
    return rowScope.querySelector('.note-editable, .ck-editor__editable, [contenteditable="true"], textarea');
  }

  function findRowHeading(btn) {
    if (btn.dataset.rowHeading) {
      return btn.dataset.rowHeading;
    }
    const rowScope = btn.closest('.card, .row, .panel, [class*="row"]') || btn.parentElement;
    if (!rowScope) {
      return '';
    }
    const titleEl = rowScope.querySelector('h1, h2, h3, h4, h5, strong, .row-title, [class*="title"]');
    if (titleEl && !titleEl.closest('.note-editable, .ck-editor__editable')) {
      return (titleEl.innerText || titleEl.textContent || '').trim();
    }
    return '';
  }

  function writeToEditor(editorEl, htmlContent, plainText) {
    if (!editorEl) {
      return;
    }
    if (editorEl.tagName === 'TEXTAREA' || editorEl.tagName === 'INPUT') {
      editorEl.value = plainText || htmlContent;
      editorEl.dispatchEvent(new Event('input', { bubbles: true }));
      editorEl.dispatchEvent(new Event('change', { bubbles: true }));
      return;
    }
    editorEl.innerHTML = htmlContent;
    editorEl.dispatchEvent(new Event('input', { bubbles: true }));
    editorEl.dispatchEvent(new Event('change', { bubbles: true }));

    const parentGroup = editorEl.closest('.form-group, .row, .col-sm-10, .js-bytao-desc-wrap') || document;
    const syncedTextarea = parentGroup.querySelector('textarea');
    if (syncedTextarea) {
      syncedTextarea.value = htmlContent;
      syncedTextarea.dispatchEvent(new Event('input', { bubbles: true }));
      syncedTextarea.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.js-bytao-ai-editor');
    if (!btn) {
      return;
    }

    const entity = btn.dataset.entity || 'page';
    const langId = resolveLangId(btn);
    const langPane = (langId && document.getElementById('language-' + langId)) || btn.closest('.lan') || document;
    const statusEl = (btn.parentElement && btn.parentElement.querySelector('.js-bytao-ai-status'))
      || langPane.querySelector('.js-bytao-ai-status');
    const editorEl = findEditorForButton(btn);

    const pageTitle = extractTitle(btn, langId, langPane);
    const rowHeading = findRowHeading(btn);
    const existingText = editorEl
      ? ((editorEl.tagName === 'TEXTAREA' || editorEl.tagName === 'INPUT')
        ? editorEl.value
        : (editorEl.innerText || editorEl.textContent || ''))
      : '';
    const language = resolveLanguageCode(btn);
    const promptHint = btn.dataset.promptHint || '';

    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Yazılıyor...';
    if (statusEl) {
      statusEl.textContent = '';
    }

    try {
      const formData = new URLSearchParams();
      formData.append('entity', entity);
      formData.append('language', language);
      formData.append('pageTitle', pageTitle);
      formData.append('rowHeading', rowHeading);
      formData.append('existingText', existingText);
      formData.append('promptHint', promptHint);

      const res = await fetch(getEditorEndpointUrl(), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: formData.toString()
      });

      const data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data.error || 'AI yanıtı alınamadı.');
      }

      writeToEditor(editorEl, data.html || '', data.text || '');

      if (statusEl) {
        statusEl.textContent = data.html ? 'Yazıldı.' : 'İçerik üretilemedi.';
      }
    } catch (err) {
      if (statusEl) {
        statusEl.textContent = err && err.message ? err.message : 'Hata oluştu.';
      }
    } finally {
      btn.disabled = false;
      btn.innerHTML = originalHtml;
    }
  });

  /*document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.js-bytao-ai-meta');
    if (!btn) {
      return;
    }

    const field = btn.dataset.field || 'meta_title';
    const entity = btn.dataset.entity || 'general';
    const langId = resolveLangId(btn);
    const pane = btn.closest('.tab-pane') || document;
    const langPane = (langId && document.getElementById('language-' + langId)) || btn.closest('.lan') || document;
    const statusEl = (btn.parentElement && btn.parentElement.querySelector('.js-bytao-ai-status'))
      || pane.querySelector('.js-bytao-ai-status');
    const targetEl = getTargetElement(btn, field, langId);

    const title = extractTitle(btn, langId, langPane);
    const description = extractDescription(btn, langId, langPane);
    const language = resolveLanguageCode(btn);
    const extra = btn.dataset.extra || '';

    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Dolduruluyor...';
    if (statusEl) {
      statusEl.textContent = '';
    }

    try {
      const formData = new URLSearchParams();
      formData.append('entity', entity);
      formData.append('field', field);
      formData.append('title', title);
      formData.append('description', description);
      formData.append('language', language);
      formData.append('extra', extra);

      const res = await fetch(getEndpointUrl(), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: formData.toString()
      });

      const data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data.error || 'AI yanıtı alınamadı.');
      }

      if (targetEl) {
        targetEl.value = data.value || '';
        targetEl.dispatchEvent(new Event('input', { bubbles: true }));
        targetEl.dispatchEvent(new Event('change', { bubbles: true }));
      }

      const circleIcon = getTabLinkIcon(field, langId);
      if (circleIcon && data.value) {
        circleIcon.classList.remove('fa-regular');
        circleIcon.classList.add('fa-solid');
      }

      if (statusEl) {
        statusEl.textContent = data.value ? 'Dolduruldu.' : 'İçerik üretilemedi.';
      }
    } catch (err) {
      if (statusEl) {
        statusEl.textContent = err && err.message ? err.message : 'Hata oluştu.';
      }
    } finally {
      btn.disabled = false;
      btn.innerHTML = originalHtml;
    }
  }); */
})();