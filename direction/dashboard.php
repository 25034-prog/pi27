<?php
// ============================================================
// direction/dashboard.php — Espace « Direction » : les chiffres de la plateforme, en lecture seule
// ============================================================
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'direction') { header('Location: ../login.php'); exit; }
$db = getDB();
require_once '../config/statistiques_projets.php';
require_once '../config/statistiques_stages.php';
dl_installer($db);

$tous = array_merge(sp_internes($db), sp_partenaires($db));
$annees = array_unique(array_column($tous, 'annee'));
rsort($annees);
$annee = in_array($_GET['annee'] ?? '', $annees, true) ? $_GET['annee'] : '';
$projets = $annee === '' ? $tous : array_filter($tous, fn($p) => $p['annee'] === $annee);

$vue = ($_GET['vue'] ?? '') === 'projets' ? 'projets' : 'stages';
[$f, $filtres] = st_filtres($db);

// Mêmes chiffres que l'administration, sans les liens vers ses pages
$contenu = preg_replace(['~<a class="(?:sp-lien|btn[^"]*)"[^>]*>.*?</a>~s', '~<a\b([^>]*?)\s+href="[^"]*"([^>]*)>~', '~</a>~'], ['', '<span$1$2>', '</span>'], $vue === 'stages' ? st_synthese($db, $f) : sp_synthese($db, $projets, $annee !== ''));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Direction — SupNum GPIS</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--blue-dark:#0d2461;--blue-main:#1a3a8f;--blue-light:#eef2fb;--green-main:#2db34a;--bg:#f0f4fb;--surface:#fff;--border:#c8d4f0;--text:#0d2461;--text-sec:#1a3a8f;--text-muted:#5a74b5;--radius:14px;--radius-sm:8px}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
body{background:var(--bg);color:var(--text)}
.dir-barre{background:var(--blue-dark);border-bottom:3px solid var(--green-main);color:#fff;padding:10px 28px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.dir-barre a{color:#fff;font-size:13px;font-weight:600;text-decoration:none;margin-left:16px}.dir-barre a:hover{text-decoration:underline}
.dir-page{max-width:1200px;margin:0 auto;padding:24px 28px}.page-title{font-size:24px;font-weight:700;margin-bottom:16px}
.card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:20px}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:14px}th,td{padding:11px 14px;text-align:left;border-bottom:1px solid var(--border)}
span.sp-chiffre{display:block}
</style>
<?= sp_css() . st_css() ?>
<link rel="stylesheet" href="../assets/theme.css">
<link rel="stylesheet" href="../assets/admin_plus.css">
</head>
<body class="ap">
<header class="dir-barre">
    <div class="nb-brand"><img src="../logo.png" alt="Logo SupNum" class="nb-logo"><strong>SupNum GPIS</strong></div>
    <nav><a href="../admin/devlab_rapport.php">Rapport des partenaires</a><a href="../mon_compte.php">Mon compte</a><a href="../logout.php">Déconnexion</a></nav>
</header>
<main class="dir-page">
    <h1 class="page-title">Statistiques</h1>
    <?= st_onglets($vue, 'dashboard.php') ?>
    <?php if ($vue === 'stages'): echo $filtres; else: ?><form method="GET" class="sp-filtres"><input type="hidden" name="vue" value="projets"><label>Année universitaire<select name="annee" onchange="this.form.submit()"><option value="">Toutes</option>
        <?php foreach ($annees as $a): ?><option value="<?= ev_h($a) ?>"<?= $a === $annee ? ' selected' : '' ?>><?= ev_h($a) ?></option><?php endforeach; ?></select></label></form><?php endif; ?>
    <?= $contenu ?>
</main>
</body>
</html>
