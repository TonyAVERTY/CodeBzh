/**
 * CodeBzh — main.js
 * Vanilla ES6+ — no dependencies
 */
'use strict';

const $ = (s, ctx = document) => ctx.querySelector(s);
const $$ = (s, ctx = document) => [...ctx.querySelectorAll(s)];

/* ============================================================
   1. MOBILE NAV
   ============================================================ */
function initMobileNav() {
  const toggle = $('#nav-toggle');
  const nav    = $('#main-nav');
  if (!toggle || !nav) return;

  const open  = () => { nav.classList.add('open'); toggle.setAttribute('aria-expanded','true');  document.body.style.overflow='hidden'; };
  const close = () => { nav.classList.remove('open'); toggle.setAttribute('aria-expanded','false'); document.body.style.overflow=''; };

  toggle.addEventListener('click', () => toggle.getAttribute('aria-expanded')==='true' ? close() : open());
  document.addEventListener('keydown', e => e.key==='Escape' && nav.classList.contains('open') && (close(), toggle.focus()));
  document.addEventListener('click', e => nav.classList.contains('open') && !nav.contains(e.target) && !toggle.contains(e.target) && close());
  $$('a[href^="#"]', nav).forEach(a => a.addEventListener('click', close));
}

/* ============================================================
   2. STICKY HEADER
   ============================================================ */
function initStickyHeader() {
  const header = $('#header');
  if (!header) return;
  const update = () => header.classList.toggle('scrolled', window.scrollY > 60);
  update();
  window.addEventListener('scroll', update, { passive: true });
}

/* ============================================================
   3. SMOOTH SCROLL
   ============================================================ */
function initSmoothScroll() {
  document.addEventListener('click', e => {
    const link = e.target.closest('a[href^="#"]');
    if (!link) return;
    const target = document.querySelector(link.getAttribute('href'));
    if (!target) return;
    e.preventDefault();
    const offset = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 72;
    const top = target.getBoundingClientRect().top + window.scrollY - offset;
    window.scrollTo({ top, behavior: 'smooth' });
  });
}

/* ============================================================
   4. HERO H1 — SPLIT LINE ANIMATION
   ============================================================ */
function initHeroTitle() {
  const lines = $$('.h1-line__inner');
  if (!lines.length) return;
  // Stagger each line
  lines.forEach((line, i) => {
    setTimeout(() => line.classList.add('revealed'), 400 + i * 200);
  });
}

/* ============================================================
   5. SCROLL REVEAL (IntersectionObserver)
   ============================================================ */
function initScrollReveal() {
  const targets = $$('.reveal, .reveal-left');
  if (!targets.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      const el = entry.target;
      const delay = parseInt(el.dataset.delay || 0);
      setTimeout(() => el.classList.add('revealed'), delay);
      observer.unobserve(el);
    });
  }, { threshold: 0.1, rootMargin: '0px 0px -60px 0px' });

  targets.forEach(el => observer.observe(el));
}

/* ============================================================
   6. STAGGER — children of .stagger parent
   ============================================================ */
function initStagger() {
  const parents = $$('.stagger');
  if (!parents.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      $$('.reveal, .reveal-left', entry.target).forEach(child => child.classList.add('revealed'));
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });

  parents.forEach(p => observer.observe(p));
}

/* ============================================================
   7. COUNTER ANIMATION
   ============================================================ */
function initCounters() {
  const counters = $$('[data-count]');
  if (!counters.length) return;

  function easeOutQuart(t) { return 1 - Math.pow(1 - t, 4); }

  function animateCounter(el) {
    const target  = parseInt(el.dataset.count, 10);
    const suffix  = el.dataset.suffix || '';
    const duration = 1600;
    const start   = performance.now();

    function step(now) {
      const elapsed  = now - start;
      const progress = Math.min(elapsed / duration, 1);
      const value    = Math.round(easeOutQuart(progress) * target);
      el.textContent = value + suffix;
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      animateCounter(entry.target);
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.5 });

  counters.forEach(el => observer.observe(el));
}

/* ============================================================
   8. STAT CARD accent line trigger
   ============================================================ */
function initStatCards() {
  const cards = $$('.stat-card');
  if (!cards.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('revealed');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.3 });

  cards.forEach(c => observer.observe(c));
}

/* ============================================================
   9. ACTIVE NAV LINK (highlight on scroll)
   ============================================================ */
function initActiveNav() {
  const sections = $$('section[id], div[id]');
  const links    = $$('.nav__link[href^="#"]');
  if (!sections.length || !links.length) return;

  const headerH = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 72;

  function update() {
    let current = '';
    sections.forEach(section => {
      if (window.scrollY >= section.offsetTop - headerH - 40) {
        current = section.id;
      }
    });
    links.forEach(link => {
      link.classList.toggle('active', link.getAttribute('href') === `#${current}`);
    });
  }

  window.addEventListener('scroll', update, { passive: true });
  update();
}

/* ============================================================
   10. FAQ ACCORDION — multi-open, fluid animation
   ============================================================ */
function initFAQ() {
  const items = $$('.faq-item');
  if (!items.length) return;

  items.forEach(item => {
    const btn    = $('.faq-question', item);
    const answer = $('.faq-item__answer', item);
    if (!btn || !answer) return;

    btn.addEventListener('click', () => {
      const willOpen = btn.getAttribute('aria-expanded') !== 'true';
      btn.setAttribute('aria-expanded', String(willOpen));
      answer.classList.toggle('open', willOpen);
    });
  });
}

/* ============================================================
   11. CONTACT FORM
   ============================================================ */
function initContactForm() {
  const form       = $('#contact-form');
  const successCard = $('#form-success');
  const resetBtn   = $('#form-reset-btn');
  const submit     = $('#form-submit');
  if (!form) return;

  // Bouton "Envoyer un autre message"
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      successCard.hidden = true;
      form.hidden = false;
      form.reset();
      submit.disabled = false;
      submit.textContent = 'Envoyer ma demande';
    });
  }

  // Fetch and inject CSRF token from server
  let _csrfToken = '';
  let _recaptchaKey = '';

  // reCAPTCHA v3 : chargé seulement si le serveur fournit une clé
  function loadRecaptcha(key) {
    _recaptchaKey = key;
    const s = document.createElement('script');
    s.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
    s.async = true;
    document.head.appendChild(s);
  }

  function recaptchaToken() {
    if (!_recaptchaKey) return Promise.resolve('');
    // Script bloqué (bloqueur de pub, réseau) : jeton vide, le serveur renverra un message clair
    return new Promise(resolve => {
      if (!window.grecaptcha) return resolve('');
      const timer = setTimeout(() => resolve(''), 10000);
      const done  = token => { clearTimeout(timer); resolve(token || ''); };
      grecaptcha.ready(() => {
        try {
          grecaptcha.execute(_recaptchaKey, { action: 'contact' }).then(done, () => done(''));
        } catch {
          done('');
        }
      });
    });
  }
  (async () => {
    try {
      const res  = await fetch('/api/csrf');
      const data = await res.json();
      if (data.success && data.token) {
        _csrfToken = data.token;
        // Inject hidden field (or update existing)
        let field = form.querySelector('input[name="csrf_token"]');
        if (!field) {
          field = document.createElement('input');
          field.type = 'hidden';
          field.name = 'csrf_token';
          form.appendChild(field);
        }
        field.value = _csrfToken;
      }
      if (data.recaptchaSiteKey) loadRecaptcha(data.recaptchaSiteKey);
    } catch { /* silently skip — server will reject without token */ }
  })();

  function showError(inputId, msg) {
    const err = $(`#${inputId}-error`);
    const inp = $(`#${inputId}`);
    if (err) err.textContent = msg;
    if (inp) inp.classList.add('error');
  }
  function clearErrors() {
    $$('.form-error').forEach(e => e.textContent = '');
    $$('.form-input').forEach(i => i.classList.remove('error'));
  }
  // ── Auto-formatage téléphone : XX XX XX XX XX ────────────────────────────
  const phoneInput = $('#telephone');
  if (phoneInput) {
    phoneInput.addEventListener('input', () => {
      // Ne garder que les chiffres, max 10
      const digits    = phoneInput.value.replace(/\D/g, '').slice(0, 10);
      // Insérer un espace tous les 2 chiffres
      const formatted = digits.replace(/(\d{2})(?=\d)/g, '$1 ');
      phoneInput.value = formatted;
    });
    // Empêcher la saisie de lettres directement au clavier
    phoneInput.addEventListener('keydown', e => {
      const allowed = ['Backspace','Delete','Tab','ArrowLeft','ArrowRight','Home','End'];
      if (!allowed.includes(e.key) && !/^\d$/.test(e.key)) e.preventDefault();
    });
  }

  function validate() {
    let valid = true;
    const nom     = $('#nom');
    const email   = $('#email');
    const tel     = $('#telephone');
    const message = $('#message');

    if (!nom?.value.trim())   { showError('nom', 'Veuillez indiquer votre nom.'); valid = false; }

    // Email — le @ est obligatoire
    if (!email?.value.trim()) {
      showError('email', 'Veuillez indiquer votre adresse e-mail.'); valid = false;
    } else if (!email.value.includes('@')) {
      showError('email', 'L\'adresse e-mail doit contenir un @.'); valid = false;
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
      showError('email', 'Adresse e-mail invalide (ex : nom@domaine.fr).'); valid = false;
    }

    // Téléphone — facultatif mais si rempli : exactement 10 chiffres
    if (tel?.value.trim()) {
      const digits = tel.value.replace(/\D/g, '');
      if (digits.length !== 10) {
        showError('telephone', 'Numéro invalide — 10 chiffres requis (ex : 06 12 34 56 78).'); valid = false;
      }
    }

    if (!message?.value.trim()) { showError('message', 'Veuillez écrire votre message.'); valid = false; }
    else if (message.value.trim().length < 10) { showError('message', 'Message trop court (10 caractères min.).'); valid = false; }
    return valid;
  }

  /* ── Toast helper ───────────────────────────────────────────── */
  function showToast(title, msg, type) {
    // Remove any existing toast
    const existing = document.getElementById('cbzh-toast');
    if (existing) existing.remove();

    const isSuccess = type !== 'error';
    const iconColor = isSuccess ? '#6ee7b7' : '#fda4af';
    const iconBorder = isSuccess ? 'rgba(16,185,129,.35)' : 'rgba(225,29,72,.35)';
    const iconBg = isSuccess ? 'rgba(16,185,129,.12)' : 'rgba(225,29,72,.12)';
    const iconPath = isSuccess
      ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>'
      : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>';

    const toast = document.createElement('div');
    toast.id = 'cbzh-toast';
    toast.className = 'toast-notification';
    toast.setAttribute('role', 'alert');
    toast.setAttribute('aria-live', 'polite');
    toast.innerHTML = `
      <div class="toast-icon" style="background:${iconBg};border-color:${iconBorder};">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="${iconColor}" xmlns="http://www.w3.org/2000/svg">${iconPath}</svg>
      </div>
      <div class="toast-body">
        <div class="toast-title">${title}</div>
        <div class="toast-msg">${msg}</div>
      </div>
      <button class="toast-close" aria-label="Fermer">&times;</button>
    `;
    document.body.appendChild(toast);

    // Close button
    toast.querySelector('.toast-close').addEventListener('click', () => dismissToast(toast));

    // Animate in
    requestAnimationFrame(() => {
      requestAnimationFrame(() => toast.classList.add('toast-in'));
    });

    // Auto-dismiss after 6s
    const timer = setTimeout(() => dismissToast(toast), 6000);
    toast._timer = timer;
  }

  function dismissToast(toast) {
    clearTimeout(toast._timer);
    toast.classList.remove('toast-in');
    toast.classList.add('toast-out');
    toast.addEventListener('transitionend', () => toast.remove(), { once: true });
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    clearErrors();
    if (!validate()) return;

    submit.disabled = true;
    submit.textContent = 'Envoi en cours…';

    try {
      const data = new FormData(form);
      data.set('recaptcha_token', await recaptchaToken());
      const res  = await fetch('/contact', { method: 'POST', body: data });
      const json = await res.json();

      if (json.success) {
        // Masquer le formulaire, afficher la carte de confirmation
        form.hidden = true;
        if (successCard) successCard.hidden = false;
      } else {
        submit.disabled = false;
        submit.textContent = 'Envoyer ma demande';
        showToast(
          'Envoi impossible',
          json.message || json.error || 'Une erreur est survenue. Veuillez réessayer.',
          'error'
        );
      }
    } catch {
      submit.disabled = false;
      submit.textContent = 'Envoyer ma demande';
      showToast(
        'Erreur réseau',
        'La connexion a échoué. Vérifiez votre connexion internet et réessayez.',
        'error'
      );
    }
  });

  // Live clear on input
  $$('.form-input', form).forEach(input => {
    input.addEventListener('input', () => {
      input.classList.remove('error');
      const errEl = $(`#${input.id}-error`);
      if (errEl) errEl.textContent = '';
    });
  });
}

/* ============================================================
   12. PORTFOLIO — chargement dynamique depuis le back-office
   ============================================================ */
async function initPortfolio() {
  const grid = $('#portfolio-grid');
  if (!grid) return;

  const section = grid.closest('section');

  try {
    const res  = await fetch('/api/portfolio_public', { cache: 'no-store' });
    const data = await res.json();
    if (!data.success || !Array.isArray(data.projects) || !data.projects.length) return;

    if (section) section.removeAttribute('hidden');
    const navReal = document.getElementById('nav-realisations');
    if (navReal) navReal.removeAttribute('hidden');

    // Build cards
    const frag = document.createDocumentFragment();
    data.projects.forEach((p, i) => {
      const article = document.createElement('article');
      article.className = 'portfolio-card reveal';
      article.style.transitionDelay = `${i * 80}ms`;

      const safeName = (p.nom || 'Projet').replace(/[<>]/g, '');
      const safeDesc = (p.description || '').replace(/[<>]/g, '');
      const safeLink = (p.link || '#').replace(/"/g, '&quot;');
      const titleId  = `port-dyn-${p.id || i}-title`;
      article.setAttribute('aria-labelledby', titleId);

      let visualHTML;
      if (p.image) {
        const safeImg = String(p.image).replace(/"/g, '&quot;');
        visualHTML = `
          <div class="portfolio-card__visual portfolio-card__visual--image">
            <img src="${safeImg}" alt="Aperçu — ${safeName}" loading="lazy" decoding="async" />
          </div>`;
      } else {
        // Live preview via iframe (scaled). Click overlay opens the link.
        visualHTML = `
          <div class="portfolio-card__visual portfolio-card__visual--live" aria-hidden="true">
            <div class="portfolio-live">
              <iframe src="${safeLink}" loading="lazy" tabindex="-1" sandbox="allow-same-origin" title="Aperçu en direct"></iframe>
            </div>
            <span class="portfolio-live__badge">Aperçu en direct</span>
          </div>`;
      }

      article.innerHTML = `
        ${visualHTML}
        <div class="portfolio-card__content">
          <div class="portfolio-card__type">Réalisation</div>
          <h3 class="portfolio-card__title" id="${titleId}">${safeName}</h3>
          <p class="portfolio-card__desc">${safeDesc}</p>
          <a href="${safeLink}" class="link-arrow" target="_blank" rel="noopener noreferrer">
            Voir le site <span aria-hidden="true">→</span>
          </a>
        </div>`;
      frag.appendChild(article);
    });

    // Replace static placeholders with dynamic content
    grid.innerHTML = '';
    grid.appendChild(frag);

    // Re-trigger reveal observer for newly added cards
    if (typeof IntersectionObserver !== 'undefined') {
      const obs = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('revealed');
            obs.unobserve(entry.target);
          }
        });
      }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
      $$('.portfolio-card', grid).forEach(c => obs.observe(c));
    }
  } catch { /* silent — keep static fallback */ }
}

/* ============================================================
   13. SERVICE CARD — hover reveal details
   ============================================================ */
function initServiceCards() {
  // Features list is already visible — just ensure smooth stagger on reveal
  $$('.service-card.reveal').forEach((card, i) => {
    card.dataset.delay = String(i * 80);
  });
}

/* ============================================================
   INIT
   ============================================================ */
document.addEventListener('DOMContentLoaded', () => {
  initMobileNav();
  initStickyHeader();
  initSmoothScroll();
  initHeroTitle();
  initScrollReveal();
  initStagger();
  initCounters();
  initStatCards();
  initActiveNav();
  initFAQ();
  initContactForm();
  initPortfolio();
  initServiceCards();
});

/* Tracking anonyme des visites (RGPD : IP hachée côté serveur, aucune donnée personnelle) */
fetch('/api/track', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ page: location.pathname })
}).catch(() => {});
