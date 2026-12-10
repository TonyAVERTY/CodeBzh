/* CodeBzh — Admin : portfolio (liste, édition, tri) */
/* ── Config ─────────────────────────────────────────────────────────────── */
const PAGE_DATA = Actions.pageData();
const CSRF = PAGE_DATA.csrf;
let PROJECTS = PAGE_DATA.projects;

/* ── Canvas ─────────────────────────────────────────────────────────────── */
const overlay  = document.getElementById('canvas-overlay');
const drawer   = document.getElementById('canvas-drawer');
const titleEl  = document.getElementById('canvas-title');
const subEl    = document.getElementById('canvas-subtitle');
const errEl    = document.getElementById('canvas-error');
const submitBtn= document.getElementById('canvas-submit');

function openCanvas() {
    overlay.classList.add('open');
    drawer.classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCanvas() {
    overlay.classList.remove('open');
    drawer.classList.remove('open');
    document.body.style.overflow = '';
    errEl.style.display = 'none';
}
overlay.addEventListener('click', closeCanvas);
document.getElementById('canvas-close').addEventListener('click', closeCanvas);
document.getElementById('canvas-cancel').addEventListener('click', closeCanvas);
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCanvas(); });

/* ── Image preview ──────────────────────────────────────────────────────── */
const imgInput    = document.getElementById('f-image');
const imgPreview  = document.getElementById('img-preview');
const imgExisting = document.getElementById('img-existing');
const imgPlaceholder = document.getElementById('img-placeholder');
const imgRemoveBtn   = document.getElementById('img-remove');
const removeHidden   = document.getElementById('f-remove-image');

imgInput.addEventListener('change', () => {
    const file = imgInput.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        imgExisting.src = e.target.result;
        imgExisting.style.display = 'block';
        imgPlaceholder.style.display = 'none';
        removeHidden.value = '0';
    };
    reader.readAsDataURL(file);
});

imgPreview.addEventListener('click', e => {
    if (e.target === imgPreview || e.target === imgPlaceholder || imgPlaceholder.contains(e.target)) {
        imgInput.click();
    }
});

imgRemoveBtn.addEventListener('click', e => {
    e.stopPropagation();
    imgExisting.src = '';
    imgExisting.style.display = 'none';
    imgPlaceholder.style.display = 'block';
    imgInput.value = '';
    removeHidden.value = '1';
});

function setImage(url) {
    if (url) {
        imgExisting.src = url;
        imgExisting.style.display = 'block';
        imgPlaceholder.style.display = 'none';
    } else {
        imgExisting.src = '';
        imgExisting.style.display = 'none';
        imgPlaceholder.style.display = 'block';
    }
    removeHidden.value = '0';
    imgInput.value = '';
}

/* ── Ouvrir en mode création ────────────────────────────────────────────── */
function openCreate() {
    document.getElementById('f-id').value = '';
    document.getElementById('f-nom').value = '';
    document.getElementById('f-link').value = '';
    document.getElementById('f-description').value = '';
    document.getElementById('f-order').value = '0';
    document.getElementById('f-active').checked = true;
    setImage(null);
    titleEl.textContent = 'Nouvelle réalisation';
    subEl.textContent   = 'Tous les champs marqués * sont obligatoires.';
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Ajouter au portfolio';
    openCanvas();
}

/* ── Ouvrir en mode édition ─────────────────────────────────────────────── */
function openEdit(id) {
    const p = PROJECTS.find(x => x.id == id);
    if (!p) return;
    document.getElementById('f-id').value = p.id;
    document.getElementById('f-nom').value = p.nom;
    document.getElementById('f-link').value = p.link;
    document.getElementById('f-description').value = p.description || '';
    document.getElementById('f-order').value = p.display_order || '0';
    document.getElementById('f-active').checked = p.is_active == 1;
    setImage(p.image || null);
    titleEl.textContent = 'Modifier la réalisation';
    subEl.textContent   = p.nom;
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Enregistrer les modifications';
    openCanvas();
}

document.getElementById('btn-add').addEventListener('click', openCreate);
document.querySelectorAll('.btn-edit').forEach(b => b.addEventListener('click', () => openEdit(b.dataset.id)));

/* ── Soumission ─────────────────────────────────────────────────────────── */
submitBtn.addEventListener('click', async () => {
    errEl.style.display = 'none';
    const id   = document.getElementById('f-id').value;
    const nom  = document.getElementById('f-nom').value.trim();
    const link = document.getElementById('f-link').value.trim();

    if (!nom)  return showErr('Le nom du projet est requis.');
    if (!link) return showErr('L\'URL du site est requise.');
    if (!/^https?:\/\//i.test(link)) return showErr('L\'URL doit commencer par https://');

    const fd = new FormData();
    fd.append('csrf_token',    CSRF);
    fd.append('_ajax',         '1');
    fd.append('action',        id ? 'update' : 'create');
    if (id) fd.append('id', id);
    fd.append('nom',           nom);
    fd.append('link',          link);
    fd.append('description',   document.getElementById('f-description').value.trim());
    fd.append('display_order', document.getElementById('f-order').value);
    if (document.getElementById('f-active').checked) fd.append('is_active', '1');
    if (document.getElementById('f-remove-image').value === '1') fd.append('remove_image', '1');
    const imgFile = document.getElementById('f-image').files[0];
    if (imgFile) fd.append('image', imgFile);

    submitBtn.disabled = true;
    submitBtn.textContent = 'Enregistrement…';

    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            closeCanvas();
            showFlash(json.message);
            if (id) {
                // Mettre à jour dans PROJECTS
                const idx = PROJECTS.findIndex(x => x.id == id);
                if (idx !== -1 && json.project) PROJECTS[idx] = json.project;
            } else {
                if (json.project) PROJECTS.unshift(json.project);
            }
            renderGrid();
        } else {
            showErr(json.message || 'Une erreur est survenue.');
        }
    } catch {
        showErr('Erreur réseau. Veuillez réessayer.');
    }
    submitBtn.disabled = false;
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Enregistrer';
});

/* ── Toggle actif/inactif ───────────────────────────────────────────────── */
document.addEventListener('click', async e => {
    const btn = e.target.closest('.btn-toggle');
    if (!btn) return;
    const id = btn.dataset.id;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('_ajax', '1');
    fd.append('action', 'toggle');
    fd.append('id', id);
    btn.disabled = true;
    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            const idx = PROJECTS.findIndex(x => x.id == id);
            if (idx !== -1) PROJECTS[idx].is_active = json.is_active;
            renderGrid();
            showFlash(json.is_active ? 'Réalisation activée.' : 'Réalisation masquée.');
        }
    } catch {}
    btn.disabled = false;
});

/* ── Supprimer ──────────────────────────────────────────────────────────── */
document.addEventListener('click', async e => {
    const btn = e.target.closest('.btn-delete');
    if (!btn) return;
    if (!confirm(`Supprimer « ${btn.dataset.nom} » du portfolio ?`)) return;
    const id = btn.dataset.id;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('_ajax', '1');
    fd.append('action', 'delete');
    fd.append('id', id);
    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            PROJECTS = PROJECTS.filter(x => x.id != id);
            renderGrid();
            showFlash(json.message);
        }
    } catch {}
});

/* ── Render grid ────────────────────────────────────────────────────────── */
function renderGrid() {
    const grid = document.getElementById('pf-grid');
    // Mettre à jour le compteur
    const n = PROJECTS.length;
    document.getElementById('count-label').textContent = n + ' projet' + (n > 1 ? 's' : '');

    if (n === 0) {
        grid.innerHTML = `<div class="empty-pf" style="grid-column:1/-1">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <h3>Aucune réalisation</h3>
            <p>Ajoutez votre premier projet pour qu'il apparaisse sur la page d'accueil.</p>
        </div>`;
        return;
    }

    grid.innerHTML = PROJECTS.map(p => `
        <div class="pf-card" data-id="${p.id}">
            <div class="pf-card__thumb">
                ${p.image
                    ? `<img src="${escHtml(p.image)}" alt="" loading="lazy" />`
                    : `<div class="pf-card__thumb-placeholder"><svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Sans image</div>`
                }
                <span class="pf-card__badge ${p.is_active ? 'on' : 'off'}">${p.is_active ? 'Actif' : 'Masqué'}</span>
                ${p.display_order > 0 ? `<span class="pf-card__order">${p.display_order}</span>` : ''}
            </div>
            <div class="pf-card__body">
                <div class="pf-card__name">${escHtml(p.nom)}</div>
                <a href="${escHtml(p.link)}" target="_blank" rel="noopener" class="pf-card__link">${escHtml(p.link)}</a>
                ${p.description ? `<p class="pf-card__desc">${escHtml(p.description)}</p>` : ''}
            </div>
            <div class="pf-card__footer">
                <button class="btn btn-sm btn-secondary btn-toggle" data-id="${p.id}" title="${p.is_active ? 'Masquer' : 'Activer'}">
                    ${p.is_active
                        ? '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg> Masquer'
                        : '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg> Activer'
                    }
                </button>
                <div style="display:flex;gap:6px;">
                    <button class="btn btn-sm btn-secondary btn-edit" data-id="${p.id}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Modifier
                    </button>
                    <button class="btn btn-sm btn-danger btn-delete" data-id="${p.id}" data-nom="${escHtml(p.nom)}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
        </div>
    `).join('');
}

/* ── Helpers ─────────────────────────────────────────────────────────────── */
function escHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function showErr(msg) {
    errEl.textContent = msg;
    errEl.style.display = 'block';
    errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function showFlash(msg) {
    const el = document.getElementById('flash-success');
    el.textContent = msg;
    el.style.display = 'block';
    clearTimeout(el._t);
    el._t = setTimeout(() => { el.style.display = 'none'; }, 4000);
}
