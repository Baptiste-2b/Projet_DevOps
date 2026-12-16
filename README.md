# 📋 Gestionnaire de Tâches (Backlog Kanban)

Application web minimaliste de gestion de tâches façon Kanban, conteneurisée avec Docker. Elle permet de créer des tickets, de les assigner et de les déplacer par glisser-déposer (Drag & Drop) entre différentes colonnes de statut avec sauvegarde instantanée en base de données.

## 🛠️ Stack Technique
* **Backend :** PHP 8.2 (Apache)
* **Frontend :** HTML5, CSS3 (Flexbox), JavaScript Vanilla (API Drag & Drop + Fetch)
* **Base de données :** MariaDB (LTS)
* **Environnement :** Docker & Docker Compose

## 📁 Structure du projet (MVC)
```text
gestion-taches/
├── docker-compose.yml          # Orchestration des conteneurs (Web + DB)
├── Dockerfile                  # Image PHP + extensions PDO MySQL
├── init.sql                    # Tables users, board_columns, tasks, task_assignees
├── docs/API_FRONTEND.md        # Documentation de l'API pour l'équipe front
└── src/                        # Racine web
    ├── .htaccess               # Redirige toute URL inconnue vers index.php
    ├── index.php               # Front controller : toutes les requêtes passent ici
    ├── assets/                 # CSS et JavaScript (glisser-déposer)
    ├── config/                 # (accès web interdit par .htaccess)
    │   ├── config.php          # Paramètres (base de données via variables d'env)
    │   └── routes.php          # Table de routage : URL -> contrôleur@action
    └── app/                    # (accès web interdit par .htaccess)
        ├── bootstrap.php       # Autoloader, helpers, démarrage de session
        ├── Core/               # Mini-framework : Router, Controller, View, Database, Session
        ├── Controllers/        # AuthController, TaskController, Api/ (API JSON)
        ├── Models/             # User, Task, Column (requêtes SQL)
        ├── Services/           # TaskValidator (validation des tâches)
        └── Views/              # Templates PHP (layout, auth, tasks)
```

### Routes
| Méthode | URL             | Action                          |
|---------|-----------------|---------------------------------|
| GET     | `/`             | Tableau Kanban (connexion requise) |
| POST    | `/tasks`        | Créer une tâche                 |
| POST    | `/tasks/status` | Déplacer une tâche vers une colonne (JSON) |
| POST    | `/tasks/{id}/delete` | Supprimer une tâche (formulaire) |
| GET/POST| `/login`        | Connexion                       |
| GET/POST| `/register`     | Inscription                     |
| POST    | `/logout`       | Déconnexion                     |
| …       | `/api/...`      | API JSON : tableau, colonnes, tâches (voir [docs/API_FRONTEND.md](docs/API_FRONTEND.md)) |

Pour ajouter une page : déclarer la route dans `config/routes.php`, ajouter la méthode dans un contrôleur, et créer la vue dans `app/Views/`.

## 🚀 Installation et Lancement

### 1. Prérequis
Assure-toi d'avoir installé sur ta machine :
* [Docker Desktop](https://www.docker.com/products/docker-desktop/) (ou Docker Engine + Docker Compose sous Linux/WSL)

### 2. Installation
1. Récupère le projet (ou crée le dossier avec les fichiers `docker-compose.yml`, `Dockerfile`, `init.sql` et le dossier `src/`).
2. Ouvre un terminal et place-toi à la racine du projet :
   ```bash
   cd chemin/vers/gestion-taches
   ```

### 3. Lancement
1. Construis et démarre les conteneurs (serveur web PHP + base de données MariaDB) :
   ```bash
   docker-compose up -d --build
   ```
   > *Note : Au premier démarrage, Docker télécharge les images et exécute automatiquement `init.sql` pour créer la base `task_db` et la table `tasks`.*

2. Ouvre ton navigateur et accède à l'application :
   👉 **[http://localhost:8080](http://localhost:8080)**

### 4. Arrêt et maintenance
* **Arrêter les conteneurs :** `docker-compose down`
* **Redémarrer sans reconstruire :** `docker-compose up -d`
* **Tout remettre à zéro (supprime les tâches) :** `docker-compose down -v && docker-compose up -d --build`