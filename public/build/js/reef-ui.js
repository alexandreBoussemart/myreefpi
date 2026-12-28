/*
 * Bulles d'aide « i » (templates/_partials/info.html.twig).
 * La bulle est rattachée au <body> (au-dessus de la barre du haut et des panneaux) puis placée
 * au-dessus de l'icône s'il y a la place, sinon en dessous, et recalée dans la largeur de l'écran.
 */
(function () {
    'use strict';
    var TOP_BAR = 64, GAP = 12, EDGE = 10, current = null;

    function place(icon, pop) {
        var r = icon.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight;
        var vw = document.documentElement.clientWidth, vh = document.documentElement.clientHeight;
        var cx = r.left + r.width / 2;

        var below = r.top - GAP - h < TOP_BAR && r.bottom + GAP + h <= vh;
        var top = below ? r.bottom + GAP : r.top - GAP - h;
        var left = Math.min(Math.max(cx - 28, EDGE), vw - w - EDGE);

        pop.style.top = Math.round(top) + 'px';
        pop.style.left = Math.round(left) + 'px';
        pop.style.setProperty('--arrow-x', Math.round(Math.min(Math.max(cx - left, 18), w - 18)) + 'px');
        pop.classList.toggle('is-below', below);
    }

    function open(icon) {
        if (current && current.icon !== icon) {
            close();
        }
        var pop = icon._reefPop;
        if (!pop) {
            pop = icon.querySelector('.reef-info-pop');
            if (!pop) {
                return;
            }
            icon._reefPop = pop;
            document.body.appendChild(pop);
        }
        place(icon, pop);
        pop.classList.add('is-open');
        icon.setAttribute('aria-expanded', 'true');
        current = {icon: icon, pop: pop};
    }

    function close() {
        if (!current) {
            return;
        }
        current.pop.classList.remove('is-open');
        current.icon.setAttribute('aria-expanded', 'false');
        current = null;
    }

    document.addEventListener('mouseover', function (e) {
        var icon = e.target.closest && e.target.closest('.reef-info');
        if (icon) { open(icon); }
    });
    document.addEventListener('mouseout', function (e) {
        var icon = e.target.closest && e.target.closest('.reef-info');
        if (icon && !icon.contains(e.relatedTarget)) { close(); }
    });
    document.addEventListener('focusin', function (e) {
        if (e.target.classList && e.target.classList.contains('reef-info')) { open(e.target); }
    });
    document.addEventListener('focusout', function (e) {
        if (e.target.classList && e.target.classList.contains('reef-info')) { close(); }
    });
    // mobile : un toucher ouvre / ferme, un toucher ailleurs ferme
    document.addEventListener('click', function (e) {
        var icon = e.target.closest && e.target.closest('.reef-info');
        if (icon) {
            e.preventDefault();
            current && current.icon === icon ? close() : open(icon);
        } else {
            close();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { close(); }
    });
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);

    // LED d'urgence virtuelle (barre du haut) : relue toutes les 10 s
    (function () {
        var led = document.getElementById('reef-led');
        if (!led || !window.fetch) {
            return;
        }
        var titles = {error: 'Erreur en cours', task: 'Tâche à faire', ok: 'Tout va bien'};
        function item(text, cls) {
            var li = document.createElement('li');
            li.className = cls;
            li.textContent = text;
            return li;
        }
        // fonctions désactivées : liste refaite seulement si elle a changé (un lien peut être survolé)
        function disabled(features) {
            var off = document.getElementById('reef-off'), list = off.querySelector('.reef-off-list');
            var labels = features.map(function (f) { return f.label; }).join('\n');
            if (labels === Array.prototype.map.call(list.children, function (li) { return li.textContent; }).join('\n')) {
                return;
            }
            off.hidden = !features.length;
            off.querySelector('.reef-off-count').textContent = features.length;
            off.querySelector('.reef-off-button').setAttribute('aria-label', 'Fonctions désactivées : ' + features.length);
            list.textContent = '';
            features.forEach(function (f) {
                var li = document.createElement('li'), a = document.createElement('a');
                a.href = f.url;
                a.textContent = f.label;
                li.appendChild(a);
                list.appendChild(li);
            });
        }
        function refresh() {
            fetch(led.getAttribute('data-url'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data) {
                        return;
                    }
                    disabled(data.disabled || []);
                    var count = data.errors.length + data.tasks.length;
                    led.className = 'reef-led is-' + data.level;
                    led.querySelector('.reef-led-count').textContent = count || '';
                    led.querySelector('.reef-led-title').textContent = titles[data.level];
                    led.querySelector('.reef-led-button').setAttribute('aria-label', titles[data.level] + ' : ' + data.errors.length + ' erreur(s), ' + data.tasks.length + ' tâche(s)');
                    var list = led.querySelector('.reef-led-list');
                    list.innerHTML = '';
                    data.errors.slice(0, 6).forEach(function (t) { list.appendChild(item(t, 'is-error')); });
                    data.tasks.slice(0, 6).forEach(function (t) { list.appendChild(item(t, 'is-task')); });
                    if (!count) {
                        list.appendChild(item('Aucune erreur, rien à faire.', 'is-ok'));
                    }
                })
                .catch(function () {});
        }
        setInterval(function () { if (!document.hidden) { refresh(); } }, 10000);
    })();

    // prises (_partials/sockets.html.twig) : bascule en AJAX, état réel relu auprès du service GPIO
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('socket-form') || !window.fetch) {
            return;
        }
        e.preventDefault();
        var socket = form.closest('.socket'), button = form.querySelector('.socket-toggle');
        socket.classList.add('is-busy');
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json();
        }).then(function (data) {
            var state = data.on === true ? 'on' : (data.on === false ? 'off' : 'unknown');
            socket.classList.remove('is-on', 'is-off', 'is-unknown');
            socket.classList.add('is-' + state);
            socket.querySelector('.socket-state').textContent = data.text || {on: 'Allumée', off: 'Éteinte', unknown: 'Inconnu'}[state];
            button.setAttribute('aria-checked', state === 'on' ? 'true' : 'false');
            button.setAttribute('aria-label', socket.querySelector('.socket-label').textContent + ' : ' + (state === 'on' ? 'éteindre' : 'allumer'));
            button.disabled = state === 'unknown';
            form.action = state === 'on' ? form.getAttribute('data-url-off') : form.getAttribute('data-url-on');
            if (!data.ok) {
                window.alert(data.message);
            }
        }).catch(function () {
            window.alert('Impossible de joindre le serveur.');
        }).then(function () {
            socket.classList.remove('is-busy');
        });
    });

    // loader « poisson-clown » pendant l'envoi d'un formulaire (les AJAX l'affichent via showLoader() de app.js)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || form.hasAttribute('data-no-loader') || (form.getAttribute('action') || '').indexOf('javascript:') === 0) {
            return;
        }
        window.showLoader(form.getAttribute('data-loader')); // action : son propre message ; réglage : « Enregistrement… »
    });
    // retour arrière (cache navigateur) : ne pas laisser le loader affiché
    window.addEventListener('pageshow', function () {
        var mask = document.querySelector('.loading-mask');
        if (mask) {
            mask.style.display = '';
        }
    });
})();
