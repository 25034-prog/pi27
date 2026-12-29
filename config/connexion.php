<?php
// ============================================================
// config/connexion.php — Réglages de connexion à la base de données
// - Sur l'ordinateur (WAMP) : rien à régler, les valeurs habituelles (localhost, supnum_db, root) sont utilisées.
// - En ligne (Vercel) : les réglages viennent des « Environment Variables » du projet Vercel, jamais du code :
//     DATABASE_URL = mysql://utilisateur:motdepasse@serveur:4000/base
//   ou séparément DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD.
// ============================================================

/** Vrai quand la plateforme tourne sur Vercel (constante définie par api/index.php). */
function gpis_en_ligne(): bool { return defined('GPIS_EN_LIGNE') && GPIS_EN_LIGNE; }

/** Variable d'environnement, ou la valeur par défaut si elle est absente ou vide. */
function gpis_env(string $nom, string $defaut = ''): string {
    $v = getenv($nom);
    return $v === false || trim($v) === '' ? $defaut : trim($v);
}

function connexion_reglages(): array {
    $r = ['hote' => 'localhost', 'port' => '3306', 'base' => 'supnum_db', 'utilisateur' => 'root', 'motdepasse' => ''];
    $url = gpis_env('DATABASE_URL');
    if ($url !== '' && ($u = parse_url($url)) && !empty($u['host'])) {
        $r['hote'] = $u['host'];
        $r['port'] = (string)($u['port'] ?? 3306);
        $r['utilisateur'] = rawurldecode($u['user'] ?? 'root');
        $r['motdepasse'] = rawurldecode($u['pass'] ?? '');
        if (trim($u['path'] ?? '', '/') !== '') $r['base'] = rawurldecode(trim($u['path'], '/'));
    }
    foreach (['hote' => 'DB_HOST', 'port' => 'DB_PORT', 'base' => 'DB_NAME', 'utilisateur' => 'DB_USER', 'motdepasse' => 'DB_PASSWORD'] as $k => $nom)
        $r[$k] = gpis_env($nom, $r[$k]);
    return $r;
}

/** Connexion unique, partagée par les pages, les sessions et les fichiers. Lève PDOException si la base est injoignable. */
function connexion_bd(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    $r = connexion_reglages();
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (gpis_en_ligne()) {
        $options[PDO::ATTR_TIMEOUT] = 10;
        // Liaison chiffrée et certificat vérifié : le mot de passe et les données passent par Internet.
        if (gpis_env('DB_SSL', '1') !== '0') $options[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . '/certificats/cacert.pem';
    }
    $c = new PDO("mysql:host={$r['hote']};port={$r['port']};dbname={$r['base']};charset=utf8mb4", $r['utilisateur'], $r['motdepasse'], $options);
    // TiDB : même règle de comparaison pour les textes et les paramètres, sinon certaines requêtes sont refusées.
    if (gpis_en_ligne()) { try { $c->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci"); } catch (Exception $e) {} }
    try { $c->exec("SET time_zone = '+00:00'"); } catch (Exception $e) {}   // même heure que PHP (Nouakchott = UTC)
    return $pdo = $c;
}
