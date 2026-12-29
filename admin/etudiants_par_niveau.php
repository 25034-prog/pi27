<?php
// ============================================================
// admin/etudiants_par_niveau.php — Étudiants : toute la liste au même endroit
//   Boutons : Tous · Licence (L1, L2, L3) · Master (AI, Cybersécurité), puis le semestre. Voir config/niveau_utilisateur.php.
//   Dans les vues « Master », on coche des étudiants pour choisir leur filière (config/filieres_master.php).
// ============================================================
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'administrateur') { header('Location: ../login.php'); exit; }
$db = getDB();
require_once '../config/filieres_master.php';
require_once '../config/moyenne_reference.php';

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

[$choix, $semestre] = nu_choix();
$search = $_GET['search'] ?? '';
$search = is_string($search) ? trim($search) : '';
$sans_equipe = ($_GET['equipe'] ?? '') === 'sans';   // seulement les étudiants qui doivent encore trouver une équipe

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    fm_traiter($db, 'etudiants');
    header('Location: etudiants_par_niveau.php?' . http_build_query(array_filter(['niveau' => $choix, 'semestre' => $semestre, 'search' => $search, 'equipe' => $sans_equipe ? 'sans' : ''], fn($v) => $v !== ''))); exit;
}

// Effectif de chaque semestre (toujours complet, quels que soient les filtres)
$effectifs = $db->query("SELECT niveau, COUNT(*) FROM etudiants GROUP BY niveau")->fetchAll(PDO::FETCH_KEY_PAIR);
$total = array_sum($effectifs);

// Une seule liste : de la L1 à la fin du master, puis par nom. « À préciser » : par équipe, pour garder ses membres ensemble.
$conditions = []; $params = [];
if ($valeurs = nu_valeurs_choix($choix, $semestre)) {
    $conditions[] = 'e.niveau IN (' . implode(',', array_fill(0, count($valeurs), '?')) . ')';
    $params = $valeurs;
}
if ($search !== '') {
    $conditions[] = "(e.matricule LIKE ? OR CONCAT_WS(' ', u.prenom, u.nom) LIKE ? OR CONCAT_WS(' ', u.nom, u.prenom) LIKE ? OR u.email LIKE ?)";
    array_push($params, ...array_fill(0, 4, '%' . addcslashes($search, '%_\\') . '%'));
}
$st = $db->prepare("SELECT e.id, e.matricule, e.niveau, e.filiere, u.nom, u.prenom, u.email,
        (SELECT q.nom FROM membres_equipe m JOIN equipes q ON q.id = m.equipe_id AND q.archivee = 0 WHERE m.etudiant_id = e.id LIMIT 1) AS equipe,
        (SELECT q.id FROM membres_equipe m JOIN equipes q ON q.id = m.equipe_id AND q.archivee = 0 WHERE m.etudiant_id = e.id LIMIT 1) AS equipe_id
        FROM etudiants e LEFT JOIN utilisateurs u ON u.id = e.utilisateur_id" . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '') . " ORDER BY u.nom, u.prenom, e.matricule");
$st->execute($params);
$liste = $st->fetchAll(PDO::FETCH_ASSOC);
$cle = fn($e) => [nu_ordre($e['niveau']) ?: 99, (string)$e['niveau'], ...(nu_master($e['niveau']) === '' && nu_ordre($e['niveau']) > 6 ? [strlen((string)$e['equipe']), (string)$e['equipe']] : [0, ''])];
usort($liste, fn($a, $b) => $cle($a) <=> $cle($b));   // tri stable : l'ordre des noms est gardé
// Un projet ne se fait ni en S1 ni en S6 : ces étudiants ne sont pas « sans équipe »
$seuls = array_filter($liste, fn($e) => !$e['equipe'] && mr_peut_projet($e['niveau']));
$nb_sans_equipe = count($seuls);
if ($sans_equipe) $liste = array_values($seuls);
$en_master = $choix !== '' && $choix[0] !== 'L' && $choix !== 'licence';
$sans_filiere = array_sum(array_intersect_key($effectifs, array_flip(nu_valeurs('master-M'))));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Étudiants — Administration</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --blue-dark: #0d2461;
            --blue-main: #1a3a8f;
            --blue-light: #eef2fb;
            --green-main: #2db34a;
            --green-dark: #1a7a32;
            --bg: #f0f4fb;
            --surface: #ffffff;
            --border: #c8d4f0;
            --text: #0d2461;
            --text-sec: #1a3a8f;
            --text-muted: #5a74b5;
            --shadow: 0 2px 12px rgba(13,36,97,0.10);
            --shadow-lg: 0 8px 30px rgba(13,36,97,0.15);
            --radius: 14px;
            --radius-sm: 8px;
            --sidebar-w: 270px;
        }
        [data-theme="dark"] { --bg: #0a0f1a; --surface: #111827; --border: #2db34a; --text: #2db34a; --text-sec: #39d353; --text-muted: #1a7a32; }
        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
        body { font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); transition: background .3s, color .3s; }
        .sidebar { position:fixed; left:0; top:0; width:var(--sidebar-w); height:100vh; background:var(--surface); border-right:2px solid var(--border); display:flex; flex-direction:column; z-index:1000; overflow-y:auto; transition:width .3s; box-shadow:var(--shadow); }
        .sidebar.collapsed { width:72px; }
        .sidebar.collapsed .s-label, .sidebar.collapsed .menu-item span, .sidebar.collapsed .sidebar-text, .sidebar.collapsed .profile-section { display:none; }
        .sidebar.collapsed .menu-item { justify-content:center; padding:13px; }
        .sidebar-header { padding:16px; background:var(--blue-dark); display:flex; flex-direction:column; align-items:center; gap:6px; }
        .sidebar-logo-title { font-size:18px; font-weight:800; color:white; }
        .sidebar-logo-title span { color:var(--green-main); }
        .sidebar-logo-sub { font-size:10px; color:rgba(255,255,255,0.65); text-align:center; }
        .profile-section { padding:14px 16px; background:var(--blue-light); border-bottom:1px solid var(--border); display:flex; align-items:center; gap:10px; }
        .profile-name { font-size:13px; font-weight:700; color:var(--text); }
        .profile-role { font-size:11px; color:var(--text-muted); }
        .s-label { font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:var(--text-muted); padding:12px 16px 4px; }
        .nav-menu { padding:8px 0; flex:1; }
        .menu-item { display:flex; align-items:center; gap:12px; padding:11px 14px; margin:2px 8px; border-radius:var(--radius-sm); cursor:pointer; color:var(--text-sec); font-size:14px; font-weight:500; transition:all .2s; text-decoration:none; }
        .menu-item:hover { background:var(--blue-light); color:var(--blue-main); transform:translateX(4px); }
        .menu-item.active { background:var(--blue-light); color:var(--blue-main); font-weight:600; border-left:3px solid var(--green-main); padding-left:11px; }
        .menu-item i { width:22px; font-size:17px; text-align:center; }
        .main-content { margin-left:var(--sidebar-w); min-height:100vh; transition:margin-left .3s; }
        .main-content.expanded { margin-left:72px; }
        .navbar { position:sticky; top:0; z-index:999; background:var(--blue-dark); border-bottom:3px solid var(--green-main); padding:0 24px; height:60px; display:flex; align-items:center; justify-content:space-between; }
        .navbar-left { display:flex; align-items:center; gap:14px; }
        .navbar-right { display:flex; align-items:center; gap:10px; }
        .toggle-btn { background:rgba(255,255,255,.12); border:none; cursor:pointer; width:36px; height:36px; border-radius:8px; color:white; font-size:17px; }
        .toggle-btn:hover { background:rgba(255,255,255,.22); }
        .breadcrumb { font-size:13px; font-weight:600; color:rgba(255,255,255,.75); }
        .breadcrumb span { color:var(--green-main); }
        .user-info { display:flex; align-items:center; gap:8px; padding:5px 10px; border-radius:8px; background:rgba(255,255,255,.1); cursor:pointer; }
        .user-info span { font-size:13px; color:white; }
        .page-inner { padding:24px 28px; }
        .page-title { font-size:24px; font-weight:700; color:var(--text); margin-bottom:22px; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:20px; margin-bottom:18px; }
        .card-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; padding-bottom:12px; border-bottom:2px solid var(--border); }
        .card-title { font-size:18px; font-weight:700; color:var(--text); }
        .table-wrap { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; font-size:14px; }
        thead th { background:var(--blue-main); color:white; padding:11px 14px; text-align:left; font-size:13px; font-weight:600; }
        td { padding:11px 14px; border-bottom:1px solid var(--border); vertical-align:middle; }
        tr:hover td { background:var(--blue-light); }
        .badge { display:inline-flex; align-items:center; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; }
        .badge-info { background:#dbeafe; color:#1e40af; }
        .btn { display:inline-flex; align-items:center; gap:5px; padding:6px 14px; border-radius:var(--radius-sm); border:none; cursor:pointer; font-size:12px; font-weight:600; transition:all .2s; text-decoration:none; }
        .btn-primary { background:var(--blue-main); color:white; }
        .btn-primary:hover { background:var(--blue-dark); }
        .col-num { text-align:center; width:50px; font-weight:600; color:var(--text-muted); }
        @media (max-width:768px) { .sidebar { transform:translateX(-100%); } .sidebar.mobile-open { transform:translateX(0); } .main-content { margin-left:0; } .page-inner { padding:16px; } .modif-form { flex-direction:column; align-items:stretch; } }
        /* Propre à cette page */
        thead th.col-num { color:white; }
        .epn-vide { font-size:13px; color:var(--text-muted); }
    </style>
    <?= fm_css() ?>
    <link rel="stylesheet" href="../assets/responsive.css">
    <link rel="stylesheet" href="../assets/theme.css">
<link rel="manifest" href="../manifest.json">
<meta name="theme-color" content="#0d2461">
<link rel="icon" type="image/png" href="../assets/icons/favicon-32.png">
<link rel="apple-touch-icon" href="../assets/icons/apple-touch-icon.png">
<script src="../assets/pwa.js" defer></script>
</head>
<body>
<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sb-brand"><img src="logo.png" alt="Logo SupNum" class="sb-logo">
        <div class="sb-brand-text"><div class="sidebar-logo-title">Sup<span>Num</span> <small class="sb-gpis">GPIS</small></div>
        <div class="sidebar-logo-sub">Institut Supérieur du Numérique</div></div></div>
    </div>
    <div class="profile-section">
        <div style="width:44px;height:44px;border-radius:50%;background:white;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;color:var(--blue-dark);">A</div>
        <div class="sidebar-text">
            <div class="profile-name"><?= $h($_SESSION['user_nom'] ?? 'Admin') ?></div>
            <div class="profile-role">Administrateur</div>
        </div>
    </div>
    <?php require_once __DIR__ . '/../config/admin_menu.php'; admin_menu('etudiants_par_niveau.php', []); ?>
</div>
<div class="main-content" id="mainContent">
    <nav class="navbar">
        <div class="navbar-left">
            <button class="toggle-btn" id="toggleBtn"><i class="fas fa-bars"></i></button>
            <div class="nb-brand"><img src="logo.png" alt="Logo SupNum" class="nb-logo"><div class="breadcrumb">SupNum GPIS / <span>Étudiants</span></div></div>
        </div>
        <div class="navbar-right">
            <button class="toggle-btn" id="themeBtn"><i class="fas fa-moon"></i></button>
            <div class="user-info"><span><?= $h($_SESSION['user_nom'] ?? 'Admin') ?></span></div>
        </div>
    </nav>
    <div class="page-inner">
        <div class="ap-titre">
            <h1 class="page-title">Étudiants</h1>
            <div><button type="button" class="ap-btn" onclick="window.print()"><i class="fas fa-print"></i> Imprimer</button><a class="ap-btn" href="import_moyennes.php"><i class="fas fa-file-import"></i> Importer les moyennes</a><a class="ap-btn fort" href="utilisateurs.php?ajouter=etudiant"><i class="fas fa-user-plus"></i> Ajouter un étudiant</a></div>
        </div>
        <?= fm_message() ?>
        <?php ob_start(); ?>
            <form method="GET">
                <?php if ($choix !== ''): ?><input type="hidden" name="niveau" value="<?= $h($choix) ?>"><input type="hidden" name="semestre" value="<?= $h($semestre) ?>"><?php endif; ?>
                <?php if ($sans_equipe): ?><input type="hidden" name="equipe" value="sans"><?php endif; ?>
                <input type="text" name="search" value="<?= $h($search) ?>" aria-label="Rechercher un étudiant" placeholder="Matricule, nom, prénom ou e-mail<?= $choix !== '' ? ' (dans ' . $h(nu_titre_choix($choix, $semestre)) . ')' : '' ?>">
                <button class="ap-btn fort" type="submit"><i class="fas fa-search"></i> Rechercher</button>
            </form>
            <?php $adresse = fn(bool $sans) => 'etudiants_par_niveau.php?' . http_build_query(array_filter(['niveau' => $choix, 'semestre' => $semestre, 'search' => $search, 'equipe' => $sans ? 'sans' : ''], fn($v) => $v !== '')); ?>
            <?php if ($sans_equipe): ?><a class="ap-btn fort" href="<?= $h($adresse(false)) ?>" title="Revoir aussi les étudiants qui ont une équipe"><i class="fas fa-times"></i> Sans équipe (<?= $nb_sans_equipe ?>)</a>
            <?php elseif ($nb_sans_equipe): ?><a class="ap-btn" href="<?= $h($adresse(true)) ?>" title="Étudiants qui ont un projet ce semestre et pas encore d'équipe"><i class="fas fa-user-slash"></i> Sans équipe (<?= $nb_sans_equipe ?>)</a><?php endif; ?>
            <?php if ($choix !== '' || $search !== '' || $sans_equipe): ?><a class="ap-btn" href="etudiants_par_niveau.php">Tout effacer</a><?php endif; ?>
        <?php $outils = ob_get_clean(); ?>
        <?= nu_barre('etudiants_par_niveau.php', $choix, $semestre, $effectifs, $total, ['search' => $search, 'equipe' => $sans_equipe ? 'sans' : ''], $outils) ?>

        <?php if ($en_master && ($melangees = fm_equipes_melangees($db))): ?><div class="fm-pb">Équipes dont les membres ne sont pas tous dans la même filière ou le même semestre : <?= $h(implode(', ', $melangees)) ?>.</div><?php endif; ?>
        <div class="card">
            <div class="card-header"><span class="card-title"><?= $choix === '' ? 'Tous les étudiants' : $h(nu_titre_choix($choix, $semestre)) ?><?= $sans_equipe ? ' sans équipe' : '' ?></span><span class="badge badge-info"><?= $search === '' ? 'Effectif' : 'Trouvés' ?> : <?= count($liste) ?></span></div>
            <?php if ($en_master && $liste): ?><p class="fm-aide">Pour choisir ou changer la filière : cochez les étudiants, choisissez AI ou Cybersécurité en bas du tableau, puis enregistrez.<?php if ($sans_filiere && $choix !== 'master-M'): ?> <a class="ap-lien" href="?niveau=master-M"><?= $sans_filiere ?> étudiant(s) à préciser</a><?php endif; ?></p><?php endif; ?>
            <?php if (!$liste): ?><p class="epn-vide">Aucun étudiant<?= $search !== '' ? ' trouvé pour « ' . $h($search) . ' »' : '' ?>.</p>
            <?php else: ?>
            <form method="POST">
            <div class="table-wrap"><table data-liste="50" data-export="etudiants<?= $choix !== '' ? '_' . $h(preg_replace('/\W+/', '_', nu_titre_choix($choix, $semestre))) : '' ?>">
                <thead><tr><?php if ($en_master): ?><th class="no-tri"><input type="checkbox" aria-label="Tout cocher"></th><?php endif; ?><th class="col-num" data-rang>N°</th><th>Matricule</th><th>Prénom</th><th>Nom</th><th>Niveau</th><th>Filière</th><th>Équipe</th><th>E-mail</th></tr></thead>
                <tbody>
                <?php foreach ($liste as $i => $e): ?>
                    <tr><?php if ($en_master): ?><td><input type="checkbox" name="ids[]" value="<?= (int)$e['id'] ?>" aria-label="<?= $h($e['matricule']) ?>"></td><?php endif; ?><td class="col-num"><?= $i + 1 ?></td>
                        <td><a class="ap-lien" href="historique_etudiant.php?id=<?= (int)$e['id'] ?>" title="Voir l'historique de l'étudiant"><?= $h($e['matricule']) ?></a></td>
                        <td><?= $h($e['prenom']) ?></td><td><?= $h($e['nom']) ?></td><td><?= nu_badge($e['niveau']) ?></td><td style="white-space:nowrap;"><?= $h(nu_filiere($e['niveau'], $e['filiere'])) ?></td><td><?= $e['equipe'] ? '<a class="ap-lien" href="projets.php?tab=etudiant&amp;groupe=' . (int)$e['equipe_id'] . '#groupe-' . (int)$e['equipe_id'] . '" title="Voir les choix du groupe">' . $h($e['equipe']) . '</a>' : '—' ?></td><td><?= $h($e['email']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?= $en_master ? fm_action() : '' ?>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.getElementById('toggleBtn').addEventListener('click', function() {
    document.getElementById('sidebar').classList.toggle('collapsed');
    document.getElementById('mainContent').classList.toggle('expanded');
});
const themeBtn = document.getElementById('themeBtn');
if (localStorage.getItem('supnum_theme') === 'dark') { document.documentElement.setAttribute('data-theme', 'dark'); themeBtn.innerHTML = '<i class="fas fa-sun"></i>'; }
themeBtn.addEventListener('click', function() {
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    if (dark) { document.documentElement.removeAttribute('data-theme'); localStorage.setItem('supnum_theme', 'light'); themeBtn.innerHTML = '<i class="fas fa-moon"></i>'; }
    else { document.documentElement.setAttribute('data-theme', 'dark'); localStorage.setItem('supnum_theme', 'dark'); themeBtn.innerHTML = '<i class="fas fa-sun"></i>'; }
});
</script>
<script src="../assets/responsive.js"></script>
</body>
</html>
