<?php
// ============================================================
// admin/formulaires_stage.php — Formulaires Excel des stages (DOC-ST-…), remplis avec les données de la plateforme ou vierges
//   Les modèles sont dans modeles/formulaires_stage/. Pour en changer un, remplacez le fichier (mêmes colonnes).
//   Un nouveau fichier Excel ajouté dans ce dossier apparaît dans la liste, à ouvrir ou à télécharger tel quel.
//   ?voir=DOC-ST-… : le formulaire rempli s'ouvre dans la page, sans téléchargement (config/xlsx_voir.php).
// ============================================================
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'administrateur') { header('Location: ../login.php'); exit; }
require_once '../config/page_admin.php';
require_once '../config/formulaires_stage.php';
require_once '../config/xlsx_voir.php';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$db = getDB();
$connus = fs_formulaires();

$modeles = [];   // nom du fichier => référence connue ou ''
foreach (glob(__DIR__ . '/../modeles/formulaires_stage/*.xlsx') ?: [] as $chemin) {
    $nom = basename($chemin);
    if ($nom[0] === '~') continue;   // fichier temporaire d'Excel
    $modeles[$nom] = preg_match('/^DOC-ST-\d+/', $nom, $m) && isset($connus[$m[0]]) ? $m[0] : '';
}

// Filtres : année universitaire, filière, type
$stages = fs_stages($db);
$projets = fs_soutenances_projets($db);
$annees = array_unique(array_merge([fs_annee(null)], array_column($stages, 'annee'), array_column($projets, 'annee')));
rsort($annees);
$filieres = array_unique(array_filter(array_merge(array_column($stages, 'filiere'), array_column($projets, 'filiere'))));
sort($filieres);
$lire = fn($k, $choix) => in_array($_GET[$k] ?? '', $choix, true) ? $_GET[$k] : '';
$f = ['annee' => ($_GET['annee'] ?? '') === 'toutes' ? '' : ($lire('annee', $annees) ?: fs_annee(null)), 'filiere' => $lire('filiere', $filieres), 'type' => $lire('type', array_merge(array_keys(ts_choix()), ['projets']))];
$filtre = ['annee' => $f['annee'] ?: 'toutes', 'filiere' => $f['filiere']];

$erreur = '';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$base = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

// Téléchargement d'un formulaire rempli, ou de tous dans une archive
if (isset($_GET['remplir'])) {
    $suffixe = '-rempli' . ($f['type'] ? '-' . $f['type'] : '') . ($f['filiere'] ? '-' . $f['filiere'] : '') . '-' . str_replace('/', '-', $f['annee'] ?: 'toutes-annees') . '.xlsx';
    try {
        $fichiers = [];
        foreach ($modeles as $nom => $ref) if ($ref !== '' && ($_GET['remplir'] === 'tous' || $_GET['remplir'] === $ref))
            $fichiers[pathinfo($nom, PATHINFO_FILENAME) . $suffixe] = fs_excel($db, $ref, __DIR__ . '/../modeles/formulaires_stage/' . $nom, $f, $base);
        if ($fichiers) {
            $zip = $_GET['remplir'] === 'tous';
            $nom = $zip ? 'Formulaires-de-stage' . str_replace('.xlsx', '.zip', $suffixe) : array_key_first($fichiers);
            $contenu = $zip ? xr_ecrire(array_map(fn($c) => [0, crc32($c), strlen($c), $c], $fichiers)) : reset($fichiers);
            header('Content-Type: ' . ($zip ? 'application/zip' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
            header('Content-Disposition: attachment; filename="' . $nom . '"');
            header('Content-Length: ' . strlen($contenu));
            header('Cache-Control: private, no-store');
            echo $contenu;
            exit;
        }
        $erreur = 'Ce formulaire n’existe pas.';
    } catch (RuntimeException $e) { $erreur = 'Le fichier n’a pas pu être rempli : ' . $e->getMessage() . ' Vérifiez le modèle dans modeles/formulaires_stage.'; }
}

$lien = fn($ref, $type = '', $action = 'remplir') => '?' . http_build_query(array_filter([$action => $ref, 'type' => $type] + $filtre));
// Choix possibles : tous, puis licence et master ; $detail : aussi chaque semestre
$types_boutons = function ($ref, bool $detail = true) use ($connus) {
    $r = [''];
    foreach (ts_choix() as $k => [, $types]) {
        $n = count(array_intersect($types, $connus[$ref]['types']));
        if ($n === 2 || ($n === 1 && count($types) === 1 && ($detail || count($connus[$ref]['types']) === 2))) $r[] = $k;
    }
    return in_array('projets', $connus[$ref]['types'], true) ? [...$r, 'projets'] : $r;
};
$nom_type = fn($ref, $t) => $t === '' ? ($ref === 'DOC-ST-16' ? 'Tous les stages' : 'Tous') : ($t === 'projets' ? 'Projets' : ts_choix()[$t][0]);

// Formulaire ouvert dans la page : rempli s'il est connu, sinon le fichier tel quel
if (is_string($_GET['voir'] ?? null)) {
    $ref = $_GET['voir'];
    $nom = isset($modeles[$ref]) ? $ref : (string)array_search($ref, $modeles, true);
    if ($nom !== '') {
        $ref = $modeles[$nom];
        $chemin = __DIR__ . '/../modeles/formulaires_stage/' . $nom;
        if ($ref !== '' && !in_array($f['type'], $types_boutons($ref), true)) $f['type'] = $types_boutons($ref)[0];
        try { $feuille = xv_feuille($ref !== '' ? fs_excel($db, $ref, $chemin, $f, $base) : (string)file_get_contents($chemin)); }
        catch (Throwable $e) { $erreur = 'Le fichier ne peut pas être ouvert ici : ' . $e->getMessage() . ' Vous pouvez le télécharger.'; }
    } else $erreur = 'Ce formulaire n’existe pas.';
}
if (isset($feuille)) {
    $titre = $connus[$ref]['titre'] ?? pathinfo($nom, PATHINFO_FILENAME);
    $nb = $ref !== '' ? count(fs_lignes($db, $ref, $f)) : 0;
    pa_debut($titre, 'formulaires_stage.php', '', xv_css());
    ?>
<style>
.fv-barre { display: flex; gap: 14px; align-items: end; flex-wrap: wrap; margin-bottom: 14px; }
.fv-barre label { display: grid; gap: 5px; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.fv-barre select, .fv-barre input { padding: 9px 12px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--text); font: inherit; font-size: 14px; max-width: 300px; }
.fv-pied { margin-top: 12px; font-size: 13px; color: var(--text-muted); line-height: 1.55; max-width: 100ch; }
</style>
<div class="ap-titre">
    <h1 class="page-title"><?= $h($titre) ?></h1>
    <div><a class="ap-btn" href="?<?= $h(http_build_query(array_filter($filtre))) ?>"><i class="fas fa-arrow-left"></i> Tous les formulaires</a>
        <a class="ap-btn fort" href="<?= $h($ref !== '' ? $lien($ref, $f['type']) : '../modeles/formulaires_stage/' . rawurlencode($nom)) ?>" download><i class="fas fa-download"></i> Télécharger (Excel)</a></div>
</div>
<form method="GET" class="fv-barre">
    <label>Formulaire<select name="voir" onchange="this.form.submit()"><?php foreach ($modeles as $n => $r): ?><option value="<?= $h($r ?: $n) ?>"<?= $n === $nom ? ' selected' : '' ?>><?= $h($connus[$r]['titre'] ?? pathinfo($n, PATHINFO_FILENAME)) ?></option><?php endforeach; ?></select></label>
    <?php if ($ref !== ''): ?>
    <?php if (count($types_boutons($ref)) > 1): ?><label>Type<select name="type" onchange="this.form.submit()"><?php foreach ($types_boutons($ref) as $t): ?><option value="<?= $t ?>"<?= $t === $f['type'] ? ' selected' : '' ?>><?= $h($nom_type($ref, $t)) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label>Année universitaire<select name="annee" onchange="this.form.submit()"><?php foreach ($annees as $a): ?><option<?= $a === $f['annee'] ? ' selected' : '' ?>><?= $h($a) ?></option><?php endforeach; ?><option value="toutes"<?= $f['annee'] === '' ? ' selected' : '' ?>>Toutes</option></select></label>
    <label>Filière<select name="filiere" onchange="this.form.submit()"><option value="">Toutes</option><?php foreach ($filieres as $x): ?><option<?= $x === $f['filiere'] ? ' selected' : '' ?>><?= $h($x) ?></option><?php endforeach; ?></select></label>
    <?php if ($nb): ?><label>Chercher dans la feuille<input type="search" id="fvCherche" placeholder="Nom, matricule, organisme…"></label><?php endif; ?>
    <?php endif; ?>
    <noscript><button class="ap-btn">Afficher</button></noscript>
</form>
<div class="xv-cadre" tabindex="0" role="region" aria-label="<?= $h($titre) ?>"><?= $feuille ?></div>
<?php if ($ref !== ''): ?><p class="fv-pied"><?= $nb ? $nb . ' ligne' . ($nb > 1 ? 's' : '') . ' remplie' . ($nb > 1 ? 's' : '') . ' avec les données de la plateforme.' : 'Aucune donnée pour ces filtres : la feuille est vide.' ?> À compléter à la main : <?= $h($connus[$ref]['main']) ?>.<?= $connus[$ref]['note'] ? ' ' . $h($connus[$ref]['note']) : '' ?></p><?php endif; ?>
<script>
(function () {
    var champ = document.getElementById('fvCherche'); if (!champ) return;
    var simple = function (t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    var lignes = [].map.call(document.querySelectorAll('.xv-lignes tr'), function (tr) { return [tr, simple(tr.textContent)]; });
    champ.addEventListener('input', function () { var m = simple(champ.value.trim()); lignes.forEach(function (l) { l[0].hidden = m !== '' && l[1].indexOf(m) < 0; }); });
    champ.form.addEventListener('submit', function (e) { if (document.activeElement === champ) e.preventDefault(); });
})();
</script>
    <?php
    pa_fin();
    exit;
}

pa_debut('Formulaires de stage', 'formulaires_stage.php');
?>
<style>
.fs-filtre { display: flex; gap: 16px; align-items: end; flex-wrap: wrap; }
.fs-filtre label { display: grid; gap: 5px; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.fs-filtre select { min-width: 170px; padding: 9px 12px; border: 1px solid var(--border); border-radius: 9px; background: var(--bg); color: var(--text); font: 500 14px inherit; font-family: inherit; }
.main-content .fs-liste { padding: 0; }
.fs-ligne { display: grid; grid-template-columns: minmax(250px, 1fr) auto; gap: 6px 24px; align-items: center; padding: 18px 20px; }
.fs-ligne + .fs-ligne { border-top: 1px solid var(--ap-ligne); }
.fs-ligne h2 { font-size: 16px; margin: 0 0 4px; } .fs-ligne h2 small { font-weight: 600; font-size: 12px; color: var(--text-muted); margin-left: 8px; white-space: nowrap; }
.fs-ligne p { margin: 0; font-size: 14px; } .fs-ligne details { margin-top: 6px; font-size: 13px; color: var(--text-muted); } .fs-ligne summary { cursor: pointer; font-weight: 600; } .fs-ligne details p { font-size: 13px; margin-top: 5px; max-width: 75ch; line-height: 1.55; }
.fs-duo { display: inline-flex; } .fs-duo a:first-child { border-radius: 9px 0 0 9px; } .fs-duo a:last-child { border-radius: 0 9px 9px 0; border-left-color: rgba(255,255,255,.35); } .fs-duo a:last-child:not(.fort) { border-left: 0; }
.fs-actions { max-width: 640px; display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
@media (max-width: 800px) { .fs-ligne { grid-template-columns: minmax(0, 1fr); } .fs-actions { justify-content: flex-start; } }
</style>
<div class="ap-titre">
    <h1 class="page-title">Formulaires de stage</h1>
    <?php if (array_filter($modeles)): ?><div><a class="ap-btn" href="<?= $h($lien('tous')) ?>"><i class="fas fa-file-archive"></i> Tout télécharger, remplis (.zip)</a></div><?php endif; ?>
</div>
<?php if ($erreur): ?><div class="alert alert-error"><?= $h($erreur) ?></div><?php endif; ?>
<div class="card">
    <form method="GET" class="fs-filtre">
        <label>Année universitaire<select name="annee" onchange="this.form.submit()"><?php foreach ($annees as $a): ?><option<?= $a === $f['annee'] ? ' selected' : '' ?>><?= $h($a) ?></option><?php endforeach; ?><option value="toutes"<?= $f['annee'] === '' ? ' selected' : '' ?>>Toutes</option></select></label>
        <label>Filière<select name="filiere" onchange="this.form.submit()"><option value="">Toutes</option><?php foreach ($filieres as $x): ?><option<?= $x === $f['filiere'] ? ' selected' : '' ?>><?= $h($x) ?></option><?php endforeach; ?></select></label>
        <noscript><button class="ap-btn">Afficher</button></noscript>
    </form>
</div>
<div class="card fs-liste">
    <?php if (!$modeles): ?><p style="padding:20px;">Aucun fichier Excel dans le dossier modeles/formulaires_stage.</p><?php endif; ?>
    <?php foreach ($modeles as $nom => $ref):
        $c = $connus[$ref] ?? null;
        $boutons = [];
        if ($c) foreach ($types_boutons($ref, false) as $t) $boutons[] = [$t, $nom_type($ref, $t), count(fs_lignes($db, $ref, ['type' => $t] + $f))];
        ?>
    <div class="fs-ligne">
        <div>
            <h2><?= $h($c['titre'] ?? pathinfo($nom, PATHINFO_FILENAME)) ?><?php if ($ref): ?><small><?= $h($ref) ?></small><?php endif; ?></h2>
            <?php if ($c): ?><p><?= $h($c['contenu']) ?></p>
            <details><summary>Colonnes à compléter à la main</summary><p><?= $h(mb_strtoupper(mb_substr($c['main'], 0, 1)) . mb_substr($c['main'], 1)) ?>.<?= $c['note'] ? '<br>' . $h($c['note']) : '' ?></p></details><?php endif; ?>
        </div>
        <div class="fs-actions">
            <?php foreach ($boutons as [$t, $texte, $n]): $ce = "{$c['titre']}, $texte, $n ligne(s)"; ?>
            <span class="fs-duo"><a class="ap-btn<?= $n ? ' fort' : '' ?>" href="<?= $h($lien($ref, $t, 'voir')) ?>" aria-label="<?= $h("Ouvrir $ce") ?>"><?= count($boutons) > 1 ? $h($texte) : 'Ouvrir' ?> · <?= $n ?> ligne<?= $n > 1 ? 's' : '' ?></a><a class="ap-btn<?= $n ? ' fort' : '' ?>" href="<?= $h($lien($ref, $t)) ?>" title="Télécharger (Excel)" aria-label="<?= $h("Télécharger $ce") ?>"><i class="fas fa-download"></i></a></span>
            <?php endforeach; ?>
            <?php if (!$c): ?><a class="ap-btn" href="?voir=<?= rawurlencode($nom) ?>">Ouvrir</a><?php endif; ?>
            <a class="ap-btn" href="../modeles/formulaires_stage/<?= rawurlencode($nom) ?>" download aria-label="<?= $h('Télécharger le modèle vierge : ' . ($c['titre'] ?? $nom)) ?>">Vierge</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php pa_fin();
