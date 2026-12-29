<?php
// ============================================================
// config/niveau_utilisateur.php — Niveaux et semestres : licence et les deux masters
//   Licence : L1 (S1, S2) · L2 (S3, S4) · L3 (S5, S6)
//   Master, filières AI et Cybersécurité, chacune : M1 (S1, S2) · M2 (S3, S4)
// Dans la base, etudiants.niveau et projets.niveau contiennent un semestre :
//   S1 à S6 en licence · S1-AI à S4-AI et S1-CYB à S4-CYB en master · S1-M à S4-M : master, filière à préciser (page « Étudiants » de l'administration).
//   Un projet sans filière précisée est visible par les étudiants des deux filières du même semestre de master.
// ============================================================
require_once __DIR__ . '/semestres_master.php';
if (function_exists('getDB')) sm_convertir(getDB());   // anciennes données : converties une fois pour toutes

/** Code du master => [nom complet, nom court, filière]. */
function nu_masters(): array { return ['AI' => ['Master AI', 'AI', 'AI'], 'CYB' => ['Master Cybersécurité', 'Cyber', 'Cybersécurité']]; }

/** Niveau => [semestre dans la base => semestre affiché]. */
function nu_niveaux(): array {
    $r = ['L1' => ['S1' => 'S1', 'S2' => 'S2'], 'L2' => ['S3' => 'S3', 'S4' => 'S4'], 'L3' => ['S5' => 'S5', 'S6' => 'S6']];
    foreach (nu_masters() as $code => [, $court]) {
        $r["M1 $court"] = ["S1-$code" => 'S1', "S2-$code" => 'S2'];
        $r["M2 $court"] = ["S3-$code" => 'S3', "S4-$code" => 'S4'];
    }
    return $r;
}

/** Niveaux de master sans filière précisée. */
function nu_a_preciser(): array { return ['M1' => ['S1-M' => 'S1', 'S2-M' => 'S2'], 'M2' => ['S3-M' => 'S3', 'S4-M' => 'S4']]; }
function nu_tous(): array { return nu_niveaux() + nu_a_preciser(); }

/** Cycle => ses niveaux, pour les titres et les listes. */
function nu_cycles(): array {
    $r = ['Licence' => ['L1', 'L2', 'L3']];
    foreach (nu_masters() as [$nom, $court]) $r[$nom] = ["M1 $court", "M2 $court"];
    return $r;
}

/**
 * Filière à afficher. En licence : celle de la base (DSI, RSS, DWM, IDS, ISCA).
 * En master, la filière est le master lui-même : AI ou Cybersécurité (etudiants.filiere garde celle de la licence, elle n'est plus affichée).
 */
function nu_filiere(?string $niveau, ?string $filiere): string {
    if ((nu_niveau($niveau)[0] ?? '') !== 'M') return (string)$filiere;
    return nu_masters()[nu_master($niveau)][2] ?? 'À préciser';
}

/** Code du master d'après une filière écrite dans un fichier (« AI », « Cybersécurité »…), ou ''. */
function nu_code_filiere(string $texte): string {
    $t = str_replace(['É', 'é'], 'E', strtoupper(trim($texte)));
    return in_array($t, ['AI', 'IA'], true) ? 'AI' : (preg_match('/^CYB(ER)?([\\s_-]?SECURIT(E|Y))?$/', $t) ? 'CYB' : '');
}

/** Semestre sans la filière : « S2-AI » => « S2-M ». Un semestre de licence ne change pas. */
function nu_base(?string $valeur): string { return nu_master($valeur) === '' ? (string)$valeur : explode('-', $valeur)[0] . '-M'; }
/** Code de la filière de master (« AI », « CYB ») ou ''. */
function nu_master(?string $valeur): string {
    $code = explode('-', (string)$valeur)[1] ?? '';
    return isset(nu_masters()[$code]) ? $code : '';
}
/** Rang dans le cursus, pour trier : 1 à 6 en licence, 7 à 10 en master (0 si inconnu). */
function nu_ordre(?string $valeur): int {
    $n = nu_niveau($valeur);
    if ($n === '') return 0;
    if ($valeur === 'M1' || $valeur === 'M2') return $valeur === 'M1' ? 7 : 9;
    return (int)substr($valeur, 1) + ($n[0] === 'M' ? 6 : 0);
}
/** Vrai si la valeur est un semestre connu, précisé ou non. */
function nu_connu(?string $valeur): bool {
    foreach (nu_tous() as $semestres) if (isset($semestres[$valeur ?? ''])) return true;
    return false;
}

/** Semestre écrit dans un fichier (« S4 », « s1-ai », « S1 Cyber ») => valeur de la base, ou '' s'il est inconnu. */
function nu_normaliser(string $texte): string {
    $t = strtoupper(trim($texte));
    if (preg_match('/^(S\d+)[\s_-]*(\D.*)$/u', $t, $m) && ($code = nu_code_filiere($m[2])) !== '') $t = "$m[1]-$code";
    $t = sm_nouveau($t);
    return nu_connu($t) ? $t : '';
}
/** Semestre écrit « S1 » à « S4 » => le même semestre de master, dans la filière $code (« M » : à préciser). Les autres valeurs ne changent pas. */
function nu_en_master(string $semestre, string $code): string {
    return preg_match('/^(S[1-4])(-M)?$/', $semestre, $m) ? "$m[1]-$code" : $semestre;
}
/** Nouveau semestre d'un étudiant : s'il est déjà en master, « S2 » veut dire S2 de master, dans sa filière. */
function nu_garder_master(string $nouveau, ?string $ancien): string {
    return (nu_niveau($ancien)[0] ?? '') === 'M' && nu_master($nouveau) === '' ? nu_en_master($nouveau, nu_master($ancien) ?: 'M') : $nouveau;
}

/** Semestres des projets visibles par un étudiant, pour FIND_IN_SET : « S2-AI,S2-M ». */
function nu_projets_visibles(?string $niveau): string { return implode(',', array_unique([(string)$niveau, nu_base($niveau)])); }

/** Date de clôture des modifications d'un semestre (celle du semestre sans master si la sienne n'est pas réglée), ou ''. */
function nu_date_cloture(PDO $db, ?string $niveau): string {
    $st = $db->prepare("SELECT valeur FROM config WHERE cle IN (?, ?) ORDER BY LENGTH(cle) DESC LIMIT 1");
    $st->execute(['date_cloture_modifications_' . $niveau, 'date_cloture_modifications_' . nu_base($niveau)]);
    return (string)$st->fetchColumn();
}

/** Choix plus larges qu'un niveau : [texte du bouton, titre, niveaux]. */
function nu_groupes(): array {
    $r = ['licence' => ['Licence', 'Licence', ['L1', 'L2', 'L3']], 'master' => ['Master', 'Master', array_values(array_filter(array_keys(nu_tous()), fn($n) => $n[0] === 'M'))]];
    foreach (nu_masters() as $code => [$nom, $court, $filiere]) $r["master-$code"] = [$filiere, $nom, ["M1 $court", "M2 $court"]];
    $r['master-M'] = ['À préciser', 'Master, filière à préciser', ['M1', 'M2']];
    // M1 et M2 toutes filières réunies (« M1 » tout court désigne les étudiants de M1 sans filière)
    foreach (['1', '2'] as $a) $r["master$a"] = ["M$a", "M$a", array_values(array_filter($r['master'][2], fn($n) => strtok($n, ' ') === "M$a"))];
    return $r;
}
/** Semestres proposés pour un choix : [valeur de « semestre » => S1…]. « S1-tous » : le S1 de toutes les filières du master. */
function nu_semestres_choix(string $niveau): array {
    if ($niveau === 'master1' || $niveau === 'master2') {
        $r = [];
        foreach (nu_a_preciser()['M' . $niveau[6]] as $aff) $r["$aff-tous"] = $aff;
        return $r;
    }
    return nu_tous()[$niveau] ?? [];
}
/** Titre du choix : « Master AI », « L2 », « M1 AI (S2) »… */
function nu_titre_choix(string $niveau, string $semestre = ''): string {
    $titre = (nu_groupes()[$niveau][1] ?? $niveau) . (isset(nu_semestres_choix($niveau)[$semestre]) ? ' (' . nu_semestres_choix($niveau)[$semestre] . ')' : '');
    return $titre . (isset(nu_a_preciser()[$niveau]) ? ', filière à préciser' : '');
}

/** Valeurs de la base pour un niveau ou un groupe de niveaux. Certains anciens comptes contiennent « M2 » au lieu d'un semestre. */
function nu_valeurs(string $niveau): array {
    if (isset(nu_groupes()[$niveau])) return array_merge(...array_map('nu_valeurs', nu_groupes()[$niveau][2]));
    return array_merge(array_keys(nu_tous()[$niveau]), isset(nu_niveaux()[$niveau]) && $niveau[0] === 'M' ? [] : [$niveau]);
}

/** Niveau (L1 … M2 Cyber ; M1 ou M2 si le master n'est pas précisé) d'une valeur de la base ('' si inconnue). */
function nu_niveau(?string $valeur): string {
    foreach (array_keys(nu_tous()) as $n) if (in_array($valeur, nu_valeurs($n), true)) return $n;
    return '';
}

/** « L2 (S4) », « M1 AI (S2) »… Une valeur qui n'est pas un semestre (« M2 ») est affichée telle quelle. */
function nu_libelle(?string $valeur): string {
    foreach (nu_tous() as $n => $semestres) if (isset($semestres[$valeur ?? ''])) return "$n ({$semestres[$valeur]})";
    return (string)$valeur !== '' ? (string)$valeur : '—';
}

/** <option> de tous les semestres, classés par cycle. $sans : semestres à ne pas proposer. */
function nu_options(array $sans = []): string {
    $o = '';
    foreach (nu_cycles() as $cycle => $niveaux) {
        $o .= '<optgroup label="' . $cycle . '">';
        foreach ($niveaux as $n) foreach (array_keys(nu_niveaux()[$n]) as $s) if (!in_array($s, $sans, true)) $o .= '<option value="' . $s . '">' . nu_libelle($s) . '</option>';
        $o .= '</optgroup>';
    }
    return $o;
}

/** Niveau (ou groupe : licence, master, master-AI…) et semestre choisis dans l'adresse (?niveau=L1&semestre=S2). « semestre » est la valeur de la base. */
function nu_choix(): array {
    $n = $_GET['niveau'] ?? ''; $s = $_GET['semestre'] ?? '';
    if (!is_string($n) || (!isset(nu_tous()[$n]) && !isset(nu_groupes()[$n]))) $n = '';
    if (!is_string($s)) $s = '';
    foreach (nu_tous() as $niv => $semestres) if ($n === '' && isset($semestres[$s])) $n = $niv;   // semestre seul : on retrouve son niveau
    return [$n, isset(nu_semestres_choix($n)[$s]) ? $s : ''];
}

/** Valeurs de la base correspondant au choix ([] = tout). */
function nu_valeurs_choix(string $niveau, string $semestre): array {
    if (str_ends_with($semestre, '-tous')) return array_values(array_filter(nu_valeurs($niveau), fn($v) => strtok($v, '-') === strtok($semestre, '-')));
    return $semestre !== '' ? [$semestre] : ($niveau !== '' ? nu_valeurs($niveau) : []);
}

/**
 * Boutons de choix, une ligne à la fois : Tous / Licence / Master, puis le niveau, puis le semestre.
 *   Licence > L1 > S1, S2      Master > M1 > S1, S2, et sur une dernière ligne la filière : AI ou Cybersécurité
 * $suite : contenu placé sous les boutons, dans le même cadre (recherche…). Styles : assets/admin_plus.css.
 * $effectifs : [valeur de la base => nombre], $garder : autres paramètres de l'adresse à conserver.
 */
function nu_barre(string $page, string $niveau, string $semestre, array $effectifs, int $total, array $garder = [], string $suite = ''): string {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $garder = array_filter($garder, fn($v) => (string)$v !== '');
    $btn = fn(string $texte, int $nb, array $p, bool $actif) => '<a class="nu-btn' . ($actif ? ' actif' : '') . '"' . ($actif ? ' aria-current="true"' : '')
        . ' href="' . $h($page . '?' . http_build_query($garder + $p)) . '">' . $h($texte) . ' <span>' . $nb . '</span></a>';
    $nb = fn(array $valeurs) => array_sum(array_map(fn($v) => (int)($effectifs[$v] ?? 0), $valeurs));
    $o = '<div class="nu-barre"><div class="nu-ligne"><b>Cycle</b>' . $btn('Tous', $total, [], $niveau === '');
    $g = nu_groupes();
    $cycle = $niveau === '' ? '' : (strtolower($niveau[0]) === 'l' ? 'licence' : 'master');
    foreach (['licence', 'master'] as $k) $o .= $btn($g[$k][0], $nb(nu_valeurs($k)), ['niveau' => $k], $k === $cycle);
    $ligne = fn(string $titre, string $contenu) => '</div><div class="nu-ligne"><b>' . $titre . '</b>' . $contenu;
    // un bouton par choix ; $s : semestre choisi avec ce niveau
    $lien = fn(string $texte, string $n, string $s, bool $actif) => $btn($texte, $nb(nu_valeurs_choix($n, $s)), ['niveau' => $n] + ($s !== '' ? ['semestre' => $s] : []), $actif);
    $semestres = function () use ($niveau, $semestre, $ligne, $lien) {
        $r = '';
        foreach (nu_semestres_choix($niveau) as $s => $aff) $r .= $lien($aff, $niveau, $s, $s === $semestre);
        return $r === '' ? '' : $ligne('Semestre', $lien('Tout ' . (nu_groupes()[$niveau][0] ?? strtok($niveau, ' ')), $niveau, '', $semestre === '') . $r);
    };
    if ($cycle === 'licence') {
        $o .= $ligne('Niveau', $lien('Toute la licence', 'licence', '', $niveau === 'licence'));
        foreach ($g['licence'][2] as $n) $o .= $lien($n, $n, '', $n === $niveau);
        $o .= $semestres();
    }
    if ($cycle === 'master') {
        // Deux choix indépendants : l'année (M1, M2) et la filière. Changer l'un garde l'autre.
        $an = preg_match('/^(?:M|master)([12])/', $niveau, $m) ? $m[1] : '';
        $fil = str_starts_with($niveau, 'master-') ? substr($niveau, 7) : '';
        if ($niveau[0] === 'M') $fil = nu_master(array_key_first(nu_tous()[$niveau])) ?: 'M';
        $cle = fn(string $a, string $f) => $a === '' ? ($f === '' ? 'master' : "master-$f") : ($f === '' ? "master$a" : ($f === 'M' ? "M$a" : "M$a " . nu_masters()[$f][1]));
        $o .= $ligne('Niveau', $lien('M1 et M2', $cle('', $fil), '', $an === ''));
        foreach (['1', '2'] as $a) $o .= $lien("M$a", $cle($a, $fil), '', $a === $an);
        $o .= $semestres();
        $num = $semestre === '' ? '' : strtok($semestre, '-');
        $o .= $ligne('Filière', $lien('Toutes les filières', $cle($an, ''), $num === '' ? '' : "$num-tous", $fil === ''));
        foreach (array_merge(array_keys(nu_masters()), ['M']) as $f) {
            $s = $num === '' ? '' : "$num-$f";
            if ($f !== 'M' || $fil === 'M' || $nb(nu_valeurs('master-M'))) $o .= $lien($g["master-$f"][0], $cle($an, $f), $s, $f === $fil);   // « À préciser » : seulement s'il en reste
        }
    }
    $o .= '</div>';
    return $o . ($suite !== '' ? '<div class="nu-suite">' . $suite . '</div>' : '') . '</div>';
}

/** Étiquette de niveau : bleu pour la licence, une couleur par filière de master. Le texte reste toujours écrit. */
function nu_badge(?string $valeur): string {
    $n = nu_niveau($valeur);
    $c = $n === '' || $n[0] !== 'M' ? '' : (str_ends_with($n, 'AI') ? ' ai' : (str_ends_with($n, 'Cyber') ? ' cyb' : ' mst'));
    return '<span class="nv' . $c . '">' . htmlspecialchars(nu_libelle($valeur), ENT_QUOTES, 'UTF-8') . '</span>';
}
