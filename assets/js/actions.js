/**
 * CodeBzh — Actions déclaratives, compatibles avec une CSP sans 'unsafe-inline'
 *
 * Remplace les attributs onclick / oninput / onchange / onsubmit :
 *
 *   data-click="nom"   data-input="nom"   data-change="nom"
 *       → appelle la fonction enregistrée par la page via Actions.register({ nom })
 *         (seules les fonctions enregistrées sont appelables)
 *   data-args='[1, "texte"]'
 *       → arguments JSON ; "$this" = l'élément, "$value" = sa valeur
 *   data-confirm="Message ?"
 *       → demande confirmation avant le clic (bouton, lien) ou l'envoi (formulaire)
 *   data-autosubmit
 *       → soumet le formulaire parent quand la valeur change
 *   data-href="/chemin"
 *       → navigation au clic (cartes cliquables)
 *
 * Données serveur : <script type="application/json" id="page-data"> (non exécuté),
 * lues avec Actions.pageData().
 */
(function () {
    'use strict';

    var registry = Object.create(null);

    function closest(target, selector) {
        return target && target.closest ? target.closest(selector) : null;
    }

    function resolveArgs(el) {
        var raw = el.getAttribute('data-args');
        if (!raw) {
            return [];
        }
        var args;
        try {
            args = JSON.parse(raw);
        } catch (e) {
            console.error('Actions : data-args invalide', raw);
            return null;
        }
        if (!Array.isArray(args)) {
            args = [args];
        }
        return args.map(function (a) {
            if (a === '$this') { return el; }
            if (a === '$value') { return el.value; }
            return a;
        });
    }

    function dispatch(type, ev) {
        var attr = 'data-' + type;
        var el = closest(ev.target, '[' + attr + ']');
        if (!el) {
            return;
        }
        var name = el.getAttribute(attr);
        var fn = registry[name];
        if (typeof fn !== 'function') {
            console.error('Actions : action inconnue « ' + name + ' »');
            return;
        }
        var args = resolveArgs(el);
        if (args === null) {
            return;
        }
        if (fn.apply(el, args) === false) {
            ev.preventDefault();
        }
    }

    // Confirmation : en phase de capture, pour bloquer avant toute autre action
    document.addEventListener('click', function (ev) {
        var el = closest(ev.target, '[data-confirm]');
        if (el && el.tagName !== 'FORM' && !window.confirm(el.getAttribute('data-confirm'))) {
            ev.preventDefault();
            ev.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (form.hasAttribute && form.hasAttribute('data-confirm') && !window.confirm(form.getAttribute('data-confirm'))) {
            ev.preventDefault();
            ev.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('click', function (ev) {
        dispatch('click', ev);
        if (ev.defaultPrevented) {
            return;
        }
        var link = closest(ev.target, '[data-href]');
        // Un vrai lien ou bouton à l'intérieur de la carte garde son propre comportement
        if (link && !closest(ev.target, 'a, button, input, select, textarea, label')) {
            window.location.href = link.getAttribute('data-href');
        }
    });

    document.addEventListener('input', function (ev) { dispatch('input', ev); });

    document.addEventListener('change', function (ev) {
        dispatch('change', ev);
        var el = ev.target;
        if (el.hasAttribute && el.hasAttribute('data-autosubmit') && el.form) {
            el.form.submit();
        }
    });

    window.Actions = {
        register: function (map) {
            Object.keys(map).forEach(function (k) { registry[k] = map[k]; });
        },
        pageData: function (id) {
            var el = document.getElementById(id || 'page-data');
            return el ? JSON.parse(el.textContent) : {};
        }
    };
})();
