<?php
// ============================================================
// config/filieres_master.php — Choisir la filière de master (AI ou Cybersécurité)
//   des étudiants (page « Étudiants ») et des projets (page admin/masters.php, ouverte depuis « Projets »).
//   La plateforme ne devine rien : une ligne sans filière reste « À préciser » jusqu'au choix de l'administrateur.
// ============================================================
require_once __DIR__ . '/niveaux.php';
require_once __DIR__ . '/numero_projet.php';

function fm_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Semestres du master : ['S1-M' => 'S1', …, 'S4-M' => 'S4']. */
function fm_semestres(): array { return array_merge(...array_values(nu_a_preciser())); }

/** Affecte un master (et un semestre, s'il est donné) aux lignes choisies. Retourne [message, erreur]. */
function fm_affecter(PDO $db, string $onglet, array $ids, string $master, string $semestre): array {
    $table = $onglet === 'projets' ? 'projets' : 'etudiants';
    $lire = $db->prepare("SELECT niveau FROM $table WHERE id = ?");
    $n = 0; $sans = 0;
    foreach ($ids as $id) {
        $lire->execute([$id]);
        $ancien = $lire->fetchColumn();
        if ($ancien === false || !in_array(nu_niveau($ancien)[0] ?? '', ['M'], true)) continue;   // seulement des lignes de master
        $s = $semestre ?: nu_base($ancien);
        if (!isset(array_merge(...array_values(nu_a_preciser()))[$s])) { $sans++; continue; }       // ancien « M2 » : semestre inconnu
        $nouveau = nu_en_master($s, $master);
        if ($nouveau === $ancien) continue;
        if ($onglet === 'projets') {
            $db->prepare("UPDATE projets SET niveau = ? WHERE id = ?")->execute([$nouveau, $id]);
            // le projet garde son numéro, sauf s'il est déjà pris dans le nouveau master
            $pris = $db->prepare("SELECT 1 FROM projets a JOIN projets b ON b.numero = a.numero AND b.id <> a.id AND FIND_IN_SET(b.niveau, ?) WHERE a.id = ?");
            $pris->execute([nu_projets_visibles($nouveau), $id]);
            if ($pris->fetchColumn()) $db->prepare("UPDATE projets SET numero = NULL WHERE id = ?")->execute([$id]);
        } else niveau_changer($db, $id, $nouveau, 'Choix du master');
        $n++;
    }
    if ($onglet === 'projets') np_installer($db);
    $erreur = $sans ? "$sans étudiant(s) sans semestre enregistré : choisissez aussi le semestre pour eux." : (!$n ? 'Rien à changer.' : '');
    return [$n ? "✅ $n " . ($onglet === 'projets' ? 'projet(s)' : 'étudiant(s)') . ' en filière ' . nu_masters()[$master][2] . '.' : '', $erreur];
}

/** Traite le formulaire de fm_action() et garde le message pour la page suivante. */
function fm_traiter(PDO $db, string $onglet): void {
    $lire = fn($k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $ids = array_map('intval', array_filter((array)($_POST['ids'] ?? []), 'is_scalar'));
    if (!hash_equals(fm_jeton(), $lire('jeton'))) $r = ['', 'La page a expiré. Recommencez.'];
    elseif (!$ids) $r = ['', 'Cochez au moins une ligne.'];
    elseif (!isset(nu_masters()[$lire('master')])) $r = ['', 'Choisissez la filière.'];
    else {
        niveaux_installer($db); np_installer($db);
        $r = fm_affecter($db, $onglet, $ids, $lire('master'), isset(fm_semestres()[$lire('semestre')]) ? $lire('semestre') : '');
    }
    $_SESSION['fm_flash'] = $r;
}

function fm_jeton(): string { return $_SESSION['fm_jeton'] ??= bin2hex(random_bytes(16)); }

/** Message laissé par fm_traiter(). */
function fm_message(): string {
    [$ok, $erreur] = $_SESSION['fm_flash'] ?? ['', ''];
    unset($_SESSION['fm_flash']);
    return ($ok !== '' ? '<div class="fm-ok">' . fm_h($ok) . '</div>' : '') . ($erreur !== '' ? '<div class="fm-pb">' . fm_h($erreur) . '</div>' : '');
}

/** Équipes en cours dont les membres ne sont plus tous dans le même semestre de la même filière. */
function fm_equipes_melangees(PDO $db): array {
    return $db->query("SELECT q.nom FROM equipes q JOIN membres_equipe m ON m.equipe_id = q.id JOIN etudiants e ON e.id = m.etudiant_id
        WHERE q.archivee = 0 GROUP BY q.id, q.nom HAVING COUNT(DISTINCT e.niveau) > 1 AND SUM(e.niveau REGEXP '-(AI|CYB)$') > 0 ORDER BY LENGTH(q.nom), q.nom")->fetchAll(PDO::FETCH_COLUMN);
}

/** Bas du formulaire : filière, semestre, bouton. Les cases du tableau s'appellent « ids[] ». */
function fm_action(): string {
    $o = '<div class="fm-action"><input type="hidden" name="jeton" value="' . fm_h(fm_jeton()) . '"><span>Lignes cochées :</span><label>Filière<select name="master" required><option value="">Choisir…</option>';
    foreach (nu_masters() as $k => [, , $nom]) $o .= '<option value="' . $k . '">' . fm_h($nom) . '</option>';
    $o .= '</select></label><label>Semestre<select name="semestre"><option value="">Garder le même</option>';
    foreach (array_keys(fm_semestres()) as $s) $o .= '<option value="' . $s . '">' . fm_h(nu_libelle($s)) . '</option>';
    return $o . '</select></label><button type="submit" class="btn btn-primary" data-exige-coche>Enregistrer</button></div>';
}

function fm_css(): string {
    return '<style>
.fm-aide{font-size:13px;color:var(--text-muted);margin-bottom:14px;line-height:1.6}
.fm-action{position:sticky;bottom:0;display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:12px 0;background:var(--surface);border-top:1px solid var(--border);font-size:13px;font-weight:600}
.fm-action select{margin-left:6px;padding:8px 10px;border:1.5px solid var(--border);border-radius:8px;background:var(--bg);color:var(--text);font-family:inherit}
.fm-ok,.fm-pb{padding:12px 16px;border-radius:8px;margin-bottom:14px;font-size:14px}.fm-ok{background:#d1fae5;color:#065f46}.fm-pb{background:#fef3c7;color:#92400e}
</style>';
}
