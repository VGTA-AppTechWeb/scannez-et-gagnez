# 🎁 Scannez & Gagnez

**⬇️ [Télécharger la dernière version](https://github.com/VGTA-AppTechWeb/scannez-et-gagnez/releases/latest)** (fichier `.zip` prêt à installer)

Un jeu concours par QR code, à héberger vous-même. Vous créez le jeu, vous affichez le QR code sur votre stand, dans
votre boutique ou sur une affiche ; vos visiteurs le scannent, s'inscrivent en 30 secondes sur leur téléphone, et vous
tirez le gagnant au sort.

- **Simple** : PHP seul, sans base de données ni dépendance à installer. Les données sont dans des fichiers JSON.
- **Autonome** : aucun service tiers, aucun CDN, aucune mesure d'audience, aucun cookie côté participants.
- **Respectueux du RGPD** : règlement et mention d'information générés depuis vos réglages, une seule participation par
  personne, effacement automatique des données après la fin du jeu, suppression d'un participant à sa demande.

Logiciel libre sous licence **AGPL-3.0** (voir [LICENSE](LICENSE)).

## Sommaire

- [Captures](#captures)
- [Fonctionnalités](#fonctionnalités)
- [Prérequis](#prérequis)
- [Installation sur un hébergement PHP classique](#installation-sur-un-hébergement-php-classique)
- [Installation avec Docker](#installation-avec-docker)
- [Premier lancement](#premier-lancement)
- [Réglages](#réglages)
- [Mise à jour](#mise-à-jour)
- [Sauvegarde](#sauvegarde)
- [Sécurité](#sécurité)
- [Ce que vous devez adapter (RGPD et règlement)](#ce-que-vous-devez-adapter-rgpd-et-règlement)
- [FAQ](#faq)
- [Licence](#licence)

## Captures

Toutes les données visibles sont fictives.

| Page participant (mobile) | Règlement généré | Espace organisateur (mobile) |
| --- | --- | --- |
| ![Formulaire de participation sur téléphone](docs/captures/participant-mobile.jpg) | ![Règlement du jeu](docs/captures/reglement-mobile.jpg) | ![Espace organisateur sur téléphone](docs/captures/admin-mobile.jpg) |

| Espace organisateur | QR code à imprimer |
| --- | --- |
| ![Liste des jeux](docs/captures/admin-ordinateur.jpg) | ![QR code du jeu](docs/captures/qr-code.jpg) |

| Participants (recherche, exclusion, export CSV) | Tirage au sort |
| --- | --- |
| ![Liste des participants](docs/captures/participants.jpg) | ![Gagnant tiré au sort](docs/captures/tirage.jpg) |

## Fonctionnalités

**Pour les participants** : formulaire sur téléphone (nom, prénom, ville, téléphone, e-mail), compte à rebours jusqu'à
la fin du jeu, règlement consultable, message « déjà inscrit » au retour. Une participation par téléphone et par
e-mail (les variantes comme `Prenom.Nom+jeu@gmail.com` sont reconnues), champ piège contre les robots.

**Pour l'organisateur** (`admin.php`, protégé par mot de passe) :

- créer, modifier et supprimer des jeux (nom, lot, date de fin) ;
- QR code de chaque jeu, à télécharger en PNG haute définition (1 152 px) pour l'impression ;
- liste des participants avec recherche, tri, repérage des doublons probables et export CSV (Excel) ;
- exclure un participant du tirage, ou le supprimer avec ses coordonnées (droit à l'effacement) ;
- tirage au sort équitable (`random_int`), nouveau tirage si le gagnant ne répond pas, historique des tirages ;
- effacement automatique de chaque jeu, de son gagnant et de ses participants N jours après la fin (100 par défaut).

`?game_id=demo` affiche un jeu d'essai : rien de ce qui y est saisi n'est enregistré.

## Prérequis

- **PHP 8.1 ou plus récent** (aucune extension particulière : `json` et `session`, présentes partout).
- Un serveur web : Apache (fichiers `.htaccess` fournis), nginx, Caddy… ou Docker.
- **HTTPS**, fortement conseillé : les participants saisissent leurs coordonnées. La plupart des hébergeurs le
  proposent gratuitement (Let's Encrypt).

## Installation sur un hébergement PHP classique

Pour un hébergement mutualisé (OVH, o2switch, Infomaniak, Hostinger…) ou tout serveur Apache / nginx avec PHP.

1. **Téléchargez** la [dernière version](https://github.com/VGTA-AppTechWeb/scannez-et-gagnez/releases/latest) (fichier `.zip`) et décompressez-la.
2. **Copiez `config.exemple.php` en `config.php`** et ouvrez-le dans un éditeur de texte. Remplissez au minimum
   `organisateur` et `contact_rgpd` (voir [Réglages](#réglages)).
3. **Envoyez le dossier** chez votre hébergeur (FTP / SFTP, par exemple avec FileZilla).
4. **Choisissez ce qui est servi par le web**, au mieux dans cet ordre :
   - **Recommandé** : réglez la racine du site (ou du sous-domaine, par exemple `jeux.mon-site.fr`) sur le dossier
     **`public/`**. Le reste (réglages, données, code) n'est alors jamais accessible depuis le web. Chez la plupart des
     hébergeurs, c'est le réglage « dossier racine » du domaine ou du sous-domaine.
   - **Sinon** : envoyez tout le dossier dans votre site, par exemple dans `jeux/`, et utilisez l'adresse
     `https://mon-site.fr/jeux/public/`. Avec Apache, les fichiers `.htaccess` fournis refusent tout le reste
     (`config.php`, `donnees/`, `inc/`, `outils/`). Avec nginx, ajoutez la règle de la partie [Sécurité](#sécurité).
5. **Vérifiez que PHP peut écrire dans `donnees/`** (droits 750 ou 755 sur le dossier ; la plupart des hébergeurs le
   permettent sans rien faire).
6. Passez au [premier lancement](#premier-lancement).

## Installation avec Docker

Une image `php:8.3-apache` qui ne sert que le dossier `public/`.

Téléchargez ou clonez ce dépôt (bouton « Code »), puis dans son dossier :

```bash
cp config.exemple.php config.php      # puis complétez organisateur et contact_rgpd
docker compose up -d --build
```

L'outil répond sur `http://localhost:8080/` (port à changer dans `docker-compose.yml`). Les données sont dans
`./donnees/` sur la machine hôte, les réglages dans `./config.php`.

**HTTPS** : placez un proxy devant le conteneur (Caddy, Traefik, nginx Proxy Manager…). Dans ce cas, déclarez l'adresse
du proxy dans `proxys_de_confiance` (par exemple `['172.16.0.0/12']` pour un réseau Docker) pour que l'outil voie
l'adresse réelle des visiteurs et le HTTPS, et réglez `url_publique`. Exemple avec Caddy :

```
jeux.mon-site.fr {
	reverse_proxy 127.0.0.1:8080
}
```

Après une modification de `config.php` : `docker compose restart`.

## Premier lancement

1. Ouvrez `https://votre-adresse/admin.php`. Tant qu'aucun mot de passe n'est réglé, **l'espace organisateur reste
   fermé** et la page explique quoi faire.
2. Créez votre mot de passe (10 caractères minimum) :
   - avec un accès en ligne de commande : `php outils/mot-de-passe.php`
     (avec Docker : `docker compose exec scannez php outils/mot-de-passe.php`) ;
   - sans ligne de commande (hébergement mutualisé) : remplissez le formulaire de la page fermée.

   Dans les deux cas, vous obtenez une ligne `'mot_de_passe_hash' => '$2y$…',` à coller dans `config.php` à la place
   de la ligne existante. Seule l'empreinte du mot de passe est stockée, jamais le mot de passe lui-même.
3. Rechargez `admin.php` et connectez-vous.
4. Créez un jeu, téléchargez son QR code (bouton « PNG (impression) ») et testez-le avec votre téléphone.
5. Vérifiez qu'aucune alerte rouge n'apparaît en haut de l'espace organisateur (réglages incomplets, données lisibles
   depuis le web, connexion non chiffrée).

## Réglages

Tout est dans `config.php` (modèle commenté : [`config.exemple.php`](config.exemple.php)).

| Réglage | Rôle | Défaut |
| --- | --- | --- |
| `organisateur` | Nom affiché comme organisateur et responsable du traitement (**obligatoire**) | vide |
| `organisateur_adresse` | Adresse affichée dans le règlement (conseillé) | vide |
| `contact_rgpd` | Adresse où les participants exercent leurs droits (**obligatoire**) | vide |
| `conditions_participation` | Qui peut participer (article 2 du règlement) | majeurs résidant en France, hors équipe |
| `delai_reponse_gagnant_jours` | Délai avant un nouveau tirage si le gagnant ne répond pas | 15 |
| `conservation_jours` | Effacement des données N jours après la fin du jeu | 100 |
| `max_participants` | Participants maximum par jeu (0 = illimité) | 0 |
| `mot_de_passe_hash` | Empreinte du mot de passe (vide = espace organisateur fermé) | vide |
| `url_publique` | Adresse du dossier `public/` utilisée dans les QR codes | devinée |
| `proxys_de_confiance` | Adresses (ou plages CIDR) des proxys autorisés à transmettre `X-Forwarded-For` / `-Proto` | aucun |
| `dossier_donnees` | Dossier des jeux et participants | `donnees/` |
| `fuseau_horaire` | Fuseau des dates de fin et des tirages | `Europe/Paris` |

Le règlement et la mention RGPD affichés aux participants se mettent à jour tout seuls à partir de ces réglages.

### Tâches régulières

L'effacement des anciens jeux se fait **sans cron** : l'outil le lance lui-même, au plus une fois par heure, lors des
visites. Si vous préférez un cron (par exemple pour un jeu peu visité) :

```
15 3 * * *  php /chemin/vers/scannez-et-gagnez/outils/maintenance.php
```

## Mise à jour

1. Faites une [sauvegarde](#sauvegarde).
2. Remplacez tous les fichiers par ceux de la nouvelle version **sauf `config.php` et le dossier `donnees/`**.
   Avec Git : `git pull`. Avec Docker : `git pull` puis `docker compose up -d --build`.
3. Comparez `config.exemple.php` avec votre `config.php` : ajoutez les nouveaux réglages s'il y en a (sinon les valeurs
   par défaut s'appliquent).
4. Ouvrez l'espace organisateur et vérifiez qu'aucune alerte n'apparaît.

La version installée est affichée en bas de l'espace organisateur.

## Sauvegarde

Deux choses suffisent : **`config.php`** et le dossier **`donnees/`** (ou celui de `dossier_donnees`). Copiez-les
régulièrement, par exemple par FTP ou avec `tar czf sauvegarde.tar.gz config.php donnees/`. Pour restaurer, remettez-les
en place.

Les sauvegardes contiennent des données personnelles : rangez-les en lieu sûr et supprimez-les quand elles ne servent
plus (elles échappent à l'effacement automatique).

## Sécurité

- **Le dossier des données ne doit jamais être lisible depuis le web** : il contient les coordonnées des participants.
  Le plus sûr est de servir uniquement `public/`. L'espace organisateur vérifie depuis votre navigateur que le fichier
  témoin `donnees/verif-web.txt` est inaccessible et affiche une alerte rouge sinon.
- Apache : les `.htaccess` fournis (`Require all denied`) protègent `config.php`, `donnees/`, `inc/` et `outils/`.
  L'hébergeur doit autoriser les `.htaccess` (`AllowOverride All`), ce qui est presque toujours le cas.
- nginx : si tout le dossier est sous la racine du site, ajoutez par exemple :

  ```nginx
  # Seul public/ est servi
  location ~ ^/jeux/(?!public/) { return 404; }
  location ~ /\.  { return 404; }
  ```
  (remplacez `/jeux/` par le chemin de l'outil). Le mieux reste `root /chemin/vers/scannez-et-gagnez/public;`.
- **Mot de passe** : seule son empreinte (bcrypt) est dans `config.php`. Après 10 erreurs en 15 minutes depuis la même
  adresse, les essais sont refusés pendant 15 minutes. Changer le mot de passe dans `config.php` déconnecte les sessions
  ouvertes.
- **Session** : cookie `HttpOnly`, `SameSite=Strict`, `Secure` en HTTPS, renouvelé à la connexion, expiré après 4 h
  d'inactivité. Toutes les actions de l'espace organisateur exigent un jeton anti-CSRF.
- **Aucun en-tête n'est cru par défaut** : `X-Forwarded-For` et `X-Forwarded-Proto` ne sont lus que si la requête vient
  d'une adresse de `proxys_de_confiance`.
- **HTTPS** : activez-le chez votre hébergeur ou avec un proxy. Une alerte s'affiche dans l'espace organisateur tant que
  la connexion n'est pas chiffrée (sauf en local).
- Pour signaler une faille, ouvrez une « issue » sans détails sensibles en demandant un contact privé, ou utilisez le
  signalement privé de GitHub (« Security » → « Report a vulnerability »).

## Ce que vous devez adapter (RGPD et règlement)

En hébergeant cet outil, **vous êtes l'organisateur du jeu et le responsable du traitement des données**. Les textes
fournis sont une base solide mais ne constituent pas un avis juridique : relisez-les et faites-les vérifier si
l'enjeu le justifie (lot de valeur, grand nombre de participants).

### RGPD

- **Identité et contact** : `organisateur`, `organisateur_adresse` et `contact_rgpd` apparaissent dans le règlement et
  la mention d'information. Le contact doit être une adresse que vous lisez réellement.
- **Informations obligatoires** (article 13 du RGPD) : le règlement indique déjà la finalité (organiser le jeu et
  contacter le gagnant), la base légale (la participation), la durée de conservation, les droits (accès, rectification,
  effacement, opposition) et la possibilité de saisir la CNIL. Vérifiez qu'ils correspondent à votre usage.
- **Durée de conservation** : 100 jours après la fin du jeu par défaut (`conservation_jours`). Choisissez une durée
  justifiée (le temps de remettre le lot et de traiter les réclamations). La mention se met à jour toute seule.
- **Minimisation** : le formulaire demande nom, prénom, ville, téléphone et e-mail. Si vous n'avez pas besoin de la
  ville ou du téléphone, retirez-les du formulaire (`public/index.php` et `public/api.php`) et du règlement.
- **Pas de prospection** : les coordonnées ne servent qu'au jeu. Pour envoyer une lettre d'information, il faut un
  consentement séparé (case à cocher non pré-cochée, distincte de la participation), à ajouter vous-même.
- **Sécurité** : HTTPS, dossier des données inaccessible depuis le web, mot de passe solide. L'export CSV contient des
  données personnelles : supprimez-le de votre ordinateur après usage.
- **Registre des traitements** : si vous êtes une entreprise ou une association, inscrivez-y ce jeu concours.
- **Mesure d'audience** : l'outil n'en utilise aucune et ne dépose aucun cookie chez les participants. Si vous en
  ajoutez une, mentionnez-la dans le règlement (et un bandeau de consentement si elle pose des cookies).

### Règlement du jeu

- **Organisateur, lot et date de fin** viennent de vos réglages et de chaque jeu.
- **Conditions de participation** (`conditions_participation`) : âge minimum (ou autorisation parentale pour les
  mineurs), zone géographique, exclusion de votre personnel et de sa famille si besoin.
- **Valeur du lot** : précisez-la dans la description du lot si elle est importante.
- **Remise du lot** : le règlement prévoit un contact par téléphone ou e-mail, une pièce d'identité possible et un
  nouveau tirage sans réponse sous `delai_reponse_gagnant_jours` jours.
- **Gratuité** : le jeu doit rester **gratuit et sans obligation d'achat** ; sinon il devient une loterie, interdite en
  France sauf exceptions.
- **Accès au règlement** : il est consultable gratuitement pendant tout le jeu (lien sous le formulaire). Le dépôt chez
  un commissaire de justice n'est plus obligatoire, mais reste conseillé pour les lots de valeur.
- **Une participation par personne** : contrôlée par numéro de téléphone et adresse e-mail, comme l'indique l'article 2.
- Pour modifier les textes eux-mêmes : `public/index.php` (fenêtre « Règlement du jeu »).

## FAQ

**Les QR codes pointent vers une mauvaise adresse (http au lieu de https, nom interne…).**
Réglez `url_publique` dans `config.php` avec l'adresse publique du dossier `public/`, par exemple
`'https://jeux.mon-site.fr/'`. Derrière un proxy, déclarez aussi `proxys_de_confiance`.

**J'ai oublié mon mot de passe.**
Videz `mot_de_passe_hash` dans `config.php` (`''`) : l'espace se ferme et vous pouvez en créer un nouveau.

**« Trop d'essais » alors que je tape le bon mot de passe.**
10 erreurs en 15 minutes bloquent l'adresse : attendez 15 minutes. Derrière un proxy non déclaré, tous les visiteurs
partagent l'adresse du proxy : déclarez-le dans `proxys_de_confiance`.

**Je modifie `config.php` mais rien ne change.**
Certains hébergements gardent les fichiers PHP en cache quelques secondes ou minutes (OPcache) : patientez ou
redémarrez PHP. Avec Docker : `docker compose restart`.

**Combien de participants l'outil supporte-t-il ?**
Les données sont des fichiers JSON écrits sous verrou : quelques milliers de participants par jeu ne posent aucun
problème. Pour des dizaines de milliers, une base de données serait plus adaptée.

**Plusieurs organisateurs peuvent-ils partager une installation ?**
Non : une installation correspond à un organisateur (un mot de passe, un nom dans le règlement). Installez l'outil une
fois par organisateur.

**Puis-je changer les couleurs ou ajouter mon logo ?**
Oui : `public/style.css` pour les couleurs, `public/assets/icone-*.png` pour l'icône. Si vous proposez votre version
modifiée en ligne, la licence AGPL vous demande d'en publier le code source.

**Où sont les erreurs ?**
Dans le journal d'erreurs PHP de votre hébergeur (`docker compose logs` avec Docker). Elles ne sont jamais affichées
dans les pages.

## Licence

Scannez & Gagnez est un logiciel libre publié sous la licence **GNU Affero General Public License v3.0** : vous pouvez
l'utiliser, le modifier et le redistribuer ; si vous proposez une version modifiée à d'autres personnes, y compris en
ligne, vous devez publier son code source sous la même licence. Texte complet : [LICENSE](LICENSE).

Bibliothèques et polices incluses (qrcodejs, Outfit, DM Sans) : voir [NOTICE](NOTICE) et le dossier `licences/`.

## Soutenir le projet

Cet outil vous est utile ? Vous pouvez soutenir son développement sur [Ko-fi](https://ko-fi.com/vgta1).

---

<sub>Projet publié par [AppTech](https://apptech.fr).</sub>
