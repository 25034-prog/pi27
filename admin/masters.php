<?php
// ============================================================
// admin/masters.php — Filière des projets de master : AI ou Cybersécurité (ouverte depuis la page « Projets »)
//   Celle des étudiants se choisit dans la page « Étudiants ».
// ============================================================
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'administrateur') { header('Location: ../login.php'); exit; }
$db = getDB();
require_once '../config/page_admin.php';
require_once '../config/co_encadrants.php';
require_once '../config/filieres_master.php';
np_installer($db);

$groupes = array_slice(nu_groupes(), 1, 4);   // master, puis chaque filière, puis « à préciser »
$vue = is_string($_GET['vue'] ?? '') && isset($groupes[$_GET['vue'] ?? '']) ? $_GET['vue'] : 'master';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    fm_traiter($db, 'projets');
    header('Location: masters.php?vue=' . $vue); exit;
}

$projets = $db->query("SELECT p.id, p.niveau, p.numero, p.titre, " . ce_noms_sql($db) . " AS encadrants FROM projets p
    WHERE p.statut <> 'rejete' ORDER BY LENGTH(p.niveau), p.niveau, p.numero IS NULL, p.numero, p.id")->fetchAll(PDO::FETCH_ASSOC);
$dans = fn(string $g) => array_values(array_filter($projets, fn($p) => in_array($p['niveau'], nu_valeurs($g), true)));
$liste = $dans($vue);

pa_debut('Filière des projets de master', 'projets.php', '', fm_css() . '<style>.ma-ligne{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}</style>');
?>
<h1 class="page-title">Filière des projets de master</h1>
<?= fm_message() ?>
<div class="card">
    <div class="ma-ligne">
        <?php foreach ($groupes as $k => [$lib]): ?><a class="btn<?= $k === $vue ? ' btn-primary' : '' ?>" style="border:1px solid var(--border);<?= $k === $vue ? '' : 'color:var(--text);' ?>" href="?vue=<?= $k ?>"><?= fm_h($k === 'master' ? 'Tous' : $lib) ?> (<?= count($dans($k)) ?>)</a><?php endforeach; ?>
        <a class="btn" style="margin-left:auto;color:var(--text);border:1px solid var(--border);" href="projets.php?niveau=master">Retour aux projets</a>
    </div>
    <p class="fm-aide">Un projet « à préciser » est visible par les étudiants des deux filières du même semestre. Un projet garde son numéro, sauf si ce numéro est déjà pris dans la nouvelle filière.</p>
    <?php if (!$liste): ?><p class="fm-aide">Aucun projet.</p>
    <?php else: ?>
    <form method="POST">
        <div class="table-wrap"><table data-liste="50" data-filtre="Filtrer : titre, encadrant…">
            <thead><tr><th class="no-tri"><input type="checkbox" aria-label="Tout cocher"></th><th>Projet</th><th>Semestre</th><th>Filière</th><th>Encadrants</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $p): ?>
                <tr><td><input type="checkbox" name="ids[]" id="ma<?= $i ?>" value="<?= (int)$p['id'] ?>"></td><td><label for="ma<?= $i ?>"><?= fm_h(np_titre($p['numero'], $p['titre'])) ?></label></td>
                    <td><?= nu_badge($p['niveau']) ?></td><td><?= fm_h(nu_filiere($p['niveau'], '')) ?></td><td><?= fm_h($p['encadrants'] ?: '—') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= fm_action() ?>
    </form>
    <?php endif; ?>
</div>
<?php pa_fin();
