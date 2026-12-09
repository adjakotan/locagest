# LocaGest — Contrat d'API (sprints 1 et 2)

Base : `http://localhost:8000/api` · Format : JSON · Montants : entiers en FCFA (RG12) · Dates : `AAAA-MM-JJ`.

## Authentification (Sanctum, mode SPA)

1. `GET /sanctum/csrf-cookie` → dépose le cookie `XSRF-TOKEN`.
2. Chaque requête d'écriture envoie l'en-tête `X-XSRF-TOKEN` (valeur du cookie) et les cookies (`credentials: "include"`).
3. `POST /api/login` ouvre la session ; `POST /api/logout` l'invalide côté serveur.

## Format des réponses

| Cas | Code | Corps |
|---|---|---|
| Ressource | 200 / 201 | `{ "data": { ... } }` |
| Liste paginée | 200 | `{ "data": [...], "links": {...}, "meta": { "current_page", "last_page", "total", "per_page" } }` |
| Erreur de validation ou règle de gestion | 422 | `{ "message": "...", "errors": { "champ": ["message"] } }` |
| Non connecté | 401 | `{ "message": "Unauthenticated." }` |
| Accès refusé (rôle, autre propriétaire) | 403 | `{ "message": "Accès refusé." }` |
| Introuvable | 404 | `{ "message": "Ressource introuvable." }` |
| Lien d'invitation expiré / utilisé | 410 | `{ "message": "..." }` |
| Trop de tentatives (login…) | 429 | `{ "message": "..." }` |

Les énumérations sont renvoyées avec leur libellé français : `status` + `status_label`, `type` + `type_label`, etc.

## Routes

### Public
| Méthode | Route | Rôle |
|---|---|---|
| POST | `/register` | Inscription propriétaire (F01) — `name, email, phone, password, password_confirmation, account_type (individual\|company), company_name, company_ifu` |
| POST | `/login` | Connexion (F02) — `email, password, remember` |
| POST | `/forgot-password`, `/reset-password` | Mot de passe oublié (F02) |
| GET / POST | `/invitations/{token}`, `/invitations/{token}/accept` | Invitation locataire (F04) |

### Tous les rôles connectés
| Méthode | Route | Rôle |
|---|---|---|
| POST | `/logout` | Déconnexion |
| GET | `/user` | Utilisateur connecté et son rôle |
| PUT | `/user/profile`, `/user/password` | Profil, mot de passe (F05) |
| GET | `/invoices/{id}/pdf` | Avis d'échéance PDF (F48) — propriétaire ou locataire titulaire |
| GET | `/payments/{id}/receipt` | Quittance PDF (F52, R8) |
| GET | `/payments/{id}/proof` | Preuve de paiement fournie par le locataire |
| GET / POST | `/maintenance-requests` | Signalements (F80, F83) — multipart si photo |
| GET | `/maintenance-requests/{id}`, `/maintenance-requests/{id}/photo` | Détail, photo |

### Propriétaire et gestionnaires (`role:owner,manager`)

Un gestionnaire n'accède qu'aux biens qui lui sont attribués (RG01, R10) et n'y fait que ce que ses permissions autorisent (F07) :
`can_record_payments` (factures, paiements), `can_record_expenses` (dépenses, validation), `can_manage_leases` (locataires, baux),
`can_handle_maintenance` (signalements). Sinon : **403**. `GET /user` renvoie `managed_properties` (biens + permissions) pour adapter l'interface.

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/dashboard?month=AAAA-MM&property=` | Indicateurs (F60–F65) |
| GET / POST | `/properties?search=&city=` | Biens (F10, F14) |
| GET / PUT / DELETE | `/properties/{id}` | Bien (avec ses logements) |
| GET | `/properties/cities` | Villes (filtres) |
| GET / POST | `/properties/{id}/units` | Logements d'un bien (F11) |
| GET | `/units?city=&property=&status=&type=&rent_min=&rent_max=&search=` | Recherche de logements (F16) |
| GET / PUT / DELETE | `/units/{id}` | Logement + historique des baux (F34) ; suppression refusée si bail (F13) |
| GET / POST | `/tenants?search=` | Locataires (F20, F21) |
| GET / PUT | `/tenants/{id}` | Fiche : baux, factures, paiements, solde (F22) |
| POST | `/tenants/{id}/invite` | Envoyer l'invitation (F04) |
| GET / POST | `/leases?status=&property=&search=` | Baux (F30–F32, RG02) |
| GET | `/leases/{id}` | Bail |
| POST | `/leases/{id}/end` | Clôture + caution — `end_date, deposit_returned, deposit_deductions_note` (F33, F35) |
| GET | `/invoices?month=&status=&property=&tenant=&lease=` | Factures (F45) |
| POST | `/invoices` | Créer la facture d'un bail — `lease_id, month` |
| POST | `/invoices/generate` | Générer les factures du mois — `month` |
| GET | `/invoices/{id}` | Détail (lignes, paiements, quittance) |
| POST | `/invoices/{id}/items` | Ajouter une ligne / correction (F47, RG25) — `type, label, amount` |
| POST | `/invoices/{id}/payments` | Paiement confirmé d'office (F41) — `amount, paid_at, method, reference, note` |
| GET | `/payments?status=declared` | Paiements (à confirmer par défaut) |
| POST | `/payments/{id}/confirm`, `/reject`, `/cancel` | Confirmer / refuser (`reason`) / annuler (`reason` obligatoire) |
| GET | `/properties/{id}/cash?fund=` | Soldes + mouvements (F100) |
| POST | `/properties/{id}/cash/withdrawals` | Retrait (F109) — `amount, note` |
| POST | `/properties/{id}/cash/transfers` | Transfert (F110) — `from (main\|reserve), amount, note` |
| GET / POST | `/expense-categories` | Catégories (F104) |
| GET / POST | `/expenses?property=&category=&status=&month=` | Dépenses (F102, F103) — multipart, `receipt` facultatif |
| GET | `/expenses/{id}`, `/expenses/{id}/receipt` | Détail, reçu |
| POST | `/expenses/{id}/cancel` | Annulation avec motif (RG20) |
| PATCH | `/maintenance-requests/{id}` | Changer le statut (F81) |
| POST | `/expenses` | Champs du sprint 3 : `rebill_mode (none\|equal\|by_rent\|single)`, `rebill_lease_id` si `single` (F106, F107) ; un gestionnaire au-dessus du seuil crée une dépense `pending` (RG15) |
| POST | `/expenses/{id}/approve`, `/reject` | Valider / refuser une dépense en attente (F108) — refus si le gestionnaire l'a saisie lui-même (RG16), ou si la caisse est insuffisante (RG21) |
| GET | `/rebill-shares?status=&property=` | Parts refacturées (en attente, facturées, annulées) |
| GET | `/properties/{id}/cash/forecast` | Prévision de trésorerie du mois prochain (F112) |
| GET | `/properties/{id}/managers` | Gestionnaires du bien |
| GET | `/activity?property=&action=` | Journal d'activité (F09) |

### Réservé au propriétaire (`role:owner`)
| Méthode | Route | Rôle |
|---|---|---|
| POST / PUT / DELETE | `/properties`, `/properties/{id}`, `/units/{id}` | Créer / modifier / supprimer biens et logements |
| POST | `/properties/{id}/units/import` | Import de logements CSV / Excel (F15) — multipart `file`, en-tête `libelle;type;loyer` ; renvoie `created, skipped, rows, errors[{line, message}]` (lignes en erreur et doublons ignorés) ; 422 si le format est mauvais |
| POST | `/tenants/import` | Import de locataires (US 3.5) — en-tête `nom;telephone` + facultatifs `email;piece;contact d'urgence` ; même réponse ; doublon = même téléphone |
| POST | `/properties/{id}/cash/withdrawals`, `/cash/transfers` | Retraits et transferts |
| GET | `/managers` | Tous les gestionnaires, leurs biens, les invitations en cours |
| POST | `/properties/{id}/managers` | Inviter (ou attribuer directement) — `email, name, can_*` (F06) |
| PUT / DELETE | `/properties/{id}/managers/{user}` | Modifier les permissions (F07) / retirer (F08) |
| DELETE | `/manager-invitations/{id}` | Annuler une invitation |
| GET / POST / DELETE | `/budgets?year=&property=` | Budgets ; POST met à jour si (bien, catégorie, année, mois) existe (F111) |
| GET / POST / PUT / DELETE | `/recurring-expenses` | Dépenses récurrentes (F116) |
| GET | `/reports/financial?from=&to=&property=` | Résultat net, rentabilité par logement (RG14), budgets, cautions (F113, F114) |
| GET | `/reports/financial/export?format=pdf\|xlsx` | Export du rapport (F115) |

### Notifications (tous les rôles connectés)
| Méthode | Route | Rôle |
|---|---|---|
| GET | `/notifications?limit=` | Dernières notifications + `unread` |
| POST | `/notifications/{id}/read`, `/notifications/read-all` | Marquer comme lu |

### Public (invitations gestionnaire)
| Méthode | Route | Rôle |
|---|---|---|
| GET | `/manager-invitations/{token}` | Infos de l'invitation (410 si expirée ou utilisée) |
| POST | `/manager-invitations/{token}/accept` | Créer le compte gestionnaire — `name, phone, password, password_confirmation` |

### Locataire (`role:tenant`)
| Méthode | Route | Rôle |
|---|---|---|
| GET | `/me/leases` | Bail actif, historique, solde dû (F70, F72) |
| GET | `/me/invoices`, `/me/invoices/{id}` | Mes factures (F70, F71) |
| POST | `/me/invoices/{id}/payments` | Déclarer un paiement avec preuve (F49, F73) — multipart, `proof` facultatif |
| GET | `/me/payments` | Suivi de mes déclarations |
