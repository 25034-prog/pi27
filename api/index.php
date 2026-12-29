<?php
// ============================================================
// api/index.php — Porte d'entrée unique sur Vercel (non utilisée sur WAMP)
// Vercel envoie ici toutes les adresses ; ce fichier ouvre la page demandée.
// Seules les pages prévues sont ouvertes : config/, database/, vendor/, uploads/… restent inaccessibles.
// ============================================================
define('GPIS_EN_LIGNE', true);

(function () {
    // Adresse réelle du visiteur et liaison https : Vercel les transmet dans des en-têtes.
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on';
    $ip = $_SERVER['HTTP_X_REAL_IP'] ?? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
    if (filter_var($ip, FILTER_VALIDATE_IP)) $_SERVER['REMOTE_ADDR'] = $ip;
    if (!empty($_SERVER['HTTP_HOST'])) $_SERVER['SERVER_NAME'] = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']);

    $racine = dirname(__DIR__);
    $page = ltrim(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
    if ($page === '') $page = 'index.php';
    if (!preg_match('~^(?:(?:admin|direction|enseignant|entreprise|etudiant|partenariat)/)?[a-z0-9][a-z0-9_]*\.php$~D', $page) || !is_file("$racine/$page")) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="fr"><meta charset="utf-8"><title>Page introuvable</title><p style="font-family:sans-serif;padding:40px">Page introuvable. <a href="/login.php">Retour à la plateforme</a></p></html>');
    }
    define('GPIS_PAGE', "$racine/$page");
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = "/$page";
    $_SERVER['SCRIPT_FILENAME'] = GPIS_PAGE;
    chdir(dirname(GPIS_PAGE));
})();

require_once __DIR__ . '/../config/stockage.php';
session_set_save_handler(new SessionsBD(), true);

try { connexion_bd(); }
catch (PDOException $e) {
    error_log('SupNum - connexion BD : ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    exit('La plateforme est momentanément indisponible. Réessayez dans quelques minutes.');
}

// Vercel refuse les envois de plus de 4,5 Mo : un petit script prévient l'utilisateur avant l'envoi.
ob_start(function (string $html): string {
    foreach (headers_list() as $h) if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) return $html;
    $fin = strripos($html, '</body>');
    return $fin === false ? $html : substr_replace($html, '<script src="/assets/limite_envoi.js"></script>', $fin, 0);
});

require GPIS_PAGE;
