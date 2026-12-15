<?php
// Page de connexion de l'organisateur, ou explication quand aucun mot de passe n'est réglé (espace fermé).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
$ouverte = admin_ouverte();
if (!$ouverte && http_response_code() === 200) http_response_code(503);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Connexion – Scannez &amp; Gagnez</title>
  <meta name="robots" content="noindex" />
  <link rel="stylesheet" href="style.css" />
  <link rel="icon" type="image/png" href="assets/icone-32.png">
</head>
<body>
<div class="page-wrapper">
  <header class="site-header">
    <div class="logo-wrap logo-sg"><img src="assets/icone-180.png" alt="" width="52" height="52"><span>Scannez &amp; Gagnez</span></div>
    <p class="page-subtitle">Espace organisateur</p>
  </header>
  <div class="card" style="max-width:480px;width:100%;">
    <?php if ($erreur): ?>
    <div class="alert alert-error" role="alert"><span class="alert-icon">❌</span><div><?= e($erreur) ?></div></div>
    <?php endif; ?>

    <?php if ($ouverte): ?>
    <form method="post" action="admin.php">
      <input type="hidden" name="action" value="connexion">
      <input type="hidden" name="csrf" value="<?= e(csrf_jeton()) ?>">
      <div class="form-group">
        <label class="form-label" for="mot_de_passe">Mot de passe</label>
        <input class="form-input" type="password" id="mot_de_passe" name="mot_de_passe" autocomplete="current-password" required autofocus>
      </div>
      <button class="btn btn-primary" type="submit">Se connecter</button>
    </form>

    <?php elseif ($hashGenere): ?>
    <h2 class="create-game-title">✅ Dernière étape</h2>
    <p style="font-size:.9rem;margin-bottom:8px;">Ouvrez <strong>config.php</strong> et remplacez la ligne <code>'mot_de_passe_hash'</code> par :</p>
    <code class="code-bloc">'mot_de_passe_hash' =&gt; '<?= e($hashGenere) ?>',</code>
    <p style="font-size:.85rem;color:var(--gray-text);">Ce code n'est enregistré nulle part : copiez-le maintenant. Il ne permet pas de retrouver votre
      mot de passe. Enregistrez config.php, puis <a href="admin.php">rechargez cette page</a> pour vous connecter.</p>

    <?php else: ?>
    <h2 class="create-game-title">🔒 Espace fermé</h2>
    <p style="font-size:.9rem;margin-bottom:12px;">Aucun mot de passe n'est réglé : personne ne peut ouvrir cet espace tant que
      <strong>« mot_de_passe_hash »</strong> est vide dans <strong>config.php</strong>.</p>
    <p style="font-size:.9rem;margin-bottom:6px;"><strong>Avec un accès en ligne de commande</strong> (ou Docker) :</p>
    <code class="code-bloc">php outils/mot-de-passe.php</code>
    <p style="font-size:.9rem;margin:14px 0 8px;"><strong>Sinon</strong>, choisissez votre mot de passe ici : la page affiche la ligne à
      coller dans config.php (rien n'est enregistré).</p>
    <form method="post" action="admin.php">
      <input type="hidden" name="action" value="hash">
      <input type="hidden" name="csrf" value="<?= e(csrf_jeton()) ?>">
      <div class="form-group">
        <label class="form-label" for="mdp1">Nouveau mot de passe (10 caractères minimum)</label>
        <input class="form-input" type="password" id="mdp1" name="mot_de_passe" autocomplete="new-password" minlength="10" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="mdp2">Confirmation</label>
        <input class="form-input" type="password" id="mdp2" name="confirmation" autocomplete="new-password" minlength="10" required>
      </div>
      <button class="btn btn-primary" type="submit">Afficher la ligne pour config.php</button>
    </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
