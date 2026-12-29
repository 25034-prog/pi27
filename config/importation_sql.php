<?php
// ============================================================
// config/importation_sql.php — Remplir une base en ligne vide à partir d'un fichier .sql (phpMyAdmin ou mysqldump)
// phpMyAdmin écrit les clés et les AUTO_INCREMENT dans des ALTER TABLE à la fin du fichier. Les bases en ligne
// de type TiDB refusent d'ajouter AUTO_INCREMENT après coup : on les replace donc dans le CREATE TABLE.
// ============================================================

/** Découpe un texte SQL en instructions, sans se tromper sur les « ; » placés dans les textes et les commentaires. */
function sql_decouper(string $sql): array {
    $r = []; $courant = ''; $n = strlen($sql); $i = 0;
    while ($i < $n) {
        $c = $sql[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            $j = $i + 1;
            while ($j < $n) {
                if ($sql[$j] === '\\' && $c !== '`') { $j += 2; continue; }
                if ($sql[$j] === $c) { if (($sql[$j + 1] ?? '') === $c) { $j += 2; continue; } break; }
                $j++;
            }
            $courant .= substr($sql, $i, $j - $i + 1);
            $i = $j + 1;
        } elseif ($c === '#' || ($c === '-' && substr($sql, $i, 2) === '--' && ($i + 2 >= $n || ctype_space($sql[$i + 2])))) {
            $j = strpos($sql, "\n", $i);
            $i = $j === false ? $n : $j;
        } elseif ($c === '/' && ($sql[$i + 1] ?? '') === '*') {   // commentaires, y compris /*!40101 SET … */ : réglages inutiles ici
            $j = strpos($sql, '*/', $i + 2);
            $i = $j === false ? $n : $j + 2;
        } elseif ($c === ';') {
            if (trim($courant) !== '') $r[] = trim($courant);
            $courant = ''; $i++;
        } else {
            $k = max(1, strcspn($sql, "'\"`#-/;", $i));
            $courant .= substr($sql, $i, $k);
            $i += $k;
        }
    }
    if (trim($courant) !== '') $r[] = trim($courant);
    return $r;
}

/** Découpe une liste sur les virgules de premier niveau (hors parenthèses et textes). */
function sql_elements(string $s): array {
    $r = []; $courant = ''; $niveau = 0; $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
        $c = $s[$i];
        if ($c === "'" || $c === '"' || $c === '`') {
            $j = $i + 1;
            while ($j < $n) {
                if ($s[$j] === '\\' && $c !== '`') { $j += 2; continue; }
                if ($s[$j] === $c) { if (($s[$j + 1] ?? '') === $c) { $j += 2; continue; } break; }
                $j++;
            }
            $courant .= substr($s, $i, $j - $i + 1);
            $i = $j;
            continue;
        }
        if ($c === '(') $niveau++;
        if ($c === ')') $niveau--;
        if ($c === ',' && $niveau === 0) { $r[] = trim($courant); $courant = ''; } else $courant .= $c;
    }
    if (trim($courant) !== '') $r[] = trim($courant);
    return $r;
}

/** Prépare le contenu d'un fichier : ['tables' => [nom => CREATE TABLE complet], 'donnees' => [INSERT…]]. Lève une exception si le fichier contient autre chose. */
function sql_preparer(string $sql): array {
    $tables = []; $donnees = [];
    $nom = '(?:`[^`]+`\s*\.\s*)?`?([A-Za-z0-9_]+)`?';
    foreach (sql_decouper(preg_replace('/^\xEF\xBB\xBF/', '', $sql)) as $q) {
        if (preg_match("/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?$nom\s*\((.*)\)([^)]*)$/is", $q, $m)) {
            $tables[$m[1]] = ['elements' => sql_elements($m[2]), 'options' => $m[3]];
        } elseif (preg_match("/^ALTER\s+TABLE\s+$nom\s+(.*)$/is", $q, $m)) {
            if (!isset($tables[$m[1]])) throw new Exception("La table « {$m[1]} » est modifiée sans être créée : exportez la base complète (structure et données).");
            foreach (sql_elements($m[2]) as $e) {
                if (preg_match('/^ADD\s+(?!COLUMN\b)(.+)$/is', $e, $x)) $tables[$m[1]]['elements'][] = $x[1];
                elseif (preg_match('/^MODIFY\s+(?:COLUMN\s+)?(`([^`]+)`.*)$/is', $e, $x)) {
                    foreach ($tables[$m[1]]['elements'] as $i => $def) if (stripos($def, "`{$x[2]}`") === 0) $tables[$m[1]]['elements'][$i] = $x[1];
                } elseif (preg_match('/^AUTO_INCREMENT\s*=\s*\d+$/i', $e)) $tables[$m[1]]['options'] .= ' ' . $e;
                elseif (preg_match('/^(DISABLE|ENABLE)\s+KEYS$/i', $e)) continue;
                else throw new Exception('Modification de table non reconnue : ' . mb_substr($e, 0, 80));
            }
        } elseif (preg_match("/^(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s/i", $q)) {
            $donnees[] = $q;
        } elseif (!preg_match('/^(SET|START\s+TRANSACTION|BEGIN|COMMIT|LOCK\s+TABLES|UNLOCK\s+TABLES|USE|CREATE\s+DATABASE|DROP\s+(TABLE|DATABASE))\b/i', $q)) {
            throw new Exception('Instruction non acceptée dans ce fichier : ' . mb_substr($q, 0, 80));
        }
    }
    $creer = [];
    foreach ($tables as $t => $d) $creer[$t] = "CREATE TABLE `$t` (\n  " . implode(",\n  ", $d['elements']) . "\n)" . $d['options'];
    return ['tables' => $creer, 'donnees' => $donnees];
}

/** Crée les tables puis ajoute les données. La base doit être vide. */
function sql_importer(PDO $db, array $contenu): void {
    $tidb = stripos((string)$db->query("SELECT VERSION()")->fetchColumn(), 'tidb') !== false;
    $db->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION'");   // reprendre les valeurs telles quelles
    foreach ($contenu['tables'] as $q) {
        $q = preg_replace('/ENGINE\s*=\s*\w+/i', 'ENGINE=InnoDB', $q);
        if ($tidb && stripos($q, 'AUTO_INCREMENT') !== false) $q .= ' AUTO_ID_CACHE 1';   // numéros qui se suivent, comme avec MySQL
        $db->exec($q);
    }
    foreach ($contenu['donnees'] as $q) $db->exec($q);
}
