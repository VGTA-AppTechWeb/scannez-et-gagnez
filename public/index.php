<?php
// Page participant (avec ?game_id=…). Sans game_id : simple page d'accueil.
require_once __DIR__ . '/../inc/sg.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$gid = $_GET['game_id'] ?? '';
$orga = trim((string)cfg('organisateur'));
if (!is_string($gid) || $gid === '') { require __DIR__ . '/../inc/accueil.php'; exit; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
 <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Scannez &amp; Gagnez<?= $orga !== '' ? ' – ' . e($orga) : '' ?></title>
  <meta name="robots" content="noindex" />
  <link rel="stylesheet" href="style.css" />
<!-- Favicon -->
<link rel="icon" type="image/png" href="assets/icone-32.png"/>
<link rel="apple-touch-icon" href="assets/icone-180.png"/>  <meta name="theme-color" content="#4aa8d8" />
</head>
<body>

<div class="page-wrapper" id="app">

  <!-- HEADER LOGO -->
  <header class="site-header">
    <div class="logo-wrap logo-sg"><img src="assets/icone-180.png" alt="" width="52" height="52"><span>Scannez &amp; Gagnez</span></div>
    <?php if ($orga !== ''): ?><p class="page-subtitle">🎁 Un jeu proposé par <?= e($orga) ?></p><?php endif; ?>
  </header>

  <!-- ZONE PRINCIPALE -->
  <div id="main-content"></div>

</div>

<!-- POPUP CONFIRMATION -->
<div class="modal-overlay" id="successModal">
  <div class="modal">
    <span class="winner-icon">🎉</span>
    <div class="winner-name" style="font-size:1.4rem">Participation enregistrée !</div>
    <p class="winner-details" id="successModalText">Bonne chance pour le tirage au sort !</p>
    <button class="btn btn-primary mt-4" onclick="document.getElementById('successModal').classList.remove('open')">
      Fermer
    </button>
  </div>
</div>

<script>
// ── Helpers ───────────────────────────────────────────────────────────────────
// Organisateur, contact, durée de conservation… : config.php (règlement et mention RGPD à jour tout seuls)
const REGLE = <?= json_encode(reglement(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function qs(selector, ctx = document) { return ctx.querySelector(selector); }

// Lire paramètres URL
const urlParams = new URLSearchParams(window.location.search);
const GAME_ID        = urlParams.get('game_id')        || '';
const PARTICIPANT_ID = urlParams.get('participant_id') || '';

// Identifiant aléatoire du téléphone pour ce jeu (le QR code n'en contient pas : il est ajouté au premier passage)
function generateId() {
  const a = new Uint8Array(12);
  crypto.getRandomValues(a);
  return Array.from(a, b => b.toString(16).padStart(2, '0')).join('');
}

// Si l'URL n'a pas de participant_id, on en génère un et on redirige
// Cela permet de créer des QR Codes de type :
//   index.php?game_id=game_xxx  → génère automatiquement un participant_id unique
// OU des QR Codes pré-générés avec participant_id inclus.
(function ensureParticipantId() {
  if (!PARTICIPANT_ID) {
    const newId = generateId();
    const newUrl = `${location.pathname}?game_id=${encodeURIComponent(GAME_ID)}&participant_id=${newId}`;
    history.replaceState(null, '', newUrl);
    location.reload();
  }
})();

// ── Formatage date ────────────────────────────────────────────────────────────
function formatDate(ts) {
  return new Date(ts * 1000).toLocaleString('fr-FR', { dateStyle: 'long', timeStyle: 'short', timeZone: REGLE.fuseau });
}

// ── Compte à rebours ──────────────────────────────────────────────────────────
function startCountdown(endTs, containerId) {
  const end = endTs * 1000;
  function tick() {
    const now  = Date.now();
    const diff = end - now;
    const el   = document.getElementById(containerId);
    if (!el) return;
    if (diff <= 0) { el.innerHTML = '<span style="color:var(--error)">Jeu terminé</span>'; return; }
    const d  = Math.floor(diff / 86400000);
    const h  = Math.floor((diff % 86400000) / 3600000);
    const m  = Math.floor((diff % 3600000)  / 60000);
    const s  = Math.floor((diff % 60000)    / 1000);
    el.innerHTML = `
      ${d ? `<div class="cd-block"><div class="cd-num">${String(d).padStart(2,'0')}</div><div class="cd-label">j</div></div>` : ''}
      <div class="cd-block"><div class="cd-num">${String(h).padStart(2,'0')}</div><div class="cd-label">h</div></div>
      <div class="cd-block"><div class="cd-num">${String(m).padStart(2,'0')}</div><div class="cd-label">min</div></div>
      <div class="cd-block"><div class="cd-num">${String(s).padStart(2,'0')}</div><div class="cd-label">sec</div></div>`;
  }
  tick();
  return setInterval(tick, 1000);
}

// ── Rendu : états ─────────────────────────────────────────────────────────────
const main = document.getElementById('main-content');

function renderLoading() {
  main.innerHTML = `
    <div class="card" style="text-align:center;padding:48px 24px;">
      <div class="spinner" style="border-color:rgba(74,168,216,.3);border-top-color:var(--blue-mid);width:40px;height:40px;margin:0 auto 16px;"></div>
      <p style="color:var(--gray-text)">Chargement…</p>
    </div>`;
}

function renderNoGame() {
  main.innerHTML = `
    <div class="card">
      <div class="big-status">
        <span class="big-status-icon">🔍</span>
        <div class="big-status-title" style="color:var(--error)">Jeu introuvable</div>
        <p class="big-status-sub">Ce QR code ne correspond à aucun jeu actif.<br>Rapprochez-vous de l'organisateur.</p>
      </div>
    </div>`;
}

function renderExpired(game) {
  main.innerHTML = `
    <div class="card">
      <div class="big-status">
        <span class="big-status-icon">⏰</span>
        <div class="big-status-title" style="color:var(--gray-text)">Jeu terminé</div>
        <p class="big-status-sub">Le jeu <strong>${escHtml(game.name)}</strong> s'est terminé le ${formatDate(game.end_ts)}.<br>Restez à l'écoute pour le prochain !</p>
      </div>
    </div>`;
}

function renderAlreadyPlayed() {
  if (GAME_ID === 'demo') {
    main.innerHTML = `
    <div class="card">
      <div class="big-status">
        <span class="big-status-icon">✅</span>
        <div class="big-status-title" style="color:var(--blue-deep)">Voilà ce que voient vos participants</div>
        <p class="big-status-sub">C'était un essai : rien n'a été enregistré.</p>
      </div>
    </div>`;
    return;
  }
  main.innerHTML = `
    <div class="card">
      <div class="big-status">
        <span class="big-status-icon">✅</span>
        <div class="big-status-title" style="color:var(--blue-deep)">Déjà inscrit !</div>
        <p class="big-status-sub">Votre participation a déjà été enregistrée.<br>Bonne chance pour le tirage au sort !</p>
      </div>
    </div>`;
}

function renderForm(game) {
  main.innerHTML = `
    <div class="card">
      <div class="contest-hero">
        <span class="contest-emoji">🎁</span>
        <h1 class="contest-title">${escHtml(game.name)}</h1>
        ${game.description ? `<p class="contest-desc">${escHtml(game.description)}</p>` : ''}
        <div class="contest-end">
          ⏳ Fin le ${formatDate(game.end_ts)}
        </div>
        <div class="countdown-row" id="countdown"></div>
      </div>

      <hr class="divider" />

      <form id="partForm" novalidate>
      <div id="form-alert" role="alert"></div>
      <div class="hp" aria-hidden="true"><label for="site_web">Ne pas remplir</label><input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off"></div>

      <div class="form-group">
        <label class="form-label" for="nom">Nom *</label>
        <input class="form-input" type="text" id="nom" name="nom" placeholder="Dupont" autocomplete="family-name" maxlength="100" required />
      </div>
      <div class="form-group">
        <label class="form-label" for="prenom">Prénom *</label>
        <input class="form-input" type="text" id="prenom" name="prenom" placeholder="Marie" autocomplete="given-name" maxlength="100" required />
      </div>
      <div class="form-group">
        <label class="form-label" for="ville">Ville *</label>
        <input class="form-input" type="text" id="ville" name="ville" placeholder="Lyon" autocomplete="address-level2" maxlength="100" required />
      </div>
      <div class="form-group">
        <label class="form-label" for="telephone">Numéro de téléphone *</label>
        <input class="form-input" type="tel" id="telephone" name="telephone" placeholder="06 12 34 56 78" autocomplete="tel" inputmode="tel" maxlength="30" required />
      </div>
      <div class="form-group mb-0">
        <label class="form-label" for="email">Adresse e-mail *</label>
        <input class="form-input" type="email" id="email" name="email" placeholder="marie@exemple.fr" autocomplete="email" maxlength="120" required />
      </div>

      <hr class="divider" />

      <button class="btn btn-primary" id="submitBtn" type="submit">
        🎲 Participer au tirage au sort
      </button>
      </form>

      <p style="font-size:.75rem;color:var(--gray-text);text-align:center;margin-top:12px;">
        ${GAME_ID === 'demo' ? `Essai : rien de ce que vous saisissez n'est enregistré.`
          : `Vos coordonnées servent uniquement à ce jeu concours organisé par ${escHtml(REGLE.organisateur)}, puis sont effacées ${REGLE.conservation} jours après sa fin.`}<br>
        <button type="button" class="lien-cgu" onclick="openModal('cguModal')">
          Consulter le règlement du jeu
        </button>
      </p>
    </div>`;

  CURRENT_GAME = game;
  remplirReglement(game);
  document.getElementById('partForm').addEventListener('submit', e => { e.preventDefault(); submitForm(); });
  startCountdown(game.end_ts, 'countdown');
}

let CURRENT_GAME = null;
/** Le règlement reprend le lot et la date de fin du jeu affiché. */
function remplirReglement(game) {
  document.getElementById('cguLot').textContent = game.description
    ? `Le lot est : ${game.description}. Il est non remboursable et non échangeable.`
    : `Le lot est défini à l'avance par l'organisateur. Il est non remboursable et non échangeable.`;
  document.getElementById('cguFin').textContent = formatDate(game.end_ts);
  const t = (id, v) => document.getElementById(id).textContent = v;
  t('cguOrga', REGLE.organisateur + (REGLE.adresse ? ' (' + REGLE.adresse + ')' : ''));
  t('cguConditions', REGLE.conditions);
  t('cguDelai', REGLE.delai);
  t('cguConservation', REGLE.conservation + ' jours');
  t('cguContact', REGLE.contact);
  document.querySelectorAll('.cguNom').forEach(el => el.textContent = REGLE.organisateur);
}

// ── Soumission formulaire ─────────────────────────────────────────────────────
async function submitForm() {
  const alertEl = document.getElementById('form-alert');
  const btn     = document.getElementById('submitBtn');

  const nom       = qs('#nom')?.value.trim();
  const prenom    = qs('#prenom')?.value.trim();
  const ville     = qs('#ville')?.value.trim();
  const telephone = qs('#telephone')?.value.trim();
  const email     = qs('#email')?.value.trim();

  // Validation front simple
  if (!nom || !prenom || !ville || !telephone || !email) {
    alertEl.innerHTML = `<div class="alert alert-error"><span class="alert-icon">⚠️</span><div>Veuillez remplir tous les champs obligatoires.</div></div>`;
    return;
  }

  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span> Envoi en cours…';
  alertEl.innerHTML = '';

  const fd = new FormData();
  fd.append('action',         'participate');
  fd.append('game_id',        GAME_ID);
  fd.append('participant_id', PARTICIPANT_ID);
  fd.append('nom',       nom);
  fd.append('prenom',    prenom);
  fd.append('ville',     ville);
  fd.append('telephone', telephone);
  fd.append('email',     email);
  fd.append('site_web',  qs('#site_web')?.value || '');

  try {
    const res  = await fetch('api.php', { method: 'POST', body: fd });
    const data = await res.json();

    if (data.success) {
      // Afficher popup succès
      document.getElementById('successModal').classList.add('open');
      // Remplacer le formulaire par l'état "déjà joué"
      setTimeout(() => renderAlreadyPlayed(), 1200);
    } else {
      alertEl.innerHTML = `<div class="alert alert-error"><span class="alert-icon">❌</span><div>${escHtml(data.error)}</div></div>`;
      btn.disabled = false;
      btn.innerHTML = '🎲 Participer au tirage au sort';
    }
  } catch {
    alertEl.innerHTML = `<div class="alert alert-error"><span class="alert-icon">❌</span><div>Erreur réseau, veuillez réessayer.</div></div>`;
    btn.disabled = false;
    btn.innerHTML = '🎲 Participer au tirage au sort';
  }
}

function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

// Fermer en cliquant en dehors
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});

function escHtml(str) {
  const d = document.createElement('div');
  d.textContent = str;
  return d.innerHTML;
}

// ── Initialisation ────────────────────────────────────────────────────────────
async function init() {
  if (!GAME_ID) { renderNoGame(); return; }
  if (!PARTICIPANT_ID) return; // en attente du reload

  renderLoading();

  // 1. Infos du jeu
  let game;
  try {
    const r = await fetch(`api.php?action=game_info&game_id=${encodeURIComponent(GAME_ID)}`);
    const d = await r.json();
    if (!d.success) { renderNoGame(); return; }
    game = d.game;
  } catch { renderNoGame(); return; }

  if (!game.active) { renderExpired(game); return; }

  // 2. Vérifier si déjà joué
  try {
    const r = await fetch(`api.php?action=check_participant&game_id=${encodeURIComponent(GAME_ID)}&participant_id=${encodeURIComponent(PARTICIPANT_ID)}`);
    const d = await r.json();
    if (d.success && d.already_played) { renderAlreadyPlayed(); return; }
  } catch { /* on laisse accès au formulaire */ }

  // 3. Afficher le formulaire
  renderForm(game);
}

init();
</script>
<!-- MODALE CGU -->
<div class="modal-overlay" id="cguModal">
  <div class="modal" style="max-width:500px;text-align:left;max-height:85vh;overflow-y:auto;">
    <h3 style="font-family:'Outfit',sans-serif;font-weight:800;margin-bottom:16px;color:var(--blue-dark);">📋 Règlement du jeu</h3>

    <p class="cgu"><strong>Article 1 – Organisateur</strong><br>
    Le jeu concours est organisé par <span id="cguOrga"></span>.</p>

    <p class="cgu"><strong>Article 2 – Participation</strong><br>
    La participation est gratuite et sans obligation d'achat. <span id="cguConditions"></span>
    Chaque personne ne peut participer qu'une seule fois (un seul numéro de téléphone et une seule adresse e-mail par
    participant). Toute tentative de participation multiple entraîne la disqualification.</p>

    <p class="cgu"><strong>Article 3 – Lot</strong><br>
    <span id="cguLot">Le lot est défini à l'avance par l'organisateur. Il est non remboursable et non échangeable.</span></p>

    <p class="cgu"><strong>Article 4 – Tirage au sort</strong><br>
    Le jeu se termine le <span id="cguFin">jour indiqué sur cette page</span>. Le gagnant est désigné par tirage au sort parmi l'ensemble des participations valides, à l'issue de la période de jeu. Le tirage est effectué par <span class="cguNom"></span>.</p>

    <p class="cgu"><strong>Article 5 – Remise du lot</strong><br>
    Le gagnant est contacté par téléphone ou e-mail dans les meilleurs délais. Une pièce d'identité pourra être demandée lors de la remise du lot. En l'absence de réponse sous <span id="cguDelai"></span> jours, un nouveau tirage pourra être effectué.</p>

    <p class="cgu"><strong>Article 6 – Données personnelles</strong><br>
    Responsable du traitement : <span class="cguNom"></span>. Les informations collectées (nom, prénom, ville, téléphone, e-mail) servent uniquement à organiser ce jeu concours et à contacter le gagnant ; la base légale est votre participation au jeu. Elles ne sont pas transmises à des tiers et sont <strong>effacées automatiquement <span id="cguConservation"></span> après la fin du jeu</strong> (gagnant compris). Conformément au RGPD, vous disposez d'un droit d'accès, de rectification, d'effacement et d'opposition : écrivez à <span id="cguContact"></span>. Vous pouvez aussi adresser une réclamation à la CNIL (cnil.fr). Ce site ne dépose aucun cookie et n'utilise aucun outil de mesure d'audience.</p>

    <p class="cgu"><strong>Article 7 – Litiges</strong><br>
    Tout litige relatif à ce jeu concours est soumis à la législation française en vigueur.</p>

    <button class="btn btn-primary" onclick="closeModal('cguModal')">Fermer</button>
  </div>
</div>

</body>
</html>
