<?php
// ============================================================
// config/statistiques_stages.php — Tableau de bord des stages et PFE, d'après les formulaires Excel DOC-ST-09 à 17
//   Chaque chiffre est compté dans les cellules mêmes des formulaires remplis (fs_cellules) :
//   le tableau de bord et le fichier Excel donnent donc toujours le même résultat.
//   Mêmes noms de colonnes et mêmes valeurs que les fichiers. Une colonne que la plateforme n'enregistre pas n'a pas de graphique.
// ============================================================
require_once __DIR__ . '/formulaires_stage.php';
require_once __DIR__ . '/statistiques_projets.php';

/** Cellules remplies d'un formulaire, une entrée par ligne. */
function st_cellules(PDO $db, string $ref, array $f): array {
    return array_map(fn($s) => fs_cellules($ref, $s, ''), fs_lignes($db, $ref, $f));
}

/** Nombre de lignes par valeur d'une colonne, dans l'ordre donné ; sans ordre, du plus grand au plus petit. */
function st_compter(array $cellules, string $colonne, array $ordre = []): array {
    $o = array_fill_keys($ordre, 0);
    foreach ($cellules as $c) if (is_string($v = $c[$colonne] ?? null) && trim($v) !== '') $o[trim($v)] = ($o[trim($v)] ?? 0) + 1;
    if (!$ordre) uksort($o, fn($a, $b) => $o[$b] <=> $o[$a] ?: strnatcasecmp($a, $b));
    return $o;
}

/** Date d'une cellule (« 2027-01-05 »), ou ''. */
function st_date($v): string { return is_array($v) && $v[0] === 'date' ? substr((string)$v[1], 0, 10) : ''; }

/** Couleur de chaque valeur des fichiers : fait, prévu, à faire, problème. */
function st_couleur(string $valeur): string {
    return ['Oui' => 'fait', 'Reçu' => 'fait', 'Réalisée' => 'fait', 'Terminé' => 'fait', 'Complet' => 'fait',
        'En attente' => 'prevu', 'Programmée' => 'prevu', 'En cours' => 'prevu', 'À vérifier' => 'prevu', 'Non' => 'pb', 'S4' => 's4', 'S6' => 's6', 'S2 Master' => 's2m', 'S4 Master' => 's4m'][$valeur] ?? 'reste';
}

function st_legende(array $valeurs, bool $nombres = true): string {
    $o = '<div class="sp-legende">';
    foreach ($valeurs as $k => $n) $o .= '<span><i class="st-' . st_couleur((string)$k) . '"></i>' . ev_h($k) . ($nombres ? ' : <b>' . $n . '</b>' : '') . '</span>';
    return $o . '</div>';
}

/** Une barre découpée selon les valeurs. */
function st_barre(array $valeurs, int $sur = 0): string {
    $total = array_sum($valeurs);
    $o = '<div class="sp-seg" style="width:' . ($sur ? round(100 * $total / $sur, 1) : 100) . '%">';
    foreach ($valeurs as $k => $n) if ($n) $o .= '<i class="st-' . st_couleur((string)$k) . '" style="flex:' . $n . '" title="' . ev_h("$k : $n sur $total") . '"></i>';
    return $o . '</div>';
}

/** Répartition d'une colonne : une barre et ses nombres. */
function st_repartition(array $valeurs, string $vide): string {
    return array_sum($valeurs) ? st_barre($valeurs) . st_legende($valeurs) : '<p class="sp-vide">' . $vide . '</p>';
}

/** Une barre par ligne ; $echelle : la longueur montre le total de la ligne. */
function st_lignes(array $lignes, bool $echelle, string $vide): string {
    $lignes = array_filter($lignes, 'array_sum');
    if (!$lignes) return '<p class="sp-vide">' . $vide . '</p>';
    $haut = max(array_map('array_sum', $lignes));
    $cles = [];
    $o = '<div class="st-lignes">';
    foreach ($lignes as $nom => $v) {
        $cles += $v;
        $o .= '<div><span title="' . ev_h($nom) . '">' . ev_h($nom) . '</span>' . st_barre($v, $echelle ? $haut : 0) . '<b>' . ($echelle ? array_sum($v) : implode(' / ', array_values($v))) . '</b></div>';
    }
    return $o . '</div>' . st_legende($cles, false);
}

/** Une colonne par mois, découpée par stage. $mois : « 2026-12 » => ['S4' => n, 'S6' => n…] ; $zero : les stages, tous à 0. */
function st_mois(array $mois, array $zero, string $vide): string {
    if (!$mois) return '<p class="sp-vide">' . $vide . '</p>';
    ksort($mois);
    $noms = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $tous = [];
    // Tous les mois de la période, même sans demande ; douze au plus, et au moins quatre pour voir l'évolution
    $fin = array_key_last($mois);
    $debut = max(min(array_key_first($mois), date('Y-m', strtotime("$fin-01 -3 months"))), date('Y-m', strtotime("$fin-01 -11 months")));
    for ($m = $debut; $m <= $fin; $m = date('Y-m', strtotime("$m-01 +1 month"))) $tous[$m] = $mois[$m] ?? $zero;
    $haut = max(1, max(array_map('array_sum', $tous)));
    $o = '<div class="sp-cols">';
    foreach ($tous as $m => $v) {
        $n = array_sum($v);
        $nom = $noms[(int)substr($m, 5) - 1] . ' ' . substr($m, 0, 4);
        $o .= '<div title="' . ev_h("$nom : " . implode(', ', array_map(fn($t) => $v[$t] . ' en ' . $t, array_keys($v)))) . '"><div class="sp-zone st-zone">' . ($n ? '<b>' . $n . '</b>' : '');
        foreach (array_reverse($v) as $t => $x) if ($x) $o .= '<i class="st-' . st_couleur($t) . '" style="height:' . round(110 * $x / $haut) . 'px"></i>';
        $o .= '</div><small>' . $nom . '</small></div>';
    }
    $avant = count(array_filter(array_keys($mois), fn($m) => $m < $debut));
    return $o . '</div>' . st_legende($zero, false) . ($avant ? '<p class="sp-note">Les 12 derniers mois.</p>' : '');
}

/** Tout le tableau de bord. $f : filtres des formulaires (annee, filiere, type : voir ts_choix(), ou ''). */
function st_synthese(PDO $db, array $f): string {
    $types = ts_du_choix($f['type'], array_keys(ts_types()));
    $zero = array_fill_keys(array_map('ts_libelle', $types), 0);   // « S4 », « S6 », « S2 Master », « S4 Master »
    $pfe_choisi = (bool)array_filter($types, 'ts_pfe');            // S6 et S4 de master
    $autres = count(array_filter($types, 'ts_pfe')) < count($types);   // S4 et S2 de master
    $etat = st_cellules($db, 'DOC-ST-09', $f);
    $refs_demandes = array_merge($autres ? ['DOC-ST-11'] : [], $pfe_choisi ? ['DOC-ST-12'] : []);
    $demandes = [];
    foreach ($refs_demandes as $r) foreach (fs_lignes($db, $r, $f) as $s) $demandes[] = [ts_libelle($s['type_stage']), st_date(fs_cellules($r, $s, '')['A'])];
    $pfe = $pfe_choisi ? st_cellules($db, 'DOC-ST-10', $f) : [];
    if (!$etat && !$demandes)
        return '<div class="card sp-rien"><i class="fas fa-briefcase"></i><h3>Aucun stage à afficher</h3><p>Aucune demande ni aucun stage pour ces filtres.</p></div>';

    $page = fn(string $ref, string $type = '') => 'formulaires_stage.php?' . http_build_query(array_filter(['voir' => $ref, 'type' => $type, 'annee' => $f['annee'] ?: 'toutes', 'filiere' => $f['filiere']]));
    $carte = function (string $titre, array $refs, string $contenu, string $note = '') use ($page, $f) {
        $liens = implode('', array_map(fn($r) => '<a class="sp-lien" href="' . ev_h($page($r, $f['type'])) . '" title="Ouvrir ce formulaire">' . $r . '</a>', $refs));
        return '<section class="card"><div class="st-tete"><h3>' . $titre . '</h3><span>' . $liens . '</span></div>' . $contenu . ($note !== '' ? '<p class="sp-note">' . $note . '</p>' : '') . '</section>';
    };

    $valides = array_values(array_filter($etat, fn($c) => $c['M'] === 'Oui'));
    $nb = count($valides);
    $recus = fn(string $col) => st_compter($valides, $col, ['Reçu', 'Non reçu']);
    $soutenance = st_compter($valides, 'R', ['Réalisée', 'Programmée', 'À programmer']);
    $validation = st_compter($etat, 'M', ['Oui', 'En attente', 'Non']);
    $organismes = st_compter($valides, 'I');
    $avancement = $pfe_choisi ? st_compter(st_cellules($db, 'DOC-ST-17', $f), 'O', ['Terminé', 'En cours', 'Non démarré']) : [];

    $chiffre = fn(string $lien, $n, string $texte, string $icone, string $alerte = '') => '<a class="sp-chiffre" href="' . ev_h($lien) . '"><em class="' . ($n ? $alerte : '') . '"><i class="fas ' . $icone . '"></i></em><b class="' . ($n ? $alerte : '') . '">' . $n . '</b><span>' . $texte . '</span></a>';
    $e09 = $page('DOC-ST-09', $f['type']);
    $o = '<div class="sp"><div class="sp-chiffres">'
        . $chiffre($e09, $nb, 'stages validés', 'fa-briefcase')
        . $chiffre($e09, count($organismes), 'organismes d’accueil', 'fa-building')
        . $chiffre($e09, $soutenance['Réalisée'], 'soutenances réalisées', 'fa-flag-checkered')
        . ($pfe_choisi ? $chiffre($page('DOC-ST-17', $f['type']), $avancement['En cours'], 'PFE en cours', 'fa-spinner') : $chiffre($e09, $soutenance['Programmée'], 'soutenances programmées', 'fa-calendar-check'))
        . $chiffre($e09, $validation['En attente'], 'stages en attente de validation', 'fa-inbox', 'sp-orange')
        . $chiffre($e09, $recus('O')['Non reçu'], 'contrats d’affectation non reçus', 'fa-file-signature', 'sp-orange')
        . $chiffre($e09, $recus('P')['Non reçu'], 'rapports de stage non reçus', 'fa-file-lines', 'sp-orange')
        . $chiffre('jury_stage.php', $soutenance['À programmer'], 'soutenances à programmer', 'fa-gavel', 'sp-orange')
        . '</div>';

    // Filière et organisme, avec la part de chaque stage
    $par = function (string $col) use ($valides, $zero) {
        $t = [];
        foreach ($valides as $c) { $k = trim((string)$c[$col]) ?: 'Non défini'; $t[$k] ??= $zero; $t[$k][$c['F']]++; }
        uasort($t, fn($a, $b) => array_sum($b) <=> array_sum($a));
        return $t;
    };
    $org = $par('I');

    // Demandes, d'après leur horodatage
    $mois = [];
    $sans = 0;
    foreach ($demandes as [$t, $d]) {
        if ($d === '') { $sans++; continue; }
        $mois[substr($d, 0, 7)] ??= $zero;
        $mois[substr($d, 0, 7)][$t]++;
    }

    $o .= '<div class="sp-deux">'
        . $carte('Stages par semestre', ['DOC-ST-09'], $nb ? sp_barres(array_filter(array_replace($zero, st_compter($valides, 'F')))) : '<p class="sp-vide">Aucun stage validé.</p>', 'Licence : S4 et S6 · Master : S2 et S4.')
        . $carte('Suivi des documents', ['DOC-ST-09'], st_lignes(['Demande de stage' => $recus('N'), 'Contrat d’affectation' => $recus('O'), 'Rapport de stage' => $recus('P')], false, 'Aucun stage validé.'), 'Nombre de stages : reçu / non reçu.')
        . $carte('Stage validé', ['DOC-ST-09'], st_repartition($validation, 'Aucun stage.'))
        . $carte('Soutenance', ['DOC-ST-09'], st_repartition($soutenance, 'Aucun stage validé.'))
        . $carte('Stages par filière', ['DOC-ST-09'], st_lignes($par('E'), true, 'Aucun stage validé.'))
        . $carte('Demandes de stage par mois', $refs_demandes, st_mois($mois, $zero, 'Aucune demande datée.'),
        $sans ? $sans . ' stage' . ($sans > 1 ? 's' : '') . ' sans demande en ligne, donc sans date.' : '')
        . $carte('Stages par organisme d’accueil', ['DOC-ST-09'], st_lignes(array_slice($org, 0, 8, true), true, 'Aucun stage validé.'), count($org) > 8 ? '+ ' . (count($org) - 8) . ' autre(s)' : '');

    // PFE
    if ($pfe_choisi) {
        $o .= $carte('PFE par encadrant SupNum', ['DOC-ST-10'], $pfe ? (($e = st_compter($pfe, 'O')) ? sp_barres($e) : '<p class="sp-vide">Aucun encadrant choisi.</p>') : '<p class="sp-vide">Aucun PFE.</p>',
                ($n = count(array_filter($pfe, fn($c) => trim((string)$c['O']) === ''))) ? $n . ' PFE sans encadrant.' : '')
            . $carte('État d’avancement des PFE', ['DOC-ST-17'], st_repartition($avancement, 'Aucun PFE avec des dates de stage.'),
                ($n = count($pfe) - array_sum($avancement)) > 0 && array_sum($avancement) ? $n . ' PFE sans dates de stage.' : '')
            . $carte('Dossier de soutenance (PFE)', ['DOC-ST-14'], st_repartition(st_compter(st_cellules($db, 'DOC-ST-14', $f), 'M', ['À vérifier', 'Incomplet']), 'Aucun PFE.'), '« Incomplet » : le rapport n’est pas déposé.')
            . $carte('Durée du stage (PFE)', ['DOC-ST-10'], ($d = st_compter($pfe, 'K')) ? sp_barres($d) : '<p class="sp-vide">Aucun PFE avec des dates de stage.</p>');
    }
    $o .= '</div>';

    // Calendrier : les prochaines soutenances
    $prochaines = array_values(array_filter(st_cellules($db, 'DOC-ST-16', $f), fn($c) => st_date($c['A']) >= date('Y-m-d')));
    $table = '<p class="sp-vide">Aucune soutenance de stage à venir. Les dates se saisissent dans Jury stage.</p>';
    if ($prochaines) {
        $table = '<div class="table-wrap"><table class="sp-table"><thead><tr><th>Date</th><th>Horaire</th><th>Salle</th><th>Étudiant(e)</th><th>Organisme d’accueil</th><th>Président</th><th>Rapporteur</th></tr></thead><tbody>';
        foreach (array_slice($prochaines, 0, 8) as $c) {
            $table .= '<tr><td style="min-width:0;white-space:nowrap;"><b>' . date('d/m/Y', strtotime(st_date($c['A']))) . '</b></td><td>' . ev_h($c['B'][1] ?: '—') . '</td><td>' . ev_h($c['C'] ?: '—') . '</td><td>' . ev_h($c['E']) . '<small>' . ev_h($c['D']) . '</small></td>';
            foreach (['G', 'H', 'I'] as $k) $table .= '<td>' . ev_h(trim((string)$c[$k]) ?: '—') . '</td>';
            $table .= '</tr>';
        }
        $table .= '</tbody></table></div>' . (count($prochaines) > 8 ? '<p class="sp-note">+ ' . (count($prochaines) - 8) . ' autre(s)</p>' : '');
    }
    return $o . $carte('Calendrier des soutenances', ['DOC-ST-16'], $table) . '</div>';
}

/** Onglets du tableau de bord. */
function st_onglets(string $actif, string $page): string {
    $o = '<nav class="st-onglets" aria-label="Partie du tableau de bord">';
    foreach (['stages' => 'Stages et PFE', 'projets' => 'Projets'] as $k => $l) $o .= '<a href="' . $page . '?vue=' . $k . '"' . ($k === $actif ? ' class="actif" aria-current="page"' : '') . '>' . $l . '</a>';
    return $o . '</nav>';
}

/** Filtres lus dans l'adresse et formulaire de choix. Rend [filtres, html]. */
function st_filtres(PDO $db): array {
    $stages = fs_stages($db);
    $annees = array_unique(array_merge([fs_annee(null)], array_column($stages, 'annee')));
    rsort($annees);
    $filieres = array_unique(array_filter(array_column($stages, 'filiere')));
    sort($filieres);
    $listes = ['type' => ['Stage', 'Tous', array_keys(ts_choix())], 'annee' => ['Année universitaire', 'Toutes', $annees], 'filiere' => ['Filière', 'Toutes', $filieres]];
    $f = $texte = [];
    $o = '<form method="GET" class="sp-filtres"><input type="hidden" name="vue" value="stages">';
    foreach ($listes as $k => [$nom, $tous, $choix]) {
        $f[$k] = in_array($_GET[$k] ?? '', $choix, true) ? $_GET[$k] : '';
        $aff = fn($c) => $k === 'type' ? ts_choix()[$c][0] : $c;
        $texte[] = $nom . ' : ' . ($f[$k] === '' ? $tous : $aff($f[$k]));
        $o .= '<label>' . $nom . '<select name="' . $k . '" onchange="this.form.submit()"><option value="">' . $tous . '</option>';
        foreach ($choix as $c) $o .= '<option value="' . ev_h($c) . '"' . ($c === $f[$k] ? ' selected' : '') . '>' . ev_h($aff($c)) . '</option>';
        $o .= '</select></label>';
    }
    return [$f, $o . '<noscript><button>Afficher</button></noscript></form><p class="st-imprime">' . ev_h(implode(' · ', $texte)) . '</p>'];
}

function st_css(): string {
    return '<style>
.sp-deux>.card:last-child:nth-child(odd){grid-column:1/-1}
.st-onglets{display:flex;gap:6px;margin-bottom:16px;border-bottom:1px solid var(--border)}
.st-onglets a{padding:10px 16px;font-size:14px;font-weight:600;text-decoration:none;color:var(--text-muted);border-bottom:3px solid transparent;margin-bottom:-1px}
.st-onglets a:hover{color:var(--text)}.st-onglets a.actif{color:var(--text);border-bottom-color:var(--green-main)}
.sp{--st-reste:#b6c0d4;--st-m1:#5ec4b6;--st-m2:#0f766e}[data-theme="dark"] .sp{--st-reste:#56617a;--st-m1:#0f8f83;--st-m2:#8fe3d8}
.st-tete{display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:14px}.sp .st-tete h3{margin:0}
.st-tete .sp-lien{margin:0 0 0 10px;font-size:12px;text-decoration:none}.st-tete .sp-lien:hover{text-decoration:underline}
.st-fait{background:var(--sp-vert)}.st-prevu{background:var(--sp-2)}.st-reste{background:var(--st-reste)}.st-pb{background:var(--sp-rouge)}.st-s4{background:var(--sp-1)}.st-s6{background:var(--sp-4)}.st-s2m{background:var(--st-m1)}.st-s4m{background:var(--st-m2)}
.st-lignes{display:grid;gap:10px}.st-lignes>div{display:grid;grid-template-columns:minmax(90px,36%) 1fr 46px;gap:10px;align-items:center;font-size:13px}
.st-lignes span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st-lignes b{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.st-lignes .sp-seg{height:16px}
.sp .st-zone i{border-radius:0;margin-top:2px}.sp .st-zone b+i{border-radius:4px 4px 0 0;margin-top:0}
.sp .st-zone .st-s4{background:var(--sp-1)}.sp .st-zone .st-s6{background:var(--sp-4)}.sp .st-zone .st-s2m{background:var(--st-m1)}.sp .st-zone .st-s4m{background:var(--st-m2)}.st-s2m{background:var(--st-m1)}.st-s4m{background:var(--st-m2)}
.st-imprime{display:none}@media print{.st-onglets,.sp-filtres{display:none}.st-imprime{display:block;margin-bottom:14px;font-size:13px}.sp .card{break-inside:avoid}}
</style>';
}
