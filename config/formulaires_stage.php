<?php
// ============================================================
// config/formulaires_stage.php — Formulaires Excel des stages remplis avec les données de la plateforme
//   fs_formulaires() : les formulaires, leurs colonnes remplies et celles à compléter à la main.
//   fs_excel()       : le fichier Excel rempli (mise en page du modèle conservée, voir xlsx_remplir.php).
// Aucune donnée n'est inventée : ce que la plateforme n'enregistre pas reste vide.
// ============================================================
require_once __DIR__ . '/xlsx_remplir.php';
require_once __DIR__ . '/types_stage.php';
require_once __DIR__ . '/numero_projet.php';
require_once __DIR__ . '/co_encadrants.php';
require_once __DIR__ . '/convention_stage.php';
require_once __DIR__ . '/rapport_stage.php';
require_once __DIR__ . '/jury_stage.php';
require_once __DIR__ . '/stages_lien.php';
require_once __DIR__ . '/soutenance_stage.php';

/**
 * Référence => titre, contenu, types de stage, première et dernière ligne du tableau dans le modèle,
 * colonnes à compléter à la main (« main ») et précision affichée (« note »).
 */
function fs_formulaires(): array {
    return [
        'DOC-ST-09' => ['titre' => 'État des stages', 'contenu' => 'Étudiants, organisme d’accueil, dates, documents remis et soutenance.', 'types' => ['S4', 'S6', 'S2-M', 'S4-M'], 'lignes' => [8, 278],
            'main' => 'fiche d’évaluation du tuteur', 'note' => 'La convention signée est comptée comme contrat d’affectation.'],
        'DOC-ST-10' => ['titre' => 'Liste des projets de fin d’études (PFE)', 'contenu' => 'Stages de fin d’études (S6 de licence, S4 de master), encadrants, dates, rapport et soutenance.', 'types' => ['S6', 'S4-M'], 'lignes' => [8, 107],
            'main' => 'code du projet, sexe, coefficient, contrat, fiche de proposition, attestation, autorisation, rapport signé, poster, formulaire, rapport corrigé et invité',
            'note' => 'Date, heure, salle, président et rapporteur se saisissent dans Jury stage, « Calendrier des soutenances ».'],
        'DOC-ST-11' => ['titre' => 'Demandes de stage S4 et S2 Master', 'contenu' => 'Étudiant, organisme, dates et liens vers les documents.', 'types' => ['S4', 'S2-M'], 'lignes' => [7, 107],
            'main' => 'fiche d’évaluation du tuteur', 'note' => 'La convention est mise dans la colonne du contrat, et le CV joint dans celle de la demande.'],
        'DOC-ST-12' => ['titre' => 'Demandes de stage PFE', 'contenu' => 'Étudiant, organisme, intitulé du PFE, encadrant, tuteur et liens vers les documents.', 'types' => ['S6', 'S4-M'], 'lignes' => [7, 107],
            'main' => 'contrat d’affectation et fiche de proposition', 'note' => 'Le CV joint est mis dans la colonne de la demande.'],
        'DOC-ST-13' => ['titre' => 'Journal de stage facultatif', 'contenu' => 'Une ligne par stagiaire, prête à compléter.', 'types' => ['S4', 'S6', 'S2-M', 'S4-M'], 'lignes' => [7, 107],
            'main' => 'date, activités, résultats, difficultés, actions et observations du tuteur', 'note' => ''],
        'DOC-ST-14' => ['titre' => 'Suivi des soutenances PFE', 'contenu' => 'Rapport déposé, encadrant et jury.', 'types' => ['S6', 'S4-M'], 'lignes' => [7, 107],
            'main' => 'autorisation de soutenance, poster et autres livrables', 'note' => 'Le dossier est « Incomplet » sans rapport, sinon « À vérifier ». Le jury est écrit dans les observations.'],
        'DOC-ST-16' => ['titre' => 'Calendrier des soutenances', 'contenu' => 'Date, heure, salle, sujet, jury et encadrants.', 'types' => ['S4', 'S6', 'S2-M', 'S4-M', 'projets'], 'lignes' => [12, 41],
            'main' => 'session ; pour les projets, président et rapporteur',
            'note' => 'Stages : tout se saisit dans Jury stage, « Calendrier des soutenances ». Projets : date, heure et salle viennent de l’emploi du temps.'],
        'DOC-ST-17' => ['titre' => 'État d’avancement des PFE', 'contenu' => 'Une ligne par PFE : sujet, organisme, encadrant, tuteur et état.', 'types' => ['S6', 'S4-M'], 'lignes' => [7, 107],
            'main' => 'date du suivi, code, avancement, travaux, difficultés, actions et échéance', 'note' => 'L’état (non démarré, en cours, terminé) vient des dates du stage et du rapport.'],
    ];
}

/** Année universitaire d'une date : de septembre à août (« 2026/2027 »). */
function fs_annee(?string $date): string {
    $t = $date ? strtotime($date) : time();
    $a = (int)date('Y', $t) - ((int)date('n', $t) < 9 ? 1 : 0);
    return $a . '/' . ($a + 1);
}

/** Stages suivis par SupNum et demandes des étudiants, avec tout ce que la plateforme en sait. */
function fs_stages(PDO $db): array {
    static $lignes = null;
    if ($lignes !== null) return $lignes;
    cs_installer($db); rs_installer($db); sj_installer($db); ss_installer($db); sl_synchroniser($db);

    $etudiant = "et.matricule, et.filiere, et.niveau, u.nom, u.prenom, u.email, u.telephone";
    $entreprise = "en.adresse AS org_adresse, en.responsable AS org_contact, en.email AS org_email, en.telephone AS org_tel";
    $suivis = [];
    foreach ($db->query("SELECT sa.id, sa.etudiant_id, sa.type_stage, sa.description, sa.soutenance AS quand, sa.soutenance_salle AS salle, $etudiant, en.nom_entreprise AS organisme, $entreprise,
            COALESCE(cs.date_debut, sa.date_debut) AS debut, COALESCE(cs.date_fin, sa.date_fin) AS fin, cs.id AS convention, cs.statut AS convention_statut, cs.sujet, cs.tuteur_nom,
            CONCAT_WS(' ', ue.prenom, ue.nom) AS encadrant, CONCAT_WS(' ', upr.prenom, upr.nom) AS president, CONCAT_WS(' ', ura.prenom, ura.nom) AS rapporteur,
            (SELECT COUNT(*) FROM notes_stage n WHERE n.stage_admin_id = sa.id AND n.type = 'jury' AND n.note IS NOT NULL) AS soutenu
        FROM stages_admin sa JOIN etudiants et ON et.id = sa.etudiant_id JOIN utilisateurs u ON u.id = et.utilisateur_id
        LEFT JOIN entreprises en ON en.id = sa.entreprise_id
        LEFT JOIN (SELECT stage_admin_id, MAX(id) AS id FROM conventions_stage GROUP BY stage_admin_id) derniere ON derniere.stage_admin_id = sa.id
        LEFT JOIN conventions_stage cs ON cs.id = derniere.id
        LEFT JOIN enseignants e ON e.id = sa.enseignant_id LEFT JOIN utilisateurs ue ON ue.id = e.utilisateur_id
        LEFT JOIN enseignants pr ON pr.id = sa.president_id LEFT JOIN utilisateurs upr ON upr.id = pr.utilisateur_id
        LEFT JOIN enseignants ra ON ra.id = sa.rapporteur_id LEFT JOIN utilisateurs ura ON ura.id = ra.utilisateur_id
        WHERE sa.statut = 'valide' ORDER BY et.matricule, sa.id") as $s) $suivis[$s['id']] = $s + ['etat' => 'valide', 'demande' => null, 'cv' => null, 'rapport' => null, 'jury' => null];

    foreach ($db->query("SELECT id, stage_admin_id, date_depot FROM rapports_stage WHERE stage_admin_id IS NOT NULL AND fichier <> '' ORDER BY id") as $r)
        if (isset($suivis[$r['stage_admin_id']])) $suivis[$r['stage_admin_id']]['rapport'] = $r;
    foreach ($db->query("SELECT js.stage_admin_id, m.date_debut, m.date_fin, CONCAT_WS(' ', u.prenom, u.nom) AS membre FROM jury_stage_stages js
            JOIN jury_stage_membres m ON m.communaute_id = js.communaute_id JOIN enseignants e ON e.id = m.enseignant_id JOIN utilisateurs u ON u.id = e.utilisateur_id ORDER BY m.id") as $j) {
        if (!isset($suivis[$j['stage_admin_id']])) continue;
        $x = &$suivis[$j['stage_admin_id']]['jury'];
        $x ??= ['debut' => $j['date_debut'], 'fin' => $j['date_fin'], 'membres' => []];
        $x['membres'][] = $j['membre'];
        unset($x);
    }

    // Demandes : rattachées au stage suivi quand elles l'ont donné, sinon une ligne à part
    $par_etudiant = [];
    foreach ($suivis as $id => $s) $par_etudiant[$s['etudiant_id'] . '|' . $s['type_stage']] = $id;
    $demandes = [];
    foreach ($db->query("SELECT sh.id, sh.etudiant_id, sh.type_stage, sh.type_demande, sh.statut, sh.stage_admin_id, sh.description, sh.cv_url, sh.date_demande, sh.date_debut AS debut, sh.date_fin AS fin, $etudiant,
            COALESCE(NULLIF(en.nom_entreprise, ''), sh.entreprise_nom) AS organisme, $entreprise
        FROM stages_hors_admin sh JOIN etudiants et ON et.id = sh.etudiant_id JOIN utilisateurs u ON u.id = et.utilisateur_id LEFT JOIN entreprises en ON en.id = sh.entreprise_id
        WHERE sh.est_rattrapage = 0 ORDER BY sh.date_demande, sh.id") as $d) {
        $id = $d['statut'] === 'valide' ? ($d['stage_admin_id'] ?: ($par_etudiant[$d['etudiant_id'] . '|' . $d['type_stage']] ?? 0)) : 0;
        if (isset($suivis[$id])) {
            $s = &$suivis[$id];
            $s['demande'] = $d['date_demande']; $s['cv'] = $d['cv_url'];
            foreach (['debut', 'fin', 'organisme', 'description'] as $k) if (empty($s[$k])) $s[$k] = $d[$k];
            unset($s);
            continue;
        }
        $demandes[] = ['id' => null, 'demande' => $d['date_demande'], 'cv' => $d['cv_url'], 'etat' => $d['statut'] === 'rejete' ? 'rejete' : 'attente', 'trouve' => $d['type_demande'] === 'trouve',
            'convention' => null, 'convention_statut' => null, 'sujet' => null, 'tuteur_nom' => null, 'encadrant' => '', 'soutenu' => 0, 'rapport' => null, 'jury' => null, 'quand' => null, 'salle' => '', 'president' => '', 'rapporteur' => ''] + $d;
    }
    $lignes = array_merge(array_values($suivis), $demandes);
    foreach ($lignes as &$s) {
        if (ts_master($s['type_stage'])) $s['filiere'] = nu_filiere((nu_niveau($s['niveau'])[0] ?? '') === 'M' ? $s['niveau'] : 'S1-M', '');   // en master, la filière est AI ou Cybersécurité
        $s['annee'] = fs_annee($s['debut'] ?: $s['demande']);
        $s['intitule'] = trim((string)($s['sujet'] ?: $s['description']));
        $s['signee'] = in_array($s['convention_statut'], ['signee', 'archivee'], true);
        $j = $s['jury'];
        $s['soutenance'] = $s['soutenu'] ? 'Réalisée' : ($j || $s['quand'] ? 'Programmée' : 'À programmer');
        $s['date_soutenance'] = $s['quand'] ? substr($s['quand'], 0, 10) : ($j && substr($j['debut'], 0, 10) === substr($j['fin'], 0, 10) ? substr($j['debut'], 0, 10) : null);
        $s['heure_soutenance'] = ['heure', $s['quand'] ? substr($s['quand'], 11, 5) : ''];
        $s['jury_texte'] = $j ? 'Jury : ' . implode(', ', $j['membres']) . ($s['quand'] ? '. Soutenance ' . ss_texte(['soutenance' => $s['quand'], 'soutenance_salle' => $s['salle']]) : ($s['date_soutenance'] ? '' : ' (du ' . date('d/m/Y', strtotime($j['debut'])) . ' au ' . date('d/m/Y', strtotime($j['fin'])) . ')')) : '';
    }
    unset($s);
    return $lignes;
}

/** Une ligne par étudiant des équipes de projet inscrites à l'emploi du temps des soutenances. */
function fs_soutenances_projets(PDO $db): array {
    static $lignes = null;
    if ($lignes !== null) return $lignes;
    np_installer($db);
    $salles = [];
    foreach ($db->query("SELECT COALESCE(communaute_id, id) AS cid, MAX(salle) AS salle FROM jury_membres GROUP BY COALESCE(communaute_id, id)") as $j) $salles[$j['cid']] = trim((string)$j['salle']);
    $lignes = $db->query("SELECT c.debut AS debut, c.communaute_id, et.matricule, et.filiere, et.niveau, u.nom, u.prenom, p.numero, p.titre, " . ce_noms_sql($db) . " AS encadrant
        FROM soutenance_creneaux c JOIN equipes eq ON eq.id = c.equipe_id JOIN projets p ON p.id = eq.projet_id
        JOIN membres_equipe me ON me.equipe_id = eq.id JOIN etudiants et ON et.id = me.etudiant_id JOIN utilisateurs u ON u.id = et.utilisateur_id
        WHERE NOT EXISTS (SELECT 1 FROM soutenance_exclusions x WHERE x.equipe_id = eq.id AND x.etudiant_id = et.id)
        ORDER BY c.debut, c.communaute_id, eq.id, u.nom, u.prenom")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lignes as &$l) $l = ['filiere' => nu_filiere($l['niveau'], $l['filiere'])] + $l + ['annee' => fs_annee($l['debut']), 'salle' => $salles[$l['communaute_id']] ?? '', 'type_stage' => 'projets', 'etat' => 'valide', 'intitule' => np_titre($l['numero'], $l['titre'])];
    unset($l);
    return $lignes;
}

/** Durée lisible d'un stage : « 3 mois », « 10 semaines », « 12 jours ». */
function fs_duree(?string $debut, ?string $fin): string {
    if (!$debut || !$fin || $fin < $debut) return '';
    $jours = (int)round((strtotime($fin) - strtotime($debut)) / 86400) + 1;
    if ($jours < 14) return $jours . ' jour' . ($jours > 1 ? 's' : '');
    $mois = $jours / 30.4;
    return $mois >= 2 && abs($mois - round($mois)) < 0.12 ? round($mois) . ' mois' : round($jours / 7) . ' semaines';
}

/** Stages à écrire dans un formulaire, selon les filtres de la page. */
function fs_lignes(PDO $db, string $ref, array $f): array {
    $types = fs_formulaires()[$ref]['types'];
    if ($ref === 'DOC-ST-16' && $f['type'] === 'projets') $lignes = fs_soutenances_projets($db);
    else {
        $types = ts_du_choix($f['type'], array_values(array_diff($types, ['projets'])));
        $lignes = array_filter(fs_stages($db), fn($s) => in_array($s['type_stage'], $types, true) && ($s['id']
            || in_array($ref, ['DOC-ST-11', 'DOC-ST-12'], true)                     // formulaires de demandes : toutes les demandes
            || ($ref === 'DOC-ST-09' && $s['trouve'])));                             // état des stages : aussi les stages trouvés, en attente ou refusés
    }
    if ($ref === 'DOC-ST-16' && $f['type'] !== 'projets') usort($lignes, fn($a, $b) => strcmp($a['quand'] ?? $a['date_soutenance'] ?? '9', $b['quand'] ?? $b['date_soutenance'] ?? '9'));   // calendrier : dans l'ordre des dates
    return array_values(array_filter($lignes, fn($s) => ($f['annee'] === '' || $s['annee'] === $f['annee']) && ($f['filiere'] === '' || $s['filiere'] === $f['filiere'])));
}

/** Cellules d'une ligne du formulaire : colonne => valeur (voir xlsx_remplir.php). $base : adresse du dossier admin. */
function fs_cellules(string $ref, array $s, string $base): array {
    $date = fn($d) => ['date', $d];
    $nom = trim($s['prenom'] . ' ' . $s['nom']);
    if ($s['type_stage'] === 'projets') return ['A' => $date(substr($s['debut'], 0, 10)), 'B' => ['heure', substr($s['debut'], 11, 5)], 'C' => $s['salle'], 'D' => $s['matricule'], 'E' => $nom, 'F' => $s['intitule'], 'J' => $s['encadrant']];

    $rapport = $s['rapport'] ? ['lien', "$base/rapports.php?telecharger=" . (int)$s['rapport']['id'], 'Ouvrir le rapport'] : null;
    $convention = $s['convention'] ? ['lien', "$base/convention_stage_doc.php?id=" . (int)$s['convention'], $s['signee'] ? 'Convention signée' : 'Convention à signer'] : null;
    $cv = ['lien', trim((string)$s['cv']), 'Voir le CV'];
    $recu = fn($v) => $v ? 'Reçu' : 'Non reçu';
    $obs = ['valide' => '', 'attente' => 'Demande en attente', 'rejete' => 'Demande refusée'][$s['etat']];
    $organisme = ['H' => $s['organisme'], 'I' => $s['org_adresse'], 'J' => $s['org_contact'], 'K' => $s['org_email'], 'L' => $s['org_tel'], 'M' => $date($s['debut']), 'N' => $date($s['fin'])];
    $identite = ['A' => $date($s['demande']), 'B' => $s['matricule'], 'C' => $s['nom'], 'D' => $s['prenom'], 'E' => $s['filiere'], 'F' => $s['email'], 'G' => $s['telephone']];

    switch ($ref) {
        case 'DOC-ST-09': return ['B' => $s['matricule'], 'C' => $s['nom'], 'D' => $s['prenom'], 'E' => $s['filiere'], 'F' => ts_libelle($s['type_stage']), 'G' => $s['email'], 'H' => $s['telephone'], 'I' => $s['organisme'],
            'J' => $date($s['debut']), 'K' => $date($s['fin']), 'L' => $s['tuteur_nom'], 'M' => ['valide' => 'Oui', 'attente' => 'En attente', 'rejete' => 'Non'][$s['etat']], 'N' => $recu($s['demande'])]
            + ($s['etat'] === 'valide' ? ['O' => $recu($s['signee']), 'P' => $recu($s['rapport']), 'R' => $s['soutenance'], 'S' => $s['jury_texte']] : []);
        case 'DOC-ST-10': return ['C' => $s['matricule'], 'D' => $s['nom'], 'E' => $s['prenom'], 'F' => $s['filiere'], 'H' => $s['email'], 'I' => $s['telephone'], 'J' => $s['intitule'], 'K' => fs_duree($s['debut'], $s['fin']),
            'L' => $s['organisme'], 'M' => $s['org_adresse'], 'N' => $s['tuteur_nom'], 'O' => $s['encadrant'], 'Q' => $s['demande'] ? 'Oui' : 'Non', 'U' => $date(substr((string)($s['rapport']['date_depot'] ?? ''), 0, 10)), 'AA' => $s['president'], 'AB' => $s['rapporteur'],
            'AD' => $date($s['date_soutenance']), 'AE' => $s['heure_soutenance'], 'AF' => $s['salle']];
        case 'DOC-ST-11': return $identite + $organisme + ['O' => $cv, 'P' => $convention, 'Q' => $rapport, 'S' => $s['etat'] === 'valide' ? $s['soutenance'] : null, 'T' => $obs ?: $s['jury_texte']];
        case 'DOC-ST-12': return $identite + $organisme + ['O' => $s['intitule'], 'P' => $s['encadrant'], 'Q' => $s['tuteur_nom'], 'R' => $cv, 'U' => $convention, 'V' => $obs ?: $s['jury_texte']];
        case 'DOC-ST-13': return ['B' => $s['matricule'], 'C' => $s['nom'], 'D' => $s['prenom'], 'E' => $s['filiere'], 'F' => ts_libelle($s['type_stage']), 'G' => $s['organisme']];
        case 'DOC-ST-14': return ['A' => $date($s['rapport']['date_depot'] ?? null), 'B' => $s['matricule'], 'C' => $s['nom'], 'D' => $s['prenom'], 'E' => $s['filiere'], 'F' => $s['intitule'], 'G' => $s['organisme'], 'H' => $s['encadrant'],
            'I' => $rapport, 'M' => $s['rapport'] ? 'À vérifier' : 'Incomplet', 'N' => $s['soutenu'] ? trim('Soutenance réalisée. ' . $s['jury_texte']) : $s['jury_texte']];
        case 'DOC-ST-16': return ['A' => $date($s['date_soutenance']), 'B' => $s['heure_soutenance'], 'C' => $s['salle'], 'H' => $s['president'], 'I' => $s['rapporteur'], 'D' => $s['matricule'], 'E' => $nom, 'F' => $s['intitule'], 'G' => $s['organisme'], 'J' => $s['encadrant'], 'K' => $s['tuteur_nom']];
        case 'DOC-ST-17':
            $auj = date('Y-m-d');
            return ['C' => $s['matricule'], 'D' => $nom, 'E' => $s['filiere'], 'F' => $s['intitule'], 'G' => $s['organisme'], 'H' => $s['encadrant'], 'I' => $s['tuteur_nom'],
                'O' => !$s['debut'] ? null : ($s['debut'] > $auj ? 'Non démarré' : ($s['rapport'] && $s['fin'] && $s['fin'] < $auj ? 'Terminé' : 'En cours'))];
    }
    return [];
}

/** Fichier Excel rempli. $f : ['annee' => …, 'filiere' => …, 'type' => …], chaîne vide = tout. */
function fs_excel(PDO $db, string $ref, string $modele, array $f, string $base): string {
    [$premiere, $derniere] = fs_formulaires()[$ref]['lignes'];
    $textes = ['~(?<=Année universitaire : )[\d./…]+~u' => $f['annee'] ?: fs_annee(null)];
    // Les titres des modèles ne citent que la licence : on y écrit les stages réellement listés
    $types = ts_du_choix($f['type'], array_values(array_diff(fs_formulaires()[$ref]['types'], ['projets'])));
    $noms = preg_replace('~, (?=[^,]*$)~', ' et ', implode(', ', array_map('ts_libelle', $types)));
    $textes['~(?<=DEMANDES DE STAGE )S4\b|(?<=PFE )S6\b~u'] = mb_strtoupper($noms);
    $textes['~(?<=Semestre )S6\b~u'] = $noms;
    if ($ref === 'DOC-ST-16') {
        $textes['~(?<=Département / Filière : )[.…]+~u'] = $f['filiere'] ?: 'toutes les filières';
        $textes['~(?<=Type de soutenance : )[.…]+~u'] = $f['type'] === 'projets' ? 'projets intégrateurs' : 'stages ' . $noms;
    }
    $lignes = array_map(fn($s) => fs_cellules($ref, $s, $base), fs_lignes($db, $ref, $f));
    return xr_remplir($modele, $lignes, $premiere, $derniere, $textes, in_array($ref, ['DOC-ST-09', 'DOC-ST-10'], true) ? 'A' : '');
}
