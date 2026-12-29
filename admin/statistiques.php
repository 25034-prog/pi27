<?php
// ============================================================
// admin/statistiques.php — Tableau de bord en deux parties :
//   « Stages et PFE », d'après les formulaires Excel, et « Projets », internes et partenaires
// ============================================================
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'administrateur') { header('Location: ../login.php'); exit; }
$db = getDB();
require_once '../config/page_admin.php';
require_once '../config/statistiques_projets.php';
require_once '../config/statistiques_stages.php';
dl_installer($db);

$vue = ($_GET['vue'] ?? '') === 'projets' ? 'projets' : 'stages';
$titre = '<div class="ap-titre"><h1 class="page-title">Statistiques</h1><div><button type="button" class="ap-btn" onclick="window.print()"><i class="fas fa-print"></i> Imprimer ou enregistrer en PDF</button></div></div>' . st_onglets($vue, 'statistiques.php');
if ($vue === 'stages') {
    [$f, $filtres] = st_filtres($db);
    pa_debut('Statistiques', 'statistiques.php', '', sp_css() . st_css());
    echo $titre, $filtres, st_synthese($db, $f);
    pa_fin();
    exit;
}

$tous = array_merge(sp_internes($db), sp_partenaires($db));
$annees = array_unique(array_column($tous, 'annee'));
rsort($annees);
$types = ['interne' => 'Projets internes', 'partenaire' => 'Projets partenaires'];
$annee = in_array($_GET['annee'] ?? '', $annees, true) ? $_GET['annee'] : '';
$type = is_string($_GET['type'] ?? '') && isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';
$projets = array_filter($tous, fn($p) => ($annee === '' || $p['annee'] === $annee) && ($type === '' || $p['type'] === $type));

$choix = function (string $nom, string $libelle, string $aucun, array $options, string $actuel) {
    $o = '<label>' . $libelle . '<select name="' . $nom . '" onchange="this.form.submit()"><option value="">' . $aucun . '</option>';
    foreach ($options as $v => $l) $o .= '<option value="' . ev_h($v) . '"' . ((string)$v === $actuel ? ' selected' : '') . '>' . ev_h($l) . '</option>';
    return $o . '</select></label>';
};

pa_debut('Statistiques', 'statistiques.php', '', sp_css() . st_css());
?>
<?= $titre ?>
<form method="GET" class="sp-filtres"><input type="hidden" name="vue" value="projets">
    <?= $choix('type', 'Projets', 'Tous', $types, $type) ?>
    <?= $choix('annee', 'Année universitaire', 'Toutes', array_combine($annees, $annees), $annee) ?>
</form>
<?= sp_synthese($db, $projets, $annee !== '' || $type !== '') ?>
<?php pa_fin();
