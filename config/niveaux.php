<?php
// ============================================================
// config/niveaux.php — Niveaux d'études (licence S1 à S6, master S1 à S4 dans chaque filière) et passage de semestre
// Un étudiant garde le MÊME compte (même e-mail, même matricule) pendant toute sa scolarité :
// seul son niveau change. Chaque changement est gardé dans etudiants_niveaux (historique).
// ============================================================

require_once __DIR__ . '/niveau_utilisateur.php';

/** Tous les semestres : S1 à S6 de licence, puis S1 à S4 de chaque filière de master. */
function niveaux_liste(): array { return array_merge(...array_map('array_keys', array_values(nu_niveaux()))); }

/** Semestre suivant, dans le même master ; null en fin de master (S4) ou si la valeur est inconnue. Après S6 de licence, ou sans filière de master précisée, il faut choisir : voir niveau_choix_master(). */
function niveau_suivant(string $n): ?string {
    if (!nu_connu($n) || nu_ordre($n) === 10 || niveau_choix_master($n)) return null;
    return 'S' . ((int)substr($n, 1) + 1) . (nu_master($n) !== '' ? '-' . nu_master($n) : '');
}
/** Semestres possibles quand le master est à choisir (après S6, ou master sans filière) : ['S1-AI' => 'Master AI', …]. */
function niveau_choix_master(string $n): array {
    if (!in_array($n, ['S6', 'S1-M', 'S2-M', 'S3-M'], true)) return [];
    $r = [];
    foreach (nu_masters() as $code => [$nom]) $r['S' . ($n === 'S6' ? 1 : (int)substr($n, 1) + 1) . "-$code"] = $nom;
    return $r;
}

function niveaux_installer(PDO $db): void {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $db->exec("CREATE TABLE IF NOT EXISTS etudiants_niveaux (
        id INT AUTO_INCREMENT PRIMARY KEY,
        etudiant_id INT NOT NULL,
        ancien_niveau VARCHAR(10) NULL,
        nouveau_niveau VARCHAR(10) NOT NULL,
        source VARCHAR(60) NULL,          -- « Passage de semestre », « Import Excel »…
        date_changement DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY idx_etu (etudiant_id)
    ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
}

/** Change le niveau d'un étudiant et garde la trace. */
function niveau_changer(PDO $db, int $etudiant_id, string $nouveau, string $source = ''): bool {
    if (!nu_connu($nouveau)) return false;
    niveaux_installer($db);
    $st = $db->prepare("SELECT niveau FROM etudiants WHERE id = ?");
    $st->execute([$etudiant_id]);
    $ancien = $st->fetchColumn();
    if ($ancien === false || $ancien === $nouveau) return false;
    $db->prepare("UPDATE etudiants SET niveau = ? WHERE id = ?")->execute([$nouveau, $etudiant_id]);
    $db->prepare("INSERT INTO etudiants_niveaux (etudiant_id, ancien_niveau, nouveau_niveau, source) VALUES (?, ?, ?, ?)")
       ->execute([$etudiant_id, $ancien ?: null, $nouveau, $source ?: null]);
    return true;
}

/** Libellé proposé pour le semestre qui se termine : « 2026-2027 — Semestre 1 » (sept.–janv.) ou « Semestre 2 ». */
function semestre_courant_libelle(): string {
    $m = (int)date('n'); $y = (int)date('Y');
    $debut = $m >= 9 ? $y : $y - 1;
    $sem = ($m >= 9 || $m <= 1) ? 'Semestre 1' : 'Semestre 2';
    return $debut . '-' . ($debut + 1) . ' — ' . $sem;
}
