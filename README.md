# SupNum GPIS

Gestion des Projets Intégrateurs et des Stages (Institut Supérieur du Numérique).
Application PHP + MySQL.

## Installation locale (WAMP)

Prérequis : WAMP avec PHP 8.2 et MySQL.

1. Télécharger le dépôt (bouton « Code » puis « Download ZIP ») ou le cloner, le placer dans le dossier `www` de WAMP
   et renommer le dossier `SupnumGPIS`.
2. Dans phpMyAdmin, créer une base `supnum_db` (interclassement `utf8mb4_general_ci`).
3. Importer `database/structure.sql` dans cette base (tables vides, sans données).
4. Si besoin, adapter les réglages de la base dans `config/connexion.php`.
5. Copier `config/smtp.example.php` en `config/smtp.php`.
   Pour envoyer des e-mails, y saisir une adresse Gmail et un mot de passe d'application.
   Sans ce fichier, ou tant que l'adresse et le mot de passe sont vides, les e-mails ne partent pas.
6. Créer un compte administrateur d'essai :
   - générer le mot de passe haché :
     `php -r "echo password_hash('VotreMotDePasse', PASSWORD_DEFAULT);"`
   - dans phpMyAdmin, exécuter (en remplaçant `HACHAGE` par le résultat) :
     ```sql
     INSERT INTO utilisateurs (email, password, nom, prenom, role, is_active)
     VALUES ('admin@exemple.test', 'HACHAGE', 'Admin', 'Essai', 'administrateur', 1);
     ```
7. Ouvrir le dossier du projet dans le navigateur, par exemple `http://localhost/SupnumGPIS/`.

## Mise en ligne sur Vercel

Vercel n'a ni MySQL ni disque durable : la base, les sessions et les fichiers déposés sont gardés dans une base en ligne
compatible MySQL ([TiDB Cloud Starter](https://tidbcloud.com), gratuit jusqu'à 5 Go). PHP est fourni par
[vercel-php](https://github.com/vercel-community/php), un module maintenu par la communauté.

1. **Base** : créer une instance « Starter » compatible MySQL dans TiDB Cloud, si possible à Francfort (`eu-central-1`),
   la région réglée dans `vercel.json`. Cliquer sur « Connect », puis « Generate Password », et copier la chaîne de connexion.
   L'accès public doit rester ouvert à toutes les adresses IP, car celles de Vercel changent.
2. **Vercel** : importer ce dépôt et, avant de déployer, ajouter dans « Environment Variables » :

   | Nom | Valeur |
   |---|---|
   | `DATABASE_URL` | `mysql://utilisateur:motdepasse@serveur:4000/test` |
   | `INSTALLATION_CLE` | une phrase secrète de votre choix (8 caractères minimum) |
   | `SMTP_USER`, `SMTP_PASS` | facultatif : adresse Gmail et mot de passe d'application |

3. **Installation** : ouvrir `https://votre-site.vercel.app/installation.php`, saisir la clé et créer le compte administrateur.
   On peut y joindre l'export phpMyAdmin de `supnum_db` (« Exporter », format SQL) pour reprendre ses données.
   La page se ferme d'elle-même ensuite ; supprimer alors `INSTALLATION_CLE` dans Vercel.

Limites en ligne : 4 Mo maximum par envoi (Vercel refuse au-delà de 4,5 Mo). Les fichiers déjà présents dans `uploads/`
sur l'ordinateur ne sont pas transférés.

Fichiers propres à Vercel, sans effet sur WAMP : `vercel.json`, `package.json`, `api/`, `installation.php`.

## À ne jamais envoyer sur GitHub

- `config/smtp.php` (mot de passe)
- les sauvegardes de base de données contenant des données
- les fichiers déposés dans `uploads/`

Ils sont exclus par `.gitignore`.
