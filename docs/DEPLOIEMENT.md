# LocaGest — Mise en production (tâche N)

Guide pour mettre la V1 en ligne sur un serveur Linux (VPS) ou un hébergement qui accepte PHP 8.2+, MySQL 8, Node 20 et les tâches cron.
Exemple : API sur `https://api.locagest.example`, frontend sur `https://app.locagest.example` (deux sous-domaines du **même domaine**, indispensable pour les cookies Sanctum).

## 1. Base de données (N1)

```sql
CREATE DATABASE locagest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'locagest'@'localhost' IDENTIFIED BY 'mot-de-passe-solide';
GRANT ALL PRIVILEGES ON locagest.* TO 'locagest'@'localhost';
```

## 2. API Laravel (N1)

```bash
cd locagest-api
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=ExpenseCategorySeeder --force   # catégories de dépenses fournies (pas les données de démo)
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Variables `.env` à renseigner :

| Variable | Valeur en production |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://api.locagest.example` |
| `FRONTEND_URL` | `https://app.locagest.example` (liens des e-mails, CORS) |
| `SANCTUM_STATEFUL_DOMAINS` | `app.locagest.example` |
| `SESSION_DOMAIN` | `.locagest.example` |
| `SESSION_SECURE_COOKIE` | `true` |
| `DB_*` | base créée à l'étape 1 |
| `QUEUE_CONNECTION` | `database` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | serveur SMTP réel (les e-mails partent par la file d'attente) |

Le serveur web (Nginx / Apache) pointe sur `locagest-api/public`. Le dossier `storage/` doit être accessible en écriture. Les reçus, preuves et photos sont stockés sur le disque `local` (non public) et servis uniquement après contrôle d'accès.

## 3. Tâches planifiées, file d'attente, sauvegardes (N2)

```cron
# Scheduler Laravel (§6) : factures, retards, rappels, budgets, dépenses récurrentes, récapitulatif hebdomadaire
* * * * * cd /var/www/locagest-api && php artisan schedule:run >> /dev/null 2>&1
# Sauvegarde quotidienne de la base (garder 14 jours)
30 2 * * * mysqldump -u locagest -p'mot-de-passe' locagest | gzip > /var/backups/locagest-$(date +\%F).sql.gz && find /var/backups -name 'locagest-*.sql.gz' -mtime +14 -delete
```

Worker de la file d'attente (e-mails des notifications), par exemple avec Supervisor :

```ini
[program:locagest-queue]
command=php /var/www/locagest-api/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
stopwaitsecs=3600
```

Sauvegarder aussi `locagest-api/storage/app` (reçus, preuves de paiement, photos).

## 4. Frontend Next.js (N3)

```bash
cd locagest-web
npm ci
echo "NEXT_PUBLIC_API_URL=https://api.locagest.example" > .env.production
npm run build
npm run start -- -p 3000      # derrière Nginx (proxy vers 127.0.0.1:3000), ou avec pm2
```

CORS est limité au domaine du frontend par `FRONTEND_URL` (voir `config/cors.php`). Activer HTTPS (Let's Encrypt) sur les deux sous-domaines.

## 5. Vérifications après mise en ligne (N4)

1. `php artisan about` : environnement `production`, cache actif.
2. Créer le compte du propriétaire par la page d'inscription, renseigner son seuil de validation dans « Mon profil ».
3. Créer un bien, un logement, un locataire, un bail : la facture du mois apparaît.
4. Inviter un locataire et un gestionnaire : les e-mails arrivent (sinon vérifier le worker et le SMTP).
5. `php artisan schedule:list` : les 6 tâches sont planifiées.
6. Ouvrir l'application sur un téléphone (R9).
