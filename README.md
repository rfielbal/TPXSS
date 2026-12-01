# Laboratoire XSS stockée

TP BTS SIO sur une XSS stockée et les cookies de session PHP. Le scénario utilise uniquement le compte fictif Alice et des données synthétiques.

## Démarrer en local

Prérequis : PHP 8.1 ou plus récent, avec `pdo_sqlite`, `curl` et `mbstring`.

Depuis un terminal, dans ce dossier :

```sh
./demarrer.sh php
```

Le mode `php` utilise le serveur intégré de PHP. Sans argument, le script essaie l’instance Apache isolée du TP. Si macOS indique que le fichier n’est pas exécutable, lancez `bash ./demarrer.sh php`.

Ouvrez les adresses affichées dans le terminal :

- Site victime et page de présentation : <http://127.0.0.1:8080/>
- Panneau de démonstration/collecteur : <http://127.0.0.1:8081/>

Le compte fictif est `alice@tp.local`, mot de passe `AliceTP!2026`. Les champs sont préremplis sur la page de connexion.

## Parcours

1. Dans le panneau, choisissez **Vulnérable**, puis **1. Publier le lien**.
2. Publiez le commentaire prérempli.
3. Ouvrez la page de connexion d’Alice, puis son mur.
4. Cliquez sur **Consulter le document partagé**.
5. Revenez au panneau et utilisez **Ouvrir le compte avec ce cookie**.

Le panneau compare la route privée sans cookie (normalement `401`) et avec l’identifiant capturé (normalement `200`). Après une capture, déconnectez Alice puis rejouez l’identifiant : la session détruite ne doit plus donner accès au compte.

## Comparer les protections

- **Vulnérable** : le commentaire est inséré comme HTML. Le script peut lire le cookie de démonstration et les informations fictives affichées dans la page.
- **HttpOnly seul** : le script tourne, mais JavaScript ne peut pas lire le cookie. Il peut toujours lire les informations affichées et agir avec les droits de la page.
- **Corrigé** : le commentaire est échappé avant l’affichage et le script reste du texte.

## Déployer sur l’hébergement PHP/Apache du TP

L’application accepte l’adresse `https://4719.s3.nuage-peda.fr/TPXSS/public/index.php`. Les pages et le collecteur passent par ce même point d’entrée PHP avec un paramètre `route`, donc le serveur n’a pas besoin de réécrire les URL.

1. Téléversez le contenu du dossier `Simulation` dans `TPXSS`, en gardant la structure `public/`, `src/`, `var/` et `apache/`.
2. Vérifiez que l’hébergement fournit PHP 8.1+, `pdo_sqlite`, `curl`, `mbstring` et Apache avec `.htaccess`, `mod_rewrite` et `mod_setenvif` actifs. Les règles protègent `src/`, `var/`, `apache/` et les fichiers de configuration. Ne publiez pas l’application si l’hébergeur ignore ces règles; ne téléversez pas le dossier `.git/`.
3. Copiez `config-hebergement.exemple.php` en `config-hebergement.php`, complétez-le puis téléversez ce nouveau fichier à la racine `TPXSS`, en dehors de `public/`. Ce fichier est ignoré par Git et ne sera donc pas dans l’archive du dépôt.
4. Générez le hash du mot de passe de classe avec PHP :

   ```sh
   php -r "echo password_hash('choisir-un-mot-de-passe-de-classe', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Remplacez `access_user` et `access_password_hash` dans `config-hebergement.php`. Conservez le mot de passe choisi pour le donner aux élèves; seul son hash est enregistré dans ce fichier. Si le site affiche « HTTPS est obligatoire » alors que l’URL est en HTTPS, activez `trust_proxy_https` seulement après confirmation que l’hébergeur définit `X-Forwarded-Proto` lui-même.
5. Assurez-vous que PHP peut écrire dans `var/`. Les bases SQLite et les sessions y seront créées automatiquement.
6. Ouvrez l’adresse exacte ci-dessus en HTTPS. Le navigateur demandera l’utilisateur et le mot de passe de classe.

Le mode hébergé est activé seulement par `config-hebergement.php`, lequel est ignoré par Git. Sans ce fichier, la restriction locale à `127.0.0.1` reste active. En mode hébergé, l’application vérifie l’hôte exact, impose HTTPS, limite l’accès au panneau avec l’authentification HTTP et marque les cookies `Secure`. Si HTTPS se termine sur un reverse proxy, réglez `trust_proxy_https` à `true` uniquement si ce proxy remplace lui-même l’en-tête `X-Forwarded-Proto`; sinon, demandez à l’hébergeur de transmettre le schéma HTTPS à PHP. Le cookie vulnérable reste volontairement lisible par JavaScript pour le scénario du TP.

Le scénario est intentionnellement vulnérable. Gardez-le réservé à la classe, ne saisissez aucun vrai mot de passe ni cookie personnel, et n’utilisez pas ce domaine pour d’autres applications ou comptes.

## Arrêter et réinitialiser

- En local : `Ctrl+C` dans le terminal qui a lancé le TP.
- En local, effacer commentaires, captures et sessions : `php reinitialiser.php`.
- Sur l’hébergement, supprimez les fichiers SQLite et le contenu de `var/sessions/` depuis le gestionnaire de fichiers, après avoir arrêté ou fermé le TP.
