# Laboratoire local : XSS stockée et session PHP

Ce TP illustre une XSS stockée avec un compte entièrement fictif. Le site victime, le collecteur et les données restent sur la machine locale.

## Démarrer

Prérequis : PHP 8.1 ou plus récent, avec les extensions `pdo_sqlite`, `curl` et `mbstring`.

Depuis un terminal, dans ce dossier :

```sh
./demarrer.sh php
```

Le mode `php` utilise le serveur intégré de PHP. Le script `./demarrer.sh` sans argument essaie l’instance Apache isolée du TP. Si macOS indique que le fichier n’est pas exécutable, lancez `bash ./demarrer.sh php`.

Ouvrez ensuite les deux adresses affichées dans le terminal :

- Site victime et page de présentation : <http://127.0.0.1:8080/>
- Panneau de démonstration/collecteur : <http://127.0.0.1:8081/>

Le TP utilise le compte fictif `alice@tp.local` avec le mot de passe `AliceTP!2026`. Les deux champs sont déjà remplis sur la page de connexion.

## Parcours vulnérable

1. Dans le panneau du port `8081`, choisissez **Vulnérable**, puis **Préparer le lien piégé**.
2. Sur le formulaire public du port `8080`, publiez le commentaire prérempli. Il est alors stocké dans SQLite.
3. Ouvrez le site victime, connectez le compte fictif d’Alice et affichez son mur.
4. Cliquez sur **Consulter le document partagé**. Le JavaScript enregistré avec le commentaire s’exécute dans l’origine du site victime.
5. Revenez au panneau du port `8081`, puis cliquez sur **Ouvrir le compte avec ce cookie** pour afficher les données fictives accessibles avec la session capturée.

Le résultat compare une requête sans cookie (normalement `401`) à une requête portant le cookie capturé (normalement `200`). Le navigateur n’envoie pas le mot de passe au collecteur. Le script lit l’identifiant du cookie de démonstration, tandis que PHP conserve les données de session côté serveur ; le collecteur montre ensuite qu’un identifiant de session encore valide peut être rejoué.

La variante **Déclencher à l’affichage** utilise une balise `<script>` stockée et s’exécute quand Alice recharge le mur. Le parcours principal attend le clic sur le lien afin de rendre le déclenchement visible.

## Comparer les protections

Les onglets isolent les commentaires et les cookies par scénario :

- **Vulnérable** : le commentaire est inséré comme HTML. Le script peut lire le cookie de session et les données fictives présentes dans la page.
- **HttpOnly seul** : JavaScript ne peut pas lire le cookie. La XSS reste active et peut toujours lire les informations affichées dans le DOM ou agir avec les droits de la page.
- **Corrigé** : le commentaire est échappé avant l’affichage, avec une politique CSP restrictive. Le code est montré comme texte et ne s’exécute pas.

Après une capture, déconnectez Alice puis rejouez le cookie : la session détruite ne doit plus donner accès au compte.

## Arrêter et réinitialiser

- Arrêt : faites `Ctrl+C` dans le terminal qui a lancé le TP.
- Effacer les commentaires, les captures et les sessions : depuis ce dossier, exécutez `php reinitialiser.php`.

## Périmètre du laboratoire

Les deux services écoutent uniquement sur `127.0.0.1`. Le JavaScript envoie les données exclusivement au collecteur local du TP ; il ne contacte aucun service externe. Utilisez uniquement le compte fourni et les données synthétiques de cette simulation. N’y saisissez pas de vrai mot de passe ou de cookie personnel.
