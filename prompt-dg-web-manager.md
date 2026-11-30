# Projet : DG-Web Manager — dashboard de supervision et de maintenance multi-sites
 
Tu vas développer pour moi un dashboard qui me permet de surveiller et de faire la maintenance de tous les sites de mes clients depuis une seule interface. Je suis développeur web freelance (DG-Web, La Réunion). Réponds et commente en français.
 
**Méthode de travail :** commence par me proposer un plan (arborescence, schéma de base de données, étapes). Attends ma validation, puis avance étape par étape en me faisant un point à la fin de chacune. Ne passe pas à l'étape suivante sans que l'étape en cours fonctionne.
 
---
 
## 1. Contraintes techniques (non négociables)
 
- **PHP 8.2+ vanilla**, sans framework et sans Composer. Toutes les dépendances sont écrites à la main ou incluses dans le dépôt.
- **MySQL / MariaDB** via PDO, avec des requêtes préparées partout.
- **JavaScript vanilla** et **CSS maison**, sans build, sans npm, sans librairie front.
- **Déployable en FTP** sur un hébergement mutualisé **O2switch** (cPanel). Pas de SSH obligatoire, pas de processus qui tourne en permanence. Les tâches de fond passent par le **cron cPanel**.
- Hébergé sur un **sous-domaine dédié** de dg-web.re (par exemple `manager.dg-web.re`).
- **Séparation stricte** : seul `public/` est exposé au web (racine du sous-domaine). La config, les clés, les sauvegardes et les logs sont **en dehors** du dossier public.
- Code lisible, commenté en français, organisé en petits fichiers. Je dois pouvoir tout maintenir seul.
## 2. Architecture
 
Deux briques :
 
1. **Le dashboard** (cette appli), qui stocke la liste des sites, lance les contrôles, affiche l'état et envoie les alertes.
2. **L'agent** : **un seul fichier PHP autonome** (`dgagent.php`) que je dépose en FTP à la racine publique de chaque site client. Il doit fonctionner sur du PHP vanilla, du Laravel (dans `public/`) et du WordPress, et tourner à partir de PHP 7.4, car certains clients sont encore dessus.
### Communication dashboard → agent
- HTTPS uniquement, requêtes POST en JSON.
- Chaque site a sa **clé secrète unique** (générée par le dashboard, 32 octets aléatoires).
- Signature **HMAC-SHA256** sur `timestamp + nonce + action + corps`. L'agent refuse si la signature est invalide, si le timestamp a plus de 5 minutes d'écart ou si le nonce a déjà servi (anti-rejeu, nonces stockés dans un petit fichier temporaire).
- L'agent n'exécute qu'une **liste fermée d'actions**. Jamais de commande libre, jamais d'`eval`, jamais de chemin fourni par le dashboard sans validation.
- En cas d'échec d'authentification, l'agent répond un 404 neutre, sans détail.
- La clé secrète est écrite directement dans le fichier agent, en haut, dans une constante. Le dashboard me génère le fichier prêt à télécharger depuis la fiche du site.
### Actions de l'agent (V1)
- `status` : version de PHP, version du CMS si détectable, espace disque libre, taille de la base, extensions PHP clés, `memory_limit`, `max_execution_time`.
- `errors` : les N dernières lignes du log d'erreurs PHP, si accessible.
- `backup_db` : dump SQL de la base du site. Utiliser `mysqldump` si `exec` est disponible, sinon un **dump en PHP pur** par lots. Le fichier est compressé en gzip et renvoyé en streaming. Les identifiants de la base sont lus dans une config locale à l'agent (constantes en haut du fichier) ou, si possible, détectés automatiquement (`wp-config.php`, `.env` Laravel).
- `backup_files` : archive zip des fichiers du site (avec une liste d'exclusions configurable : cache, vendor, node_modules, sauvegardes existantes), renvoyée en streaming. Prévoir le découpage si l'archive est trop grosse pour le mutualisé.
- `integrity` : hash SHA-256 de tous les fichiers PHP, JS et `.htaccess`. Le dashboard compare avec le relevé précédent et signale les fichiers ajoutés, modifiés ou supprimés.
- `maintenance_on` / `maintenance_off` : active ou désactive une page de maintenance propre (code 503 + `Retry-After`), en laissant passer mon IP.
- `cache_clear` : vide les dossiers de cache connus (Laravel, WordPress, dossier `cache/` générique).
## 3. Fonctionnalités du dashboard (V1)
 
### Authentification et sécurité
- Un seul compte administrateur au départ, avec une table `users` prévue pour en ajouter d'autres plus tard.
- Mot de passe hashé avec `password_hash` (Argon2id si disponible, sinon bcrypt).
- **Double authentification TOTP** (compatible Google Authenticator), codée à la main avec un QR code d'activation et des codes de secours.
- Protection CSRF sur tous les formulaires, sessions durcies (cookie `HttpOnly`, `Secure`, `SameSite=Strict`, régénération de l'ID à la connexion).
- Limitation des tentatives de connexion (blocage temporaire après 5 échecs).
- Liste blanche d'IP **optionnelle**, activable dans les réglages.
- `noindex` partout, plus un `robots.txt` qui bloque tout.
- Les clés secrètes des sites et les accès sensibles sont **chiffrés en base** (libsodium `secretbox`, sinon AES-256-GCM via OpenSSL). La clé maîtresse est dans un fichier hors du dossier public.
- **Journal d'audit** : qui a fait quoi et quand (connexions, actions lancées sur les sites).
### Gestion des sites
- Ajout, modification, suppression, archivage d'un site : nom, URL, client, stack (PHP vanilla, Laravel, WordPress, autre), hébergeur, notes libres, URL de l'agent.
- Bouton « Générer l'agent » qui télécharge `dgagent.php` déjà configuré avec la clé du site.
- Bouton « Tester la connexion » vers l'agent.
### Surveillance automatique (cron)
- Un script `cron/run.php`, appelé par le cron cPanel toutes les 5 minutes, protégé contre l'exécution web et contre deux exécutions en parallèle (fichier verrou).
- **Sans agent** : disponibilité HTTP (code, temps de réponse, page d'erreur détectée), date d'expiration du **certificat SSL** (via `stream_socket_client`), date d'expiration du **nom de domaine** via **RDAP** (y compris les `.re` et `.fr` de l'AFNIC), une fois par jour.
- **Avec agent** : `status` toutes les heures, `integrity` une fois par jour.
- Un site n'est déclaré hors ligne qu'après **2 échecs consécutifs** (pour éviter les fausses alertes).
- Les contrôles sont faits en parallèle avec `curl_multi`, pour rester sous les limites du mutualisé.
- Les vieux relevés sont purgés automatiquement (rétention configurable, 90 jours par défaut).
### Alertes
- Déclencheurs : site hors ligne, retour en ligne, SSL qui expire dans moins de 14 jours, domaine qui expire dans moins de 30 jours, sauvegarde en retard, fichiers modifiés, version de PHP obsolète.
- Envoi par **e-mail** (SMTP configurable, implémenté sans librairie) et par **Telegram** (bot, optionnel).
- Pas de spam : une alerte n'est renvoyée que si son état change, avec un rappel quotidien maximum si le problème persiste.
- Les alertes peuvent être marquées comme traitées depuis le dashboard.
### Sauvegardes
- Planification par site (quotidienne ou hebdomadaire, base seule ou base + fichiers).
- Les sauvegardes sont stockées **hors du dossier public**, avec une rétention configurable (par exemple 7 quotidiennes + 4 hebdomadaires).
- Prévoir dès la V1 une interface pour **envoyer une copie vers un stockage externe** (S3 compatible, signature AWS v4 codée à la main). Si c'est trop lourd pour la V1, laisse l'interface prête et implémente-la en V2.
- Téléchargement d'une sauvegarde depuis le dashboard.
### Rapports clients (V2, prévoir la structure)
- Rapport mensuel par site : disponibilité en %, incidents, sauvegardes effectuées, actions de maintenance. Export en HTML imprimable (le navigateur se charge du PDF).
## 4. Interface
 
J'ai une maquette validée. Reproduis ce style fidèlement.
 
**Esprit :** « centre de contrôle » futuriste mais **simple et lisible**. Pas de néon, pas de dégradés, pas d'animations gratuites.
 
**Couleurs**
- Fond : `#0B0F14`, avec une grille de points très discrète (`radial-gradient(rgba(94,234,212,0.07) 1px, transparent 1px)`, en carreaux de 22 px)
- Panneaux : `#0F151C` / `#10161D`, bordure `#1C2530`, rayon de 12 à 14 px
- Texte : `#E6EDF3`, texte secondaire `#9AA7B6` / `#8592A3`
- Accent unique (OK, actions, liens) : `#5EEAD4`. Bouton principal plein `#5EEAD4` avec le texte en `#062A26`
- Avertissement : `#F5A524`. Hors ligne / erreur : `#FF7A7A`
- Le statut n'est jamais indiqué par la couleur seule : toujours une pastille **et** un libellé (« En ligne », « À surveiller », « Hors ligne »).
**Typographie** (polices **auto-hébergées** en woff2, pas d'appel à Google Fonts)
- Titres : Space Grotesk 600
- Texte : Inter 400/500/600
- Chiffres, horaires, versions, temps de réponse : JetBrains Mono
**Écran « Vue d'ensemble »**
- Menu latéral à gauche : logo « DG » encadré + « Manager », puis Vue d'ensemble, Sites, Sauvegardes, Alertes (avec un compteur orange), Rapports clients, Réglages. En bas : « Dernier contrôle il y a X min ».
- En-tête : une petite ligne mono en majuscules turquoise (« SYSTÈME · DATE »), le titre, un champ de recherche et un bouton « + Ajouter un site ».
- 4 compteurs : sites suivis, en ligne (X / total), alertes ouvertes (carte teintée orange), sauvegardes à jour.
- Tableau « Mes sites » avec des filtres en pastilles (Tous / En ligne / À surveiller / Hors ligne) et les colonnes : Site (nom + stack), Statut (badge), Réponse (ms), SSL (jours restants, en orange si moins de 14), Sauvegarde (ancienneté, en orange si en retard), PHP (orange si obsolète), et un lien « Gérer → ».
- Colonne de droite : « Alertes récentes » (pastille, titre, détail et ancienneté) et « Tâches planifiées » (nom + heure en mono turquoise).
**Fiche d'un site** (à concevoir dans le même style) : graphique de disponibilité et de temps de réponse sur 30 jours (en SVG maison), infos serveur remontées par l'agent, liste des sauvegardes, résultat du dernier contrôle d'intégrité, et des actions rapides (sauvegarder maintenant, mode maintenance, vider le cache, tester l'agent, télécharger l'agent) avec une confirmation pour les actions sensibles.
 
**Règles UI :** responsive (sur mobile, le menu passe en haut et le tableau défile horizontalement), zones cliquables d'au moins 44 px, vrais `<button>` et `<label>`, contrastes AA. Mise à jour légère en `fetch` sur la vue d'ensemble toutes les 60 secondes.
 
## 5. Arborescence attendue (à affiner dans ton plan)
 
```
dg-web-manager/
├── public/            ← racine du sous-domaine (index.php, assets, .htaccess)
├── app/               ← contrôleurs, modèles, services (checks, agent client, alertes, crypto, totp…)
├── views/             ← templates PHP
├── cron/run.php
├── agent/dgagent.template.php
├── config/config.example.php   ← la vraie config est hors du dépôt
├── storage/           ← sauvegardes, logs, verrous (hors public, non versionné)
├── install/           ← installateur
└── README.md
```
 
## 6. Installation et livraison
 
- Un **installateur web** (`install.php`) qui vérifie les prérequis (version PHP, extensions, droits d'écriture), crée les tables, génère la clé maîtresse, crée le compte admin et active la 2FA, puis **se verrouille** (il refuse de se relancer une fois l'installation faite).
- Des migrations SQL versionnées dans des fichiers numérotés.
- Un **README en français** avec la procédure complète sur O2switch : création du sous-domaine dans cPanel, activation d'AutoSSL, upload FTP, placement des dossiers hors `public_html`, création de la base, configuration du cron, installation de l'agent sur un site client, et procédure de mise à jour.
- Des données de démonstration activables, pour voir l'interface remplie.
## 7. Ordre de développement suggéré
 
1. Socle : routing, config, PDO, layout, auth + 2FA, CSRF, installateur
2. CRUD des sites + interface « Vue d'ensemble » (avec données de démo)
3. Contrôles sans agent (HTTP, SSL, domaine) + cron + alertes e-mail
4. Agent : génération, signature HMAC, actions `status` / `errors`, test de connexion
5. Sauvegardes (base puis fichiers), stockage, rétention, téléchargement
6. Intégrité, maintenance, cache, journal d'audit
7. Fiche site complète avec graphiques
8. Telegram, stockage externe, finitions, README
À chaque étape, signale-moi ce qui peut poser problème sur un mutualisé O2switch (fonctions désactivées, timeouts, limites mémoire) et prévois une solution de repli.
 