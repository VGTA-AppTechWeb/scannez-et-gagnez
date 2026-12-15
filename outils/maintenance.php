<?php
/**
 * Tâches régulières (purge RGPD des anciens jeux, ménage des essais de connexion).
 * Facultatif : l'outil les lance déjà lui-même au plus une fois par heure, lors des visites.
 * Avec un cron, par exemple chaque nuit :  15 3 * * *  php /chemin/vers/scannez-et-gagnez/outils/maintenance.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../inc/sg.php';
$n = taches_periodiques(true);
if ($n === null) { fwrite(STDERR, 'Dossier des données inaccessible : ' . DATA_DIR . "\n"); exit(1); }
if ($n) echo date('Y-m-d H:i') . " scannez-et-gagnez : $n jeu(x) de plus de " . cfg('conservation_jours') . " jours effacé(s)\n";
