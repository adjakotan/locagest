# LocaGest — V1

Application de gestion locative et financière : **API Laravel 12** (`locagest-api`) + **frontend Next.js** (`locagest-web`).

## Lancer le projet en local

Prérequis : PHP 8.2+, Composer, Node 20+, MySQL (XAMPP).

```bash
# 1. API (port 8000) — base MySQL « locagest »
cd locagest-api
composer install
cp .env.example .env && php artisan key:generate   # première fois seulement
# créer la base vide « locagest » dans phpMyAdmin (utf8mb4)
php artisan migrate:fresh --seed                   # tables + catégories + données de démo
php artisan serve --host=localhost --port=8000

# 2. Frontend (port 3000)
cd locagest-web
npm install
cp .env.example .env.local
npm run dev
```

Ouvrir **http://localhost:3000** (utiliser `localhost` partout, pas `127.0.0.1` : les cookies de session sont liés au domaine).

Comptes de démonstration (mot de passe `password`) :

| Compte | Rôle |
|---|---|
| `proprietaire@locagest.test` | Propriétaire (seuil de validation : 50 000 FCFA) |
| `gestionnaire@locagest.test` | Gestionnaire de la « Cour Akpakpa » (paiements, dépenses, signalements) |

Pour l'espace locataire : inviter un locataire depuis sa fiche, le lien s'affiche en développement.

Les e-mails (invitations, mot de passe oublié, notifications) sont écrits dans `locagest-api/storage/logs/laravel.log` en développement (`MAIL_MAILER=log`). En local, les liens d'invitation (locataire, gestionnaire) s'affichent aussi directement à l'écran.

Notifications : la cloche de l'application se met à jour tout de suite ; les e-mails passent par la file d'attente « database » :

```bash
php artisan queue:work      # dans un terminal à part, pour envoyer les e-mails
```

## Tâches planifiées (cahier des charges §6)

```bash
php artisan schedule:work            # en développement
php artisan invoices:generate        # 00:30 — factures du mois + parts refacturées (sans doublon)
php artisan expenses:recurring       # 00:45 — dépenses récurrentes du mois, à valider
php artisan invoices:mark-late       # 01:00 — retards + pénalités
php artisan budgets:check            # 07:00 — alertes budget à 80 % et 100 %
php artisan invoices:remind          # 08:00 — rappel aux locataires 3 jours avant l'échéance
php artisan invoices:late-summary    # lundi 08:30 — récapitulatif des retards au propriétaire
```

## Tests

```bash
cd locagest-api && php artisan test     # 58 tests : règles de gestion et scénarios de recette R1 à R21
```

## Planification

La planification du projet (tâches A à N, PERT, marges, chemin critique, Gantt, sprints) est dans [`docs/PLANIFICATION.md`](docs/PLANIFICATION.md).

## Ce qui est livré

| Sprint | Tâche | Contenu |
|---|---|---|
| 1 | A | Modèle de données (§5), contrat d'API (`locagest-api/docs/CONTRAT_API.md`) |
| 1 | B — Lot 1 | Inscription particulier / société, connexion Sanctum SPA, mot de passe oublié, profil, rôles, redirections |
| 1 | C — Lot 2 | Biens, logements, statut libre / occupé, taux d'occupation, recherche et filtres |
| 1 | D — Lot 3 | Locataires (recherche, fiche, solde), baux (loyer figé, un seul bail actif), clôture et caution |
| 2 | E — Lot 4 | Factures numérotées à lignes, corrections, génération automatique, retards et pénalités, PDF, partage WhatsApp / e-mail |
| 2 | F — Lot 5 | Paiements partiels, confirmation en transaction, annulation, caisse principale + réserve, tableau de bord |
| 2 | G — Lot 6 | Quittances PDF numérotées Q-AAAA-NNNNNN |
| 2 | H — Lot 7 | Dépenses avec reçu, contrôle du solde avec verrou, catégories, lien signalement, retraits, transferts |
| 2 | K — Lot 10 | Invitation locataire, espace locataire, déclaration de paiement avec preuve, signalements |

| 3 | I — Lot 8 | Refacturation (parts égales, au prorata du loyer, un seul locataire ; arrondi sur la dernière part), budgets prévu / réalisé avec alertes, prévision de trésorerie, résultat net et rentabilité par logement, cautions détenues, rapport PDF et Excel, dépenses récurrentes |
| 3 | J — Lot 9 | Gestionnaires : invitation par e-mail, permissions par bien, retrait ; validation des dépenses au-dessus du seuil (jamais par leur auteur) ; journal d'activité |
| 3 | L — Lot 11 | Notifications (cloche + e-mail) : facture émise, rappel d'échéance, paiement déclaré / confirmé / refusé, dépense à valider, budget, signalement, loyer en retard, récapitulatif des retards ; le gestionnaire est prévenu de la décision sur sa dépense ; import de logements et de locataires CSV / Excel (lignes en erreur et doublons listés sans bloquer les autres) |
| 3 | M — Tests | 58 tests automatisés, dont tous les scénarios de recette R1 à R21 (voir ci-dessous) |
| 3 | N — Mise en ligne | Guide prêt : [`docs/DEPLOIEMENT.md`](docs/DEPLOIEMENT.md) (serveur, cron, worker, sauvegardes, CORS) |

## Recette (cahier des charges §10)

| Scénario | Test automatisé |
|---|---|
| R1, R7 | `PropertyAndUnitTest` |
| R2, R17 | `TenantAndLeaseTest` |
| R3, R4, R5, R6, R13, R14 | `InvoiceAndPaymentTest` |
| R8, R18 | `TenantSpaceTest`, `ManagerTest` |
| R10, R11, R12, R21 | `ManagerTest` |
| R15, R20 | `CashAndExpenseTest` |
| R16, R19 | `FinanceReportTest` |
| R9 (téléphone) | Toutes les pages sont prévues pour mobile (tableaux en cartes, menus repliables) — à vérifier à la main |

## Espaces et rôles

- **Propriétaire** : tout l'espace `/owner`.
- **Gestionnaire** : le même espace `/owner`, limité aux biens confiés ; les boutons et le menu s'adaptent à ses permissions. Les retraits, transferts, budgets, rapports, gestionnaires et la modification des biens restent réservés au propriétaire (contrôlé par l'API).
- **Locataire** : `/tenant` (factures avec le détail des charges refacturées, quittances, déclaration de paiement, signalements).
