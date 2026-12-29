<?php
// ============================================================
// installation.php — Première installation en ligne : crée les tables et le compte administrateur
// Ne sert qu'une fois, et seulement sur Vercel :
//  - il faut connaître la clé INSTALLATION_CLE définie dans les « Environment Variables » de Vercel ;
//  - dès qu'un administrateur existe dans la base, la page est fermée.
// ============================================================
session_start();
require_once 'config/database.php';
require_once 'config/importation_sql.php';

const INST_INTERNES = ['sessions_en_ligne', 'fichiers_en_ligne', 'fichiers_en_ligne_parties'];

function inst_tables(PDO $db): array { return $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN); }
function inst_fermer(): void { http_response_code(404); exit('Page introuvable.'); }

$cle = gpis_env('INSTALLATION_CLE');
if (!gpis_en_ligne() || strlen($cle) < 8) inst_fermer();
$db = connexion_bd();
$tables = inst_tables($db);
$interrompue = in_array('installation_en_cours', $tables, true);
if (!$interrompue && in_array('utilisateurs', $tables, true)
    && $db->query("SELECT 1 FROM utilisateurs WHERE role = 'administrateur' LIMIT 1")->fetchColumn()) inst_fermer();

if (empty($_SESSION['inst_jeton'])) $_SESSION['inst_jeton'] = bin2hex(random_bytes(16));
$erreur = ''; $fini = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mdp = (string)($_POST['mdp'] ?? '');
    $f = $_FILES['sauvegarde'] ?? null;
    $avec_fichier = $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    try {
        if (!hash_equals($_SESSION['inst_jeton'], (string)($_POST['jeton'] ?? ''))) throw new Exception("La page a expiré : recommencez.");
        if (!hash_equals($cle, trim((string)($_POST['cle'] ?? '')))) { sleep(2); throw new Exception("Clé d'installation incorrecte."); }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception("Adresse e-mail incorrecte.");
        if (strlen($mdp) < 10) throw new Exception("Choisissez un mot de passe d'au moins 10 caractères.");
        if (trim($_POST['nom'] ?? '') === '' || trim($_POST['prenom'] ?? '') === '') throw new Exception("Indiquez votre nom et votre prénom.");
        if ($avec_fichier && ($f['error'] !== UPLOAD_ERR_OK || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'sql'))
            throw new Exception("Choisissez un fichier .sql de 4 Mo maximum.");
        $contenu = sql_preparer((string)file_get_contents($avec_fichier ? $f['tmp_name'] : __DIR__ . '/database/structure.sql'));
        if (!isset($contenu['tables']['utilisateurs'])) throw new Exception("Ce fichier ne contient pas la base de la plateforme (table « utilisateurs » absente).");

        // Une installation interrompue a laissé des tables incomplètes : elles viennent d'ici, on peut les effacer.
        if ($interrompue) {
            foreach (array_diff($tables, INST_INTERNES, ['installation_en_cours']) as $t) $db->exec("DROP TABLE `" . str_replace('`', '``', $t) . "`");
        } elseif (array_diff($tables, INST_INTERNES)) {
            throw new Exception("La base en ligne contient déjà des tables. Utilisez une base vide.");
        } else {
            $db->exec("CREATE TABLE installation_en_cours (debut DATETIME)");
        }
        sql_importer($db, $contenu);

        // Comptes d'essai : leur mot de passe est connu de tous.
        $desactives = 0;
        if (!empty($_POST['desactiver'])) {
            foreach ($db->query("SELECT DISTINCT password FROM utilisateurs")->fetchAll(PDO::FETCH_COLUMN) as $h)
                if (password_verify('12345678', (string)$h)) {
                    $st = $db->prepare("UPDATE utilisateurs SET is_active = 0 WHERE password = ?");
                    $st->execute([$h]);
                    $desactives += $st->rowCount();
                }
        }
        $h = password_hash($mdp, PASSWORD_DEFAULT);
        $st = $db->prepare("SELECT id FROM utilisateurs WHERE email = ?");
        $st->execute([$email]);
        if ($id = $st->fetchColumn())
            $db->prepare("UPDATE utilisateurs SET password = ?, nom = ?, prenom = ?, role = 'administrateur', is_active = 1 WHERE id = ?")->execute([$h, trim($_POST['nom']), trim($_POST['prenom']), $id]);
        else
            $db->prepare("INSERT INTO utilisateurs (email, password, nom, prenom, role, is_active) VALUES (?, ?, ?, ?, 'administrateur', 1)")->execute([$email, $h, trim($_POST['nom']), trim($_POST['prenom'])]);
        $db->exec("DROP TABLE installation_en_cours");
        $fini = ['tables' => count($contenu['tables']), 'desactives' => $desactives];
    } catch (Throwable $e) {
        // Page réservée à la personne qui possède la clé : on montre la cause réelle.
        error_log('SupNum - installation : ' . $e->getMessage());
        $erreur = $e->getMessage();
    }
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Installation — SupNum GPIS</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #eef2fb; color: #0d2461; margin: 0; padding: 32px 16px; }
        main { max-width: 520px; margin: auto; background: #fff; border-radius: 14px; padding: 28px; box-shadow: 0 6px 24px rgba(13,36,97,.1); }
        h1 { font-size: 22px; margin: 0 0 6px; } p { font-size: 14px; line-height: 1.6; }
        label { display: block; font-size: 14px; font-weight: 600; margin-top: 16px; }
        input:not([type=checkbox]) { box-sizing: border-box; width: 100%; margin-top: 6px; padding: 10px 12px; border: 1px solid #c3cfe8; border-radius: 8px; font-size: 15px; }
        .case { font-weight: 400; } small { font-weight: 400; color: #5a74b5; display: block; margin-top: 4px; }
        button, .bouton { display: inline-block; margin-top: 22px; background: #0d2461; color: #fff; border: 0; border-radius: 8px; padding: 12px 20px; font-size: 15px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .erreur { background: #fee2e2; color: #991b1b; padding: 10px 14px; border-radius: 8px; }
    </style>
</head>
<body><main>
<?php if ($fini): ?>
    <h1>Installation terminée</h1>
    <p><?= $fini['tables'] ?> tables créées. Votre compte administrateur est prêt.<?php if ($fini['desactives']): ?><br><?= $fini['desactives'] ?> compte(s) d'essai avec le mot de passe 12345678 ont été désactivés.<?php endif; ?></p>
    <p>Cette page est maintenant fermée.</p>
    <a class="bouton" href="login.php">Se connecter</a>
<?php else: ?>
    <h1>Installation de la plateforme</h1>
    <p>Cette page crée les tables dans la base en ligne et votre compte administrateur. Elle ne sert qu'une fois et peut prendre deux minutes.</p>
    <?php if ($erreur): ?><p class="erreur" role="alert"><?= $h($erreur) ?></p><?php endif; ?>
    <form method="post" enctype="multipart/form-data" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Installation en cours…'">
        <input type="hidden" name="jeton" value="<?= $h($_SESSION['inst_jeton']) ?>">
        <label>Clé d'installation<input type="password" name="cle" required autocomplete="off"><small>La valeur de INSTALLATION_CLE dans Vercel.</small></label>
        <label>Prénom<input name="prenom" required value="<?= $h($_POST['prenom'] ?? '') ?>"></label>
        <label>Nom<input name="nom" required value="<?= $h($_POST['nom'] ?? '') ?>"></label>
        <label>E-mail de l'administrateur<input type="email" name="email" required value="<?= $h($_POST['email'] ?? '') ?>"></label>
        <label>Mot de passe<input type="password" name="mdp" required minlength="10" autocomplete="new-password"><small>10 caractères minimum.</small></label>
        <label>Reprendre vos données (facultatif)<input type="file" name="sauvegarde" accept=".sql"><small>Le fichier .sql exporté depuis phpMyAdmin (base supnum_db). Sans fichier, la plateforme démarre vide.</small></label>
        <label class="case"><input type="checkbox" name="desactiver" value="1" checked> Désactiver les comptes d'essai (mot de passe 12345678)</label>
        <button>Installer</button>
    </form>
<?php endif; ?>
</main></body></html>
