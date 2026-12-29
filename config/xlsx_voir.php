<?php
// ============================================================
// config/xlsx_voir.php — Affiche la première feuille d'un fichier Excel (.xlsx) dans une page
//   Garde les couleurs, bordures, largeurs, cellules fusionnées, dates, liens et images du fichier. Lecture seule.
//   xv_feuille($octets) rend le HTML de la feuille ; xv_css() rend ses styles.
// ============================================================
require_once __DIR__ . '/xlsx_remplir.php';

/** Fichier XML de l'archive, sans préfixe d'espace de noms (Excel et les autres outils n'utilisent pas les mêmes). */
function xv_xml(array $fichiers, string $nom): ?SimpleXMLElement {
    if (!isset($fichiers[$nom])) return null;
    $xml = preg_replace_callback('/<[^<>]+>/', fn($m) => preg_replace(['/\sxmlns(:\w+)?="[^"]*"/', '~^<(/?)\w+:~', '/\s\w+:(\w+)="/'], ['', '<$1', ' $1="'], $m[0]), xr_contenu($fichiers[$nom]));
    $x = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    return $x === false ? null : $x;
}

/** « AB12 » => [colonne 28, ligne 12] */
function xv_position(string $ref): array {
    preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
    $c = 0;
    foreach (str_split($m[1] ?? 'A') as $l) $c = $c * 26 + ord($l) - 64;
    return [$c, (int)($m[2] ?? 1)];
}

function xv_couleur(?SimpleXMLElement $c): string {
    if (!$c) return '';
    if (preg_match('/^(?:[0-9A-F]{2})?([0-9A-F]{6})$/i', (string)$c['rgb'], $m)) return '#' . $m[1];
    return ['0' => '#ffffff', '1' => '#000000'][(string)$c['theme']] ?? '';
}

function xv_fond(?SimpleXMLElement $fill, string $balise = 'fgColor'): string {
    $c = $fill ? xv_couleur($fill->patternFill->$balise ?? null) : '';
    return $c !== '' ? "background:$c;" : '';
}

/** Styles CSS et format de nombre de chaque style de cellule du fichier. */
function xv_styles(?SimpleXMLElement $s): array {
    if (!$s) return [];
    $formats = [9 => '0%', 10 => '0.00%', 14 => 'dd/mm/yyyy', 20 => 'hh:mm', 21 => 'hh:mm', 22 => 'dd/mm/yyyy hh:mm'];
    foreach ($s->numFmts->numFmt ?? [] as $f) $formats[(int)$f['numFmtId']] = (string)$f['formatCode'];
    $polices = $fonds = $bords = $styles = [];
    foreach ($s->fonts->font ?? [] as $f) $polices[] = (isset($f->b) ? 'font-weight:700;' : '') . (isset($f->i) ? 'font-style:italic;' : '')
        . 'font-size:' . round((float)($f->sz['val'] ?? 11) * 4 / 3, 1) . 'px;' . (($c = xv_couleur($f->color ?? null)) !== '' ? "color:$c;" : '');
    foreach ($s->fills->fill ?? [] as $f) $fonds[] = xv_fond($f);
    foreach ($s->borders->border ?? [] as $b) {
        $css = '';
        foreach (['left', 'right', 'top', 'bottom'] as $cote) if (isset($b->$cote) && ($t = (string)$b->$cote['style']) !== '')
            $css .= "border-$cote:" . (in_array($t, ['medium', 'thick'], true) ? '2px' : '1px') . ' solid ' . (xv_couleur($b->$cote->color ?? null) ?: '#444') . ';';
        $bords[] = $css;
    }
    foreach ($s->cellXfs->xf ?? [] as $x) {
        $a = $x->alignment;
        $horizontal = (string)($a['horizontal'] ?? '');
        $styles[] = [($polices[(int)$x['fontId']] ?? '') . ($fonds[(int)$x['fillId']] ?? '') . ($bords[(int)$x['borderId']] ?? '')
            . (in_array($horizontal, ['left', 'center', 'right'], true) ? "text-align:$horizontal;" : '')
            . 'vertical-align:' . (['center' => 'middle', 'top' => 'top', 'bottom' => 'bottom'][(string)($a['vertical'] ?? '')] ?? 'middle') . ';', $formats[(int)$x['numFmtId']] ?? '', $horizontal];
    }
    return $styles;
}

/** Nombre d'Excel selon son format : date, heure, pourcentage. */
function xv_nombre(string $v, string $format): string {
    $f = strtolower($format);
    if (str_contains($f, 'yy') || str_contains($f, 'hh')) {
        $s = (int)round((float)$v * 86400);
        return gmdate(trim((str_contains($f, 'yy') ? 'd/m/Y ' : '') . (str_contains($f, 'hh') ? 'H:i' : '')), $s - 25569 * 86400);
    }
    if (str_ends_with($f, '%')) return rtrim(rtrim(number_format((float)$v * 100, 2, ',', ''), '0'), ',') . ' %';
    return str_replace('.', ',', $v);
}

/** Texte et lien d'une cellule. */
function xv_cellule(SimpleXMLElement $c, array $chaines, string $format): array {
    $t = (string)$c['t'];
    if ($t === 'inlineStr') return [xv_texte($c->is), ''];
    $v = (string)$c->v;
    if ($t === 's') return [$chaines[(int)$v] ?? '', ''];
    $lien = preg_match('/^HYPERLINK\("(https?:[^"]+)"/i', (string)$c->f, $m) ? $m[1] : '';
    return [$v === '' || $t === 'str' || $t === 'e' ? $v : xv_nombre($v, $format), $lien];
}

/** Texte simple ou en plusieurs morceaux mis en forme. */
function xv_texte(?SimpleXMLElement $n): string {
    if (!$n) return '';
    $o = (string)$n->t;
    foreach ($n->r as $r) $o .= (string)$r->t;
    return $o;
}

function xv_feuille(string $octets): string {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $fichiers = xr_lire($octets);
    $x = xv_xml($fichiers, 'xl/worksheets/sheet1.xml');
    if (!$x) throw new RuntimeException('Fichier Excel inattendu : première feuille introuvable.');
    $s = xv_xml($fichiers, 'xl/styles.xml');
    $styles = xv_styles($s);
    $chaines = [];
    foreach (xv_xml($fichiers, 'xl/sharedStrings.xml')->si ?? [] as $si) $chaines[] = xv_texte($si);

    $largeurs = [];
    foreach ($x->cols->col ?? [] as $c) for ($i = (int)$c['min']; $i <= min((int)$c['max'], 200); $i++) $largeurs[$i] = (string)$c['hidden'] === '1' ? 0 : (int)round((float)$c['width'] * 7 + 5);

    // Cellules, dernière ligne et dernière colonne utiles
    $cellules = $hauteurs = [];
    $colonnes = $fin = 1;
    foreach ($x->sheetData->row as $r) {
        $n = (int)$r['r'];
        $hauteurs[$n] = (string)$r['ht'] !== '' ? (int)round((float)$r['ht'] * 4 / 3) : 20;
        foreach ($r->c as $c) {
            [$col] = xv_position((string)$c['r']);
            $st = $styles[(int)$c['s']] ?? ['', '', ''];
            [$texte, $lien] = xv_cellule($c, $chaines, $st[1]);
            $cellules[$n][$col] = [$texte, $lien, $st, in_array((string)$c['t'], ['', 'n'], true)];
            if ($texte !== '') { $fin = max($fin, $n); $colonnes = max($colonnes, $col); }
        }
    }
    $fusions = $cachees = [];
    foreach ($x->mergeCells->mergeCell ?? [] as $m) {
        [$a, $b] = array_pad(explode(':', (string)$m['ref']), 2, (string)$m['ref']);
        [[$c1, $l1], [$c2, $l2]] = [xv_position($a), xv_position($b)];
        $colonnes = max($colonnes, $c2);
        $fusions[$l1][$c1] = [$c2 - $c1 + 1, $l2 - $l1 + 1];
        for ($l = $l1; $l <= $l2; $l++) for ($c = $c1; $c <= $c2; $c++) if ($l !== $l1 || $c !== $c1) $cachees[$l][$c] = true;
    }

    // Lignes figées par Excel : les titres de colonnes restent visibles, le reste défile
    $fige = (int)($x->sheetViews->sheetView->pane['ySplit'] ?? 0);
    $tete = $fige;
    while ($tete > 1 && array_filter($cellules[$tete - 1] ?? [], fn($c) => $c[0] !== '')) $tete--;
    $dernier = max($fin, $fige + 12);

    // Une ligne sur deux colorée par une mise en forme conditionnelle
    $bande = null;
    foreach ($x->conditionalFormatting as $cf) foreach ($cf->cfRule as $r) if (preg_replace('/\s/', '', (string)$r->formula) === 'MOD(ROW(),2)=0')
        $bande = [xv_position(explode(':', (string)$cf['sqref'])[0])[1], xv_fond($s->dxfs->dxf[(int)$r['dxfId']]->fill ?? null, 'bgColor')];

    $images = xv_images($fichiers);
    $o = '<table class="xv" style="width:' . array_sum(array_map(fn($c) => $largeurs[$c] ?? 69, range(1, $colonnes))) . 'px"><colgroup>';
    for ($c = 1; $c <= $colonnes; $c++) $o .= '<col style="width:' . ($largeurs[$c] ?? 69) . 'px">';
    $o .= '</colgroup><tbody>';
    for ($n = 1; $n <= $dernier; $n++) {
        if ($fige && $n === $tete) $o .= '</tbody><tbody class="xv-tete">';
        if ($fige && $n === $fige + 1) $o .= '</tbody><tbody class="xv-lignes">';
        $o .= '<tr style="height:' . ($hauteurs[$n] ?? 20) . 'px">';
        for ($c = 1; $c <= $colonnes; $c++) {
            if (isset($cachees[$n][$c])) continue;
            [$texte, $lien, $st, $nombre] = $cellules[$n][$c] ?? ['', '', ['', '', ''], false];
            $css = $st[0] . ($nombre && $st[2] === '' ? 'text-align:right;' : '') . ($bande && $n >= $bande[0] && $n % 2 === 0 ? $bande[1] : '');
            [$cs, $rs] = $fusions[$n][$c] ?? [1, 1];
            $balise = $fige && $n >= $tete && $n <= $fige ? 'th' : 'td';
            $o .= "<$balise" . (isset($images[$n][$c]) ? ' class="xv-image"' : '') . ($cs > 1 ? " colspan=\"$cs\"" : '') . ($rs > 1 ? " rowspan=\"$rs\"" : '') . ($css !== '' ? ' style="' . $h($css) . '"' : '') . '>' . ($images[$n][$c] ?? '')
                . ($lien !== '' ? '<a href="' . $h($lien) . '" target="_blank" rel="noopener">' . $h($texte) . '</a>' : nl2br($h($texte))) . "</$balise>";
        }
        $o .= '</tr>';
    }
    return $o . '</tbody></table>';
}

/** Images de la feuille (logo), placées dans la cellule où elles commencent. */
function xv_images(array $fichiers): array {
    $o = $cibles = [];
    foreach (xv_xml($fichiers, 'xl/drawings/_rels/drawing1.xml.rels')->Relationship ?? [] as $r) $cibles[(string)$r['Id']] = 'xl/media/' . basename((string)$r['Target']);
    $d = xv_xml($fichiers, 'xl/drawings/drawing1.xml');
    foreach (['oneCellAnchor', 'twoCellAnchor'] as $type) foreach ($d->$type ?? [] as $a) {
        $nom = $cibles[(string)$a->pic->blipFill->blip['embed']] ?? '';
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][strtolower(pathinfo($nom, PATHINFO_EXTENSION))] ?? '';
        if ($mime === '' || !isset($fichiers[$nom])) continue;
        $px = fn($emu) => (int)round((int)$emu / 9525);
        $o[(int)$a->from->row + 1][(int)$a->from->col + 1] = '<img src="data:' . $mime . ';base64,' . base64_encode(xr_contenu($fichiers[$nom])) . '" alt="" style="left:' . $px($a->from->colOff) . 'px;top:' . $px($a->from->rowOff)
            . 'px;height:' . min(90, max(40, $px($a->ext['cy'] ?? 0) ?: 82)) . 'px">';
    }
    return $o;
}

function xv_css(): string {
    return '<style>
.xv-cadre{overflow:auto;max-height:calc(100vh - 230px);min-height:320px;border:1px solid var(--border);border-radius:10px;background:#fff}
.main-content table.xv{table-layout:fixed;border-collapse:separate;border-spacing:0;color:#172b42;font-family:Calibri,Carlito,Arial,sans-serif;background:#fff}
.main-content table.xv td,.main-content table.xv th{padding:3px 6px;border-bottom:1px solid #e3e8ef;border-right:1px solid #e3e8ef;text-align:left;font-weight:400;font-size:14.7px;line-height:1.25;overflow-wrap:break-word}
.main-content table.xv tbody:first-of-type td{border-color:transparent}
.main-content table.xv tr:hover>td{background:inherit}
.main-content table.xv .xv-image{position:relative;z-index:1}
.xv-tete{position:sticky;top:0;z-index:2}
table.xv img{position:absolute;width:auto}
table.xv a{color:#1a4fb4;text-decoration:underline}
@media print{.xv-cadre{overflow:visible;max-height:none;border:0}}
</style>';
}
