(function () {
    if (window.__BYTAO_AI_META_READY__) return;
    window.__BYTAO_AI_META_READY__ = true;

    const targetId = (field, langId) =>
        field === 'seo_url' ? `input-keyword-${langId}` : `input-${field.replace('_', '-')}-${langId}`;

    function mountMetaActions() {
        document.querySelectorAll('.bytao-ai-meta-input-addon').forEach((addon) => {
            const group = addon.closest('.input-group');
            const floating = group?.querySelector('.form-floating');
            if (group && floating && (addon.parentElement !== group || floating.nextElementSibling !== addon)) {
                group.insertBefore(addon, floating.nextSibling);
            }
        });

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
            category: { title: 'name', name: 'name' },
            news: { title: 'title', name: 'title' },
            firm: { title: 'title', name: 'title' },
            ode: { title: 'title', name: 'title' },
            forms: { title: 'title', name: 'title' },
            art: { title: 'name', name: 'name' },
            art_category: { title: 'name', name: 'name' },
            prod: { title: 'title', name: 'title' },
            prod_cat: { title: 'name', name: 'name' },
            article: { title: 'name', name: 'name' },
            topic: { title: 'name', name: 'name' }
        };
        const name = (entityNames[entity] || {}).title;
        if (field === 'title' && name) {
            return document.querySelector(`[name="${entity}_description[${langId}][${name}]"]`);
        }
        return null;
    }

    function readFieldText(field) {
        if (!field) return '';
        const selector = '.note-editable, .ck-editor__editable, [contenteditable="true"]';
        let sibling = field.nextElementSibling;
        while (sibling) {
            const editor = sibling.matches(selector) ? sibling : sibling.querySelector(selector);
            if (editor) return editor.innerText || editor.textContent || '';
            sibling = sibling.nextElementSibling;
        }
        const editor = field.matches(selector) ? field : field.parentElement?.querySelector(selector);
        return editor ? (editor.innerText || editor.textContent || '') : (field.value || field.innerText || field.textContent || '');
    }

    function readDescription(entity, langId) {
        if (entity === 'firm') {
            const scope = document.querySelector('.editor-container[data-language_id="' + langId + '"]');
            if (!scope) return '';
            const editableBlocks = scope.querySelectorAll('.note-editable, .byED[contenteditable="true"]');
            const blocks = editableBlocks.length ? editableBlocks : scope.querySelectorAll('.byCK:not(.hidden), textarea.content-html');
            const parts = [];
            blocks.forEach(el => {
                if (el.closest('.hidden') || el.closest('[style*="display: none"]')) return;
                const raw = el.tagName === 'TEXTAREA' ? el.value : (el.innerText || el.textContent || '');
                const clean = raw.replace(/\s+/g, ' ').trim();
                if (clean && !parts.includes(clean)) parts.push(clean);
            });
            return parts.join(' | ');
        }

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
        const raw = readFieldText(field);
        let result = raw.replace(/\s+/g, ' ').trim();
        if (entity === 'prod') {
            const extra = document.getElementById(`input-description-secondary-${langId}`);
            const extraText = readFieldText(extra);
            if (extraText) result = [result, extraText].join(' ').replace(/\s+/g, ' ').trim();
        }
        return result;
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


    async function readAiResponse(response) {
        const raw = await response.text();
        try {
            return JSON.parse(raw);
        } catch (error) {
            const isHtml = /^\s*<(?:!doctype|html|head|body)/i.test(raw);
            const reason = isHtml
                ? 'Sunucu JSON yerine HTML döndürdü. bytao/ai_monitor erişim iznini, ortak controller dosyasını ve PHP hata kaydını kontrol edin.'
                : 'Sunucudan geçerli JSON yanıtı alınamadı.';
            throw new Error(reason + ' (HTTP ' + response.status + ')');
        }
    }

    const seoFields = ['meta_title', 'meta_description', 'meta_keyword', 'seo_url'];
    function auditField(field, langId) {
        const target = document.getElementById(targetId(field, langId));
        if (!target) return { state: 'empty', message: 'Alan bulunamadı.' };
        const value = (target.value || '').trim(), length = Array.from(value).length;
        if (!value) return { state: 'empty', message: 'Alan boş.' };
        if (field === 'meta_title') return length < 30 ? { state: 'warn', message: length + '/60 karakter · kısa' } : length > 60 ? { state: 'warn', message: length + '/60 karakter · sınırı aşıyor' } : { state: 'ok', message: length + '/60 karakter · uygun' };
        if (field === 'meta_description') return length < 120 ? { state: 'warn', message: length + '/155 karakter · kısa' } : length > 155 ? { state: 'warn', message: length + '/155 karakter · sınırı aşıyor' } : { state: 'ok', message: length + '/155 karakter · uygun' };
        if (field === 'meta_keyword') {
            const terms = value.split(/[,;\n]+/).map(x => x.trim().toLocaleLowerCase()).filter(Boolean), unique = new Set(terms);
            if (unique.size !== terms.length) return { state: 'warn', message: unique.size + ' farklı ifade · tekrar var' };
            if (terms.length < 5) return { state: 'warn', message: terms.length + ' ifade · 5–8 önerilir' };
            if (terms.length > 8) return { state: 'warn', message: terms.length + ' ifade · fazla' };
            return { state: 'ok', message: terms.length + ' ifade · uygun' };
        }
        if (field === 'seo_url') return length > 80 ? { state: 'warn', message: length + '/80 karakter · sınırı aşıyor' } : !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value) ? { state: 'warn', message: 'Küçük Latin harfi, rakam ve tire kullanın.' } : { state: 'ok', message: length + '/80 karakter · uygun' };
        return { state: 'ok', message: '' };
    }
    function refreshSeoAudit(langId) {
        let warnings = 0;
        seoFields.forEach(field => {
            const target = document.getElementById(targetId(field, langId)); if (!target) return;
            const control = target.closest('.bytao-ai-meta-control') || target.closest('.input-group') || target;
            const selector = '.bytao-seo-audit-hint[data-lang-id="' + langId + '"][data-field="' + field + '"]';
            let hint = document.querySelector(selector);
            if (!hint) { hint = document.createElement('small'); hint.className = 'bytao-seo-audit-hint'; hint.dataset.langId = langId; hint.dataset.field = field; control.insertAdjacentElement('afterend', hint); }
            const result = auditField(field, langId); hint.textContent = result.message;
            hint.classList.toggle('is-ok', result.state === 'ok'); hint.classList.toggle('is-warn', result.state === 'warn'); hint.classList.toggle('is-empty', result.state === 'empty');
            if (result.state !== 'ok') warnings++;
        });
        document.querySelectorAll('.bytao-ai-seo-toolbar[data-lang-id="' + langId + '"] .js-bytao-seo-summary').forEach(summary => {
            summary.textContent = warnings === 0 ? 'Denetim tamam · uyarı yok' : warnings + ' alan gözden geçirilmeli'; summary.classList.toggle('has-warnings', warnings > 0);
        });
    }
    function mountSeoTools() {
        document.querySelectorAll('.js-bytao-ai-meta[data-field="meta_title"]').forEach(source => {
            const langId = source.dataset.langId, navLink = document.querySelector('a[href="#tab-meta-title-' + langId + '"]'), nav = navLink?.closest('ul.nav-tabs');
            if (!langId || !nav || nav.parentElement.querySelector('.bytao-ai-seo-toolbar[data-lang-id="' + langId + '"]')) return;
            const toolbar = document.createElement('div'); toolbar.className = 'bytao-ai-seo-toolbar'; toolbar.dataset.langId = langId;
            const action = document.createElement('div'); action.className = 'bytao-ai-seo-toolbar-action';
            const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-bytao-ai-meta js-bytao-ai-bundle';
            button.dataset.endpoint = source.dataset.endpoint || ''; button.dataset.entity = source.dataset.entity || 'page'; button.dataset.langId = langId; button.dataset.langCode = source.dataset.langCode || 'tr';
            button.innerHTML = '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Meta Alanlarını Birlikte Oluştur</span>';
            const summary = document.createElement('span'); summary.className = 'bytao-ai-seo-summary js-bytao-seo-summary'; summary.setAttribute('aria-live', 'polite');
            action.append(button, summary); const note = document.createElement('small'); note.className = 'bytao-ai-seo-toolbar-note'; note.textContent = 'Uzunluk ve biçim denetimi yapar; önerileri taslak olarak doldurur.';
            toolbar.append(action, note); nav.parentElement.insertBefore(toolbar, nav); refreshSeoAudit(langId);
        });
    }
    mountSeoTools();
    document.addEventListener('input', event => {
        const target = event.target; if (!target?.id) return;
        const match = target.id.match(/^input-(meta-title|meta-description|meta-keyword|keyword)-(\d+)$/);
        if (match) { const field = match[1] === 'keyword' ? 'seo_url' : match[1].replace('-', '_'); refreshSeoAudit(match[2]); }
    });
    async function generateSeoBundle(button) {
        const langId = button.dataset.langId, entity = button.dataset.entity || 'page', endpoint = button.dataset.endpoint;
        const summary = button.parentElement?.querySelector('.js-bytao-seo-summary'), titleField = findNamedField(entity, langId, 'title');
        const body = new URLSearchParams({
            field: 'meta_bundle', entity, title: titleField?.value || '', description: readDescription(entity, langId), language: languageCode(button),
            current_meta_title: document.getElementById(targetId('meta_title', langId))?.value || '', current_meta_description: document.getElementById(targetId('meta_description', langId))?.value || '',
            current_meta_keyword: document.getElementById(targetId('meta_keyword', langId))?.value || '', current_seo_url: document.getElementById(targetId('seo_url', langId))?.value || ''
        });
        if (!endpoint) { if (summary) summary.textContent = 'AI adresi bulunamadı.'; return; }
        const original = button.innerHTML; button.disabled = true; button.setAttribute('aria-busy', 'true'); button.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Öneriler hazırlanıyor…</span>'; if (summary) summary.textContent = '';
        try {
            const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
            const data = await readAiResponse(response); if (!response.ok || !data.ok || !data.values) throw new Error(data.error || 'SEO önerileri alınamadı.');
            let filled = 0; seoFields.forEach(field => { const target = document.getElementById(targetId(field, langId)), value = data.values[field]; if (!target || typeof value !== 'string' || !value.trim()) return; target.value = value.trim(); target.dispatchEvent(new Event('input', { bubbles: true })); target.dispatchEvent(new Event('change', { bubbles: true })); updateTabIndicator(field, langId); filled++; });
            refreshSeoAudit(langId); if (summary) summary.textContent = filled + ' alan öneriyle dolduruldu · kaydetmeden önce kontrol edin.';
        } catch (error) { if (summary) summary.textContent = error?.message || 'İstek tamamlanamadı.'; }
        finally { button.disabled = false; button.removeAttribute('aria-busy'); button.innerHTML = original; }
    }
    document.addEventListener('click', async event => { const button = event.target.closest('.js-bytao-ai-bundle'); if (!button || button.disabled) return; event.preventDefault(); await generateSeoBundle(button); });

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
            const data = await readAiResponse(response);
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

