<?php
// ============================================================
// config/soutenance_stage.php — Soutenance de chaque stage : date, heure, salle, président et rapporteur
//   Saisie dans admin/jury_stage.php ; affichée à l'étudiant et au jury ; reprise dans les formulaires Excel (DOC-ST-10, 14 et 16).
//   Les colonnes sont ajoutées à stages_admin à la première ouverture d'une page qui en a besoin.
// ============================================================

function ss_installer(PDO $db): void {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $la = $db->query("SHOW COLUMNS FROM stages_admin")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['soutenance' => 'DATETIME NULL', 'soutenance_salle' => 'VARCHAR(60) NULL', 'president_id' => 'INT NULL', 'rapporteur_id' => 'INT NULL'] as $c => $type) {
        if (in_array($c, $la, true)) continue;
        try { $db->exec("ALTER TABLE stages_admin ADD COLUMN $c $type"); }
        catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1060) throw $e; }   // 1060 : une autre page vient de la créer
    }
}

/** Efface la soutenance de ces stages (stagiaire retiré du jury, ou confié à un autre jury). */
function ss_effacer(PDO $db, array $ids): void {
    if ($ids) $db->exec("UPDATE stages_admin SET soutenance = NULL, soutenance_salle = NULL, president_id = NULL, rapporteur_id = NULL WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
}

/** « le 05/01/2027 à 09:30, lieu : B2 », ou '' si la date n'est pas fixée. */
function ss_texte(array $s): string {
    if (empty($s['soutenance'])) return '';
    $salle = trim((string)$s['soutenance_salle']);
    return 'le ' . date('d/m/Y à H:i', strtotime($s['soutenance'])) . ($salle !== '' ? ', lieu : ' . $salle : '');
}

/** Enregistre le calendrier d'un jury. $saisie : id du stage => [date, heure, salle, president, rapporteur]. Rend [message, erreur]. */
function ss_enregistrer(PDO $db, int $jury, array $saisie): array {
    $q = $db->prepare("SELECT m.enseignant_id, e.utilisateur_id AS uid FROM jury_stage_membres m JOIN enseignants e ON e.id = m.enseignant_id WHERE m.communaute_id = ?");
    $q->execute([$jury]);
    $membres = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    $q = $db->prepare("SELECT sa.id, sa.soutenance, sa.soutenance_salle, sa.president_id, sa.rapporteur_id, CONCAT_WS(' ', u.prenom, u.nom) AS nom
        FROM jury_stage_stages jss JOIN stages_admin sa ON sa.id = jss.stage_admin_id JOIN etudiants et ON et.id = sa.etudiant_id JOIN utilisateurs u ON u.id = et.utilisateur_id WHERE jss.communaute_id = ?");
    $q->execute([$jury]);
    $lire = fn($l, $k) => trim(is_string($l[$k] ?? null) ? $l[$k] : '');
    $nouveau = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $l = $saisie[$s['id']] ?? null;
        if (!is_array($l)) continue;
        [$date, $heure, $salle] = [$lire($l, 'date'), $lire($l, 'heure'), mb_substr($lire($l, 'salle'), 0, 60)];
        [$president, $rapporteur] = [(int)$lire($l, 'president'), (int)$lire($l, 'rapporteur')];
        if (($date === '') !== ($heure === '')) return ['', "{$s['nom']} : indiquez la date et l'heure ensemble."];
        $quand = null;
        if ($date !== '') {
            $t = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . substr($heure, 0, 5));
            if (!$t || $t->format('Y-m-d H:i') !== $date . ' ' . substr($heure, 0, 5)) return ['', "{$s['nom']} : date ou heure invalide."];
            $quand = $t->format('Y-m-d H:i:s');
        }
        foreach ([$president, $rapporteur] as $e) if ($e && !isset($membres[$e])) return ['', "{$s['nom']} : le président et le rapporteur doivent être membres de ce jury."];
        if ($president && $president === $rapporteur) return ['', "{$s['nom']} : le président et le rapporteur doivent être deux personnes différentes."];
        $nouveau[$s['id']] = ['quand' => $quand, 'salle' => $salle, 'president' => $president ?: null, 'rapporteur' => $rapporteur ?: null, 'avant' => $s];
    }

    // Un jury ne peut pas être dans deux salles à la même heure ; une salle ne reçoit qu'un jury à la fois.
    // Deux stagiaires du même jury, à la même heure et dans la même salle, soutiennent ensemble (binôme).
    $salles = [];
    foreach ($nouveau as $n) if ($n['quand']) {
        $cle = mb_strtolower($n['salle']);
        if (isset($salles[$n['quand']]) && $salles[$n['quand']] !== $cle) return ['', 'Ce jury a deux soutenances à la même heure dans deux salles (' . date('d/m/Y à H:i', strtotime($n['quand'])) . ').'];
        $salles[$n['quand']] = $cle;
    }
    $prise = $db->prepare("SELECT CONCAT_WS(' ', u.prenom, u.nom) FROM stages_admin sa JOIN jury_stage_stages jss ON jss.stage_admin_id = sa.id JOIN etudiants et ON et.id = sa.etudiant_id JOIN utilisateurs u ON u.id = et.utilisateur_id
        WHERE sa.soutenance = ? AND LOWER(sa.soutenance_salle) = ? AND sa.id NOT IN (SELECT stage_admin_id FROM jury_stage_stages WHERE communaute_id = ?) LIMIT 1");
    foreach ($salles as $quand => $salle) if ($salle !== '') {
        $prise->execute([$quand, $salle, $jury]);
        if ($nom = $prise->fetchColumn()) return ['', "La salle « $salle » est déjà prise le " . date('d/m/Y à H:i', strtotime($quand)) . " (soutenance de $nom)."];
    }

    $maj = $db->prepare("UPDATE stages_admin SET soutenance = ?, soutenance_salle = ?, president_id = ?, rapporteur_id = ? WHERE id = ?");
    $changes = 0;
    foreach ($nouveau as $id => $n) {
        $a = $n['avant'];
        $moment = $a['soutenance'] !== $n['quand'] || (string)$a['soutenance_salle'] !== $n['salle'];
        if (!$moment && (int)$a['president_id'] === (int)$n['president'] && (int)$a['rapporteur_id'] === (int)$n['rapporteur']) continue;
        $maj->execute([$n['quand'], $n['salle'] !== '' ? $n['salle'] : null, $n['president'], $n['rapporteur'], $id]);
        $changes++;
        if ($moment && $n['quand']) notif_etudiant_stage_admin($db, (int)$id, 'Soutenance de votre stage', 'Votre soutenance est fixée ' . ss_texte(['soutenance' => $n['quand'], 'soutenance_salle' => $n['salle']]) . '.');
        elseif ($a['soutenance'] && !$n['quand']) notif_etudiant_stage_admin($db, (int)$id, 'Soutenance de votre stage', 'La date de votre soutenance a été retirée. Une nouvelle date vous sera communiquée.');
    }
    if (!$changes) return ['Aucun changement dans le calendrier.', ''];
    $n = $db->prepare("INSERT INTO notifications (utilisateur_id, type, titre, message, lu, lien) VALUES (?, 'general', 'Calendrier des soutenances de stage', 'Le calendrier de votre jury a été mis à jour. Les dates sont dans « Note jury stage ».', 0, 'notes_stage.php')");
    foreach (array_unique($membres) as $uid) $n->execute([$uid]);
    $fixees = count(array_filter($nouveau, fn($n) => $n['quand']));
    return ["✅ Calendrier enregistré : $fixees soutenance(s) programmée(s) sur " . count($nouveau) . '. Les étudiants et le jury sont prévenus sur la plateforme.', ''];
}

/** Bloc de saisie d'un jury. $stages : lignes de stages_admin avec nom, prenom, matricule ; $saisie : valeurs à remettre après une erreur. */
function ss_formulaire(int $jury, array $membres, array $stages, ?array $saisie = null): string {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $choix = function (int $actuel) use ($membres, $h) {
        $o = '<option value="">—</option>';
        foreach ($membres as $m) $o .= '<option value="' . (int)$m['enseignant_id'] . '"' . ((int)$m['enseignant_id'] === $actuel ? ' selected' : '') . '>' . $h($m['prenom'] . ' ' . $m['nom']) . '</option>';
        return $o;
    };
    $fixees = count(array_filter($stages, fn($s) => $s['soutenance']));
    $o = '<details class="jr-box ss-box" id="calendrier-' . $jury . '" style="margin-top:8px;"' . ($saisie !== null ? ' open' : '') . '><summary>Calendrier des soutenances <span class="cv-meta">— ' . $fixees . ' sur ' . count($stages) . ' programmée(s)</span></summary>'
        . '<form method="POST" action="jury_stage.php"><input type="hidden" name="action" value="soutenances"><input type="hidden" name="communaute_id" value="' . $jury . '">'
        . '<fieldset class="ss-rapide"><legend>Remplir plusieurs lignes d\'un coup</legend>'
        . '<label>Date<input type="date" data-r="date"></label><label>Première heure<input type="time" data-r="heure"></label><label>Durée (min)<input type="number" data-r="duree" value="30" min="5" step="5"></label>'
        . '<label>Salle<input type="text" data-r="salle" maxlength="60"></label><label>Président<select data-r="president">' . $choix(0) . '</select></label><label>Rapporteur<select data-r="rapporteur">' . $choix(0) . '</select></label>'
        . '<button type="button" class="btn btn-primary btn-sm" data-remplir>Remplir les cases vides</button></fieldset>'
        . '<div class="table-wrap"><table class="ss-table"><thead><tr><th>Stagiaire</th><th>Date</th><th>Heure</th><th>Salle</th><th>Président</th><th>Rapporteur</th></tr></thead><tbody>';
    foreach ($stages as $s) {
        $id = (int)$s['id'];
        $nom = $s['prenom'] . ' ' . $s['nom'];
        $v = is_array($saisie[$id] ?? null) ? array_map(fn($x) => is_string($x) ? $x : '', $saisie[$id]) : ['date' => $s['soutenance'] ? substr($s['soutenance'], 0, 10) : '', 'heure' => $s['soutenance'] ? substr($s['soutenance'], 11, 5) : '',
            'salle' => $s['soutenance_salle'], 'president' => $s['president_id'], 'rapporteur' => $s['rapporteur_id']];
        $champ = fn($k, $type, $lib) => '<td><input type="' . $type . '" name="s[' . $id . '][' . $k . ']" value="' . $h($v[$k] ?? '') . '" maxlength="60" aria-label="' . $h("$lib, $nom") . '"></td>';
        $o .= '<tr><td><b>' . $h($nom) . '</b><br><span class="cv-meta">' . $h($s['matricule']) . '</span></td>' . $champ('date', 'date', 'Date') . $champ('heure', 'time', 'Heure') . $champ('salle', 'text', 'Salle');
        foreach (['president' => 'Président', 'rapporteur' => 'Rapporteur'] as $k => $lib) $o .= '<td><select name="s[' . $id . '][' . $k . ']" aria-label="' . $h("$lib, $nom") . '">' . $choix((int)($v[$k] ?? 0)) . '</select></td>';
        $o .= '</tr>';
    }
    return $o . '</tbody></table></div><button class="btn btn-green" type="submit" style="margin-top:12px;"><i class="fas fa-save"></i> Enregistrer le calendrier</button></form></details>';
}

/** Styles et script du bloc de saisie, à écrire une seule fois dans la page. */
function ss_outils(): string {
    return <<<'HTML'
<style>
.ss-rapide{display:flex;gap:10px;flex-wrap:wrap;align-items:end;border:1px solid var(--border);border-radius:10px;padding:10px 12px 12px;margin:12px 0}
.ss-rapide legend{font-size:13px;font-weight:600;padding:0 6px;color:var(--text-muted)}
.ss-rapide label{display:grid;gap:4px;font-size:12px;font-weight:600;color:var(--text-muted)}
.ss-box input,.ss-box select{padding:7px 9px;border:1px solid var(--border);border-radius:8px;background:var(--bg);color:var(--text);font:inherit;font-size:13px}
.ss-rapide input[type=number]{width:84px}.ss-rapide input[type=text]{width:120px}.ss-rapide select{max-width:170px}
.ss-table td{padding:8px!important}.ss-table input[type=text]{width:100%;min-width:90px}.ss-table select{width:100%;min-width:130px}
</style>
<script>
document.querySelectorAll('.ss-box').forEach(function (boite) {
    var val = function (k) { return boite.querySelector('[data-r=' + k + ']').value; };
    boite.querySelector('[data-remplir]').addEventListener('click', function () {
        var debut = val('heure').split(':'), minutes = debut.length > 1 ? +debut[0] * 60 + +debut[1] : null, duree = Math.max(5, +val('duree') || 30);
        boite.querySelectorAll('tbody tr').forEach(function (tr) {
            var c = function (k) { return tr.querySelector('[name$="[' + k + ']"]'); };
            var mettre = function (k, v) { if (v && !c(k).value) c(k).value = v; };
            // Une ligne déjà programmée garde sa date et son heure
            if (!c('date').value && !c('heure').value && val('date') && minutes !== null && minutes < 1440) {
                c('date').value = val('date');
                c('heure').value = String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
                minutes += duree;
            }
            mettre('salle', val('salle')); mettre('president', val('president')); mettre('rapporteur', val('rapporteur'));
        });
    });
});
</script>
HTML;
}
