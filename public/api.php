<?php
/**
 * API de Scannez & Gagnez (JSON).
 *   - game_info, check_participant, participate : page participant, publiques
 *   - user_* : organisateur connecté (session + en-tête X-CSRF), voir inc/auth.php
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
require_once __DIR__ . '/../inc/auth.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
if (!is_string($action)) $action = '';
if (str_starts_with($action, 'user_')) admin_exiger_api();
taches_periodiques();   // purge RGPD, au plus une fois par heure

/** Jeu d'essai (game_id=demo) : rien n'est enregistré. */
function jeuDemo(): array {
    $fin = strtotime(date('Y-m-d 23:59:59', strtotime('+1 year')));
    return [
        'id' => 'demo', 'name' => 'Jeu d\'essai',
        'description' => "Essayez le parcours d'un participant. Rien n'est enregistré.",
        'end_datetime' => date('Y-m-d H:i:s', $fin), 'end_ts' => $fin, 'active' => true, 'demo' => true,
    ];
}

switch ($action) {

    // ── Public : infos d'un jeu ───────────────────────────────────────────────
    case 'game_info':
        $gameId = champGameId();
        if ($gameId === '') fail('Paramètres manquants.');
        if ($gameId === 'demo') ok(['game' => jeuDemo()]);
        $games = readGames();
        if (!isset($games[$gameId])) fail('Jeu introuvable.', 404);
        ok(['game' => jeuPublic($gameId, $games[$gameId])]);

    // ── Public : déjà participé ? ─────────────────────────────────────────────
    case 'check_participant':
        $gameId        = champGameId();
        $participantId = champParticipantId();
        if ($gameId === '' || $participantId === '') fail('Paramètres manquants.');
        if ($gameId === 'demo') ok(['already_played' => false]);
        if (!isset(readGames()[$gameId])) fail('Jeu introuvable.', 404);
        ok(['already_played' => isset(readParticipants($gameId)[$participantId])]);

    // ── Public : participer ───────────────────────────────────────────────────
    case 'participate':
        $gameId        = champGameId();
        $participantId = champParticipantId();
        $nom           = champ('nom');
        $prenom        = champ('prenom');
        $ville         = champ('ville');
        $telephone     = champ('telephone', 30);
        $email         = champ('email', 120);

        if ($gameId === '' || $participantId === '') fail('Paramètres manquants.');
        if ($nom === '' || $prenom === '' || $ville === '' || $telephone === '' || $email === '') fail('Tous les champs sont obligatoires.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Adresse e-mail invalide.');
        if (!telValide(telNorm($telephone))) fail('Numéro de téléphone invalide.');
        // Champ piège invisible : rempli = robot. On répond comme si c'était bon, sans rien garder.
        if (champ('site_web', 200) !== '') ok(['message' => 'Participation enregistrée !']);
        if ($gameId === 'demo') ok(['message' => 'Participation enregistrée ! (essai : rien n\'a été conservé)']);

        $games = readGames();
        if (!isset($games[$gameId])) fail('Jeu introuvable.', 404);
        if (!isGameActive($games[$gameId])) fail('Ce jeu est terminé.');
        $max = cfg('max_participants');

        $erreur = modifierJson(partsFile($gameId), function (array &$participants) use ($max, $participantId, $nom, $prenom, $ville, $telephone, $email) {
            if (isset($participants[$participantId])) return 'Vous avez déjà participé à ce jeu.';
            if ($max > 0 && count($participants) >= $max) return 'Nombre maximum de participants atteint pour ce jeu.';
            $e = emailNorm($email);
            $t = telNorm($telephone);
            foreach ($participants as $p) {
                if (emailNorm($p['email'] ?? '') === $e) return 'E-mail déjà utilisé.';
                if (telNorm($p['telephone'] ?? '') === $t) return 'Téléphone déjà utilisé.';
            }
            $participants[$participantId] = [
                'participant_id' => $participantId,
                'nom'        => $nom,
                'prenom'     => $prenom,
                'ville'      => $ville,
                'telephone'  => $telephone,
                'email'      => $email,
                'created_at' => date('Y-m-d H:i:s'),
                'winner'     => false,
            ];
            return null;
        });
        if ($erreur) fail($erreur);
        ok(['message' => 'Participation enregistrée !']);

    // ── Organisateur : liste des jeux ─────────────────────────────────────────
    case 'user_list_games':
        $result = [];
        foreach (readGames() as $id => $g) {
            $result[] = jeuPublic($id, $g) + [
                'count'   => count(readParticipants($id)),
                'winner'  => $g['winner'] ?? null,
                'tirages' => $g['tirages'] ?? [],
                'purge'   => date('Y-m-d', strtotime($g['end_datetime']) + cfg('conservation_jours') * 86400),
                'lien'    => lienJeu($id),
            ];
        }
        usort($result, fn($a, $b) => [$b['active'], $b['end_ts']] <=> [$a['active'], $a['end_ts']]);
        ok(['games' => $result, 'conservation_jours' => cfg('conservation_jours')]);

    // ── Organisateur : créer un jeu ───────────────────────────────────────────
    case 'user_create_game':
        if (sg_config_manquante()) fail('Complétez d\'abord config.php : ' . implode(', ', sg_config_manquante()) . '.');
        $name        = champ('name', 150);
        $description = champ('description', 500);
        $endDatetime = champ('end_datetime', 30);
        if ($name === '' || $endDatetime === '') fail('Nom et date de fin obligatoires.');
        $endDatetime = dateFin($endDatetime);
        $gameId = 'game_' . bin2hex(random_bytes(8));
        modifierJson(gamesFile(), function (array &$games) use ($gameId, $name, $description, $endDatetime) {
            $games[$gameId] = [
                'name'         => $name,
                'description'  => $description,
                'end_datetime' => $endDatetime,
                'created_at'   => date('Y-m-d H:i:s'),
                'winner'       => null,
            ];
        });
        ok(['game_id' => $gameId]);

    // ── Organisateur : modifier un jeu ────────────────────────────────────────
    case 'user_update_game':
        $gameId = champGameId();
        if ($gameId === '') fail('ID du jeu manquant.');
        $n = champ('name', 150);
        $d = champ('description', 500);
        $e = champ('end_datetime', 30);
        if ($e !== '') $e = dateFin($e);
        $trouve = modifierJson(gamesFile(), function (array &$games) use ($gameId, $n, $d, $e) {
            if (!isset($games[$gameId])) return false;
            if ($n !== '') $games[$gameId]['name'] = $n;
            $games[$gameId]['description'] = $d;   // vide = description effacée
            if ($e !== '') $games[$gameId]['end_datetime'] = $e;
            return true;
        });
        if (!$trouve) fail('Jeu introuvable.', 404);
        ok(['message' => 'Jeu mis à jour.']);

    // ── Organisateur : supprimer un jeu ───────────────────────────────────────
    case 'user_delete_game':
        $gameId = champGameId();
        if ($gameId === '') fail('ID manquant.');
        $trouve = modifierJson(gamesFile(), function (array &$games) use ($gameId) {
            if (!isset($games[$gameId])) return false;
            unset($games[$gameId]);
            return true;
        });
        if (!$trouve) fail('Jeu introuvable.', 404);
        supprimerFichier(partsFile($gameId));
        ok(['message' => 'Jeu supprimé.']);

    // ── Organisateur : participants d'un jeu ──────────────────────────────────
    case 'user_participants':
        $gameId = champGameId();
        if ($gameId === '') fail('ID manquant.');
        if (!isset(readGames()[$gameId])) fail('Jeu introuvable.', 404);
        $parts = readParticipants($gameId);
        ok(['participants' => array_values($parts), 'count' => count($parts)]);

    // ── Organisateur : supprimer un participant (droit à l'effacement) ────────
    case 'user_delete_participant':
        $gameId        = champGameId();
        $participantId = champParticipantId();
        if ($gameId === '' || $participantId === '') fail('Paramètres manquants.');
        if (!isset(readGames()[$gameId])) fail('Jeu introuvable.', 404);
        $trouve = modifierJson(partsFile($gameId), function (array &$parts) use ($participantId) {
            if (!isset($parts[$participantId])) return false;
            unset($parts[$participantId]);
            return true;
        });
        if (!$trouve) fail('Participant introuvable.', 404);
        // Ses coordonnées disparaissent aussi du gagnant et de l'historique des tirages
        modifierJson(gamesFile(), function (array &$games) use ($gameId, $participantId) {
            if (!isset($games[$gameId])) return;
            if (($games[$gameId]['winner']['participant_id'] ?? '') === $participantId) $games[$gameId]['winner'] = null;
            foreach ($games[$gameId]['tirages'] ?? [] as $i => $t) {
                if (($t['participant_id'] ?? '') === $participantId) $games[$gameId]['tirages'][$i]['gagnant'] = '(supprimé à sa demande)';
            }
        });
        ok(['message' => 'Participant supprimé.']);

    // ── Organisateur : tirage au sort (relance seulement si « nouveau=1 ») ────
    case 'user_draw':
        $gameId  = champGameId();
        $nouveau = champ('nouveau', 1) === '1';
        if ($gameId === '') fail('ID manquant.');
        $games = readGames();
        if (!isset($games[$gameId])) fail('Jeu introuvable.', 404);
        if (!empty($games[$gameId]['winner']) && !$nouveau) fail('Un gagnant a déjà été tiré.');
        $res = modifierJson(partsFile($gameId), function (array &$parts) {
            $eligible = array_values(array_filter($parts, fn($p) => empty($p['skipped'])));
            if (!$eligible) return null;
            $winner = $eligible[random_int(0, count($eligible) - 1)];
            foreach ($parts as $pid => &$p) $p['winner'] = ((string)$pid === $winner['participant_id']);
            unset($p);
            return ['winner' => $winner, 'eligibles' => count($eligible)];
        });
        if (!$res) fail('Aucun participant éligible.');
        $w = $res['winner'];
        modifierJson(gamesFile(), function (array &$games) use ($gameId, $w, $res) {
            if (!isset($games[$gameId])) return;
            $games[$gameId]['winner'] = $w;
            $games[$gameId]['tirages'][] = [
                'date'           => date('Y-m-d H:i:s'),
                'eligibles'      => $res['eligibles'],
                'participant_id' => $w['participant_id'],
                'gagnant'        => $w['prenom'] . ' ' . $w['nom'],
            ];
        });
        ok(['winner' => $w, 'eligibles' => $res['eligibles']]);

    // ── Organisateur : exclure / réintégrer un participant ────────────────────
    case 'user_toggle_skip':
        $gameId        = champGameId();
        $participantId = champParticipantId();
        if ($gameId === '' || $participantId === '') fail('Paramètres manquants.');
        if (!isset(readGames()[$gameId])) fail('Jeu introuvable.', 404);
        $skipped = modifierJson(partsFile($gameId), function (array &$parts) use ($participantId) {
            if (!isset($parts[$participantId])) return null;
            $parts[$participantId]['skipped'] = !($parts[$participantId]['skipped'] ?? false);
            return $parts[$participantId]['skipped'];
        });
        if ($skipped === null) fail('Participant introuvable.', 404);
        ok(['skipped' => $skipped]);

    default:
        fail('Action inconnue.', 404);
}
