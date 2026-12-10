/* CodeBzh — Admin : fiche projet (pièces jointes, modale de suppression) */
/* ════════════════════════════════════════════════════════════
   PIÈCES JOINTES — Admin
════════════════════════════════════════════════════════════ */
const PAGE_DATA    = Actions.pageData();
const ADMIN_CSRF   = PAGE_DATA.csrf;
const ADMIN_PID    = PAGE_DATA.projectId;

Actions.register({
    showDeleteModal() { document.getElementById('modal-delete').style.display = 'flex'; },
    hideDeleteModal() { document.getElementById('modal-delete').style.display = 'none'; },
});

const labelNames = { charte: 'Charte', logo: 'Logo', maquette: 'Maquette', autre: 'Autre' };

function escH(s) {
    return String(s)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtSz(b) {
    b = parseInt(b,10);
    if (b < 1024)    return b + ' o';
    if (b < 1048576) return (b/1024).toFixed(1) + ' Ko';
    return (b/1048576).toFixed(1) + ' Mo';
}
function fileIco(mime) {
    if (!mime) return '📎';
    if (mime.startsWith('image/')) return '🖼️';
    if (mime === 'application/pdf') return '📄';
    if (mime.includes('word') || mime.includes('document')) return '📝';
    if (mime.includes('excel') || mime.includes('spreadsheet') || mime === 'text/csv') return '📊';
    if (mime.includes('zip') || mime.includes('rar') || mime.includes('7z')) return '🗜️';
    return '📎';
}

function attachRowHTML(a) {
    const isClient = a.uploader_role === 'client';
    const date = a.created_at ? a.created_at.replace('T',' ').substring(0,16) : '';
    return `
    <div class="attach-row" data-id="${a.id}" style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--c-border);border-radius:8px;margin-bottom:6px;background:var(--c-light);">
        <div style="font-size:18px;flex-shrink:0;">${fileIco(a.mime_type)}</div>
        <div style="flex:1;min-width:0;">
            <div style="font-size:13px;font-weight:600;color:var(--c-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escH(a.original_name)}">${escH(a.original_name)}</div>
            <div style="font-size:11px;color:var(--c-muted);">
                ${fmtSz(a.file_size)}
                · ${escH(a.prenom)} ${escH(a.nom)}
                ${isClient ? '<span style="color:var(--c-purple);font-weight:600;">(client)</span>' : ''}
                · ${escH(date)}
            </div>
        </div>
        <span style="font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;background:#ede9fe;color:#6d28d9;white-space:nowrap;flex-shrink:0;">
            ${escH(labelNames[a.label] || a.label)}
        </span>
        <a href="/api/project_attachments?action=download&id=${a.id}"
           class="btn btn-sm btn-ghost btn-icon" title="Télécharger" style="flex-shrink:0;">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        </a>
        <button type="button" class="btn btn-sm btn-ghost btn-icon btn-del-attach" data-id="${a.id}" title="Supprimer" style="flex-shrink:0;color:#e11d48;">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>
    </div>`;
}

function bindDeleteButtons() {
    document.querySelectorAll('#admin-attach-list .btn-del-attach').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Supprimer ce fichier définitivement ?')) return;
            const id  = parseInt(btn.dataset.id, 10);
            const row = btn.closest('.attach-row');
            if (row) row.style.opacity = '0.4';

            try {
                const fd = new FormData();
                fd.append('csrf_token', ADMIN_CSRF);
                fd.append('action',     'delete');
                fd.append('id',         id);

                const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                const json = await res.json();

                if (json.success) {
                    if (row) row.remove();
                    const listEl = document.getElementById('admin-attach-list');
                    if (listEl && !listEl.querySelector('.attach-row')) {
                        listEl.innerHTML = '<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:16px 0;">Aucune pièce jointe.</p>';
                    }
                } else {
                    alert(json.message || 'Impossible de supprimer.');
                    if (row) row.style.opacity = '1';
                }
            } catch {
                alert('Erreur réseau.');
                if (row) row.style.opacity = '1';
            }
        });
    });
}

// Bind les boutons déjà présents (rendu PHP)
bindDeleteButtons();

// ── Upload ──────────────────────────────────────────────────
document.getElementById('admin-attach-input')?.addEventListener('change', async function () {
    const files    = Array.from(this.files);
    if (!files.length) return;

    const progress = document.getElementById('admin-attach-progress');
    const labelSel = document.getElementById('admin-attach-label');
    const label    = labelSel ? labelSel.value : 'autre';
    const listEl   = document.getElementById('admin-attach-list');

    if (progress) { progress.style.display = 'flex'; }

    const errors = [];

    for (const file of files) {
        const fd = new FormData();
        fd.append('csrf_token',  ADMIN_CSRF);
        fd.append('project_id',  ADMIN_PID);
        fd.append('label',       label);
        fd.append('file',        file);

        try {
            const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.success) {
                // Retirer le message "Aucune pièce jointe" si présent
                const empty = listEl?.querySelector('p');
                if (empty && !listEl.querySelector('.attach-row')) empty.remove();

                // Insérer la nouvelle ligne en haut
                if (listEl) {
                    listEl.insertAdjacentHTML('afterbegin', attachRowHTML(json.attachment));
                    bindDeleteButtons();
                }
            } else {
                errors.push(`${file.name} : ${json.message}`);
            }
        } catch {
            errors.push(`${file.name} : Erreur réseau`);
        }
    }

    if (progress) progress.style.display = 'none';
    this.value = '';

    if (errors.length) alert('Erreurs :\n' + errors.join('\n'));
});
