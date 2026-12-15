<?php
// Alertes de l'espace organisateur : réglages incomplets, données, HTTPS.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
$manque = sg_config_manquante();
$hoteLocal = (bool)preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '');
?>
<?php if ($manque): ?>
<div class="alert alert-error bandeau"><span class="alert-icon">⚙️</span><div><strong>Réglages à compléter dans config.php</strong> avant de créer un jeu :
  <?= e(implode(', ', $manque)) ?>. Le règlement et la mention RGPD affichés aux participants viennent de ces réglages.</div></div>
<?php endif; ?>
<?php if (!sg_preparer_donnees()): ?>
<div class="alert alert-error bandeau"><span class="alert-icon">📁</span><div><strong>Le dossier des données n'est pas accessible en écriture.</strong>
  Vérifiez le réglage « dossier_donnees » et les droits du dossier.</div></div>
<?php endif; ?>
<div class="alert alert-error bandeau" id="alerteDonnees" hidden><span class="alert-icon">🚨</span><div><strong>Les données des participants sont lisibles depuis le web !</strong>
  Placez le dossier des données hors de la racine du site (réglage « dossier_donnees ») ou bloquez-le (voir « Sécurité » dans le README).</div></div>
<?php if (!en_https() && !$hoteLocal): ?>
<div class="alert alert-error bandeau"><span class="alert-icon">🔓</span><div><strong>Connexion non chiffrée (HTTP).</strong>
  Les participants saisissent leurs coordonnées : activez HTTPS sur votre hébergement (voir le README).</div></div>
<?php endif; ?>
