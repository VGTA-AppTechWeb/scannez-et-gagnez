<?php
// Page d'accueil (index.php sans game_id) : les participants arrivent normalement par le QR code d'un jeu.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Scannez &amp; Gagnez<?= $orga !== '' ? ' – ' . e($orga) : '' ?></title>
  <link rel="stylesheet" href="style.css" />
  <link rel="icon" type="image/png" href="assets/icone-32.png"/>
  <link rel="apple-touch-icon" href="assets/icone-180.png"/>
</head>
<body>
<div class="page-wrapper">
  <header class="site-header">
    <div class="logo-wrap logo-sg"><img src="assets/icone-180.png" alt="" width="52" height="52"><span>Scannez &amp; Gagnez</span></div>
    <?php if ($orga !== ''): ?><p class="page-subtitle">🎁 Les jeux de <?= e($orga) ?></p><?php endif; ?>
  </header>
  <div class="card">
    <div class="big-status">
      <span class="big-status-icon">📱</span>
      <div class="big-status-title" style="color:var(--blue-deep)">Scannez le QR code du jeu</div>
      <p class="big-status-sub">Pour participer, scannez avec votre téléphone le QR code affiché par l'organisateur.</p>
      <a class="lien-doux" href="?game_id=demo">Voir à quoi ressemble un jeu (essai, rien n'est enregistré) →</a>
    </div>
  </div>
</div>
</body>
</html>
