# SmartFinance

SmartFinance est une application Symfony de gestion financiere personnelle. Elle permet de suivre les revenus, les depenses, les budgets mensuels, les objectifs, les notifications, les transactions recurrentes et les exports de donnees.

## Fonctionnalites

- Dashboard avec indicateurs financiers, graphique, budgets, objectifs et transactions recentes.
- Ajout, modification et suppression des revenus et depenses.
- Historique pagine avec filtres par date, categorie et montant.
- Import CSV et export CSV/PDF.
- Budgets mensuels avec alertes a 80% et 100%.
- Transactions recurrentes avec generation des operations dues.
- Page statistiques annuelle.
- Profil utilisateur avec devise preferee.
- Connexion classique et connexion Google OAuth.

## Prerequis

- PHP 8.1 ou plus.
- Composer.
- MySQL/MariaDB, ou une autre base supportee par Doctrine.
- Symfony CLI, optionnel mais pratique.

## Installation

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
symfony server:start
```

Sans Symfony CLI:

```bash
php -S 127.0.0.1:8000 -t public
```

## Configuration

Copiez les variables sensibles dans `.env.local` et gardez `.env` pour les valeurs par defaut.

Variables principales:

```dotenv
APP_ENV=dev
APP_SECRET=change-me
DATABASE_URL="mysql://root:@127.0.0.1:3306/stage2026?serverVersion=mariadb-10.4.32&charset=utf8mb4"
MAILER_DSN=null://null
TWILIO_ACCOUNT_SID=
TWILIO_AUTH_TOKEN=
TWILIO_FROM=
EXCHANGE_RATE_API_KEY=
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=https://127.0.0.1:8000/connect/google/check
```

## Commandes utiles

```bash
php bin/console doctrine:migrations:migrate
php bin/console cache:clear
php bin/phpunit
php bin/console lint:twig templates
```

## Format CSV attendu

L'import CSV accepte les lignes de transactions selon le service `CsvImportService`. Les colonnes usuelles sont la date, le montant, la categorie et la description. L'export CSV depuis l'historique genere:

```csv
type,date,category,description,amount,currency
```

## Notes de securite

Ne versionnez pas les secrets OAuth, Twilio ou autres cles API. Placez-les dans `.env.local` ou dans les secrets Symfony pour la production.
