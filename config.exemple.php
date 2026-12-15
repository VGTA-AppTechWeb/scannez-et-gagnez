<?php
/**
 * Réglages de Scannez & Gagnez.
 * Copiez ce fichier en « config.php » (au même endroit) puis complétez-le. config.php n'est jamais publié (.gitignore).
 */
return [
    // ── Organisateur : affiché dans le règlement et la mention RGPD (obligatoire) ──
    'organisateur'         => '',            // ex. 'Boulangerie Martin' ou 'Association Les Amis du Marché'
    'organisateur_adresse' => '',            // ex. '1 place du Marché, 69000 Lyon' (conseillé)
    'contact_rgpd'         => '',            // ex. 'jeux@exemple.fr' : où les participants exercent leurs droits

    // Conditions de participation (article 2 du règlement)
    'conditions_participation' => 'Jeu ouvert à toute personne majeure résidant en France, à l\'exclusion des membres de l\'équipe de l\'organisateur.',

    // Délai de réponse du gagnant avant un nouveau tirage (article 5), en jours
    'delai_reponse_gagnant_jours' => 15,

    // RGPD : jeu, gagnant et participants effacés automatiquement N jours après la fin du jeu
    'conservation_jours' => 100,

    // Participants maximum par jeu (0 = illimité)
    'max_participants' => 0,

    // ── Accès ──
    // Hash du mot de passe de l'espace organisateur (admin.php). Vide = espace fermé.
    // Pour le créer : « php outils/mot-de-passe.php », ou ouvrez admin.php et suivez les indications.
    'mot_de_passe_hash' => '',

    // Adresse publique du dossier « public/ », utilisée dans les QR codes. Vide = devinée depuis la page.
    // Réglez-la si l'outil est derrière un proxy ou si les QR codes pointent vers une mauvaise adresse.
    'url_publique' => '',                    // ex. 'https://jeux.exemple.fr/'

    // Proxys de confiance (Docker, Traefik, nginx…) : seule une requête venant de ces adresses peut indiquer l'adresse
    // réelle du visiteur (X-Forwarded-For) et HTTPS (X-Forwarded-Proto). Vide = aucun en-tête n'est cru.
    'proxys_de_confiance' => [],             // ex. ['127.0.0.1', '172.16.0.0/12']

    // ── Données ──
    // Dossier des jeux et des participants. Par défaut « donnees/ » à côté de « public/ », donc hors de la racine web
    // si celle-ci pointe sur « public/ ». Le dossier doit être accessible en écriture par PHP.
    'dossier_donnees' => __DIR__ . '/donnees',

    'fuseau_horaire' => 'Europe/Paris',
];
