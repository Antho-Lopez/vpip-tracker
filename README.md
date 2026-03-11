# ♠ VPIP Tracker – Betclic Hand History Analyzer

Outil en PHP/MySQL pour analyser vos fichiers hand history Betclic
et afficher les stats **VPIP / PFR** de tous vos adversaires.

---

### Étape 1 – Créer la base de données

1. Démarrez WAMP
2. Ouvrez **phpMyAdmin** → `http://localhost/phpmyadmin`
3. Cliquez sur **Importer** (onglet en haut)
4. Sélectionnez le fichier `schema.sql`
5. Cliquez **Exécuter**

La base `vpip_tracker` et ses 4 tables sont créées automatiquement.

### Étape 2 – Vérifier config.php (si nécessaire)

Ouvrez `config.php` et vérifiez les paramètres :

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'vpip_tracker');
define('DB_USER', 'root');
define('DB_PASS', '');   // Vide par défaut sous WAMP
```

### Étape 4 – Lancer l'application

Ouvrez votre navigateur :
```
http://localhost/{votre_dossier}/
```

---

## Utilisation

1. **Importer** : cliquez sur "Sélectionner fichier(s)" et choisissez un ou plusieurs
   fichiers `.txt` exportés depuis Betclic. Cliquez **Importer**.

2. **Tableau de stats** : affiche pour chaque joueur rencontré :
   - **VPIP** : % de mains où le joueur entre volontairement dans le pot
   - **PFR** : % de mains où il raise preflop
   - **PROFIL** : Profil estimé du joueur en fonction de ses statistiques 
   - **Mains** : nombre total de mains jouées ensemble
   - **Dernière confrontation** : date/heure de la dernière main commune

3. **Recherche** : tapez quelques lettres dans le champ de recherche
   pour filtrer les joueurs en temps réel.

4. **Tri** : cliquez sur les en-têtes de colonnes pour trier le tableau.

5. **Re-import** : vous pouvez importer les mêmes fichiers plusieurs fois,
   les doublons sont automatiquement ignorés.

---

## Calcul des statistiques

| Stat | Définition |
|------|-----------|
| **VPIP** | Joueur a Call ou Raise volontairement preflop. Le BB qui check gratuitement (sans raise à caller) **n'est pas compté**. |
| **PFR**  | Joueur a Raise (ou AllIn raise) preflop. |

Les couleurs indiquent le profil du joueur :
- 🔵 `< 15%` – Très tight
- 🟢 `15–22%` – Tight normal
- 🟡 `22–30%` – Normal/Loose
- 🟠 `30–40%` – Loose
- 🔴 `> 40%` – Très loose / Fish

---

## Structure des fichiers

```
vpip-tracker/
├──img
   └──white-spade.png
├──style
   └──style.js
├──script
   └──script.js
├── index.php      → Page principale (tableau + upload + recherche)
├── upload.php     → Traitement des fichiers importés
├── parser.php     → Analyse des hand history Betclic
├── db.php         → Connexion PDO MySQL
├── config.php     → Paramètres de connexion (à modifier si besoin)
└── schema.sql     → Script SQL de création de la base
```

---

## Réinitialiser les données

Dans phpMyAdmin, exécutez :
```sql
USE vpip_tracker;
TRUNCATE TABLE preflop_actions;
TRUNCATE TABLE hand_players;
TRUNCATE TABLE player_stats;
TRUNCATE TABLE hands;
```
