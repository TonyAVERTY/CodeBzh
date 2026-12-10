/* CodeBzh — Client : onboarding (changement de mot de passe, brief projet) */
(function() {
    const OB_DATA = Actions.pageData('onboarding-data');
    const CSRF = OB_DATA.csrf;
    const step = OB_DATA.onboardingStep;

    const panel1  = document.getElementById('ob-panel-1');
    const panel2  = document.getElementById('ob-panel-2');
    const err1    = document.getElementById('ob-err-1');
    const err2    = document.getElementById('ob-err-2');
    const overlay = document.getElementById('ob-overlay');

    function showError(el, msg) { el.textContent = msg; el.classList.add('show'); }
    function clearError(el) { el.textContent = ''; el.classList.remove('show'); }

    /* ── Transition panel 1 → panel 2 ───────────────────────────────── */
    function goToStep2() {
        panel1.classList.add('hide-left');
        panel2.style.display = '';
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                panel2.classList.remove('hide-right');
            });
        });
        setTimeout(() => { panel1.style.display = 'none'; }, 280);
    }

    /* ── Fermer le canvas ────────────────────────────────────────────── */
    function closeOnboarding() {
        overlay.style.transition = 'opacity .3s ease';
        overlay.style.opacity    = '0';
        setTimeout(() => { overlay.remove(); }, 320);
    }

    /* ── Étape 1 : changement de mot de passe ────────────────────────── */
    if (step === 1) {
        document.getElementById('ob-btn-1').addEventListener('click', async () => {
            clearError(err1);
            const pass    = document.getElementById('ob-new-pass').value;
            const confirm = document.getElementById('ob-confirm-pass').value;

            if (pass.length < 8)       return showError(err1, 'Le mot de passe doit contenir au moins 8 caractères.');
            if (pass !== confirm)       return showError(err1, 'Les deux mots de passe ne correspondent pas.');

            const btn = document.getElementById('ob-btn-1');
            btn.disabled = true; btn.textContent = 'Enregistrement…';

            try {
                const fd = new FormData();
                fd.append('csrf_token',       CSRF);
                fd.append('action',           'change_password');
                fd.append('new_password',     pass);
                fd.append('confirm_password', confirm);

                const res  = await fetch('/api/onboarding', { method: 'POST', body: fd });
                const json = await res.json();

                if (json.success) {
                    goToStep2();
                } else {
                    showError(err1, json.message || 'Une erreur est survenue.');
                    btn.disabled = false; btn.textContent = 'Enregistrer et continuer →';
                }
            } catch {
                showError(err1, 'Erreur réseau. Veuillez réessayer.');
                btn.disabled = false; btn.textContent = 'Enregistrer et continuer →';
            }
        });
    }

    /* ── Étape 2 : brief projet ──────────────────────────────────────── */
    document.getElementById('ob-btn-2')?.addEventListener('click', async () => {
        clearError(err2);
        const nom  = document.getElementById('ob-nom').value.trim();
        const type = document.getElementById('ob-type').value;

        if (!nom)  return showError(err2, 'Le nom du projet est requis.');
        if (!type) return showError(err2, 'Choisissez un type de projet.');

        const btn = document.getElementById('ob-btn-2');
        btn.disabled = true; btn.textContent = 'Envoi en cours…';

        try {
            const fd = new FormData();
            fd.append('csrf_token',        CSRF);
            fd.append('nom',               nom);
            fd.append('type',              type);
            fd.append('description',       document.getElementById('ob-description').value.trim());
            fd.append('specific_features', document.getElementById('ob-features').value.trim());
            fd.append('color_preferences', document.getElementById('ob-colors').value.trim());

            const res  = await fetch('/api/client_project', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.success) {
                closeOnboarding();
                // Petit flash de confirmation
                const alerts = document.getElementById('alerts-container');
                if (alerts) {
                    alerts.innerHTML = `<div style="background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:#6ee7b7;border-radius:10px;padding:12px 16px;font-size:14px;font-weight:500;margin-bottom:16px;">
                        Votre demande de projet a bien été transmise à l'équipe CodeBzh ! Nous vous répondrons sous 24h.
                    </div>`;
                }
            } else {
                showError(err2, json.message || 'Une erreur est survenue.');
                btn.disabled = false; btn.textContent = 'Envoyer mon brief à l\'équipe →';
            }
        } catch {
            showError(err2, 'Erreur réseau. Veuillez réessayer.');
            btn.disabled = false; btn.textContent = 'Envoyer mon brief à l\'équipe →';
        }
    });

    /* Passer l'étape 2 */
    document.getElementById('ob-skip-2')?.addEventListener('click', async () => {
        try {
            const fd = new FormData();
            fd.append('csrf_token', CSRF);
            fd.append('action', 'skip_brief');
            await fetch('/api/onboarding', { method: 'POST', body: fd });
        } catch {}
        closeOnboarding();
    });

    /* Si déjà à l'étape 2 dès le chargement */
    if (step === 2) {
        panel1.style.display = 'none';
        panel2.style.display = '';
        panel2.classList.remove('hide-right');
    }
})();
