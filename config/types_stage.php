<?php
// ============================================================
// config/types_stage.php — Les stages de SupNum
//   Licence : S4 (L2) et S6 (L3, PFE) · Master : S2 (M1) et S4 (M2, fin d'études), dans les deux filières.
//   Dans la base, type_stage vaut S4, S6, S2-M ou S4-M (même écriture que les semestres de master).
//   Les colonnes sont mises à jour toutes seules à la première ouverture d'une page.
// ============================================================
require_once __DIR__ . '/niveau_utilisateur.php';
if (function_exists('getDB')) ts_installer(getDB());

/** Type => [nom court, nom complet, stage de fin d'études (PFE)]. */
function ts_types(): array {
    return ['S4' => ['S4', 'S4 (L2)', false], 'S6' => ['S6', 'S6 (fin de licence)', true],
        'S2-M' => ['S2 Master', 'S2 de master (M1)', false], 'S4-M' => ['S4 Master', 'S4 de master (M2, fin d’études)', true]];
}
function ts_libelle(?string $type): string { return ts_types()[$type ?? ''][0] ?? ((string)$type !== '' ? (string)$type : '—'); }
function ts_complet(?string $type): string { return ts_types()[$type ?? ''][1] ?? ts_libelle($type); }

/** Stage de fin d'études : suivi par un encadrant, avec rapport et soutenance de PFE. Les autres sont notés par le jury seulement. */
function ts_pfe(?string $type): bool { return ts_types()[$type ?? ''][2] ?? false; }
function ts_master(?string $type): bool { return str_ends_with((string)$type, '-M'); }

/** Types de fin d'études, pour une condition SQL : 'S6','S4-M'. */
function ts_sql_pfe(): string { return "'" . implode("','", array_filter(array_keys(ts_types()), 'ts_pfe')) . "'"; }

/** Stage à faire dans ce semestre (« S2-AI » => « S2-M »), ou '' s'il n'y en a pas. */
function ts_du_niveau(?string $niveau): string { return isset(ts_types()[$t = nu_base($niveau)]) ? $t : ''; }

/** Choix proposés dans les filtres : valeur => [texte, types]. */
function ts_choix(): array {
    $r = ['licence' => ['Licence', ['S4', 'S6']]];
    foreach (['S4', 'S6'] as $t) $r[$t] = [ts_libelle($t), [$t]];
    $r['master'] = ['Master', ['S2-M', 'S4-M']];
    foreach (['S2-M', 'S4-M'] as $t) $r[$t] = [ts_libelle($t), [$t]];
    return $r;
}
/** Types correspondant à un choix, parmi $parmi. Sans choix, ou si rien ne correspond : tous. */
function ts_du_choix(string $choix, array $parmi): array { return array_values(array_intersect($parmi, ts_choix()[$choix][1] ?? [])) ?: $parmi; }

function ts_installer(PDO $db): void {
    static $fait = false; if ($fait) return; $fait = true;
    try {
        $tables = $db->query("SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'type_stage'
            AND TABLE_NAME IN ('stages_admin', 'stages_hors_admin', 'jury_stage_membres') AND COLUMN_TYPE NOT LIKE '%S4-M%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) $db->exec("ALTER TABLE `$t` MODIFY type_stage ENUM('S4','S6','S2-M','S4-M') NOT NULL");
    } catch (PDOException $e) { /* droits insuffisants : les stages de licence marchent comme avant */ }
}
