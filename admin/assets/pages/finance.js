/* CodeBzh — Admin : finances (documents, charges, simulateur) */
const PAGE_DATA = Actions.pageData();
const CSRF    = PAGE_DATA.csrf;
const CLIENTS = PAGE_DATA.clients;

// Numéros suggérés au chargement de la page (snapshot — le serveur re-vérifie à la création)
const AUTO_NUMS = PAGE_DATA.autoNums;

let _pendingPaidId = null;

/* ── TABS ─────────────────────────────────────────────── */
document.querySelectorAll('[data-main-tab]').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('[data-main-tab]').forEach(b => {
            b.classList.remove('active'); b.setAttribute('aria-selected','false');
        });
        document.querySelectorAll('.main-tab-pane').forEach(p => p.classList.remove('active'));
        btn.classList.add('active'); btn.setAttribute('aria-selected','true');
        const pane = document.getElementById(btn.dataset.mainTab);
        if (pane) pane.classList.add('active');
    });
});

document.querySelectorAll('[data-sub-tab]').forEach(btn => {
    btn.addEventListener('click', () => {
        const parent = btn.closest('.main-tab-pane');
        parent.querySelectorAll('.sub-tab-btn').forEach(b => b.classList.remove('active'));
        parent.querySelectorAll('.sub-tab-pane').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        const pane = document.getElementById(btn.dataset.subTab);
        if (pane) pane.classList.add('active');
    });
});

/* ── TARIF HINTS ──────────────────────────────────────── */
const TARIF = {
    'vitrine-simple':  '<strong>800 – 1 500 €</strong> — Site vitrine simple, jusqu\'à 5 pages.',
    'vitrine-premium': '<strong>1 500 – 3 500 €</strong> — Design sur-mesure, animations, SEO avancé.',
    'backoffice':      '<strong>3 000 – 8 000 €</strong> — Interface d\'administration, gestion de données.',
    'refonte':         '<strong>600 – 2 500 €</strong> — Refonte complète d\'un site existant.',
    'maintenance':     '<strong>50 – 150 €/mois</strong> — Mises à jour, sécurité, support.',
};
function showTarifHint(val) {
    const h = document.getElementById('tarifHint');
    if (val && TARIF[val]) { h.innerHTML = TARIF[val]; h.style.display = 'block'; }
    else                    { h.style.display = 'none'; }
}

/* ── DOC MODAL ────────────────────────────────────────── */
const DOC_LABELS = {devis:'Nouveau devis', facture:'Nouvelle facture', acompte:'Nouvel acompte', abonnement:'Nouvel abonnement'};

function openDocModal(type, row) {
    const isEdit = !!row;
    document.getElementById('modal-doc-title').textContent = isEdit ? 'Modifier le document' : (DOC_LABELS[type] || 'Nouveau document');
    document.getElementById('docForm').reset();
    document.getElementById('doc_type').value = type;
    document.getElementById('doc_id').value   = row ? (row.id || '') : '';

    const today = new Date().toISOString().slice(0,10);
    const in30  = new Date(Date.now() + 30*86400000).toISOString().slice(0,10);
    document.getElementById('doc_date_emission').value = today;
    document.getElementById('doc_date_echeance').value = in30;

    // Aide tarif (devis seulement)
    document.getElementById('tarif-type-group').style.display = (type === 'devis') ? 'block' : 'none';
    document.getElementById('extra-devis').style.display      = (type === 'devis') ? 'block' : 'none';
    document.getElementById('extra-abonnement').style.display = (type === 'abonnement') ? 'block' : 'none';
    document.getElementById('acompte-fields').style.display   = (type === 'acompte') ? 'block' : 'none';

    // Réinitialiser les lignes
    resetItems();

    // Pré-remplir le numéro auto pour les nouveaux documents
    if (!isEdit) {
        document.getElementById('doc_numero').value = AUTO_NUMS[type] || '';
    }

    // Préremplir si édition
    if (row) {
        if (row.client_id)     { document.getElementById('doc_client_id').value = row.client_id; showClientInfo(row.client_id); loadDocProjects(row.client_id, row.project_id); }
        if (row.numero_doc)    document.getElementById('doc_numero').value       = row.numero_doc;
        if (row.montant)       document.getElementById('doc_montant').value      = row.montant;
        if (row.description)   document.getElementById('doc_description').value  = row.description;
        if (row.status)        document.getElementById('doc_statut').value       = row.status;
        if (row.date_emission) document.getElementById('doc_date_emission').value = row.date_emission.substring(0,10);
        if (row.date_echeance) document.getElementById('doc_date_echeance').value = row.date_echeance.substring(0,10);
        if (row.notes)         document.getElementById('doc_notes').value        = row.notes;
        if (row.conditions)    document.getElementById('doc_conditions').value   = row.conditions;

        // Charger les lignes items
        if (row.items_json) {
            try {
                const items = JSON.parse(row.items_json);
                if (Array.isArray(items)) {
                    items.forEach(it => addItemLine(it.designation || '', it.quantite || 1, it.prix_unitaire || 0));
                    calcItemsTotal();
                }
            } catch(e) {}
        }
    }

    document.getElementById('docSubmitBtn').textContent = isEdit ? 'Enregistrer les modifications' : 'Enregistrer';
    openModal('modal-doc');
}

/* ── ITEMS LIGNES ─────────────────────────────────────── */
let itemCount = 0;
function resetItems() {
    document.getElementById('items-tbody').innerHTML = '';
    itemCount = 0;
    document.getElementById('items-total').textContent = '0,00 €';
    document.getElementById('doc_montant').value = '';
}

function addItemLine(designation = '', quantite = 1, prix = 0) {
    const idx  = itemCount++;
    const tbody = document.getElementById('items-tbody');
    const tr   = document.createElement('tr');
    tr.dataset.item = idx;
    tr.innerHTML = `
        <td><input type="text"   class="item-desig" placeholder="Description de la prestation…" value="${escHtml(String(designation))}"></td>
        <td><input type="number" class="item-qty"   min="0.01" step="0.01" value="${parseFloat(String(quantite)) || 1}" data-input="calcItemsTotal"></td>
        <td><input type="number" class="item-pu"    min="0"    step="0.01" value="${parseFloat(String(prix)) || ''}" placeholder="0.00" data-input="calcItemsTotal"></td>
        <td class="item-total" style="text-align:right;font-size:.82rem;font-weight:600;color:#374151;padding:.4rem .35rem;">0,00 €</td>
        <td style="text-align:center;">
            <button type="button" data-click="removeItem" data-args='["$this"]' style="background:none;border:none;cursor:pointer;color:#9ca3af;padding:.25rem;" title="Supprimer">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </td>
    `;
    tbody.appendChild(tr);
    calcItemsTotal();
}

function removeItem(btn) {
    btn.closest('tr').remove();
    calcItemsTotal();
}

function calcItemsTotal() {
    let total = 0;
    document.querySelectorAll('#items-tbody tr').forEach(tr => {
        const qty = parseFloat(tr.querySelector('.item-qty')?.value) || 0;
        const pu  = parseFloat(tr.querySelector('.item-pu')?.value)  || 0;
        const sub = qty * pu;
        total += sub;
        const cell = tr.querySelector('.item-total');
        if (cell) cell.textContent = fmtEur(sub);
    });
    document.getElementById('items-total').textContent = fmtEur(total);
    if (total > 0) document.getElementById('doc_montant').value = total.toFixed(2);
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

/* ── CLIENT → PROJECTS + INFO ─────────────────────────── */
document.getElementById('doc_client_id').addEventListener('change', function () {
    loadDocProjects(this.value, null);
    showClientInfo(this.value);
});

async function loadDocProjects(clientId, selectedId) {
    const sel = document.getElementById('doc_projet_id');
    sel.innerHTML = '<option value="">Chargement…</option>';
    if (!clientId) { sel.innerHTML = '<option value="">— Aucun projet —</option>'; return; }
    try {
        const res  = await fetch(`/api/clients?action=projects&client_id=${clientId}`);
        const data = await res.json();
        sel.innerHTML = '<option value="">— Aucun projet —</option>';
        (data.projects || []).forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id; opt.textContent = p.titre || p.nom;
            if (selectedId && p.id == selectedId) opt.selected = true;
            sel.appendChild(opt);
        });
    } catch(e) {
        sel.innerHTML = '<option value="">— Erreur —</option>';
    }
}

function showClientInfo(clientId) {
    const c = CLIENTS.find(x => x.id == clientId);
    const w = document.getElementById('client-info-preview');
    if (!c) { w.style.display = 'none'; return; }
    document.getElementById('ci_company').textContent = c.company || (c.prenom + ' ' + c.nom);
    document.getElementById('ci_email').textContent   = c.email  || '';
    document.getElementById('ci_phone').textContent   = c.phone  || '';
    w.style.display = 'block';
}

/* ── ACOMPTE CALC ──────────────────────────────────────── */
function calcAcompte() {
    const pct   = parseFloat(document.getElementById('acompte_pct').value)   || 0;
    const total = parseFloat(document.getElementById('acompte_total').value) || 0;
    if (pct > 0 && total > 0) {
        document.getElementById('doc_montant').value = (pct / 100 * total).toFixed(2);
    }
}
document.getElementById('acompte_pct').addEventListener('input', calcAcompte);

/* ── SUBMIT DOC ────────────────────────────────────────── */
document.getElementById('docForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd   = new FormData(this);
    const body = Object.fromEntries(fd.entries());
    body.csrf_token = CSRF;
    body.action     = body.doc_id ? 'update' : 'create';
    if (body.doc_id) body.finance_id = body.doc_id;

    // Collecter les lignes items
    const items = [];
    document.querySelectorAll('#items-tbody tr').forEach(tr => {
        const desig = tr.querySelector('.item-desig')?.value.trim() || '';
        const qty   = parseFloat(tr.querySelector('.item-qty')?.value) || 0;
        const pu    = parseFloat(tr.querySelector('.item-pu')?.value)  || 0;
        if (desig || qty || pu) items.push({designation: desig, quantite: qty, prix_unitaire: pu});
    });
    if (items.length > 0) body.items_json = JSON.stringify(items);

    const btn = document.getElementById('docSubmitBtn');
    btn.disabled = true; btn.textContent = 'Enregistrement…';

    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body),
    });
    const data = await res.json();
    if (data.success) {
        closeModal('modal-doc');
        window.location.reload();
    } else {
        alert('Erreur : ' + (data.error || 'inconnue'));
        btn.disabled = false; btn.textContent = body.doc_id ? 'Enregistrer les modifications' : 'Enregistrer';
    }
});

/* ── MARK PAID ─────────────────────────────────────────── */
function markPaid(id) {
    _pendingPaidId = id;
    openModal('modal-paid');
}
document.getElementById('confirmPaidBtn').addEventListener('click', async () => {
    if (!_pendingPaidId) return;
    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'update_status', id: _pendingPaidId, statut: 'paye', csrf_token: CSRF}),
    });
    const data = await res.json();
    if (data.success) {
        const row = document.querySelector(`tr[data-id="${_pendingPaidId}"]`);
        if (row) {
            const pill = row.querySelector('.status-pill');
            if (pill) { pill.className = 'status-pill pill-paye'; pill.textContent = 'Payé'; }
            row.querySelector('.btn-paid')?.remove();
        }
        closeModal('modal-paid');
    } else { alert('Erreur : ' + (data.error || 'inconnue')); }
});

/* ── DELETE DOC ────────────────────────────────────────── */
async function deleteDoc(id) {
    if (!confirm('Supprimer ce document définitivement ?')) return;
    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'delete', id, csrf_token: CSRF}),
    });
    const data = await res.json();
    if (data.success) {
        document.querySelector(`tr[data-id="${id}"]`)?.remove();
    } else { alert('Erreur : ' + (data.error || 'inconnue')); }
}

/* ── GENERATE DOC ──────────────────────────────────────── */
function generateDoc(id) {
    window.open(`/admin/document?id=${id}`, '_blank');
}

/* ── CHARGES ───────────────────────────────────────────── */
function openChargeModal(ch) {
    document.getElementById('modal-charge-title').textContent = ch ? 'Modifier la charge' : 'Ajouter une charge';
    document.getElementById('chargeForm').reset();
    document.getElementById('charge_id').value = ch ? ch.id : '';
    if (ch) {
        document.getElementById('ch_nom').value         = ch.nom         || '';
        document.getElementById('ch_montant').value     = ch.montant     || '';
        document.getElementById('ch_periodicite').value = ch.periodicite || 'mensuel';
        document.getElementById('ch_categorie').value   = ch.categorie   || 'Autre';
        document.getElementById('ch_notes').value       = ch.notes       || '';
    }
    document.getElementById('chargeSubmitBtn').textContent = ch ? 'Enregistrer les modifications' : 'Ajouter';
    openModal('modal-charge');
}

document.getElementById('chargeForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd   = new FormData(this);
    const body = Object.fromEntries(fd.entries());
    body.csrf_token = CSRF;
    body.action     = body.charge_id ? 'update_charge' : 'create_charge';
    if (body.charge_id) body.id = body.charge_id;

    const btn = document.getElementById('chargeSubmitBtn');
    btn.disabled = true; btn.textContent = 'Enregistrement…';

    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body),
    });
    const data = await res.json();
    if (data.success) { closeModal('modal-charge'); window.location.reload(); }
    else { alert('Erreur : ' + (data.error || 'inconnue')); btn.disabled = false; btn.textContent = body.charge_id ? 'Enregistrer les modifications' : 'Ajouter'; }
});

async function deleteCharge(id) {
    if (!confirm('Supprimer cette charge ?')) return;
    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'delete_charge', id, csrf_token: CSRF}),
    });
    const data = await res.json();
    if (data.success) { document.querySelector(`tr[data-charge-id="${id}"]`)?.remove(); }
    else { alert('Erreur : ' + (data.error || 'inconnue')); }
}

async function toggleCharge(id, newState) {
    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'toggle_charge', id, is_active: newState, csrf_token: CSRF}),
    });
    const data = await res.json();
    if (data.success) window.location.reload();
    else alert('Erreur : ' + (data.error || 'inconnue'));
}

/* ── CONFIG ENTREPRISE ─────────────────────────────────── */
document.getElementById('formConfig').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd   = new FormData(this);
    const body = Object.fromEntries(fd.entries());
    body.csrf_token = CSRF;
    body.action     = 'save_config';

    const btn = document.getElementById('btnSaveConfig');
    btn.disabled = true; btn.textContent = 'Enregistrement…';

    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body),
    });
    const data = await res.json();
    btn.disabled = false;
    if (data.success) {
        btn.textContent = 'Enregistré !';
        setTimeout(() => { btn.textContent = 'Enregistrer la configuration'; }, 2200);
    } else {
        btn.textContent = 'Enregistrer la configuration';
        alert('Erreur : ' + (data.error || 'inconnue'));
    }
});

/* ── SIMULATOR ─────────────────────────────────────────── */
function fmtEur(n) {
    return new Intl.NumberFormat('fr-FR', {style:'currency', currency:'EUR'}).format(n);
}

function updateSimulator() {
    const ca      = parseFloat(document.getElementById('sim_ca').value)          || 0;
    const cotis   = parseFloat(document.getElementById('sim_cotis').value)       || 0;
    const ir      = parseFloat(document.getElementById('sim_ir').value)          || 0;
    const cfe     = parseFloat(document.getElementById('sim_cfe').value)         || 0;
    const charges = parseFloat(document.getElementById('sim_charges_pro').value) || 0;

    const mCotis   = ca * cotis / 100;
    const mIr      = ca * ir    / 100;
    const mCfe     = cfe / 12;
    const mNet     = ca - mCotis - mIr - mCfe - charges;
    const pct      = ca > 0 ? Math.round(mNet / ca * 100) : 0;

    document.getElementById('sr_ca').textContent         = fmtEur(ca);
    document.getElementById('sr_cotis_pct').textContent  = cotis.toLocaleString('fr-FR');
    document.getElementById('sr_cotis').textContent      = '− ' + fmtEur(mCotis);
    document.getElementById('sr_ir_pct').textContent     = ir.toLocaleString('fr-FR');
    document.getElementById('sr_ir').textContent         = '− ' + fmtEur(mIr);
    document.getElementById('sr_cfe').textContent        = '− ' + fmtEur(mCfe);
    document.getElementById('sr_charges').textContent    = '− ' + fmtEur(charges);
    document.getElementById('sr_net').textContent        = fmtEur(mNet);

    const pctWrap = document.getElementById('sr_pct_wrap');
    if (ca > 0) {
        document.getElementById('sr_pct').textContent = pct + '%';
        pctWrap.style.display = 'block';
    } else {
        pctWrap.style.display = 'none';
    }

    const alert = document.getElementById('sim_alert');
    const msg   = document.getElementById('sim_alert_msg');
    if (mNet < 0) {
        msg.textContent = 'Revenu net négatif avec ce CA. Vérifiez vos charges et taux.';
        alert.style.display = 'block';
    } else if (ca * 12 > 36800) {
        msg.textContent = 'Avec ce CA mensuel, vous risquez de dépasser le seuil TVA (36 800 €/an).';
        alert.style.display = 'block';
    } else {
        alert.style.display = 'none';
    }
}

async function saveSimConfig() {
    const body = {
        csrf_token:       CSRF,
        action:           'save_config',
        taux_cotisations: document.getElementById('sim_cotis').value,
        taux_ir:          document.getElementById('sim_ir').value,
        cfe_annuel:       document.getElementById('sim_cfe').value,
    };
    const res  = await fetch('/api/finance', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body),
    });
    const data = await res.json();
    if (data.success) alert('Taux enregistrés.');
    else alert('Erreur : ' + (data.error || 'inconnue'));
}

/* ── INIT ───────────────────────────────────────────────── */
initMobileSidebar();
initModals();
initNotificationPanel();
updateConvListBadges();
updateSimulator();

// Actions déclenchées par data-click / data-input / data-change (voir /assets/js/actions.js)
Actions.register({
    openDocModal, openChargeModal, toggleCharge, deleteCharge, updateSimulator, saveSimConfig,
    showTarifHint, addItemLine, calcAcompte, calcItemsTotal, removeItem, markPaid, generateDoc, deleteDoc,
});
