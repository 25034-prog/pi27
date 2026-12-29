<?php
// ============================================================
// config/xlsx_remplir.php — Remplit un modèle Excel (.xlsx) sans toucher à sa mise en page
//   Seule la première feuille est modifiée : styles, logo, listes déroulantes et cellules fusionnées restent ceux du modèle.
//   Écrit en PHP pur (extension zlib) : ni ZipArchive ni bibliothèque à installer.
//
//   Valeur d'une cellule : texte ; nombre ; ['date', 'AAAA-MM-JJ[ HH:MM[:SS]]'] ; ['heure', 'HH:MM'] ; ['lien', url, texte]
// ============================================================

/** Fichiers contenus dans une archive .xlsx : nom => [méthode, crc, taille, contenu compressé]. */
function xr_lire(string $octets): array {
    $fin = strrpos($octets, "PK\x05\x06");
    if ($fin === false) throw new RuntimeException('Modèle Excel illisible.');
    $f = unpack('vnb/Vtaille/Vdebut', substr($octets, $fin + 10, 10));
    $p = $f['debut'];
    $o = [];
    for ($i = 0; $i < $f['nb']; $i++) {
        if (substr($octets, $p, 4) !== "PK\x01\x02") throw new RuntimeException('Modèle Excel illisible.');
        $e = unpack('vmethode/x4/Vcrc/Vcomp/Vtaille/vnom/vextra/vcom/x8/Vpos', substr($octets, $p + 10, 36));
        $nom = substr($octets, $p + 46, $e['nom']);
        $l = unpack('vnom/vextra', substr($octets, $e['pos'] + 26, 4));
        $o[$nom] = [$e['methode'], $e['crc'], $e['taille'], substr($octets, $e['pos'] + 30 + $l['nom'] + $l['extra'], $e['comp'])];
        $p += 46 + $e['nom'] + $e['extra'] + $e['com'];
    }
    return $o;
}

function xr_contenu(array $f): string {
    $c = $f[0] === 8 ? gzinflate($f[3]) : $f[3];
    if ($c === false) throw new RuntimeException('Modèle Excel illisible.');
    return $c;
}

function xr_fichier(string $contenu): array { return [8, crc32($contenu), strlen($contenu), gzdeflate($contenu)]; }

/** Archive .zip (ou .xlsx) à partir de nom => [méthode, crc, taille, contenu compressé]. */
function xr_ecrire(array $fichiers): string {
    [$corps, $index] = ['', ''];
    $d = getdate();
    $date = pack('vv', $d['hours'] << 11 | $d['minutes'] << 5 | $d['seconds'] >> 1, ($d['year'] - 1980) << 9 | $d['mon'] << 5 | $d['mday']);
    foreach ($fichiers as $nom => [$methode, $crc, $taille, $data]) {
        // 0x0800 : noms en UTF-8
        $tete = pack('vvv', 20, 0x0800, $methode) . $date . pack('VVVvv', $crc, strlen($data), $taille, strlen($nom), 0);
        $index .= "PK\x01\x02" . pack('v', 20) . $tete . pack('vvvVV', 0, 0, 0, 0, strlen($corps)) . $nom;
        $corps .= "PK\x03\x04" . $tete . $nom . $data;
    }
    return $corps . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($fichiers), count($fichiers), strlen($index), strlen($corps), 0);
}

/** Texte sûr dans le XML (Excel refuse les caractères de contrôle et plus de 32 767 caractères). */
function xr_texte($v): string {
    $v = mb_substr(mb_scrub((string)$v, 'UTF-8'), 0, 32000, 'UTF-8');
    return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $v), ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Date au format numérique d'Excel (jours depuis le 30/12/1899), ou null. */
function xr_date(?string $v): ?float {
    if (!$v || !preg_match('/^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d\d):(\d\d)(?::(\d\d))?)?/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
    return gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]) / 86400 + 25569 + round((($m[4] ?? 0) * 3600 + ($m[5] ?? 0) * 60 + ($m[6] ?? 0)) / 86400, 10);
}

/** Attributs et contenu XML d'une valeur ; null si la cellule reste vide. $x : préfixe des balises du modèle. */
function xr_valeur($v, string $x): ?array {
    if (is_array($v)) {
        if ($v[0] === 'date') { $n = xr_date($v[1]); return $n === null ? null : ['', "<{$x}v>$n</{$x}v>"]; }
        if ($v[0] === 'heure') return preg_match('/^(\d\d):(\d\d)/', (string)$v[1], $m) ? ['', "<{$x}v>" . round(($m[1] * 60 + $m[2]) / 1440, 10) . "</{$x}v>"] : null;
        [, $url, $texte] = $v;
        if (!preg_match('~^https?://~i', (string)$url)) return null;
        if (strlen($url) > 250) return xr_valeur($url, $x);   // limite d'Excel pour LIEN_HYPERTEXTE
        return [' t="str"', "<{$x}f>" . xr_texte('HYPERLINK("' . str_replace('"', '%22', $url) . '","' . str_replace('"', '""', $texte) . '")') . "</{$x}f><{$x}v>" . xr_texte($texte) . "</{$x}v>"];
    }
    if ($v === null || $v === '') return null;
    if (is_int($v) || is_float($v)) return ['', "<{$x}v>$v</{$x}v>"];
    return [' t="inlineStr"', "<{$x}is><{$x}t xml:space=\"preserve\">" . xr_texte($v) . "</{$x}t></{$x}is>"];
}

/**
 * Remplit la première feuille du modèle et rend le fichier .xlsx.
 * $lignes : liste de [colonne => valeur], écrites à partir de la ligne $premiere ; $derniere : dernière ligne prévue dans le modèle
 *   (au-delà, des lignes sont ajoutées avec le même style).
 * $textes : [expression régulière => texte] appliqués aux textes d'en-tête. $numero : colonne du modèle qui numérote les lignes.
 */
function xr_remplir(string $modele, array $lignes, int $premiere, int $derniere, array $textes = [], string $numero = ''): string {
    $octets = file_get_contents($modele);
    if ($octets === false) throw new RuntimeException('Modèle Excel introuvable.');
    $fichiers = xr_lire($octets);
    $feuille = 'xl/worksheets/sheet1.xml';
    if (!isset($fichiers[$feuille])) throw new RuntimeException('Modèle Excel inattendu : première feuille introuvable.');
    $xml = xr_contenu($fichiers[$feuille]);
    if (!preg_match('/<(\w+:)?sheetData>(.*)<\/(?:\w+:)?sheetData>/s', $xml, $m, PREG_OFFSET_CAPTURE)) throw new RuntimeException('Modèle Excel inattendu.');
    $x = $m[1][1] < 0 ? '' : $m[1][0];
    [$data, $debut] = $m[2];
    $avant = substr($xml, 0, $debut);
    $apres = substr($xml, $debut + strlen($data));

    preg_match_all("~<{$x}row r=\"(\d+)\"(?:[^>]*/>|.*?</{$x}row>)~s", $data, $r);
    $rangees = array_combine($r[1], $r[0]);
    foreach ($rangees as $n => &$ligne) if ($n < $premiere) foreach ($textes as $motif => $texte)
        $ligne = preg_replace_callback($motif, fn() => xr_texte($texte), $ligne);
    unset($ligne);

    $fin = $premiere + count($lignes) - 1;
    if ($fin > $derniere) {   // plus de lignes que prévu : même style, une ligne sur deux
        for ($n = $derniere; $n <= $fin; $n++) {
            $src = $derniere - 2 + (($n - $derniere) % 2);
            if (!isset($rangees[$src])) break;
            $rangees[$n] = preg_replace(["~(<{$x}row r=\")$src\"~", "~(<{$x}c r=\"[A-Z]+)$src\"~"], ["\${1}$n\"", "\${1}$n\""],
                preg_replace_callback("~<{$x}f>[^<]*~", fn($f) => preg_replace("/(?<![\d\$])$src\b/", (string)$n, $f[0]), $rangees[$src]));
        }
        ksort($rangees);
        $apres = preg_replace_callback('/sqref="[^"]*"/', fn($s) => preg_replace("/$derniere\b/", (string)$fin, $s[0]), $apres);
    }

    foreach (array_values($lignes) as $i => $valeurs) {
        $n = $premiere + $i;
        if (!isset($rangees[$n])) throw new RuntimeException("Modèle Excel inattendu : ligne $n absente.");
        $rangees[$n] = preg_replace_callback("~<{$x}c r=\"([A-Z]+)$n\"([^>]*?)(/>|>(.*?)</{$x}c>)~s", function ($c) use ($valeurs, $x, $n, $i, $numero) {
            $col = $c[1];
            $attr = preg_replace('/ t="[^"]*"/', '', rtrim($c[2]));
            if ($col === $numero && preg_match("~<{$x}f>.*?</{$x}f>~s", $c[4] ?? '', $f)) return "<{$x}c r=\"$col$n\"$attr>{$f[0]}<{$x}v>" . ($i + 1) . "</{$x}v></{$x}c>";
            $v = xr_valeur($valeurs[$col] ?? null, $x);
            return $v === null ? $c[0] : "<{$x}c r=\"$col$n\"$attr{$v[0]}>{$v[1]}</{$x}c>";
        }, $rangees[$n]);
    }
    $fichiers[$feuille] = xr_fichier($avant . implode('', $rangees) . $apres);

    // Excel recalcule les formules à l'ouverture
    if (isset($fichiers['xl/workbook.xml'])) {
        $w = xr_contenu($fichiers['xl/workbook.xml']);
        if (!str_contains($w, 'calcPr')) $fichiers['xl/workbook.xml'] = xr_fichier(preg_replace('~</(\w+:)?workbook>~', '<$1calcPr calcId="191029" fullCalcOnLoad="1"/>$0', $w));
    }
    return xr_ecrire($fichiers);
}
