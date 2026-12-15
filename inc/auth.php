<?php
/**
 * Connexion de l'organisateur : mot de passe haché (config.php), session PHP, jeton CSRF, limite d'essais.
 * Aucun en-tête n'est cru par défaut : X-Forwarded-For seulement depuis les « proxys_de_confiance ».
 */
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/sg.php';

const SG_ESSAIS_MAX     = 10;     // erreurs de mot de passe…
const SG_ESSAIS_FENETRE = 900;    // …en 15 minutes, puis refus
const SG_INACTIVITE     = 14400;  // déconnexion après 4 h sans activité

/** L'admin est fermée tant qu'aucun mot de passe valide n'est réglé. */
function admin_ouverte(): bool {
    $h = (string)cfg('mot_de_passe_hash');
    return $h !== '' && !empty(password_get_info($h)['algo']);
}

function session_demarrer(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $chemin = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
    session_name('sg_admin');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => $chemin, 'secure' => en_https(), 'httponly' => true, 'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function csrf_jeton(): string { session_demarrer(); return $_SESSION['csrf']; }

function csrf_valide(?string $jeton): bool {
    session_demarrer();
    return is_string($jeton) && $jeton !== '' && hash_equals($_SESSION['csrf'], $jeton);
}

function admin_connecte(): bool {
    if (!admin_ouverte()) return false;
    session_demarrer();
    if (empty($_SESSION['admin'])) return false;
    // Mot de passe changé dans config.php : les sessions ouvertes avec l'ancien sont fermées
    if (($_SESSION['empreinte'] ?? '') !== hash('sha256', (string)cfg('mot_de_passe_hash'))) { admin_deconnecter(); return false; }
    if (time() - ($_SESSION['vu'] ?? 0) > SG_INACTIVITE) { admin_deconnecter(); return false; }
    $_SESSION['vu'] = time();
    return true;
}

// ── Limite d'essais (par adresse IP, fichier essais.json des données) ─────────
function essais_bloque(string $ip): bool {
    $d = lireJson(DATA_DIR . 'essais.json');
    $recents = array_filter((array)($d[$ip] ?? []), fn($t) => $t > time() - SG_ESSAIS_FENETRE);
    return count($recents) >= SG_ESSAIS_MAX;
}

function essai_echoue(string $ip): void {
    modifierJson(DATA_DIR . 'essais.json', function (array &$d) use ($ip) {
        $d[$ip] = array_values(array_filter((array)($d[$ip] ?? []), fn($t) => $t > time() - SG_ESSAIS_FENETRE));
        $d[$ip][] = time();
    });
}

/** Renvoie null si connecté, sinon le message d'erreur à afficher. Code HTTP posé en cas de refus. */
function admin_connecter(string $motDePasse, ?string $csrf): ?string {
    if (!admin_ouverte()) return 'Aucun mot de passe n\'est réglé.';
    if (!csrf_valide($csrf)) { http_response_code(400); return 'Formulaire expiré, rechargez la page.'; }
    $ip = ip_client();
    if (essais_bloque($ip)) { http_response_code(429); return 'Trop d\'essais. Réessayez dans 15 minutes.'; }
    if (!password_verify($motDePasse, (string)cfg('mot_de_passe_hash'))) {
        essai_echoue($ip);
        http_response_code(401);
        usleep(random_int(200000, 400000));
        return 'Mot de passe incorrect.';
    }
    session_regenerate_id(true);
    $_SESSION['admin'] = true;
    $_SESSION['vu'] = time();
    $_SESSION['empreinte'] = hash('sha256', (string)cfg('mot_de_passe_hash'));
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return null;
}

function admin_deconnecter(): void {
    session_demarrer();
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    session_destroy();
}

/** Les actions de l'API qui modifient ou lisent les données : session + jeton CSRF (en-tête X-CSRF) + même origine. */
function admin_exiger_api(): void {
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origine !== '' && parse_url($origine, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        fail('Origine refusée.', 403);
    }
    if (!admin_connecte()) fail('Connexion nécessaire.', 401);
    if (!csrf_valide($_SERVER['HTTP_X_CSRF'] ?? null)) fail('Jeton de sécurité invalide, rechargez la page.', 403);
}
