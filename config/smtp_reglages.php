<?php
// Réglages d'envoi des e-mails : config/smtp.php s'il existe (WAMP), sinon les variables d'environnement
// SMTP_USER et SMTP_PASS (Vercel). Sans réglage, les e-mails ne partent pas, mais les pages fonctionnent.
require_once __DIR__ . '/connexion.php';
if (is_file(__DIR__ . '/smtp.php')) require_once __DIR__ . '/smtp.php';
foreach (['SMTP_HOST' => 'smtp.gmail.com', 'SMTP_USER' => '', 'SMTP_PASS' => '', 'SMTP_PORT' => '587', 'SMTP_SECURE' => 'tls'] as $__nom => $__defaut)
    if (!defined($__nom)) define($__nom, $__nom === 'SMTP_PASS' ? str_replace(' ', '', gpis_env($__nom, $__defaut)) : gpis_env($__nom, $__defaut));
unset($__nom, $__defaut);
