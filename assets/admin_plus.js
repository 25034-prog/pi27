/* ============================================================
   assets/admin_plus.js — Outils de liste pour les tableaux de l'administration
   <table data-liste="50" data-export="etudiants" data-filtre="Filtrer…">
     50      : lignes par page (l'administrateur peut changer)
     export  : nom du fichier CSV ; absent = pas de bouton
     filtre  : texte de la case de filtre ; absent = pas de case
   Colonnes : <th class="no-tri"> n'est ni triée ni exportée ; <th data-rang> est renumérotée.
   Une ligne <tr data-groupe> est un titre : elle suit ses lignes et disparaît quand on trie.
   Sans JavaScript, le tableau complet reste affiché.
   ============================================================ */
(function () {
    var norme = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    var texte = function (c) { return c ? (c.dataset.valeur !== undefined ? c.dataset.valeur : c.textContent.replace(/\s+/g, ' ').trim()) : ''; };
    var cle = function (s) { var d = s.match(/^(\d{2})\/(\d{2})\/(\d{4})/); return d ? d[3] + d[2] + d[1] : s; };
    var el = function (balise, classe, contenu) { var e = document.createElement(balise); if (classe) e.className = classe; if (contenu !== undefined) e.textContent = contenu; return e; };

    function preparer(table) {
        var corps = table.tBodies[0];
        if (!corps || !table.tHead) return;
        var toutes = Array.prototype.slice.call(corps.rows), groupe = null, lignes = [];
        toutes.forEach(function (r) {
            if (r.hasAttribute('data-groupe')) { groupe = r; return; }
            lignes.push({ r: r, g: groupe, t: null });
        });
        if (!lignes.length || (lignes.length === 1 && lignes[0].r.cells.length === 1)) return;   // « Aucun résultat »
        var titres = Array.prototype.slice.call(table.tHead.rows[0].cells), rang = titres.findIndex(function (t) { return t.hasAttribute('data-rang'); });
        var taille = +table.dataset.liste || 50, page = 1, filtre = '', tri = -1, sens = 1;
        var cadre = table.closest('.table-wrap') || table, formulaire = table.closest('form');
        var outils = el('div', 'lp-outils'), pied = el('div', 'lp-pied'), vide = el('p', 'lp-vide', 'Aucune ligne ne correspond à ce filtre.');
        vide.hidden = true;

        if (table.dataset.filtre && lignes.length > 8) {
            var champ = el('input'); champ.type = 'search'; champ.placeholder = table.dataset.filtre; champ.setAttribute('aria-label', table.dataset.filtre);
            champ.addEventListener('input', function () { filtre = norme(champ.value.trim()); page = 1; afficher(); });
            champ.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
            outils.appendChild(champ);
        }
        var coches = el('span', 'lp-coche'); coches.setAttribute('aria-live', 'polite'); outils.appendChild(coches);
        if (table.dataset.export) {
            var droite = el('div', 'lp-droite'), b = el('button', 'ap-btn', 'Exporter (Excel)'); b.type = 'button';
            b.title = 'Toutes les lignes du filtre actuel, pas seulement cette page'; b.addEventListener('click', exporter);
            droite.appendChild(b); outils.appendChild(droite);
        }
        cadre.parentNode.insertBefore(outils, cadre);
        cadre.parentNode.insertBefore(pied, cadre.nextSibling);
        cadre.parentNode.insertBefore(vide, pied);

        titres.forEach(function (t, i) {
            if (t.classList.contains('no-tri') || i === rang || !t.textContent.trim()) return;
            t.classList.add('lp-tri'); t.tabIndex = 0;
            var trier = function () { sens = tri === i ? -sens : 1; tri = i; titres.forEach(function (x) { x.removeAttribute('aria-sort'); }); t.setAttribute('aria-sort', sens > 0 ? 'ascending' : 'descending'); page = 1; afficher(); };
            t.addEventListener('click', trier);
            t.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); trier(); } });
        });

        function visibles() {
            var l = lignes.filter(function (x) { if (!filtre) return true; if (x.t === null) x.t = norme(x.r.textContent); return filtre.split(/\s+/).every(function (m) { return x.t.indexOf(m) >= 0; }); });
            if (tri >= 0) {
                var comp = new Intl.Collator('fr', { numeric: true, sensitivity: 'base' });
                l = l.map(function (x) { return [cle(texte(x.r.cells[tri])), x]; }).sort(function (a, b) {
                    var va = a[0] === '' || a[0] === '—', vb = b[0] === '' || b[0] === '—';   // les cases vides restent à la fin
                    return va !== vb ? (va ? 1 : -1) : sens * comp.compare(a[0], b[0]);
                }).map(function (x) { return x[1]; });
            }
            return l;
        }
        function afficher() {
            var l = visibles(), pages = Math.max(1, Math.ceil(l.length / taille)); page = Math.min(page, pages);
            var debut = (page - 1) * taille, morceau = document.createDocumentFragment(), g = null, montrees = l.slice(debut, debut + taille);
            if (filtre) { var garde = new Set(l); lignes.forEach(function (x) { if (!garde.has(x)) { var c = x.r.querySelector('input[type=checkbox]'); if (c) c.checked = false; } }); }   // on n'agit jamais sur une ligne filtrée
            toutes.forEach(function (r) { r.hidden = true; });
            montrees.forEach(function (x, i) {
                if (tri < 0 && x.g && x.g !== g) { g = x.g; g.hidden = false; morceau.appendChild(g); }
                if (rang >= 0) x.r.cells[rang].textContent = debut + i + 1;
                x.r.hidden = false; morceau.appendChild(x.r);
            });
            corps.insertBefore(morceau, corps.firstChild);   // les lignes cachées restent dans le formulaire
            vide.hidden = l.length > 0; table.hidden = l.length === 0;
            dessinerPied(l.length, debut, montrees.length, pages); compter();
        }
        function dessinerPied(total, debut, n, pages) {
            pied.textContent = ''; pied.hidden = total === 0 || (lignes.length <= 10);
            var gauche = el('div', '', (debut + 1) + '–' + (debut + n) + ' sur ' + total), choix = el('label', '', '\u2003Lignes par page'), s = el('select');
            [25, 50, 100, 100000].forEach(function (v) { var o = el('option', '', v === 100000 ? 'Toutes' : v); o.value = v; if (v === taille) o.selected = true; s.appendChild(o); });
            s.addEventListener('change', function () { taille = +s.value; page = 1; afficher(); });
            choix.appendChild(s); gauche.appendChild(choix); pied.appendChild(gauche);
            if (pages < 2) return;
            var nav = el('div', 'lp-pages'); nav.setAttribute('role', 'navigation'); nav.setAttribute('aria-label', 'Pages');
            var bouton = function (t, p, aide) { var b = el('button', '', t); b.type = 'button'; b.setAttribute('aria-label', aide); b.disabled = p < 1 || p > pages; if (p === page && typeof t === 'number') b.setAttribute('aria-current', 'page'); b.addEventListener('click', function () { page = p; afficher(); outils.scrollIntoView({ block: 'nearest' }); }); nav.appendChild(b); };
            bouton('‹', page - 1, 'Page précédente');
            for (var p = 1; p <= pages; p++) { if (p === 1 || p === pages || Math.abs(p - page) <= 1) bouton(p, p, 'Page ' + p); else if (Math.abs(p - page) === 2) nav.appendChild(el('span', '', '…')); }
            bouton('›', page + 1, 'Page suivante'); pied.appendChild(nav);
        }

        // Cases à cocher : « tout » ne coche que les lignes affichées, et le nombre coché est toujours visible
        var cases = corps.querySelectorAll('input[type=checkbox]'), tout = table.tHead.querySelector('input[type=checkbox]');
        var exige = formulaire ? formulaire.querySelectorAll('[data-exige-coche]') : [];
        function compter() {
            if (!cases.length) return;
            var n = corps.querySelectorAll('input[type=checkbox]:checked').length;
            coches.textContent = n ? n + (n > 1 ? ' lignes cochées' : ' ligne cochée') : '';
            exige.forEach(function (b) { b.disabled = n === 0; });
            if (tout) { var v = corps.querySelectorAll('tr:not([hidden]) input[type=checkbox]'), c = corps.querySelectorAll('tr:not([hidden]) input[type=checkbox]:checked').length; tout.checked = v.length > 0 && c === v.length; tout.indeterminate = c > 0 && c < v.length; }
        }
        if (cases.length) {
            corps.addEventListener('change', compter);
            if (tout) tout.addEventListener('change', function () { var oui = tout.checked; corps.querySelectorAll('tr:not([hidden]) input[type=checkbox]').forEach(function (c) { c.checked = oui; }); compter(); });
        }

        function exporter() {
            var garde = titres.map(function (t, i) { return i; }).filter(function (i) { return !titres[i].classList.contains('no-tri') && titres[i].textContent.trim() !== ''; });
            // Une valeur qui commence par = + - @ serait lue comme une formule par Excel
            var q = function (s) { return '"' + (/^[=+\-@]/.test(s) ? "'" + s : s).replace(/"/g, '""') + '"'; };
            var csv = [garde.map(function (i) { return q(titres[i].textContent.trim()); }).join(';')];
            visibles().forEach(function (x, n) { csv.push(garde.map(function (i) { return q(i === rang ? String(n + 1) : texte(x.r.cells[i])); }).join(';')); });
            var a = el('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + csv.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
            a.download = table.dataset.export + '_' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
        }
        afficher();
    }
    // <select data-modele="id"> : la liste des choix est écrite une seule fois dans la page, puis copiée dans chaque menu
    function choix(menu) {
        menu.appendChild(document.getElementById(menu.dataset.modele).content.cloneNode(true));
        if (menu.dataset.sauf) menu.querySelectorAll('option[value="' + menu.dataset.sauf + '"]').forEach(function (o) { o.disabled = true; });
        if (menu.dataset.valeur) menu.value = menu.dataset.valeur;
    }
    var lancer = function () { document.querySelectorAll('select[data-modele]').forEach(choix); document.querySelectorAll('table[data-liste]').forEach(preparer); };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', lancer) : lancer();
})();
