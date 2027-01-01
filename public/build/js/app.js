/*
 * Script commun de l'interface (sans dépendance, remplace jQuery, Bootstrap JS, Switchery, DataTables et Gentelella).
 *   Aqua.post(url, données) : POST avec le jeton CSRF (<meta name="csrf-token">), données = FormData, formulaire ou objet
 *   Aqua.showTab('#id')     : affiche un onglet (.nav-tabs a[data-toggle="tab"])
 *   showLoader(texte) / hideLoader() : aquarium avec « Enregistrement… » ou le texte donné (formulaires : data-loader="…")
 * Menu latéral réduit (mémorisé), onglets mémorisés dans l'URL, interrupteurs enregistrés en AJAX, barres de progression,
 * bouton Run des crons, horloge de la barre du haut, messages flash, tableaux triables / filtrables (table[data-table]).
 */
(function () {
    'use strict';

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function body(data) {
        if (data instanceof HTMLFormElement) {
            return new FormData(data);
        }
        if (data instanceof FormData || data == null) {
            return data || new FormData();
        }
        var form = new FormData();
        Object.keys(data).forEach(function (k) { form.append(k, data[k]); });
        return form;
    }

    /** POST AJAX : renvoie une promesse de { ok, status, data } (data = JSON ou texte). */
    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            body: body(data),
            credentials: 'same-origin',
            headers: {'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (r) {
            var type = r.headers.get('Content-Type') || '';
            return (type.indexOf('json') >= 0 ? r.json() : r.text()).then(function (data) {
                return {ok: r.ok, status: r.status, data: data};
            });
        });
    }

    function message(res) {
        var d = res.data;
        return (d && typeof d === 'object' ? d.message : d) || ('Erreur ' + res.status);
    }

    function showLoader(text) {
        var mask = document.querySelector('.loading-mask');
        if (mask) {
            mask.querySelector('.reef-loader-text').textContent = typeof text === 'string' && text ? text : 'Enregistrement…';
            mask.style.display = 'flex';
        }
    }

    function hideLoader() {
        var mask = document.querySelector('.loading-mask');
        if (mask) { mask.style.display = ''; }
    }

    function on(type, selector, handler) {
        document.addEventListener(type, function (e) {
            var el = e.target.closest && e.target.closest(selector);
            if (el) { handler.call(el, e, el); }
        });
    }

    // ---- onglets : .nav-tabs a[data-toggle="tab"] + .tab-pane, onglet mémorisé dans l'URL (#id) ----
    function showTab(target) {
        var link = typeof target === 'string'
            ? document.querySelector('.nav-tabs a[data-toggle="tab"][href="' + target + '"]')
            : target;
        if (!link) {
            return false;
        }
        var pane = document.querySelector(link.getAttribute('href'));
        var tabs = link.closest('.nav-tabs');
        if (!pane || !tabs) {
            return false;
        }
        tabs.querySelectorAll('li').forEach(function (li) { li.classList.remove('active'); });
        tabs.querySelectorAll('a[data-toggle="tab"]').forEach(function (a) { a.setAttribute('aria-selected', 'false'); });
        link.closest('li').classList.add('active');
        link.setAttribute('aria-selected', 'true');
        Array.prototype.forEach.call(pane.parentNode.children, function (p) {
            if (p.classList.contains('tab-pane')) { p.classList.remove('active', 'in'); }
        });
        pane.classList.add('active', 'in');
        link.dispatchEvent(new CustomEvent('tab:shown', {bubbles: true}));
        return true;
    }

    on('click', '.nav-tabs a[data-toggle="tab"]', function (e, link) {
        e.preventDefault();
        if (showTab(link)) {
            history.replaceState(null, '', link.getAttribute('href'));
        }
    });

    function showTabFromHash() {
        var shown = false;
        if (location.hash.length > 1) {
            try { shown = showTab(location.hash); } catch (err) { /* ancre qui n'est pas un sélecteur valide */ }
        }
        return shown;
    }
    window.addEventListener('hashchange', showTabFromHash);

    // ---- interrupteurs enregistrés dès qu'on les bascule ----
    function saveSwitch(form) {
        showLoader();
        post(form.action, form).then(function (res) {
            if (!res.ok) { window.alert('Enregistrement impossible : ' + message(res)); }
        }, function () {
            window.alert('Impossible de joindre le serveur.');
        }).then(hideLoader);
    }
    // Actions rapides de l'accueil, sections d'interrupteurs de la page Configuration
    on('change', '#actions-rapides .js-switch, .status-form .js-switch', function (e, input) {
        saveSwitch(input.form);
    });

    // ---- bouton Run (liste des crons) ----
    on('click', '.btn-run', function (e, btn) {
        e.preventDefault();
        showLoader('Exécution en cours…');
        post(btn.getAttribute('data-url'), {file: btn.getAttribute('data-file')}).then(function (res) {
            window.alert(message(res));
        }, function () {
            window.alert('Impossible de joindre le serveur.');
        }).then(hideLoader);
    });

    // ---- menu latéral réduit / déplié, préférence mémorisée ----
    // téléphone : nav-sm = menu ouvert par-dessus la page, refermé en touchant à côté, jamais mémorisé
    var phone = window.matchMedia('(max-width: 767px)');
    function setMenu(small) {
        document.body.classList.toggle('nav-sm', small);
        document.body.classList.toggle('nav-md', !small);
        if (!phone.matches) {
            try { localStorage.setItem('myreefpi-nav', small ? 'sm' : 'md'); } catch (err) { /* stockage indisponible */ }
        }
        window.dispatchEvent(new Event('resize'));
    }
    on('click', '#menu_toggle', function (e) {
        e.preventDefault();
        setMenu(!document.body.classList.contains('nav-sm'));
    });
    document.addEventListener('click', function (e) {
        // le voile est dessiné par .main_container : rien de la page n'est actionné dessous
        if (phone.matches && document.body.classList.contains('nav-sm') && e.target.classList.contains('main_container')) {
            setMenu(false);
        }
    });
    window.addEventListener('pageshow', function (e) {
        if (e.persisted && phone.matches) { setMenu(false); } // retour arrière de Safari : page rendue telle quelle
    });

    // ---- thème : Auto (réglage de l'appareil) → Sombre → Clair, mémorisé ----
    var THEMES = {auto: 'automatique', dark: 'sombre', light: 'clair'};
    function applyTheme(choice) {
        var dark = choice === 'dark' || (choice === 'auto' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
        var before = document.documentElement.getAttribute('data-theme');
        document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
        document.documentElement.setAttribute('data-theme-choice', choice);
        var btn = document.getElementById('reef-theme');
        if (btn) {
            btn.title = 'Thème : ' + THEMES[choice];
            btn.setAttribute('aria-label', 'Thème : ' + THEMES[choice] + ' (changer)');
        }
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) { meta.content = dark ? '#031D33' : '#0B5C80'; }
        // graphiques : couleurs fixées au rendu, la page est rechargée si le thème change
        if (before && before !== (dark ? 'dark' : 'light') && document.querySelector('.reef-chart-box canvas')) {
            location.reload();
        }
    }
    function themeChoice() {
        try { return localStorage.getItem('myreefpi-theme') || localStorage.getItem('aqua-theme') || 'auto'; } catch (e) { return 'auto'; }
    }
    on('click', '#reef-theme', function () {
        var order = ['auto', 'dark', 'light'];
        var next = order[(order.indexOf(themeChoice()) + 1) % order.length];
        try { localStorage.setItem('myreefpi-theme', next); } catch (e) { /* stockage indisponible */ }
        applyTheme(next);
    });
    if (window.matchMedia) {
        matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
            if (themeChoice() === 'auto') { applyTheme('auto'); }
        });
    }

    // ---- actualiser la page (téléphone, appli de l'écran d'accueil) ----
    // Le Pi doit répondre avant de recharger : sinon l'appli resterait sur une page d'erreur, sans moyen d'en sortir.
    on('click', '#reef-refresh', function () {
        var btn = document.getElementById('reef-refresh');
        if (document.querySelector('form.has-unsaved') && !window.confirm('Des réglages modifiés ne sont pas enregistrés. Actualiser quand même ?')) {
            return;
        }
        btn.classList.add('is-loading');
        var abort = new AbortController(), timer = setTimeout(function () { abort.abort(); }, 10000);
        fetch(btn.getAttribute('data-url'), {cache: 'no-store', signal: abort.signal}).then(function (r) {
            if (!r.ok) { throw new Error(r.status); }
            location.reload();
        }).catch(function () {
            btn.classList.remove('is-loading');
            window.alert('MyReefPi ne répond pas. Vérifie la connexion, puis réessaie.');
        }).finally(function () { clearTimeout(timer); });
    });

    // ---- horloge de la barre du haut : date, heure, secondes, jour / nuit (plage d'éclairage du refuge) ----
    function clock() {
        var el = document.getElementById('reef-clock');
        if (!el) {
            return;
        }
        var now = new Date();
        var pad = function (v) { return ('0' + v).slice(-2); };
        var hm = pad(now.getHours()) + ':' + pad(now.getMinutes());
        var start = el.getAttribute('data-start') || '22:30', end = el.getAttribute('data-end') || '10:00';
        var night = start === end ? false : (start < end ? (hm >= start && hm < end) : (hm >= start || hm < end));
        document.getElementById('clock-date').textContent = now.toLocaleDateString('fr-FR', {weekday: 'long', day: 'numeric', month: 'long'});
        document.getElementById('clock-hm').textContent = hm;
        document.getElementById('clock-s').textContent = pad(now.getSeconds());
        el.classList.toggle('is-night', night);
        el.title = night ? 'Éclairage du refuge actif (' + start + ' → ' + end + ')' : 'Jour';
        setTimeout(clock, 1000 - now.getMilliseconds());
    }

    // ---- barres de progression (data-transitiongoal = pourcentage) ----
    function progressBars() {
        document.querySelectorAll('.progress-bar[data-transitiongoal]').forEach(function (bar) {
            var goal = Math.max(0, Math.min(100, parseFloat(bar.getAttribute('data-transitiongoal')) || 0));
            requestAnimationFrame(function () { bar.style.width = goal + '%'; });
        });
    }

    // ---- tableaux : recherche, tri par colonne, pagination (table[data-table], tri initial data-order="colonne,asc|desc") ----
    function dataTable(table) {
        var tbody = table.tBodies[0];
        var rows = Array.prototype.slice.call(tbody.rows);
        var heads = Array.prototype.slice.call(table.tHead.rows[0].cells);
        var order = (table.getAttribute('data-order') || '0,desc').split(',');
        var state = {col: +order[0], dir: order[1] === 'asc' ? 1 : -1, size: 10, page: 0, query: ''};
        var top = document.createElement('div'), bottom = document.createElement('div');
        top.className = 'dt-top';
        bottom.className = 'dt-bottom';
        top.innerHTML = '<label>Afficher <select class="form-control input-sm"><option selected>10</option><option>25</option>'
            + '<option>50</option><option>100</option></select> lignes</label>'
            + '<label>Rechercher <input type="search" class="form-control input-sm"></label>';
        bottom.innerHTML = '<span class="dt-info"></span><span class="dt-pages"></span>';
        table.parentNode.insertBefore(top, table);
        table.parentNode.insertBefore(bottom, table.nextSibling);

        function key(row) {
            var text = row.cells[state.col] ? row.cells[state.col].textContent.trim() : '';
            var n = parseFloat(text.replace(',', '.'));
            return /^-?[\d.,]+$/.test(text) && !isNaN(n) ? n : text.toLowerCase();
        }

        function render() {
            var q = state.query.toLowerCase();
            var found = rows.filter(function (r) { return !q || r.textContent.toLowerCase().indexOf(q) >= 0; });
            found.sort(function (a, b) {
                var ka = key(a), kb = key(b);
                return (ka < kb ? -1 : ka > kb ? 1 : 0) * state.dir;
            });
            var pages = Math.max(1, Math.ceil(found.length / state.size));
            state.page = Math.min(state.page, pages - 1);
            var from = state.page * state.size, shown = found.slice(from, from + state.size);
            tbody.textContent = '';
            shown.forEach(function (r) { tbody.appendChild(r); });
            if (!shown.length) {
                tbody.innerHTML = '<tr><td colspan="' + heads.length + '" class="dt-empty">Aucune donnée</td></tr>';
            }
            heads.forEach(function (th, i) {
                th.classList.toggle('dt-asc', i === state.col && state.dir === 1);
                th.classList.toggle('dt-desc', i === state.col && state.dir === -1);
                th.setAttribute('aria-sort', i === state.col ? (state.dir === 1 ? 'ascending' : 'descending') : 'none');
            });
            bottom.querySelector('.dt-info').textContent = found.length
                ? 'Lignes ' + (from + 1) + ' à ' + (from + shown.length) + ' sur ' + found.length + (q ? ' (filtrées sur ' + rows.length + ')' : '')
                : (q ? '0 ligne sur ' + rows.length : '');
            var nav = bottom.querySelector('.dt-pages');
            nav.textContent = '';
            if (pages > 1) {
                var add = function (label, page, disabled, current) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'btn btn-default btn-xs' + (current ? ' active' : '');
                    b.textContent = label;
                    b.disabled = disabled;
                    if (current) { b.setAttribute('aria-current', 'page'); }
                    b.addEventListener('click', function () { state.page = page; render(); });
                    nav.appendChild(b);
                };
                add('‹ Précédent', state.page - 1, state.page === 0);
                for (var p = 0; p < pages; p++) {
                    if (p === 0 || p === pages - 1 || Math.abs(p - state.page) <= 2) {
                        add(String(p + 1), p, false, p === state.page);
                    } else if (Math.abs(p - state.page) === 3) {
                        nav.appendChild(document.createTextNode(' … '));
                    }
                }
                add('Suivant ›', state.page + 1, state.page === pages - 1);
            }
        }

        heads.forEach(function (th, i) {
            th.classList.add('dt-sortable');
            th.tabIndex = 0;
            var sort = function () {
                state.dir = state.col === i ? -state.dir : 1;
                state.col = i;
                render();
            };
            th.addEventListener('click', sort);
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); }
            });
        });
        // lignes actualisées (live.js) : tri, page et recherche conservés
        table.addEventListener('live:rows', function (e) { rows = e.detail; render(); });
        top.querySelector('select').addEventListener('change', function () { state.size = +this.value; state.page = 0; render(); });
        top.querySelector('input').addEventListener('input', function () { state.query = this.value.trim(); state.page = 0; render(); });
        render();
    }

    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(themeChoice());
        // onglet ouvert par l'URL : la page reste en haut (sinon le navigateur saute à l'ancre et masque les onglets)
        if (showTabFromHash()) {
            window.addEventListener('load', function () { window.scrollTo(0, 0); });
            requestAnimationFrame(function () { window.scrollTo(0, 0); });
        }
        clock();
        progressBars();
        document.querySelectorAll('table[data-table]').forEach(dataTable);
        // messages flash : retirés au bout de 3,5 s
        setTimeout(function () {
            document.querySelectorAll('.right_col .messages').forEach(function (m) { m.remove(); });
        }, 3500);
    });

    /**
     * Marche tenue par la page (Start / Stop) : Start (data-url se terminant par « start »), confirmation au serveur
     * chaque seconde (« keep » : le watchdog du service GPIO coupe le relais en 3 s si la page se ferme), chrono au
     * dixième de seconde, Stop (« stop »). opts : start, stop, timer (sélecteurs), running (texte), data() (champs
     * envoyés), visible (Start et Stop toujours affichés), started() au démarrage, done(res, timer, fmt, erreur) à l'arrêt.
     */
    function heldRun(box, opts) {
        var start = box.querySelector(opts.start), stop = box.querySelector(opts.stop), timer = box.querySelector(opts.timer);
        var keep = null, tick = null, t0 = 0;
        var url = function (step) { return box.getAttribute('data-url').replace(/start$/, step); };
        var fmt = function (s) { return (Math.round(s * 10) / 10).toFixed(1).replace('.', ',') + ' s'; };
        var data = function () { return opts.data ? opts.data() : {}; };
        // opts.visible : Start et Stop toujours affichés (activés / désactivés), sinon l'un remplace l'autre
        function show(running) {
            if (opts.visible) { start.disabled = running; stop.disabled = !running; }
            else { start.hidden = running; stop.hidden = !running; stop.disabled = false; }
        }
        var error = function (res) { return (res.data && typeof res.data === 'object' && res.data.error) || (!res.ok && message(res)); };
        function end(res) {
            clearInterval(keep); clearInterval(tick); keep = tick = null;
            show(false);
            opts.done(res, timer, fmt, error(res));
        }
        start.addEventListener('click', function () {
            timer.textContent = 'Démarrage…';
            start.disabled = true;
            post(url('start'), data()).then(function (res) {
                start.disabled = false;
                if (error(res)) { timer.textContent = error(res); return; }
                if (opts.started) { opts.started(); }
                show(true); t0 = Date.now();
                tick = setInterval(function () { timer.textContent = opts.running + ' · ' + fmt((Date.now() - t0) / 1000); }, 100);
                keep = setInterval(function () {
                    post(url('keep'), {}).then(function (r) { if (keep && (error(r) || (r.data && r.data.running === false))) { end(r); } });
                }, 1000);
            }, function () { start.disabled = false; timer.textContent = 'Serveur injoignable'; });
        });
        stop.addEventListener('click', function () {
            stop.disabled = true;
            clearInterval(tick); tick = null;
            post(url('stop'), data()).then(end, function () { end({ok: false, status: 0, data: {error: 'Serveur injoignable : la pompe / le moteur est coupé par sécurité en 3 s.'}}); });
        });
        // page quittée pendant la marche : arrêt demandé (sinon le watchdog coupe le relais en 3 s)
        window.addEventListener('pagehide', function () { if (keep) { post(url('stop'), data()); } });
    }

    window.Aqua = {post: post, showTab: showTab, message: message, on: on, heldRun: heldRun};
    window.showLoader = showLoader;
    window.hideLoader = hideLoader;
})();
