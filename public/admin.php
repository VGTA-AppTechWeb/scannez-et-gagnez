<?php
/**
 * Espace organisateur : connexion par mot de passe (inc/auth.php), puis gestion des jeux.
 * Sans mot de passe réglé dans config.php, l'espace reste fermé et explique quoi faire.
 */
require_once __DIR__ . '/../inc/auth.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: frame-ancestors 'none'");

$erreur = null;
$hashGenere = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'connexion') {
        $erreur = admin_connecter((string)($_POST['mot_de_passe'] ?? ''), $_POST['csrf'] ?? null);
        if ($erreur === null) { header('Location: admin.php', true, 303); exit; }
    } elseif ($action === 'deconnexion') {
        if (csrf_valide($_POST['csrf'] ?? null)) admin_deconnecter();
        header('Location: admin.php', true, 303);
        exit;
    } elseif ($action === 'hash' && !admin_ouverte()) {
        // Aide pour l'hébergement sans ligne de commande : calcule le hash, ne l'enregistre nulle part.
        $mdp = (string)($_POST['mot_de_passe'] ?? '');
        if (!csrf_valide($_POST['csrf'] ?? null)) $erreur = 'Formulaire expiré, rechargez la page.';
        elseif (sg_preparer_donnees() && essais_bloque(ip_client())) { http_response_code(429); $erreur = 'Trop d\'essais. Réessayez dans 15 minutes.'; }
        elseif (preg_match_all('/./us', $mdp) < 10) $erreur = 'Choisissez un mot de passe d\'au moins 10 caractères.';
        elseif ($mdp !== (string)($_POST['confirmation'] ?? '')) $erreur = 'Les deux mots de passe sont différents.';
        else { essai_echoue(ip_client()); $hashGenere = password_hash($mdp, PASSWORD_DEFAULT); }
    }
}

if (!admin_connecte()) { require __DIR__ . '/../inc/connexion.php'; exit; }
taches_periodiques();   // purge RGPD, au plus une fois par heure
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Organisateur – Scannez &amp; Gagnez</title>
  <meta name="robots" content="noindex" />
  <link rel="stylesheet" href="style.css" />
  <link rel="icon" type="image/png" href="assets/icone-32.png">
  <script src="assets/qrcode.min.js"></script>
  <style>
    .qr-box {
      display: inline-block;
      background: white;
      border-radius: 12px;
      padding: 16px;
      box-shadow: 0 4px 20px rgba(13,61,92,.15);
      margin: 16px auto;
    }
    .qr-box canvas, .qr-box img { display: block; }
    .qr-url-display {
      background: var(--gray-soft);
      border-radius: 8px;
      padding: 10px 14px;
      font-size: .78rem;
      word-break: break-all;
      color: var(--blue-deep);
      margin-bottom: 12px;
      text-align: left;
    }
    .qr-actions { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin-top: 4px; }

    /* User badge */
    .user-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: rgba(74,168,216,.12);
      border: 1px solid rgba(74,168,216,.2);
      border-radius: 8px;
      padding: 6px 12px;
      font-size: .83rem;
      color: var(--blue-deep);
    }
    .parts-outils { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 4px; }
    .parts-outils .form-input { flex: 1; min-width: 160px; padding: 10px 14px; font-size: .9rem; }
    .btn-mini {
      border-radius: 6px; padding: 6px 10px; min-height: 36px; cursor: pointer; font-size: .78rem;
      background: rgba(74,168,216,.12); border: 1px solid rgba(74,168,216,.3); color: var(--blue-deep);
    }
    .btn-mini.exclu  { background: rgba(239,68,68,.12); border-color: rgba(239,68,68,.3); color: var(--error); }
    .btn-mini.suppr  { background: transparent; border-color: rgba(239,68,68,.3); color: var(--error); }
    .tirages { font-size: .78rem; color: var(--gray-text); margin-top: 6px; }
    .rgpd-note { font-size: .78rem; color: var(--gray-text); margin-top: 10px; }
  </style>
</head>
<body>

<div class="page-wrapper" id="app">

  <div id="dashboard" style="width:100%;max-width:900px;">

    <div class="orga-header">
      <div style="display:flex;align-items:center;gap:14px;">
        <div class="logo-wrap logo-sg" style="padding:8px 14px 8px 8px;"><img src="assets/icone-180.png" alt="" width="40" height="40"></div>
        <span class="orga-title">Scannez & Gagnez</span>
      </div>
      <div class="orga-actions">
        <span class="user-badge">👤 Organisateur</span>
        <form method="post" action="admin.php" style="display:inline"><input type="hidden" name="action" value="deconnexion"><input type="hidden" name="csrf" value="<?= e(csrf_jeton()) ?>"><button class="btn btn-outline btn-sm" type="submit">Déconnexion</button></form>
      </div>
    </div>

    <?php require __DIR__ . '/../inc/bandeaux.php'; ?>

    <!-- Formulaire création jeu -->
    <form class="create-game-card" id="createForm">
      <div class="create-game-title">➕ Créer un nouveau jeu</div>
      <div id="createAlert" role="status"></div>
      <div class="form-group">
        <label class="form-label" for="gameName">Nom du jeu *</label>
        <input class="form-input" type="text" id="gameName" maxlength="150" placeholder="Grand jeu de printemps" />
      </div>
      <div class="form-group">
        <label class="form-label" for="gameDesc">Description du lot</label>
        <input class="form-input" type="text" id="gameDesc" maxlength="500" placeholder="Carte cadeau de 20 €, panier garni…" />
      </div>
      <div class="form-row">
        <div class="form-group mb-0">
          <label class="form-label" for="gameEnd">Date et heure de fin *</label>
          <input class="form-input" type="datetime-local" id="gameEnd" />
        </div>
        <div class="form-group mb-0" style="display:flex;align-items:flex-end;">
          <button class="btn btn-primary" style="height:52px;" type="submit">Créer le jeu</button>
        </div>
      </div>
    </form>

    <!-- Liste des jeux -->
    <div id="gamesContainer">
      <div class="card" style="text-align:center;padding:40px;">
        <div class="spinner" style="border-color:rgba(74,168,216,.3);border-top-color:var(--blue-mid);width:36px;height:36px;margin:0 auto 12px;"></div>
        <p style="color:var(--gray-text)">Chargement des jeux…</p>
      </div>
    </div>
    <p class="rgpd-note" id="rgpdNote"></p>
    <p class="rgpd-note">Scannez &amp; Gagnez <?= SG_VERSION ?> · logiciel libre sous licence AGPL-3.0</p>
  </div>
</div>

<!-- ── MODAL QR CODE ────────────────────────────────────────── -->
<div class="modal-overlay" id="qrModal">
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="qrModalTitle" style="max-width:420px;">
    <div style="text-align:center;">
      <h3 style="font-family:'Outfit',sans-serif;font-weight:700;margin-bottom:4px;" id="qrModalTitle">QR Code du jeu</h3>
      <p style="font-size:.83rem;color:var(--gray-text);margin-bottom:8px;">Scannez ou téléchargez ce QR code.</p>
      <div class="qr-url-display" id="qrUrlDisplay"></div>
      <div class="qr-box"><div id="qrCodeContainer"></div></div>
      <div class="qr-actions">
        <button class="btn btn-primary btn-sm" onclick="downloadQR()">⬇️ PNG (impression)</button>
        <button class="btn btn-outline btn-sm" onclick="copyQrUrl(this)">📋 Copier</button>
        <button class="btn btn-outline btn-sm" onclick="closeModal('qrModal')">Fermer</button>
      </div>
    </div>
  </div>
</div>

<!-- ── MODAL TIRAGE ─────────────────────────────────────────── -->
<div class="modal-overlay" id="drawModal">
  <div class="modal" role="dialog" aria-modal="true" aria-label="Tirage au sort" style="max-width:520px;text-align:left;">
    <div id="drawContent"></div>
    <button class="btn btn-outline btn-sm" style="margin-top:16px;" onclick="closeModal('drawModal')">Fermer</button>
  </div>
</div>

<!-- ── MODAL PARTICIPANTS ───────────────────────────────────── -->
<div class="modal-overlay" id="participantsModal">
  <div class="modal" role="dialog" aria-modal="true" aria-label="Participants" style="max-width:900px;text-align:left;max-height:92vh;overflow-y:auto;">
    <div id="participantsContent"></div>
    <button class="btn btn-outline btn-sm" style="margin-top:16px;" onclick="closeModal('participantsModal')">Fermer</button>
  </div>
</div>

<!-- ── MODAL MODIFIER ───────────────────────────────────────── -->
<div class="modal-overlay" id="editModal">
  <form class="modal" id="editForm" role="dialog" aria-modal="true" aria-labelledby="editTitle" style="max-width:460px;text-align:left;">
    <h3 id="editTitle" style="font-family:'Outfit',sans-serif;font-weight:700;margin-bottom:16px;">✏️ Modifier le jeu</h3>
    <div id="editAlert" role="status"></div>
    <div class="form-group"><label class="form-label" for="editName">Nom</label><input class="form-input" type="text" id="editName" maxlength="150" /></div>
    <div class="form-group"><label class="form-label" for="editDesc">Description</label><input class="form-input" type="text" id="editDesc" maxlength="500" /></div>
    <div class="form-group mb-0"><label class="form-label" for="editEnd">Date et heure de fin</label><input class="form-input" type="datetime-local" id="editEnd" /></div>
    <div style="display:flex;gap:8px;margin-top:16px;">
      <button class="btn btn-primary btn-sm" type="submit">💾 Enregistrer</button>
      <button class="btn btn-outline btn-sm" type="button" onclick="closeModal('editModal')">Annuler</button>
    </div>
  </form>
</div>

<script>
const API_URL = 'api.php';
const CSRF = <?= json_encode(csrf_jeton()) ?>;
const FUSEAU = <?= json_encode(cfg('fuseau_horaire')) ?>;
const BASE_JEU = <?= json_encode(url_publique()) ?>;   // adresse des QR codes (réglage url_publique)
const URL_TEST_DONNEES = <?= json_encode(url_test_donnees()) ?>;
// ── State ─────────────────────────────────────────────────────────────────────
let GAMES = {};          // jeux par id (les boutons ne portent que l'id, jamais de texte)
let editingGameId = '';
let currentGameId = '';
let partData = [];
let partSort = { col: null, asc: true };
let partFiltre = '';

// ── API helper ────────────────────────────────────────────────────────────────
async function api(action, extra = {}) {
  const fd = new FormData();
  fd.append('action', action);
  Object.entries(extra).forEach(([k, v]) => fd.append(k, v));
  const r = await fetch(API_URL, { method: 'POST', body: fd, headers: { 'X-CSRF': CSRF }, credentials: 'same-origin' });
  if (r.status === 401) { location.reload(); return new Promise(() => {}); }   // session expirée : page de connexion
  return r.json();
}

function alerte(type, texte) {
  const icone = type === 'success' ? '✅' : '❌';
  return `<div class="alert alert-${type}"><span class="alert-icon">${icone}</span><div>${escHtml(texte)}</div></div>`;
}

// ── Chargement jeux ───────────────────────────────────────────────────────────
async function loadGames() {
  try {
    const d = await api('user_list_games');
    if (!d.success) throw new Error(d.error);
    GAMES = {};
    d.games.forEach(g => GAMES[g.id] = g);
    renderGames(d.games);
    const note = document.getElementById('rgpdNote');
    if (note) note.textContent = `RGPD : chaque jeu, son gagnant et ses participants sont effacés automatiquement ${d.conservation_jours} jours après la fin du jeu.`;
  } catch (e) {
    document.getElementById('gamesContainer').innerHTML = `<div class="card">${alerte('error', 'Impossible de charger les jeux. Rechargez la page.')}</div>`;
  }
}

function renderGames(games) {
  const c = document.getElementById('gamesContainer');
  if (!games.length) {
    c.innerHTML = `<div class="card" style="text-align:center;padding:40px;"><span style="font-size:2.5rem;">📭</span><p style="color:var(--gray-text);margin-top:12px;">Aucun jeu. Créez-en un !</p></div>`;
    return;
  }
  c.innerHTML = `<div class="orga-grid">${games.map(renderGameCard).join('')}</div>`;
}

function renderGameCard(g) {
  const activeBadge = g.active
    ? '<span class="badge badge-active">🟢 En cours</span>'
    : '<span class="badge badge-expired">🔴 Terminé</span>';
  const w = g.winner;
  const winnerHtml = w
    ? `<div class="alert alert-success" style="margin-top:12px;margin-bottom:0;"><span class="alert-icon">🏆</span><div><strong>Gagnant :</strong> ${escHtml(w.prenom)} ${escHtml(w.nom)} — ${escHtml(w.ville)} — ${escHtml(w.telephone)} — ${escHtml(w.email)}
        ${g.tirages.length ? `<div class="tirages">Tirages : ${g.tirages.map((t, i) => `n°${i + 1} le ${escHtml(formatDate(t.date))} parmi ${t.eligibles} (${escHtml(t.gagnant)})`).join(' · ')}</div>` : ''}</div></div>`
    : '';
  const id = escHtml(g.id);
  return `
    <div class="game-card">
      <div class="game-card-top">
        <div class="game-name">${escHtml(g.name)}</div>
        ${activeBadge}
      </div>
      <div class="game-meta">
        <span>📅 Fin : ${formatTs(g.end_ts)}</span>
        <span>👥 ${g.count} participant${g.count !== 1 ? 's' : ''}</span>
        ${!g.active ? `<span>🗑️ Effacé le ${escHtml(g.purge.split('-').reverse().join('/'))}</span>` : ''}
      </div>
      ${g.description ? `<p style="font-size:.85rem;color:var(--gray-text);margin-bottom:12px;overflow-wrap:anywhere;">${escHtml(g.description)}</p>` : ''}
      <div style="background:var(--gray-soft);border-radius:8px;padding:8px 12px;margin-bottom:14px;font-size:.78rem;word-break:break-all;color:var(--blue-deep);">
        🔗 <strong>Lien QR :</strong> ${escHtml(getGameUrl(g.id))}
      </div>
      <div class="game-actions">
        <button class="btn btn-sm btn-primary" data-act="qr" data-id="${id}">📱 QR Code</button>
        <button class="btn btn-sm btn-outline" data-act="parts" data-id="${id}">👥 Participants</button>
        <button class="btn btn-sm btn-accent" data-act="draw" data-id="${id}">🎲 ${w ? 'Nouveau tirage' : 'Tirer au sort'}</button>
        <button class="btn btn-sm btn-outline" data-act="edit" data-id="${id}">✏️ Modifier</button>
        <button class="btn btn-sm btn-danger" data-act="delete" data-id="${id}">🗑️ Supprimer</button>
      </div>
      ${winnerHtml}
    </div>`;
}

// Un seul écouteur pour tous les boutons des cartes (pas de texte dans des onclick)
document.getElementById('gamesContainer').addEventListener('click', e => {
  const b = e.target.closest('button[data-act]');
  if (!b) return;
  const g = GAMES[b.dataset.id];
  if (!g) return;
  ({ qr: showQR, parts: viewParticipants, draw: drawWinner, edit: editGame, delete: deleteGame })[b.dataset.act](g);
});

// ── Créer un jeu ──────────────────────────────────────────────────────────────
document.getElementById('createForm').addEventListener('submit', async e => {
  e.preventDefault();
  const alertEl = document.getElementById('createAlert');
  const name    = document.getElementById('gameName').value.trim();
  const desc    = document.getElementById('gameDesc').value.trim();
  const end     = document.getElementById('gameEnd').value;
  if (!name || !end) { alertEl.innerHTML = alerte('error', 'Nom et date de fin obligatoires.'); return; }
  try {
    const d = await api('user_create_game', { name, description: desc, end_datetime: end.replace('T', ' ') + ':00' });
    if (d.success) {
      alertEl.innerHTML = alerte('success', 'Jeu créé !');
      document.getElementById('gameName').value = '';
      document.getElementById('gameDesc').value  = '';
      document.getElementById('gameEnd').value   = '';
      setTimeout(() => alertEl.innerHTML = '', 3000);
      await loadGames();
      if (GAMES[d.game_id]) showQR(GAMES[d.game_id]);
    } else {
      alertEl.innerHTML = alerte('error', d.error);
    }
  } catch { alertEl.innerHTML = alerte('error', 'Erreur réseau.'); }
});

// ── Participants ──────────────────────────────────────────────────────────────
async function viewParticipants(g) {
  const content = document.getElementById('participantsContent');
  content.innerHTML = `<p style="text-align:center;padding:24px;color:var(--gray-text);">Chargement…</p>`;
  openModal('participantsModal');
  try {
    const d = await api('user_participants', { game_id: g.id });
    if (!d.success) { content.innerHTML = `<p style="color:var(--error)">${escHtml(d.error)}</p>`; return; }
    partData = d.participants;
    partSort = { col: null, asc: true };
    partFiltre = '';
    currentGameId = g.id;
    renderParticipantsTable();
  } catch { content.innerHTML = `<p style="color:var(--error)">Erreur réseau.</p>`; }
}

function renderParticipantsTable() {
  const g = GAMES[currentGameId] || { name: '' };
  const content = document.getElementById('participantsContent');
  const f = partFiltre.toLowerCase();
  let parts = partData.filter(p => !f || [p.prenom, p.nom, p.ville, p.telephone, p.email].join(' ').toLowerCase().includes(f));
  // Doublon probable : même prénom + même nom
  const cle = p => (p.prenom + ' ' + p.nom).trim().toLowerCase();
  const compte = {};
  partData.forEach(p => { compte[cle(p)] = (compte[cle(p)] || 0) + 1; });
  if (partSort.col) {
    parts = [...parts].sort((a, b) => {
      const va = String(a[partSort.col] ?? '').toLowerCase(), vb = String(b[partSort.col] ?? '').toLowerCase();
      return partSort.asc ? va.localeCompare(vb, 'fr') : vb.localeCompare(va, 'fr');
    });
  }
  const cols = [
    {key:'prenom',label:'Prénom'},{key:'nom',label:'Nom'},{key:'ville',label:'Ville'},
    {key:'telephone',label:'Téléphone'},{key:'email',label:'E-mail'},
    {key:'created_at',label:'Date'},{key:'skipped',label:'Tirage'},
  ];
  const thHtml = cols.map(c => {
    const active = partSort.col === c.key;
    return `<th><button class="th-tri" data-tri="${c.key}" style="${active ? 'color:var(--blue-brand);' : ''}">${c.label}<span aria-hidden="true" style="opacity:.6;font-size:.7rem">${active ? (partSort.asc ? ' ▲' : ' ▼') : ' ↕'}</span></button></th>`;
  }).join('') + '<th></th>';
  const rowsHtml = parts.map(p => {
    const i = partData.indexOf(p);
    const dup = compte[cle(p)] > 1
      ? `<span title="Même prénom et même nom qu'un autre participant" style="margin-left:5px;font-size:.7rem;background:rgba(245,166,35,.2);color:#7a4d00;border-radius:4px;padding:1px 5px;white-space:nowrap;">⚠️ doublon ?</span>` : '';
    const skipped = !!p.skipped;
    return `<tr class="${p.winner ? 'winner-row' : ''}" style="${skipped ? 'opacity:.55;' : ''}">
      <td>${escHtml(p.prenom)}</td><td>${escHtml(p.nom)}${dup}</td>
      <td>${escHtml(p.ville)}</td><td style="white-space:nowrap">${escHtml(p.telephone)}</td>
      <td>${escHtml(p.email)}</td><td style="font-size:.78rem;white-space:nowrap;">${escHtml(formatDate(p.created_at))}</td>
      <td style="text-align:center;"><button class="btn-mini ${skipped ? 'exclu' : ''}" data-skip="${i}">${skipped ? '🚫 Exclu' : '✅ Inclus'}</button></td>
      <td><button class="btn-mini suppr" data-suppr="${i}" title="Supprimer ce participant (RGPD)">🗑️</button></td>
    </tr>`;
  }).join('');
  const total = `${partData.length} participant${partData.length !== 1 ? 's' : ''}`;
  content.innerHTML = `
    <h3 style="font-family:'Outfit',sans-serif;font-weight:700;margin-bottom:4px;overflow-wrap:anywhere;">👥 ${escHtml(g.name)}</h3>
    <p style="color:var(--gray-text);font-size:.85rem;margin-bottom:12px;">${total}</p>
    ${partData.length === 0
      ? '<p style="color:var(--gray-text);text-align:center;padding:20px;">Aucun participant.</p>'
      : `<div class="parts-outils">
          <input class="form-input" type="search" id="partFiltre" placeholder="Rechercher (nom, ville, téléphone…)" aria-label="Rechercher un participant" value="${escHtml(partFiltre)}">
          <button class="btn btn-outline btn-sm" id="partExport">⬇️ Exporter CSV</button>
        </div>
        <div class="participants-section"><table class="participants-table"><thead><tr>${thHtml}</tr></thead><tbody>${rowsHtml}</tbody></table></div>`}`;
  const fi = document.getElementById('partFiltre');
  if (fi) {
    fi.addEventListener('input', () => { partFiltre = fi.value; renderParticipantsTable(); const n = document.getElementById('partFiltre'); n.focus(); n.setSelectionRange(n.value.length, n.value.length); });
    document.getElementById('partExport').addEventListener('click', exporterCsv);
  }
}

document.getElementById('participantsContent').addEventListener('click', async e => {
  const tri = e.target.closest('[data-tri]');
  if (tri) {
    const col = tri.dataset.tri;
    if (partSort.col === col) partSort.asc = !partSort.asc; else { partSort.col = col; partSort.asc = true; }
    renderParticipantsTable();
    return;
  }
  const skip = e.target.closest('[data-skip]');
  if (skip) {
    const p = partData[+skip.dataset.skip];
    const d = await api('user_toggle_skip', { game_id: currentGameId, participant_id: p.participant_id });
    if (d.success) { p.skipped = d.skipped; renderParticipantsTable(); }
    return;
  }
  const suppr = e.target.closest('[data-suppr]');
  if (suppr) {
    const p = partData[+suppr.dataset.suppr];
    if (!confirm(`Supprimer définitivement ${p.prenom} ${p.nom} et ses coordonnées ?`)) return;
    const d = await api('user_delete_participant', { game_id: currentGameId, participant_id: p.participant_id });
    if (d.success) { partData.splice(partData.indexOf(p), 1); renderParticipantsTable(); loadGames(); }
    else alert('Erreur : ' + d.error);
  }
});

function exporterCsv() {
  const g = GAMES[currentGameId] || { name: 'jeu' };
  const cols = ['prenom', 'nom', 'ville', 'telephone', 'email', 'created_at', 'skipped', 'winner'];
  const cell = v => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
  const lignes = [['Prénom', 'Nom', 'Ville', 'Téléphone', 'E-mail', 'Date', 'Exclu', 'Gagnant'].map(cell).join(';')]
    .concat(partData.map(p => cols.map(c => c === 'skipped' || c === 'winner' ? (p[c] ? 'oui' : '') : p[c]).map(cell).join(';')));
  const blob = new Blob(['﻿' + lignes.join('\r\n')], { type: 'text/csv;charset=utf-8' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'participants-' + g.name.replace(/[^\p{L}\p{N}]+/gu, '-').slice(0, 40) + '.csv';
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

// ── Tirage ────────────────────────────────────────────────────────────────────
async function drawWinner(g) {
  const nouveau = !!g.winner;
  const msg = nouveau
    ? `Faire un NOUVEAU tirage pour « ${g.name} » ?\n\nÀ réserver au cas où le gagnant ne répond pas (article 5 du règlement). Le tirage précédent reste dans l'historique.`
    : `Lancer le tirage pour « ${g.name} » ?${g.active ? '\n\nAttention : le jeu n\'est pas encore terminé.' : ''}`;
  if (!confirm(msg)) return;
  const content = document.getElementById('drawContent');
  content.innerHTML = `<p style="text-align:center;padding:24px;">🎲 Tirage en cours…</p>`;
  openModal('drawModal');
  try {
    const d = await api('user_draw', { game_id: g.id, nouveau: nouveau ? '1' : '' });
    if (!d.success) { content.innerHTML = alerte('error', d.error); return; }
    const w = d.winner;
    content.innerHTML = `<div style="text-align:center;">
      <span class="winner-icon">🏆</span>
      <div style="font-family:'Outfit',sans-serif;font-size:.85rem;color:var(--gray-text);text-transform:uppercase;letter-spacing:.1em;margin-bottom:4px;">Gagnant (parmi ${d.eligibles})</div>
      <div class="winner-name" style="overflow-wrap:anywhere;">${escHtml(w.prenom)} ${escHtml(w.nom)}</div>
      <div class="winner-details">📍 ${escHtml(w.ville)}<br>📱 ${escHtml(w.telephone)}<br>✉️ ${escHtml(w.email)}</div>
      <div class="alert alert-success" style="text-align:left;"><span class="alert-icon">💡</span><div>Contactez ce gagnant pour lui remettre son lot !</div></div>
    </div>`;
    loadGames();
  } catch { content.innerHTML = alerte('error', 'Erreur réseau.'); }
}

// ── Modifier ──────────────────────────────────────────────────────────────────
function editGame(g) {
  editingGameId = g.id;
  document.getElementById('editAlert').innerHTML = '';
  document.getElementById('editName').value = g.name;
  document.getElementById('editDesc').value = g.description || '';
  document.getElementById('editEnd').value  = tsLocal(g.end_ts);
  openModal('editModal');
}

document.getElementById('editForm').addEventListener('submit', async e => {
  e.preventDefault();
  const alertEl = document.getElementById('editAlert');
  const name = document.getElementById('editName').value.trim();
  const desc = document.getElementById('editDesc').value.trim();
  const end  = document.getElementById('editEnd').value;
  const g = GAMES[editingGameId];
  const extra = { game_id: editingGameId, name, description: desc };
  if (end && end !== tsLocal(g.end_ts)) extra.end_datetime = end.replace('T', ' ') + ':00';
  try {
    const d = await api('user_update_game', extra);
    if (d.success) { closeModal('editModal'); loadGames(); }
    else alertEl.innerHTML = alerte('error', d.error);
  } catch { alertEl.innerHTML = alerte('error', 'Erreur réseau.'); }
});

// ── Supprimer ─────────────────────────────────────────────────────────────────
async function deleteGame(g) {
  if (!confirm(`Supprimer définitivement « ${g.name} » et tous ses participants ?`)) return;
  const d = await api('user_delete_game', { game_id: g.id });
  if (d.success) loadGames();
  else alert('Erreur : ' + d.error);
}

// ── QR Code ───────────────────────────────────────────────────────────────────
let currentQrUrl = '';

function getGameUrl(gameId) {
  return `${BASE_JEU}?game_id=${encodeURIComponent(gameId)}`;
}

function showQR(g) {
  currentQrUrl = getGameUrl(g.id);
  document.getElementById('qrModalTitle').textContent = `📱 ${g.name}`;
  document.getElementById('qrUrlDisplay').textContent = currentQrUrl;
  const container = document.getElementById('qrCodeContainer');
  container.innerHTML = '';
  new QRCode(container, { text: currentQrUrl, width: 220, height: 220, colorDark: '#0d3d5c', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.H });
  openModal('qrModal');
}

/** PNG de 1 024 px avec une marge blanche : net à l'impression. */
function downloadQR() {
  const tmp = document.createElement('div');
  new QRCode(tmp, { text: currentQrUrl, width: 1024, height: 1024, colorDark: '#0d3d5c', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.H });
  const src = tmp.querySelector('canvas');
  const c = document.createElement('canvas');
  c.width = c.height = 1024 + 2 * 64;
  const ctx = c.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, c.width, c.height);
  ctx.drawImage(src, 64, 64);
  const link = document.createElement('a');
  link.download = 'qrcode-scannez-gagnez.png';
  link.href = c.toDataURL('image/png');
  link.click();
}

function copyQrUrl(btn) {
  navigator.clipboard.writeText(currentQrUrl).then(() => {
    const orig = btn.textContent;
    btn.textContent = '✅ Copié !';
    setTimeout(() => btn.textContent = orig, 2000);
  });
}

// ── Utils ─────────────────────────────────────────────────────────────────────
let dernierFocus = null;
function openModal(id) {
  dernierFocus = document.activeElement;
  const m = document.getElementById(id);
  m.classList.add('open');
  const f = m.querySelector('input, button');
  if (f) f.focus();
}
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
  if (dernierFocus) dernierFocus.focus();
}
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) closeModal(el.id); });
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.open').forEach(m => closeModal(m.id));
});
function escHtml(str) { if (str === null || str === undefined) return ''; const d = document.createElement('div'); d.textContent = String(str); return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
const FMT = { dateStyle: 'short', timeStyle: 'short', timeZone: FUSEAU };
function formatTs(ts) { return ts ? new Date(ts * 1000).toLocaleString('fr-FR', FMT) : '—'; }
/** Date « AAAA-MM-JJ HH:MM:SS » écrite dans le fuseau du réglage. */
function formatDate(str) {
  if (!str) return '—';
  const [d, h] = str.split(' ');
  return d.split('-').reverse().join('/') + ' ' + (h || '').slice(0, 5);
}
/** Timestamp → valeur d'un champ datetime-local, dans le fuseau du réglage. */
function tsLocal(ts) {
  const p = Object.fromEntries(new Intl.DateTimeFormat('fr-FR', { timeZone: FUSEAU, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
    .formatToParts(new Date(ts * 1000)).map(x => [x.type, x.value]));
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
}

loadGames();
document.getElementById('gameEnd').min = tsLocal(Date.now() / 1000);

// Les données ne doivent jamais être lisibles depuis le web : on essaie de lire le fichier témoin.
if (URL_TEST_DONNEES) {
  fetch(URL_TEST_DONNEES, { cache: 'no-store', credentials: 'omit' }).then(async r => {
    if (r.ok && /^sg-[0-9a-f]{24}$/.test((await r.text()).trim())) {
      document.getElementById('alerteDonnees').hidden = false;
    }
  }).catch(() => {});
}
</script>
</body>
</html>
