/*
 * Actualisation des pages sans rechargement : la page affichée est relue en arrière-plan (en-tête X-Live) et seuls les
 * blocs marqués dont le contenu a changé côté serveur sont remplacés.
 *   data-live="clé"       : contenu et attributs du bloc (clé unique dans la page ; jamais autour d'un champ de réglage)
 *   data-live-attrs="clé" : attributs seulement (ex. couleur d'une carte qui contient un formulaire)
 *   <tbody data-live> d'un table[data-table] : lignes confiées au tableau (tri, page et recherche conservés, app.js)
 * Rien n'est touché pendant une saisie, un clic, un enregistrement ou une bulle d'aide ouverte. Pause si l'onglet est masqué.
 * Événements : live:before (avant remplacement) et live:after (après), émis sur le bloc (graphiques, reef-charts.js).
 */
(function () {
    'use strict';
    var PERIOD = 5000, SELECTOR = '[data-live], [data-live-attrs]';
    if (!window.fetch || !window.DOMParser || !document.querySelector(SELECTOR)) {
        return;
    }
    var seen = {}, epoch = 0, pressed = false, failures = 0, notice = null;

    function key(el) {
        return el.hasAttribute('data-live') ? 'c:' + el.getAttribute('data-live') : 'a:' + el.getAttribute('data-live-attrs');
    }

    function attributes(el) {
        return Array.prototype.map.call(el.attributes, function (a) { return a.name + '=' + a.value; }).join('\n');
    }

    /** contenu envoyé par le serveur, sans les jetons CSRF (différents à chaque réponse) */
    function signature(el) {
        if (!el.hasAttribute('data-live')) {
            return attributes(el);
        }
        var copy = el.cloneNode(true);
        copy.querySelectorAll('input[name="_token"]').forEach(function (i) { i.removeAttribute('value'); });
        return attributes(el) + '\n' + copy.innerHTML;
    }

    // référence : page reçue, avant que app.js ne la modifie (tableaux, barres) au DOMContentLoaded
    document.querySelectorAll(SELECTOR).forEach(function (el) { seen[key(el)] = signature(el); });

    // action de l'utilisateur : réponse en route ignorée, bloc concerné repris du serveur au passage suivant
    ['click', 'change', 'input', 'submit'].forEach(function (type) {
        document.addEventListener(type, function (e) {
            epoch++;
            var el = e.target.closest && e.target.closest('[data-live]');
            if (el) { seen[key(el)] = null; }
        }, true);
    });
    document.addEventListener('pointerdown', function () { pressed = true; }, true);
    ['pointerup', 'pointercancel'].forEach(function (type) {
        document.addEventListener(type, function () { setTimeout(function () { pressed = false; }, 300); }, true);
    });

    function saving() {
        var mask = document.querySelector('.loading-mask');
        return pressed || (mask && mask.style.display === 'flex') || document.querySelector('.right_col .is-busy');
    }

    function inUse(el) {
        return el.querySelector(':focus-visible, .reef-info[aria-expanded="true"]') !== null;
    }

    function copyAttributes(from, to) {
        Array.prototype.slice.call(to.attributes).forEach(function (a) { if (!from.hasAttribute(a.name)) { to.removeAttribute(a.name); } });
        Array.prototype.forEach.call(from.attributes, function (a) { if (to.getAttribute(a.name) !== a.value) { to.setAttribute(a.name, a.value); } });
    }

    function replace(el, fresh) {
        copyAttributes(fresh, el);
        if (!el.hasAttribute('data-live')) {
            return;
        }
        var table = el.tagName === 'TBODY' && el.closest('table[data-table]');
        if (table) {
            table.dispatchEvent(new CustomEvent('live:rows', {detail: Array.prototype.slice.call(fresh.rows)}));
            return;
        }
        el.dispatchEvent(new CustomEvent('live:before', {bubbles: true}));
        // bulles d'aide déjà ouvertes une fois : rattachées au <body>, à retirer avec leur icône
        el.querySelectorAll('.reef-info').forEach(function (i) { if (i._reefPop) { i._reefPop.remove(); } });
        // barres de progression : directement à leur valeur, sans repartir de 0
        fresh.querySelectorAll('.progress-bar[data-transitiongoal]').forEach(function (bar) {
            bar.style.width = Math.max(0, Math.min(100, parseFloat(bar.getAttribute('data-transitiongoal')) || 0)) + '%';
        });
        el.replaceChildren.apply(el, Array.prototype.slice.call(fresh.childNodes));
        el.dispatchEvent(new CustomEvent('live:after', {bubbles: true}));
    }

    function apply(html) {
        var page = new DOMParser().parseFromString(html, 'text/html'), fresh = {};
        page.querySelectorAll(SELECTOR).forEach(function (el) { fresh[key(el)] = el; });
        document.querySelectorAll(SELECTOR).forEach(function (el) {
            var k = key(el), next = fresh[k];
            if (!next) {
                return;
            }
            var sign = signature(next);
            if (sign === seen[k] || (el.hasAttribute('data-live') && inUse(el))) {
                return; // inchangé, ou en cours d'utilisation : repris au passage suivant
            }
            seen[k] = sign;
            replace(el, next);
        });
    }

    function warn(text) {
        if (!text) {
            if (notice) { notice.remove(); notice = null; }
            return;
        }
        if (!notice) {
            notice = document.createElement('div');
            notice.className = 'alert alert-warning';
            notice.setAttribute('role', 'status');
            document.querySelector('.right_col').prepend(notice);
        }
        notice.textContent = text;
    }

    function tick() {
        if (document.hidden || saving()) {
            setTimeout(tick, 1000);
            return;
        }
        var started = Date.now(), at = epoch;
        fetch(location.href.split('#')[0], {headers: {'X-Live': '1'}, cache: 'no-store', credentials: 'same-origin'})
            .then(function (r) {
                if (r.redirected) { throw new Error('session'); }
                if (!r.ok) { throw new Error(String(r.status)); }
                return r.text();
            })
            .then(function (html) {
                failures = 0;
                warn('');
                if (at === epoch && !saving()) { apply(html); }
            })
            .catch(function (e) {
                failures++;
                if (e.message === 'session') { warn('Session expirée : recharger la page pour se reconnecter.'); }
                else if (failures >= 3) { warn('Serveur injoignable : les valeurs affichées ne sont plus à jour. Nouvel essai en cours…'); }
            })
            .then(function () {
                // Pi chargé : on espace (jamais plus d'un cinquième du temps passé à relire la page)
                setTimeout(tick, Math.max(PERIOD, 4 * (Date.now() - started)));
            });
    }
    setTimeout(tick, PERIOD);
    // retour sur l'onglet : tick() repasse chaque seconde quand la page est masquée, donc à jour en 1 à 2 s
})();
