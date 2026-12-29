<?php
// ============================================================
// config/stages_lien.php — Lien entre les demandes de stage (stages_hors_admin) et les stages suivis (stages_admin)
//   Un stage obtenu par une entreprise doit exister dans stages_admin : c'est là que se trouvent
//   l'encadrant, la convention, le rapport et le jury.
// ============================================================

/** Condition SQL : stage trouvé par l'étudiant et pas encore validé par l'administration.
 *  Les anciennes déclarations, enregistrées « valide » sans être passées par l'administration, en font partie. */
function sl_a_valider(string $a = 'sh'): string {
    return "($a.type_demande = 'trouve' AND $a.est_rattrapage = 0 AND ($a.statut = 'en_attente' OR ($a.statut = 'valide' AND $a.stage_admin_id IS NULL AND $a.entreprise_id IS NULL
            AND NOT EXISTS (SELECT 1 FROM stages_admin sla WHERE sla.etudiant_id = $a.etudiant_id AND sla.type_stage = $a.type_stage AND sla.statut = 'valide'))))";
}

/** Condition SQL : ce stage n'a pas encore sa ligne dans stages_admin. */
function sl_sans_suivi(string $a = 'sh'): string {
    return "NOT EXISTS (SELECT 1 FROM stages_admin sla WHERE sla.id = $a.stage_admin_id OR (sla.etudiant_id = $a.etudiant_id AND sla.type_stage = $a.type_stage AND sla.statut = 'valide'))";
}

/** Crée le stage suivi de chaque étudiant choisi par une entreprise, s'il manque. Peut être appelée à chaque page. */
function sl_synchroniser(PDO $db): void {
    $lignes = $db->query("SELECT sh.* FROM stages_hors_admin sh JOIN etudiants et ON et.id = sh.etudiant_id
                          WHERE sh.statut = 'valide' AND sh.entreprise_id IS NOT NULL AND " . sl_sans_suivi() . " ORDER BY sh.id")->fetchAll(PDO::FETCH_ASSOC);
    if (!$lignes) return;
    $ajout = $db->prepare("INSERT INTO stages_admin (etudiant_id, entreprise_id, type_stage, statut, description, matricule, note_moyenne, notes_publication) VALUES (?, ?, ?, 'valide', ?, ?, ?, ?)");
    $lien = $db->prepare("UPDATE stages_hors_admin SET stage_admin_id = ? WHERE id = ?");
    $faits = [];
    foreach ($lignes as $s) {
        $cle = $s['etudiant_id'] . '|' . $s['type_stage'];
        if (isset($faits[$cle])) continue;   // un seul stage suivi par étudiant et par type
        $faits[$cle] = true;
        $ajout->execute([$s['etudiant_id'], $s['entreprise_id'], $s['type_stage'], $s['description'], $s['matricule'], $s['note_moyenne'], (int)$s['notes_publication']]);
        $lien->execute([$db->lastInsertId(), $s['id']]);
    }
}
