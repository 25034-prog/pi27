<?php
// ============================================================
// config/stockage.php — Où sont gardés les fichiers déposés et les sessions
// - Sur l'ordinateur (WAMP) : dans le dossier uploads/, comme avant.
// - En ligne (Vercel) : le disque est effacé en permanence. Les fichiers et les sessions sont donc gardés
//   dans la base de données. Les pages ne voient pas la différence : elles utilisent toujours
//   is_file(), readfile(), unlink()… sur un chemin qui commence par « bd:// ».
// ============================================================
require_once __DIR__ . '/connexion.php';

/** Dossier de dépôt (« conventions », « livrables »…), terminé par « / ». */
function dossier_depots(string $nom): string {
    return gpis_en_ligne() ? "bd://$nom/" : __DIR__ . "/../uploads/$nom/";
}

/** Range un fichier envoyé par formulaire. Remplace move_uploaded_file(). */
function deplacer_depot(string $temporaire, string $destination): bool {
    if (strncmp($destination, 'bd://', 5) !== 0) return move_uploaded_file($temporaire, $destination);
    if (!is_uploaded_file($temporaire)) return false;
    $contenu = file_get_contents($temporaire);
    if ($contenu === false) return false;
    try { FichiersBD::ecrire($destination, $contenu); return true; }
    catch (Throwable $e) { error_log('SupNum - dépôt : ' . $e->getMessage()); return false; }
}

/** Crée au besoin les tables de stockage, puis exécute l'action. */
function stockage_executer(callable $action) {
    try { return $action(connexion_bd()); }
    catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;   // autre erreur que « table absente »
        $db = connexion_bd();
        $db->exec("CREATE TABLE IF NOT EXISTS sessions_en_ligne (
            id VARCHAR(128) NOT NULL PRIMARY KEY, donnees MEDIUMBLOB NOT NULL, expire INT NOT NULL, KEY idx_expire (expire)
        ) DEFAULT CHARSET=ascii COLLATE=ascii_bin");
        $db->exec("CREATE TABLE IF NOT EXISTS fichiers_en_ligne (
            chemin VARCHAR(190) NOT NULL PRIMARY KEY, taille INT NOT NULL, date_depot INT NOT NULL
        ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        $db->exec("CREATE TABLE IF NOT EXISTS fichiers_en_ligne_parties (
            chemin VARCHAR(190) NOT NULL, numero INT NOT NULL, donnees MEDIUMBLOB NOT NULL, PRIMARY KEY (chemin, numero)
        ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        return $action($db);
    }
}

/** Fichiers gardés dans la base, accessibles avec les fonctions habituelles de PHP sur « bd://dossier/nom ». */
class FichiersBD {
    const PARTIE = 524288;   // 512 Ko par ligne : bien en dessous des limites des bases en ligne
    public $context;
    private string $chemin = '';
    private string $contenu = '';
    private int $position = 0;
    private bool $modifie = false;

    private static function cle(string $chemin): string { return trim(substr($chemin, 5), '/'); }

    public static function ecrire(string $chemin, string $contenu): void {
        $cle = self::cle($chemin);
        stockage_executer(function (PDO $db) use ($cle, $contenu) {
            $db->query("SELECT 1 FROM fichiers_en_ligne LIMIT 1")->fetchAll();   // tables présentes ? (avant d'ouvrir la transaction)
            $seul = !$db->inTransaction();
            if ($seul) $db->beginTransaction();
            try {
                $db->prepare("DELETE FROM fichiers_en_ligne_parties WHERE chemin = ?")->execute([$cle]);
                $db->prepare("REPLACE INTO fichiers_en_ligne (chemin, taille, date_depot) VALUES (?, ?, ?)")->execute([$cle, strlen($contenu), time()]);
                $st = $db->prepare("INSERT INTO fichiers_en_ligne_parties (chemin, numero, donnees) VALUES (?, ?, ?)");
                for ($i = 0, $n = 0; $i < strlen($contenu); $i += self::PARTIE, $n++) $st->execute([$cle, $n, substr($contenu, $i, self::PARTIE)]);
                if ($seul) $db->commit();
            } catch (Throwable $e) { if ($seul && $db->inTransaction()) $db->rollBack(); throw $e; }
        });
    }

    private static function infos(string $chemin): ?array {
        return stockage_executer(function (PDO $db) use ($chemin) {
            $st = $db->prepare("SELECT taille, date_depot FROM fichiers_en_ligne WHERE chemin = ?");
            $st->execute([self::cle($chemin)]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        });
    }

    private static function lire(string $chemin): string {
        return stockage_executer(function (PDO $db) use ($chemin) {
            $st = $db->prepare("SELECT donnees FROM fichiers_en_ligne_parties WHERE chemin = ? ORDER BY numero");
            $st->execute([self::cle($chemin)]);
            return implode('', $st->fetchAll(PDO::FETCH_COLUMN));
        });
    }

    public function stream_open($chemin, $mode, $options, &$ouvert): bool {
        $this->chemin = $chemin;
        if ($mode[0] === 'r' || $mode[0] === 'a') {
            if (self::infos($chemin)) $this->contenu = self::lire($chemin);
            elseif ($mode[0] === 'r') return false;
            if ($mode[0] === 'a') $this->position = strlen($this->contenu);
        } else {
            $this->modifie = true;   // création ou remplacement, même d'un fichier vide
        }
        return true;
    }
    public function stream_read($n) { $r = substr($this->contenu, $this->position, $n); $this->position += strlen($r); return $r; }
    public function stream_write($d) {
        $this->contenu = substr_replace($this->contenu, $d, $this->position, strlen($d));
        $this->position += strlen($d);
        $this->modifie = true;
        return strlen($d);
    }
    public function stream_eof(): bool { return $this->position >= strlen($this->contenu); }
    public function stream_tell(): int { return $this->position; }
    public function stream_seek($o, $origine): bool {
        $p = $origine === SEEK_CUR ? $this->position + $o : ($origine === SEEK_END ? strlen($this->contenu) + $o : $o);
        if ($p < 0) return false;
        $this->position = $p;
        return true;
    }
    public function stream_flush(): bool {
        if ($this->modifie) { self::ecrire($this->chemin, $this->contenu); $this->modifie = false; }
        return true;
    }
    public function stream_close(): void {}
    public function stream_set_option($o, $a, $b): bool { return false; }
    public function stream_stat() { return self::etat(strlen($this->contenu), time()); }

    private static function etat(int $taille, int $date, int $mode = 0100644): array {
        return ['mode' => $mode, 'size' => $taille, 'mtime' => $date, 'atime' => $date, 'ctime' => $date, 'nlink' => 1, 'uid' => 0, 'gid' => 0, 'dev' => 0, 'ino' => 0, 'rdev' => 0, 'blksize' => -1, 'blocks' => -1];
    }
    public function url_stat($chemin, $options) {
        $cle = self::cle($chemin);
        // Les dossiers existent toujours ; leur .htaccess est inutile ici (rien n'est accessible directement).
        if (strpos($cle, '/') === false) return self::etat(0, 0, 040755);
        if (basename($cle) === '.htaccess') return self::etat(0, 0);
        $i = self::infos($chemin);
        return $i ? self::etat((int)$i['taille'], (int)$i['date_depot']) : false;
    }
    public function mkdir($c, $m, $o): bool { return true; }
    public function unlink($chemin): bool {
        return stockage_executer(function (PDO $db) use ($chemin) {
            $db->prepare("DELETE FROM fichiers_en_ligne_parties WHERE chemin = ?")->execute([self::cle($chemin)]);
            $st = $db->prepare("DELETE FROM fichiers_en_ligne WHERE chemin = ?");
            $st->execute([self::cle($chemin)]);
            return $st->rowCount() > 0;
        });
    }
}

/** Sessions gardées dans la base : l'utilisateur reste connecté même si Vercel change de machine entre deux pages. */
class SessionsBD implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    public function open($chemin, $nom): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string { return (string)($this->chercher($id) ?? ''); }
    public function validateId($id): bool { return $this->chercher($id) !== null; }
    private function chercher(string $id): ?string {
        return stockage_executer(function (PDO $db) use ($id) {
            $st = $db->prepare("SELECT donnees FROM sessions_en_ligne WHERE id = ? AND expire > ?");
            $st->execute([$id, time()]);
            $d = $st->fetchColumn();
            return $d === false ? null : (string)$d;
        });
    }
    public function write($id, $donnees): bool {
        return stockage_executer(function (PDO $db) use ($id, $donnees) {
            // La page s'est arrêtée au milieu d'une transaction : on l'annule (comme le ferait MySQL), sinon la session serait perdue avec elle.
            if ($db->inTransaction()) $db->rollBack();
            $db->prepare("REPLACE INTO sessions_en_ligne (id, donnees, expire) VALUES (?, ?, ?)")
               ->execute([$id, $donnees, time() + (int)ini_get('session.gc_maxlifetime')]);
            return true;
        });
    }
    public function updateTimestamp($id, $donnees): bool { return $this->write($id, $donnees); }
    public function destroy($id): bool {
        return stockage_executer(function (PDO $db) use ($id) { $db->prepare("DELETE FROM sessions_en_ligne WHERE id = ?")->execute([$id]); return true; });
    }
    #[\ReturnTypeWillChange]
    public function gc($duree) {
        return stockage_executer(function (PDO $db) { $st = $db->prepare("DELETE FROM sessions_en_ligne WHERE expire < ?"); $st->execute([time()]); return $st->rowCount(); });
    }
}

if (gpis_en_ligne() && !in_array('bd', stream_get_wrappers(), true)) stream_wrapper_register('bd', FichiersBD::class);
