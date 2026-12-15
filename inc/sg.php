<?php
/**
 * Scannez & Gagnez : bibliothèque (réglages, données, jeux, tâches périodiques).
 * Incluse par public/index.php, public/admin.php, public/api.php et outils/maintenance.php. Jamais appelée directement.
 *
 * Données (dossier réglable, « donnees/ » à côté de « public/ » par défaut) :
 *   games.json                 tous les jeux
 *   participants_<jeu>.json    participants d'un jeu
 *   essais.json                erreurs de mot de passe (limite d'essais)
 *   verif-web.txt              témoin : l'admin vérifie que ce fichier n'est PAS lisible depuis le web
 */
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const SG_VERSION = '1.0.0';
const SG_RACINE  = __DIR__ . '/..';

ini_set('display_errors', '0');   // jamais d'erreur PHP dans les réponses (elles révèlent des chemins)
ini_set('log_errors', '1');

// ── Réglages ──────────────────────────────────────────────────────────────────
/** Réglages par défaut, complétés par config.php (voir config.exemple.php). */
function sg_defauts(): array {
    return [
        'organisateur'             => '',
        'organisateur_adresse'     => '',
        'contact_rgpd'             => '',
        'conditions_participation' => 'Jeu ouvert à toute personne majeure, à l\'exclusion des membres de l\'équipe de l\'organisateur.',
        'delai_reponse_gagnant_jours' => 15,
        'conservation_jours'       => 100,
        'max_participants'         => 0,
        'url_publique'             => '',
        'mot_de_passe_hash'        => '',
        'dossier_donnees'          => SG_RACINE . '/donnees',
        'proxys_de_confiance'      => [],
        'fuseau_horaire'           => 'Europe/Paris',
    ];
}

function sg_config_trouvee(): bool { return is_file(SG_RACINE . '/config.php'); }

function cfg(?string $cle = null) {
    static $c = null;
    if ($c === null) {
        $lu = sg_config_trouvee() ? require SG_RACINE . '/config.php' : [];
        $c = array_merge(sg_defauts(), is_array($lu) ? $lu : []);
        $c['conservation_jours'] = max(1, (int)$c['conservation_jours']);
        $c['delai_reponse_gagnant_jours'] = max(1, (int)$c['delai_reponse_gagnant_jours']);
        $c['max_participants'] = max(0, (int)$c['max_participants']);
        $c['dossier_donnees'] = rtrim((string)$c['dossier_donnees'], '/\\') . '/';
        if (!in_array($c['fuseau_horaire'], timezone_identifiers_list(), true)) $c['fuseau_horaire'] = 'Europe/Paris';
    }
    return $cle === null ? $c : ($c[$cle] ?? null);
}

/** Ce qui manque pour ouvrir des jeux : textes affichés dans l'admin. */
function sg_config_manquante(): array {
    $m = [];
    if (!sg_config_trouvee()) return ['Le fichier config.php n\'existe pas : copiez config.exemple.php en config.php.'];
    if (trim((string)cfg('organisateur')) === '') $m[] = '« organisateur » (nom affiché dans le règlement)';
    if (trim((string)cfg('contact_rgpd')) === '') $m[] = '« contact_rgpd » (adresse où les participants exercent leurs droits)';
    return $m;
}

date_default_timezone_set(cfg('fuseau_horaire'));
define('DATA_DIR', cfg('dossier_donnees'));

// ── Petites fonctions ─────────────────────────────────────────────────────────
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function ok(array $data = []): void {
    echo json_encode(['success' => true] + $data);
    exit;
}

function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg]);
    exit;
}

/** Texte saisi : brut (l'affichage échappe), sans balises, longueur limitée. */
function champ(string $nom, int $max = 100): string {
    $v = $_POST[$nom] ?? $_GET[$nom] ?? '';
    if (!is_string($v)) return '';
    if (!preg_match('//u', $v)) fail('Texte invalide.');
    $v = trim(strip_tags($v));
    if (preg_match_all('/./us', $v) > $max) fail('Texte trop long (' . $max . ' caractères maximum).');
    return $v;
}

/** Identifiant de jeu : game_xxx (ou « demo »), rien d'autre (il sert dans les noms de fichiers). */
function champGameId(): string {
    $id = champ('game_id', 60);
    if ($id !== '' && !preg_match('/^(game_[A-Za-z0-9]+|demo)$/', $id)) fail('Jeu introuvable.', 404);
    return $id;
}

function champParticipantId(): string {
    $id = champ('participant_id', 60);
    if ($id !== '' && !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id)) fail('Lien de participation invalide.');
    return $id;
}

// ── Fichiers JSON ─────────────────────────────────────────────────────────────
/** Crée le dossier des données et ses protections (.htaccess, index.html, témoin). */
function sg_preparer_donnees(): bool {
    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0750, true)) return false;
    if (!is_file(DATA_DIR . '.htaccess')) @file_put_contents(DATA_DIR . '.htaccess', "# Données privées : jamais servies\nRequire all denied\n");
    if (!is_file(DATA_DIR . 'index.html')) @file_put_contents(DATA_DIR . 'index.html', '');
    if (!is_file(DATA_DIR . 'verif-web.txt')) @file_put_contents(DATA_DIR . 'verif-web.txt', 'sg-' . bin2hex(random_bytes(12)));
    return is_writable(DATA_DIR);
}

function lireJson(string $f): array {
    if (!is_file($f)) return [];
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : [];
}

/**
 * Lecture-modification-écriture sous verrou exclusif, écriture atomique (fichier temporaire + rename).
 * $fn reçoit le tableau par référence et renvoie ce que l'appelant veut récupérer.
 */
function modifierJson(string $f, callable $fn) {
    if (!sg_preparer_donnees()) fail('Le dossier des données n\'est pas accessible en écriture.', 500);
    $verrou = fopen($f . '.lock', 'c');
    flock($verrou, LOCK_EX);
    try {
        $data = lireJson($f);
        $res  = $fn($data);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) fail('Erreur d\'enregistrement.', 500);   // ne jamais écraser avec un fichier vide
        $tmp  = $f . '.tmp' . getmypid();
        file_put_contents($tmp, $json);
        rename($tmp, $f);
        return $res;
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
}

function supprimerFichier(string $f): void {
    foreach ([$f, $f . '.lock'] as $x) if (is_file($x)) @unlink($x);
}

function gamesFile(): string { return DATA_DIR . 'games.json'; }
function partsFile(string $gameId): string { return DATA_DIR . "participants_{$gameId}.json"; }
function readGames(): array { return lireJson(gamesFile()); }
function readParticipants(string $gameId): array { return lireJson(partsFile($gameId)); }

function dateFin(string $e): string {
    $t = strtotime($e);
    if (!$t || $t <= time()) fail('Date de fin invalide ou passée.');
    return date('Y-m-d H:i:s', $t);
}

function isGameActive(array $game): bool { return strtotime($game['end_datetime']) > time(); }

// ── Normalisations pour la règle « une participation par téléphone / e-mail » ──
function emailNorm(string $e): string {
    $e = strtolower(trim($e));
    [$local, $dom] = array_pad(explode('@', $e, 2), 2, '');
    $local = explode('+', $local, 2)[0];
    if ($dom === 'gmail.com' || $dom === 'googlemail.com') { $local = str_replace('.', '', $local); $dom = 'gmail.com'; }
    return $local . '@' . $dom;
}

function telNorm(string $t): string {
    $t = preg_replace('/[^\d+]/', '', $t);
    $t = preg_replace('/^(\+33|0033)/', '0', $t);
    if (preg_match('/^33\d{9}$/', $t)) $t = '0' . substr($t, 2);
    if (preg_match('/^00\d{9}$/', $t)) $t = substr($t, 1);   // +33 0 6… → 06…
    return $t;
}

function telValide(string $norm): bool {
    return (bool)preg_match('/^0[1-9]\d{8}$/', $norm)              // France
        || (bool)preg_match('/^(\+|00)[1-9]\d{7,14}$/', $norm);    // international
}

// ── Tâches périodiques (sans cron : au plus une fois par heure) ───────────────
/** RGPD : efface les jeux (gagnant compris) et leurs participants N jours après la fin. Renvoie le nombre de jeux effacés. */
function purgerAnciens(): int {
    if (!is_file(gamesFile())) return 0;
    $limite = time() - cfg('conservation_jours') * 86400;
    $effaces = modifierJson(gamesFile(), function (array &$games) use ($limite) {
        $ids = [];
        foreach ($games as $id => $g) {
            if (strtotime($g['end_datetime']) < $limite) { $ids[] = $id; unset($games[$id]); }
        }
        return $ids;
    });
    foreach ($effaces as $id) supprimerFichier(partsFile($id));
    // Fichiers de participants sans jeu (jeu supprimé pendant une écriture, copie manuelle…)
    $jeux = readGames();
    foreach (scandir(DATA_DIR) ?: [] as $f) {
        if (preg_match('/^participants_(game_[A-Za-z0-9]+)\.json$/', $f, $m) && !isset($jeux[$m[1]])
            && filemtime(DATA_DIR . $f) < time() - 86400) supprimerFichier(DATA_DIR . $f);
    }
    return count($effaces);
}

/** Lance les tâches si la dernière fois date de plus d'une heure (ou toujours, avec $forcer). */
function taches_periodiques(bool $forcer = false): ?int {
    if (!sg_preparer_donnees()) return null;
    $temoin = DATA_DIR . 'derniere-maintenance';
    if (!$forcer && is_file($temoin) && filemtime($temoin) > time() - 3600) return null;
    @touch($temoin);
    $n = purgerAnciens();
    // Erreurs de mot de passe de plus de 15 minutes
    if (is_file(DATA_DIR . 'essais.json')) {
        modifierJson(DATA_DIR . 'essais.json', function (array &$d) {
            foreach ($d as $ip => $t) { $d[$ip] = array_values(array_filter((array)$t, fn($x) => $x > time() - 900)); if (!$d[$ip]) unset($d[$ip]); }
        });
    }
    return $n;
}

// ── Adresses ──────────────────────────────────────────────────────────────────
/** Adresse de l'appelant : REMOTE_ADDR, ou X-Forwarded-For seulement si la requête vient d'un proxy de confiance. */
function ip_client(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $proxys = (array)cfg('proxys_de_confiance');
    if (!$proxys || !ip_dans($ip, $proxys) || empty($_SERVER['HTTP_X_FORWARDED_FOR'])) return $ip;
    $chaine = array_reverse(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])));
    foreach ($chaine as $x) {
        if (!filter_var($x, FILTER_VALIDATE_IP)) break;
        if (!ip_dans($x, $proxys)) return $x;
        $ip = $x;
    }
    return $ip;
}

/** L'adresse est-elle dans la liste (adresses seules ou plages CIDR, IPv4 et IPv6) ? */
function ip_dans(string $ip, array $liste): bool {
    $bin = @inet_pton($ip);
    if ($bin === false) return false;
    foreach ($liste as $r) {
        [$res, $bits] = array_pad(explode('/', (string)$r, 2), 2, null);
        $rb = @inet_pton(trim($res));
        if ($rb === false || strlen($rb) !== strlen($bin)) continue;
        $bits = $bits === null ? strlen($rb) * 8 : (int)$bits;
        $octets = intdiv($bits, 8); $reste = $bits % 8;
        if (substr($bin, 0, $octets) !== substr($rb, 0, $octets)) continue;
        if ($reste && ((ord($bin[$octets]) ^ ord($rb[$octets])) & (0xFF << (8 - $reste)) & 0xFF)) continue;
        return true;
    }
    return false;
}

/** La page est-elle vue en HTTPS (directement, ou derrière un proxy de confiance) ? */
function en_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    $proxys = (array)cfg('proxys_de_confiance');
    return $proxys && ip_dans($_SERVER['REMOTE_ADDR'] ?? '', $proxys)
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Adresse publique du dossier public/ (QR codes) : réglage url_publique, sinon devinée depuis la requête. */
function url_publique(): string {
    $u = trim((string)cfg('url_publique'));
    if ($u !== '') return rtrim($u, '/') . '/';
    $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9a-fA-F:.]+\](:\d{1,5})?$/', $hote)) $hote = 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return (en_https() ? 'https' : 'http') . '://' . $hote . $dir . '/';
}

function lienJeu(string $gameId): string { return url_publique() . '?game_id=' . rawurlencode($gameId); }

/**
 * Adresse web à laquelle le dossier des données SERAIT lisible s'il était sous la racine web, ou null s'il ne peut
 * pas l'être (hors de l'arborescence servie). L'admin essaie de lire verif-web.txt à cette adresse depuis le navigateur.
 */
function url_test_donnees(): ?string {
    $public = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $donnees = realpath(DATA_DIR);
    if (!$public || !$donnees) return null;
    $p = explode('/', trim(str_replace('\\', '/', $public), '/'));
    $d = explode('/', trim(str_replace('\\', '/', $donnees), '/'));
    $i = 0;
    while ($i < count($p) && $i < count($d) && $p[$i] === $d[$i]) $i++;
    $remonte = count($p) - $i;   // nombre de « .. » depuis public/
    $url = explode('/', trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'));
    $url = array_values(array_filter($url, 'strlen'));
    if ($remonte > count($url)) return null;   // au-dessus de la racine du site : jamais servi
    $url = array_slice($url, 0, count($url) - $remonte);
    $chemin = array_merge($url, array_slice($d, $i));
    return '/' . implode('/', array_map('rawurlencode', $chemin)) . '/verif-web.txt';
}

/** Jeu tel qu'envoyé au navigateur (end_ts : la date sans ambiguïté de fuseau). */
function jeuPublic(string $id, array $g): array {
    return [
        'id'           => $id,
        'name'         => $g['name'],
        'description'  => $g['description'],
        'end_datetime' => $g['end_datetime'],
        'end_ts'       => strtotime($g['end_datetime']),
        'active'       => isGameActive($g),
    ];
}

/** Ce que le règlement et la mention RGPD affichent (tout vient de config.php). */
function reglement(): array {
    return [
        'organisateur' => (string)cfg('organisateur'),
        'adresse'      => (string)cfg('organisateur_adresse'),
        'contact'      => (string)cfg('contact_rgpd'),
        'conditions'   => (string)cfg('conditions_participation'),
        'conservation' => cfg('conservation_jours'),
        'delai'        => cfg('delai_reponse_gagnant_jours'),
        'fuseau'       => cfg('fuseau_horaire'),
    ];
}
