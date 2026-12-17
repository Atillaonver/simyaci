(function () {
    if (window.__BYTAO_AI_META_READY__) return;
    window.__BYTAO_AI_META_READY__ = true;

    const targetId = (field, langId) =>
        field === 'seo_url' ? `input-keyword-${langId}` : `input-${field.replace('_', '-')}-${langId}`;

    function mountMetaActions() {
        document.querySelectorAll('.js-bytao-ai-meta').forEach((button) => {
            const field = button.dataset.field || '';
            const langId = button.dataset.langId;
            const action = button.closest('.bytao-ai-meta-action');
            const fieldbar = action?.closest('.bytao-ai-meta-fieldbar');
            const label = fieldbar?.querySelector('.bytao-ai-meta-label');
            const target = document.getElementById(targetId(field, langId));

            if (!action || !target || field === 'seo_url' || action.dataset.mounted === 'true') return;

            action.dataset.mounted = 'true';
            if (label && !target.hasAttribute('aria-label')) target.setAttribute('aria-label', label.textContent.trim());

            const control = document.createElement('div');
            control.className = `bytao-ai-meta-control input-group${target.tagName === 'TEXTAREA' ? ' bytao-ai-meta-textarea-control' : ''}`;
            target.parentNode.insertBefore(control, target);

            const floating = document.createElement('div');
            floating.className = 'form-floating';
            control.appendChild(floating);
            floating.appendChild(target);
            if (label) {
                label.classList.remove('bytao-ai-meta-label');
                floating.appendChild(label);
            }

            const addon = document.createElement('div');
            addon.className = 'input-group-text bytao-ai-meta-input-addon';
            addon.appendChild(action);
            control.appendChild(addon);
            fieldbar?.remove();
        });
    }

    mountMetaActions();

    function findNamedField(entity, langId, field) {
        const entityNames = {
            page: { title: 'title', name: 'title' },
            information: { title: 'title', name: 'title' },
            product: { title: 'name', name: 'name' },
            category: { title: 'name', name: 'name' }
        };
        const name = (entityNames[entity] || {}).title;
        if (field === 'title' && name) {
            return document.querySelector(`[name="${entity}_description[${langId}][${name}]"]`);
        }
        return null;
    }

    function readDescription(entity, langId) {
        if (entity === 'page') {
            const wrap = document.querySelector(`.js-bytao-desc-wrap[data-lang-id="${langId}"]`);
            const scope = wrap || document.getElementById(`language-${langId}`) || document;
            const blocks = scope.querySelectorAll('.note-editable, .ck-editor__editable, [contenteditable="true"], textarea');
            const parts = [];
            const seen = new Set();

            blocks.forEach((el) => {
                if (el.closest('.hidden') || el.closest('[id*="meta-description"]') || el.closest('[id*="meta-keyword"]')) return;
                const raw = el.tagName === 'TEXTAREA' ? el.value : (el.innerText || el.textContent || '');
                const clean = raw.replace(/\s+/g, ' ').trim();
                if (clean && !seen.has(clean)) {
                    seen.add(clean);
                    parts.push(clean);
                }
            });

            return parts.join(' | ');
        }

        const field = document.getElementById(`input-description-${langId}`);
        if (!field) return '';
        const editor = field.matches('.note-editable, .ck-editor__editable, [contenteditable="true"]')
            ? field
            : field.parentElement?.querySelector('.note-editable, .ck-editor__editable, [contenteditable="true"]');
        const raw = editor ? (editor.innerText || editor.textContent || '') : (field.value || field.innerText || field.textContent || '');
        return raw.replace(/\s+/g, ' ').trim();
    }

    function languageCode(btn) {
        const raw = (btn.dataset.langCode || '').toLowerCase().trim();
        if (raw.startsWith('en') || raw.includes('english')) return 'en';
        if (raw.startsWith('tr') || raw.includes('türkçe') || raw.includes('turkce')) return 'tr';
        return raw || 'tr';
    }

    function updateTabIndicator(field, langId) {
        const panel = field === 'seo_url' ? 'seo' : field.replace('meta_', 'meta-');
        const tab = document.querySelector(`a[href="#tab-${panel}-${langId}"] i.fa-circle`);
        if (tab) {
            tab.classList.remove('fa-regular');
            tab.classList.add('fa-solid');
        }
    }

    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('.js-bytao-ai-meta');
        if (!btn || btn.disabled) return;

        const entity = btn.dataset.entity || 'page';
        const field = btn.dataset.field || 'meta_title';
        const langId = btn.dataset.langId;
        const target = document.getElementById(targetId(field, langId));
        const action = btn.closest('.bytao-ai-meta-action') || btn.parentElement;
        const status = action?.querySelector('.js-bytao-ai-status');
        const titleField = findNamedField(entity, langId, 'title');
        const title = titleField?.value || '';
        const description = readDescription(entity, langId);
        const endpoint = btn.dataset.endpoint;

        if (!endpoint || !target) {
            if (status) {
                status.textContent = 'Meta alanı bulunamadı.';
                status.classList.add('is-error');
            }
            return;
        }

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Hazırlanıyor…</span>';
        if (status) {
            status.textContent = '';
            status.classList.remove('is-success', 'is-error');
        }

        try {
            const body = new URLSearchParams({
                entity,
                field,
                title,
                description,
                language: languageCode(btn)
            });
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error || 'AI yanıtı alınamadı.');

            target.value = data.value || '';
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.dispatchEvent(new Event('change', { bubbles: true }));
            updateTabIndicator(field, langId);
            if (status) {
                status.textContent = data.value ? 'Alan AI önerisiyle dolduruldu.' : 'İçerik üretilemedi.';
                status.classList.add(data.value ? 'is-success' : 'is-error');
            }
        } catch (error) {
            if (status) {
                status.textContent = error?.message || 'İstek tamamlanamadı.';
                status.classList.add('is-error');
            }
        } finally {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            btn.innerHTML = originalHtml;
        }
    });
})();

