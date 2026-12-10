/* CodeBzh — Client : mes projets (canvas de brief, pièces jointes) */
/* ── Données PHP → JS ───────────────────────────────────────────────────── */
const PAGE_DATA   = Actions.pageData();
const CSRF_TOKEN  = PAGE_DATA.csrf;
const PROJECTS    = PAGE_DATA.projects;
const TYPE_LABELS = PAGE_DATA.typeLabels;

/* ── Helpers ────────────────────────────────────────────────────────────── */
const overlay = document.getElementById('canvas-overlay');
const drawer  = document.getElementById('canvas-drawer');
const titleEl = document.getElementById('canvas-title');
const subEl   = document.getElementById('canvas-subtitle');
const bodyEl  = document.getElementById('canvas-body');
const footerEl= document.getElementById('canvas-footer');
const submitBtn = document.getElementById('canvas-submit');

let currentMode   = 'create'; // 'create' | 'edit' | 'view'
let currentProject = null;

function openCanvas() {
    overlay.classList.add('open');
    drawer.classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCanvas() {
    overlay.classList.remove('open');
    drawer.classList.remove('open');
    document.body.style.overflow = '';
    currentProject = null;
}

overlay.addEventListener('click', closeCanvas);
document.getElementById('canvas-close').addEventListener('click', closeCanvas);
document.getElementById('canvas-cancel').addEventListener('click', closeCanvas);

/* ── Template formulaire ────────────────────────────────────────────────── */
function projectFormHTML(p = null, readonly = false) {
    const v = (key) => p ? (p[key] || '') : '';
    const inp = (id, label, hint, placeholder, type = 'input') => {
        const val = v(id);
        if (type === 'input') {
            return `<div class="form-group">
                <label class="form-label" for="f-${id}">${label}</label>
                ${hint ? `<p class="form-hint">${hint}</p>` : ''}
                ${readonly
                    ? `<div class="readonly-field">${val || '<span style="color:#bbb">Non renseigné</span>'}</div>`
                    : `<input class="form-input" id="f-${id}" name="${id}" type="text" placeholder="${placeholder}" value="${val.replace(/"/g,'&quot;')}" />`
                }
                <p class="form-error" id="err-${id}"></p>
            </div>`;
        }
        return `<div class="form-group">
            <label class="form-label" for="f-${id}">${label}</label>
            ${hint ? `<p class="form-hint">${hint}</p>` : ''}
            ${readonly
                ? `<div class="readonly-field" style="min-height:60px;">${val || '<span style="color:#bbb">Non renseigné</span>'}</div>`
                : `<textarea class="form-textarea" id="f-${id}" name="${id}" placeholder="${placeholder}">${val}</textarea>`
            }
            <p class="form-error" id="err-${id}"></p>
        </div>`;
    };

    const typeOptions = Object.entries(TYPE_LABELS).map(([k,l]) =>
        `<option value="${k}" ${v('type') === k ? 'selected' : ''}>${l}</option>`
    ).join('');

    const typeField = readonly
        ? `<div class="form-group">
            <label class="form-label">Type de projet</label>
            <div class="readonly-field">${TYPE_LABELS[v('type')] || 'Non renseigné'}</div>
          </div>`
        : `<div class="form-group">
            <label class="form-label" for="f-type">Type de projet <span style="color:#e11d48">*</span></label>
            <select class="form-select" id="f-type" name="type">
                <option value="">— Choisir —</option>
                ${typeOptions}
            </select>
            <p class="form-error" id="err-type"></p>
          </div>`;

    const budgetField = readonly
        ? `<div class="form-group">
            <label class="form-label">Budget indicatif</label>
            <div class="readonly-field">${v('budget') ? v('budget') + ' €' : '<span style="color:#bbb">Non renseigné</span>'}</div>
          </div>`
        : `<div class="form-group">
            <label class="form-label" for="f-budget">Budget indicatif (€)</label>
            <p class="form-hint">Facultatif — aide à calibrer le devis.</p>
            <input class="form-input" id="f-budget" name="budget" type="number" min="0" placeholder="Ex : 1500" value="${v('budget')}" />
          </div>`;

    return `
        ${inp('nom', 'Nom du projet <span style="color:#e11d48">*</span>', '', 'Ex : Site vitrine plombier Rennes')}
        ${typeField}
        ${inp('description', 'Votre activité', 'Décrivez votre activité, zone d\'intervention, ce qui vous différencie.', 'Ex : Plombier à Rennes depuis 10 ans...', 'textarea')}
        ${inp('target_audience', 'Clients cibles', 'Particuliers, professionnels, une région précise ?', 'Ex : Particuliers en Ille-et-Vilaine...', 'textarea')}
        ${inp('competitors', 'Concurrents / références', 'Sites concurrents ou que vous trouvez réussis.', 'Ex : site-concurrent.fr...', 'textarea')}
        ${inp('color_preferences', 'Couleurs et style', 'Préférences visuelles, ambiance souhaitée.', 'Ex : Bleu et blanc, style épuré...', 'textarea')}
        ${inp('reference_sites', 'Sites inspirants', 'Sites (tous secteurs) qui vous plaisent.', 'Ex : apple.com, leboncoin.fr...', 'textarea')}
        ${inp('specific_features', 'Fonctionnalités souhaitées', 'Formulaire, galerie, prise de RDV, FAQ...', 'Ex : Formulaire de devis, galerie photos...', 'textarea')}
        ${budgetField}
    `;
}

/* ── Mode CRÉATION ──────────────────────────────────────────────────────── */
function openCreate() {
    currentMode    = 'create';
    currentProject = null;
    titleEl.textContent = 'Nouveau projet';
    subEl.textContent   = 'Tous les champs marqués * sont obligatoires.';
    bodyEl.innerHTML    = projectFormHTML(null, false);
    submitBtn.textContent = 'Envoyer la demande';
    submitBtn.style.display = '';
    submitBtn.onclick = null;
    document.getElementById('canvas-cancel').textContent = 'Annuler';
    openCanvas();
}

/* ── Soumission (création uniquement) ──────────────────────────────────── */
submitBtn.addEventListener('click', async () => {
    const get = (id) => {
        const el = document.getElementById('f-' + id);
        return el ? el.value.trim() : '';
    };

    document.querySelectorAll('.form-error').forEach(e => { e.textContent = ''; e.classList.remove('show'); });

    const nom  = get('nom');
    const type = get('type');
    let valid  = true;

    if (!nom)  { const e = document.getElementById('err-nom');  if (e) { e.textContent = 'Le nom du projet est requis.'; e.classList.add('show'); } valid = false; }
    if (!type) { const e = document.getElementById('err-type'); if (e) { e.textContent = 'Choisissez un type de projet.'; e.classList.add('show'); } valid = false; }
    if (!valid) return;

    const payload = new FormData();
    payload.append('csrf_token',        CSRF_TOKEN);
    payload.append('nom',               nom);
    payload.append('type',              type);
    payload.append('description',       get('description'));
    payload.append('target_audience',   get('target_audience'));
    payload.append('competitors',       get('competitors'));
    payload.append('color_preferences', get('color_preferences'));
    payload.append('reference_sites',   get('reference_sites'));
    payload.append('specific_features', get('specific_features'));
    payload.append('budget',            get('budget'));

    submitBtn.disabled    = true;
    submitBtn.textContent = 'Enregistrement…';

    try {
        const res  = await fetch('/api/client_project', { method: 'POST', body: payload });
        const json = await res.json();
        if (json.success) {
            closeCanvas();
            window.location.reload();
        } else {
            alert(json.message || 'Une erreur est survenue.');
            submitBtn.disabled    = false;
            submitBtn.textContent = 'Envoyer la demande';
        }
    } catch {
        alert('Erreur réseau. Veuillez réessayer.');
        submitBtn.disabled    = false;
        submitBtn.textContent = 'Envoyer la demande';
    }
});

/* ── Listeners boutons ──────────────────────────────────────────────────── */
document.getElementById('btn-new-project')?.addEventListener('click', openCreate);
document.getElementById('btn-empty-new')?.addEventListener('click', openCreate);

/* ── Sauvegarde inline (projets au statut devis) ── */
document.querySelectorAll('.btn-save-project').forEach(btn => {
    btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const id   = parseInt(btn.dataset.id);
        const form = document.querySelector(`.acc-edit-form[data-id="${id}"]`);
        if (!form) return;

        const get  = (name) => { const el = form.querySelector(`[name="${name}"]`); return el ? el.value.trim() : ''; };
        const nom  = get('nom');
        const type = get('type');

        if (!nom || !type) {
            if (!nom)  { const el = form.querySelector('[name="nom"]');  if (el) el.focus(); }
            else if (!type) { const el = form.querySelector('[name="type"]'); if (el) el.focus(); }
            return;
        }

        const originalHTML  = btn.innerHTML;
        btn.disabled        = true;
        btn.textContent     = 'Enregistrement…';

        const payload = new URLSearchParams();
        payload.append('csrf_token',        CSRF_TOKEN);
        payload.append('id',                id);
        payload.append('nom',               nom);
        payload.append('type',              type);
        payload.append('description',       get('description'));
        payload.append('target_audience',   get('target_audience'));
        payload.append('competitors',       get('competitors'));
        payload.append('color_preferences', get('color_preferences'));
        payload.append('reference_sites',   get('reference_sites'));
        payload.append('specific_features', get('specific_features'));
        payload.append('budget',            get('budget'));

        try {
            const res  = await fetch('/api/client_project', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString(),
            });
            const json = await res.json();

            if (json.success) {
                // Mettre à jour le titre dans l'en-tête de l'accordéon
                const item = form.closest('.acc-item');
                if (item) {
                    const titleEl = item.querySelector('.acc-title');
                    const metaSpan = item.querySelector('.acc-meta span');
                    if (titleEl) titleEl.textContent = nom;
                    if (metaSpan) metaSpan.textContent = TYPE_LABELS[type] || type;
                }
                // Mettre à jour le tableau PROJECTS en mémoire
                const p = PROJECTS.find(x => x.id == id);
                if (p) { p.nom = nom; p.type = type; }

                // Feedback visuel
                const feedback = document.getElementById(`save-feedback-${id}`);
                if (feedback) { feedback.classList.add('show'); setTimeout(() => feedback.classList.remove('show'), 3000); }
                btn.innerHTML = originalHTML;
                btn.disabled  = false;
            } else {
                alert(json.message || 'Une erreur est survenue.');
                btn.innerHTML = originalHTML;
                btn.disabled  = false;
            }
        } catch {
            alert('Erreur réseau. Veuillez réessayer.');
            btn.innerHTML = originalHTML;
            btn.disabled  = false;
        }
    });
});

/* ── Pièces jointes via bouton inline ── */
document.querySelectorAll('.btn-attach-project').forEach(btn => {
    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const id     = parseInt(btn.dataset.id);
        const wrap   = document.getElementById(`acc-attach-${id}`);
        if (!wrap) return;

        if (wrap.style.display === 'none') {
            wrap.style.display = '';
            if (!wrap.dataset.loaded) {
                wrap.dataset.loaded = '1';
                wrap.innerHTML = attachSectionHTML();
                loadProjectAttachments(id);
                initAttachUpload(id);
            }
            btn.textContent = '× Fermer les fichiers';
        } else {
            wrap.style.display = 'none';
            btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg> Pièces jointes`;
        }
    });
});

/* ── Accordéon ── */
document.querySelectorAll('.acc-header').forEach(header => {
    header.addEventListener('click', () => {
        const item   = header.closest('.acc-item');
        const isOpen = item.classList.contains('open');

        // Fermer tous les items ouverts
        document.querySelectorAll('.acc-item.open').forEach(i => i.classList.remove('open'));

        // Ouvrir celui qui était fermé
        if (!isOpen) item.classList.add('open');
    });
});

/* Fermer avec Escape */
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCanvas(); });

/* ════════════════════════════════════════════════════════════
   PIÈCES JOINTES DE PROJET
════════════════════════════════════════════════════════════ */

/* ── Helpers ── */
function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
function fmtSize(bytes) {
    bytes = parseInt(bytes, 10);
    if (bytes < 1024)    return bytes + ' o';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' Ko';
    return (bytes / 1048576).toFixed(1) + ' Mo';
}
function fileIcon(mime) {
    if (!mime) return '📎';
    if (mime.startsWith('image/')) return '🖼️';  // fallback si pas de stored_name
    if (mime === 'application/pdf') return '📄';
    if (mime.includes('word') || mime.includes('document')) return '📝';
    if (mime.includes('excel') || mime.includes('spreadsheet') || mime === 'text/csv') return '📊';
    if (mime.includes('zip') || mime.includes('rar') || mime.includes('7z')) return '🗜️';
    return '📎';
}
const LABEL_NAMES = { charte: 'Charte', logo: 'Logo', maquette: 'Maquette', autre: 'Autre' };

function filePreview(mime, storedName) {
    if (mime && mime.startsWith('image/') && storedName) {
        return `<img src="/uploads/project_files/${escHtml(storedName)}"
                     alt="Aperçu"
                     style="width:100%;height:100%;object-fit:cover;border-radius:7px;display:block;"
                     loading="lazy" />`;
    }
    return fileIcon(mime);
}

/* ── HTML de la section pièces jointes ── */
function attachSectionHTML() {
    return `
    <div class="attach-section" id="attach-section">
        <div class="attach-section-header">
            <div>
                <h3>Pièces jointes</h3>
                <p>Charte graphique, logo, maquettes, documents…</p>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
                <select id="attach-label-sel" style="font-size:12px;padding:5px 8px;border:1.5px solid var(--c-border);border-radius:7px;background:var(--c-light);color:var(--c-text);outline:none;cursor:pointer;">
                    <option value="autre">Autre</option>
                    <option value="logo">Logo</option>
                    <option value="charte">Charte</option>
                    <option value="maquette">Maquette</option>
                </select>
                <label for="attach-file-input" class="attach-upload-btn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    Ajouter un fichier
                </label>
                <input type="file" id="attach-file-input" style="display:none;" multiple />
            </div>
        </div>
        <div id="attach-progress" style="display:none;" class="attach-progress">Envoi en cours…</div>
        <div id="attach-list"><div style="text-align:center;padding:20px 0;font-size:13px;color:var(--c-muted);">Chargement…</div></div>
    </div>`;
}

/* ── Modale de confirmation ── */
function showConfirm(filename) {
    return new Promise(resolve => {
        const overlay   = document.getElementById('confirm-overlay');
        const msgEl     = document.getElementById('confirm-message');
        const okBtn     = document.getElementById('confirm-ok');
        const cancelBtn = document.getElementById('confirm-cancel');

        msgEl.innerHTML = `<strong>${escHtml(filename)}</strong> sera supprimé définitivement. Cette action est irréversible.`;
        overlay.classList.add('open');
        okBtn.focus();

        function cleanup(result) {
            overlay.classList.remove('open');
            okBtn.removeEventListener('click', onOk);
            cancelBtn.removeEventListener('click', onCancel);
            overlay.removeEventListener('click', onBg);
            document.removeEventListener('keydown', onKey);
            resolve(result);
        }
        const onOk     = ()  => cleanup(true);
        const onCancel = ()  => cleanup(false);
        const onBg     = (e) => { if (e.target === overlay) cleanup(false); };
        const onKey    = (e) => { if (e.key === 'Escape') cleanup(false); };

        okBtn.addEventListener('click',     onOk);
        cancelBtn.addEventListener('click', onCancel);
        overlay.addEventListener('click',   onBg);
        document.addEventListener('keydown', onKey);
    });
}

/* ── Charger la liste ── */
async function loadProjectAttachments(projectId) {
    const listEl = document.getElementById('attach-list');
    if (!listEl) return;

    try {
        const res  = await fetch(`/api/project_attachments?project_id=${projectId}`);
        const json = await res.json();

        if (!json.success) {
            listEl.innerHTML = `<p style="font-size:12px;color:#e11d48;padding:8px 0;">Erreur : ${escHtml(json.message)}</p>`;
            return;
        }

        if (!json.attachments.length) {
            listEl.innerHTML = `<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:20px 0;">Aucun fichier pour l'instant.</p>`;
            return;
        }

        const labelOpts = (current) => ['autre','logo','charte','maquette'].map(v =>
            `<option value="${v}" ${current===v?'selected':''}>${escHtml(LABEL_NAMES[v]||v)}</option>`
        ).join('');

        listEl.innerHTML = json.attachments.map(a => `
            <div class="attach-item" data-attach-id="${a.id}">
                <div class="attach-item-icon">${filePreview(a.mime_type, a.stored_name)}</div>
                <div style="flex:1;min-width:0;">
                    <div class="attach-item-name" title="${escHtml(a.original_name)}">${escHtml(a.original_name)}</div>
                    <div class="attach-item-meta">${fmtSize(a.file_size)} · par ${escHtml(a.prenom)} ${escHtml(a.nom)}</div>
                </div>
                <select class="attach-label-select" data-id="${a.id}" title="Modifier le type">
                    ${labelOpts(a.label)}
                </select>
                <a href="/api/project_attachments?action=download&id=${a.id}"
                   class="btn btn-ghost btn-sm btn-icon" title="Télécharger" style="flex-shrink:0;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                </a>
                <button class="btn btn-ghost btn-sm btn-icon btn-del-attach"
                        data-id="${a.id}" data-name="${escHtml(a.original_name)}"
                        title="Supprimer" style="flex-shrink:0;color:#e11d48;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
        `).join('');

        // Changement de label → auto-save
        listEl.querySelectorAll('.attach-label-select').forEach(sel => {
            sel.addEventListener('change', async () => {
                sel.classList.add('saving');
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('action',     'update_label');
                fd.append('id',         sel.dataset.id);
                fd.append('label',      sel.value);
                try {
                    const r = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                    const j = await r.json();
                    sel.classList.remove('saving');
                    if (j.success) {
                        sel.classList.add('saved');
                        setTimeout(() => sel.classList.remove('saved'), 1800);
                        // Mettre à jour l'icône si le label modifié est "logo"
                        await loadAndRefreshIcon(projectId);
                    } else {
                        alert(j.message || 'Erreur lors de la mise à jour.');
                    }
                } catch {
                    sel.classList.remove('saving');
                    alert('Erreur réseau.');
                }
            });
        });

        // Suppression avec modale custom
        listEl.querySelectorAll('.btn-del-attach').forEach(btn => {
            btn.addEventListener('click', async () => {
                const confirmed = await showConfirm(btn.dataset.name || 'ce fichier');
                if (!confirmed) return;
                await deleteProjectAttachment(parseInt(btn.dataset.id, 10), projectId);
            });
        });

        // Mettre à jour l'icône avec le logo le plus récent
        updateAccIcon(projectId, json.attachments);

    } catch {
        listEl.innerHTML = `<p style="font-size:12px;color:#e11d48;padding:8px 0;">Erreur réseau.</p>`;
    }
}

/* ── Rafraîchir l'icône après un changement de label ── */
async function loadAndRefreshIcon(projectId) {
    try {
        const res  = await fetch(`/api/project_attachments?project_id=${projectId}`);
        const json = await res.json();
        if (json.success) updateAccIcon(projectId, json.attachments);
    } catch { /* silencieux */ }
}

/* ── Mettre à jour l'icône de l'accordéon avec le logo ── */
function updateAccIcon(projectId, attachments) {
    const iconEl = document.getElementById(`acc-icon-${projectId}`);
    if (!iconEl) return;

    const logo = attachments.find(a => a.label === 'logo');

    if (logo) {
        iconEl.classList.add('acc-icon--logo');
        iconEl.innerHTML = `<img class="acc-icon__img" src="/uploads/project_files/${escHtml(logo.stored_name)}" alt="Logo" />`;
    } else {
        // Aucun logo → revenir à l'icône par défaut
        iconEl.classList.remove('acc-icon--logo');
        iconEl.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>`;
    }
}

/* ── Supprimer un fichier ── */
async function deleteProjectAttachment(id, projectId) {
    const item = document.querySelector(`.attach-item[data-attach-id="${id}"]`);
    if (item) item.style.opacity = '0.4';

    try {
        const fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('action',     'delete');
        fd.append('id',         id);

        const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
        const json = await res.json();

        if (json.success) {
            if (item) item.remove();
            // Si la liste est vide maintenant, afficher le message
            const listEl = document.getElementById('attach-list');
            if (listEl && !listEl.querySelectorAll('.attach-item').length) {
                listEl.innerHTML = `<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:20px 0;">Aucun fichier pour l'instant.</p>`;
            }
        } else {
            alert(json.message || 'Impossible de supprimer le fichier.');
            if (item) item.style.opacity = '1';
        }
    } catch {
        alert('Erreur réseau.');
        if (item) item.style.opacity = '1';
    }
}

/* ── Initialiser l'upload ── */
function initAttachUpload(projectId) {
    const input    = document.getElementById('attach-file-input');
    const progress = document.getElementById('attach-progress');
    if (!input) return;

    input.addEventListener('change', async () => {
        const files = Array.from(input.files);
        if (!files.length) return;

        if (progress) { progress.style.display = 'flex'; progress.textContent = `Envoi de ${files.length} fichier(s)…`; }

        const labelSel = document.getElementById('attach-label-sel');
        const label    = labelSel ? labelSel.value : 'autre';
        const errors   = [];

        for (const file of files) {
            const fd = new FormData();
            fd.append('csrf_token',  CSRF_TOKEN);
            fd.append('project_id',  projectId);
            fd.append('label',       label);
            fd.append('file',        file);

            try {
                const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                const json = await res.json();
                if (!json.success) errors.push(`${file.name} : ${json.message}`);
            } catch {
                errors.push(`${file.name} : Erreur réseau`);
            }
        }

        if (progress) progress.style.display = 'none';
        input.value = ''; // Reset

        if (errors.length) alert('Erreurs lors de l\'envoi :\n' + errors.join('\n'));

        await loadProjectAttachments(projectId);
    });
}
