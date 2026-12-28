/*
 * Réglages modifiés mais pas encore enregistrés : mis en surbrillance dans les formulaires marqués data-unsaved.
 * Un champ remis à sa valeur d'origine n'est plus signalé ; l'enregistrement recharge la page, donc efface tout.
 *   .is-unsaved sur le champ (ou le créneau ajouté), .has-unsaved sur sa ligne .form-group, son formulaire et son onglet
 *   pastille flottante : nombre de modifications, « Enregistrer » (un seul formulaire concerné) ou « Voir »
 */
(function () {
    'use strict';
    var forms = Array.prototype.slice.call(document.querySelectorAll('form[data-unsaved]'));
    if (!forms.length) {
        return;
    }
    var rows = new Map(), pill = null, seen = 0;
    forms.forEach(function (f) { rows.set(f, Array.prototype.slice.call(f.querySelectorAll('.dose-row'))); });

    function changed(el) {
        if (el.type === 'checkbox' || el.type === 'radio') {
            return el.checked !== el.defaultChecked;
        }
        if (el.tagName === 'SELECT') {
            var options = Array.prototype.slice.call(el.options), byDefault = options.filter(function (o) { return o.defaultSelected; });
            return el.selectedIndex !== (byDefault.length ? byDefault[byDefault.length - 1].index : 0);
        }
        return el.value !== el.defaultValue;
    }

    /** met à jour un formulaire ; renvoie son nombre de modifications */
    function check(form) {
        var initial = rows.get(form), count = 0, groups = new Map();
        form.querySelectorAll('.dose-row').forEach(function (row) {
            var added = initial.indexOf(row) < 0;
            row.classList.toggle('is-unsaved', added);
            if (added) { count++; }
        });
        count += initial.filter(function (row) { return !form.contains(row); }).length; // créneaux supprimés
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.type === 'hidden' || !/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) {
                return;
            }
            var row = el.closest('.dose-row'), dirty = !(row && initial.indexOf(row) < 0) && changed(el), group = el.closest('.form-group');
            el.classList.toggle('is-unsaved', dirty);
            if (dirty) { count++; }
            if (group) { groups.set(group, groups.get(group) || dirty); }
        });
        groups.forEach(function (dirty, group) { group.classList.toggle('has-unsaved', dirty); });
        form.classList.toggle('has-unsaved', count > 0);
        return count;
    }

    function saveButton(form) {
        return form.querySelector('button[type=submit][value=save], button[type=submit].btn-success');
    }

    function act() {
        var dirty = forms.filter(function (f) { return f.classList.contains('has-unsaved'); });
        var button = dirty.length === 1 && saveButton(dirty[0]);
        if (button) {
            button.click(); // contrôles du navigateur et confirmations compris
            return;
        }
        var form = dirty[seen++ % dirty.length], pane = form.closest('.tab-pane');
        if (pane && !pane.classList.contains('active')) { window.Aqua.showTab('#' + pane.id); }
        (form.querySelector('.is-unsaved') || form).scrollIntoView({behavior: 'smooth', block: 'center'});
    }

    function update() {
        var total = 0, dirty = [], panes = new Map();
        forms.forEach(function (form) {
            var n = check(form), pane = form.closest('.tab-pane');
            total += n;
            if (n) { dirty.push(form); }
            if (pane) { panes.set(pane.id, panes.get(pane.id) || n > 0); }
        });
        panes.forEach(function (on, id) {
            var tab = document.querySelector('.nav-tabs a[href="#' + id + '"]');
            if (tab) { tab.classList.toggle('has-unsaved', on); }
        });
        if (!pill) {
            if (!total) { return; }
            pill = document.createElement('div');
            pill.className = 'unsaved-pill';
            pill.innerHTML = '<i class="fa fa-pencil" aria-hidden="true"></i><span role="status"></span><button type="button"></button>';
            pill.querySelector('button').addEventListener('click', act);
            document.body.appendChild(pill);
            pill.getBoundingClientRect(); // position de départ prise en compte : l'apparition est animée
        }
        pill.classList.toggle('is-visible', total > 0);
        pill.querySelector('button').disabled = !total;
        if (total) {
            pill.querySelector('span').textContent = total + (total > 1 ? ' modifications non enregistrées' : ' modification non enregistrée');
            pill.querySelector('button').textContent = dirty.length === 1 && saveButton(dirty[0]) ? 'Enregistrer' : 'Voir';
        }
    }

    // après les scripts de la page (créneaux ajoutés, supprimés ou répartis par un clic)
    ['input', 'change', 'click', 'reset'].forEach(function (type) {
        document.addEventListener(type, function () { setTimeout(update, 0); });
    });
    window.addEventListener('pageshow', function () { setTimeout(update, 0); }); // valeurs remises par le navigateur (retour arrière)
})();
