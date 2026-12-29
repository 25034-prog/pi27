<?php
// ============================================================
// config/semestres_master.php — Conversion automatique des anciens semestres de master
//   Avant, la base numérotait le master à la suite de la licence. Maintenant, le master a ses propres semestres S1 à S4 :
//   S1-AI … S4-AI, S1-CYB … S4-CYB, et S1-M … S4-M quand la filière n'est pas encore choisie.
//   Aucun étudiant, projet, numéro ou date n'est perdu. Appelée par niveau_utilisateur.php ; sans effet quand tout est déjà converti.
// ============================================================

/** Ancienne écriture (semestre 7 à 10 de tout le cursus) => nouvelle (semestre 1 à 4 du master). Les autres valeurs ne changent pas. */
function sm_nouveau(string $valeur): string {
    if (!preg_match('/^S(\d+)(?:-(AI|CYB))?$/', $valeur, $m) || $m[1] < 7 || $m[1] > 10) return $valeur;
    return 'S' . ($m[1] - 6) . '-' . ($m[2] ?? 'M');
}

function sm_convertir(PDO $db): void {
    foreach ([['etudiants', 'niveau'], ['etudiants', 'moyenne_niveau'], ['projets', 'niveau'], ['etudiants_niveaux', 'ancien_niveau'], ['etudiants_niveaux', 'nouveau_niveau']] as [$table, $col]) {
        try {
            $anciens = $db->query("SELECT DISTINCT $col FROM $table WHERE $col REGEXP '^S([789]|10)(-|$)'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($anciens as $v) $db->prepare("UPDATE $table SET $col = ? WHERE $col = ?")->execute([sm_nouveau($v), $v]);
        } catch (PDOException $e) { /* table ou colonne pas encore créée : rien à convertir */ }
    }
    // Dates de clôture et derniers numéros de projet : la clé contient le semestre
    try {
        foreach ($db->query("SELECT cle, valeur FROM config WHERE cle REGEXP '^(date_cloture_modifications|dernier_numero_projet)_S([789]|10)(-|$)'")->fetchAll(PDO::FETCH_KEY_PAIR) as $cle => $valeur) {
            $i = strrpos($cle, '_') + 1;
            $nouvelle = substr($cle, 0, $i) . sm_nouveau(substr($cle, $i));
            $garder = strpos($cle, 'dernier_numero') === 0 ? 'GREATEST(CAST(valeur AS UNSIGNED), CAST(VALUES(valeur) AS UNSIGNED))' : 'valeur';   // une clé déjà convertie est gardée
            $db->prepare("INSERT INTO config (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = $garder")->execute([$nouvelle, $valeur]);
            $db->prepare("DELETE FROM config WHERE cle = ?")->execute([$cle]);
        }
    } catch (PDOException $e) { /* table config absente */ }
}
