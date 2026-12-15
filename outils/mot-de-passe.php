<?php
/**
 * Génère le hash du mot de passe de l'espace organisateur, à coller dans config.php.
 *   php outils/mot-de-passe.php
 *   docker compose exec scannez php outils/mot-de-passe.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function lire_cache(string $invite): string {
    fwrite(STDOUT, $invite);
    $tty = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;
    if ($tty && DIRECTORY_SEPARATOR === '/') @shell_exec('stty -echo 2>/dev/null');
    $v = fgets(STDIN);
    if ($tty && DIRECTORY_SEPARATOR === '/') { @shell_exec('stty echo 2>/dev/null'); fwrite(STDOUT, "\n"); }
    return rtrim((string)$v, "\r\n");
}

$mdp = lire_cache('Nouveau mot de passe (10 caractères minimum) : ');
if (preg_match_all('/./us', $mdp) < 10) { fwrite(STDERR, "Trop court : 10 caractères minimum.\n"); exit(1); }
if (lire_cache('Confirmation : ') !== $mdp) { fwrite(STDERR, "Les deux mots de passe sont différents.\n"); exit(1); }

echo "\nDans config.php, remplacez la ligne « mot_de_passe_hash » par :\n\n";
echo "    'mot_de_passe_hash' => '" . password_hash($mdp, PASSWORD_DEFAULT) . "',\n\n";
