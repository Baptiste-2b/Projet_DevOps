# Taskflow : gestionnaire de tâches Kanban

[![CI](https://github.com/Baptiste-2b/Projet_DevOps/actions/workflows/ci.yml/badge.svg)](https://github.com/Baptiste-2b/Projet_DevOps/actions/workflows/ci.yml)

Projet de groupe du cours de DevOps (M1). Taskflow est une application web de gestion de tâches façon Kanban, avec comptes utilisateurs, attribution des tâches et glisser-déposer entre les colonnes. L'application est volontairement simple : **l'objet du projet est la chaîne d'automatisation** qui la teste, la livre, la déploie, la surveille et permet de revenir en arrière.

![Pipeline CI/CD](docs/pipeline.png)

## Stack

| | |
|---|---|
| Application | PHP 8.3 + Apache (image non-root), HTML/CSS/JS sans framework |
| Base de données | MariaDB 12.3 |
| Conteneurs | Docker, Docker Compose |
| CI/CD | GitHub Actions (runners GitHub + runner self-hosted sur la machine cible) |
| Registre | GitHub Container Registry (GHCR) |
| Qualité / sécurité | PHPUnit, test d'intégration, Trivy |
| Supervision | healthchecks Docker, route `/health`, Uptime Kuma |

## Lancer en local

Prérequis : [Docker Desktop](https://www.docker.com/products/docker-desktop/).

```bash
cp .env.example .env          # puis choisir un mot de passe dans .env
docker compose up -d --build
```

- Application : http://localhost:8080. Créez un compte depuis la page d'inscription.
- Santé : http://localhost:8080/health → `{"status":"ok","version":"dev","database":"ok"}`

En local, `src/` est monté dans le conteneur (`docker-compose.override.yml`) : les modifications PHP sont visibles sans rebuild.

```bash
docker compose logs -f web    # logs
docker compose down           # arrêt
docker compose down -v        # arrêt + suppression de la base
```

> Si vous aviez une base créée avant l'arrivée de `.env`, le mot de passe a changé : faites `docker compose down -v` une fois.

### Tests en local

```bash
curl -L -o phpunit.phar https://phar.phpunit.de/phpunit-11.phar     # une fois (ignoré par Git)
docker run --rm -v "$PWD:/app" -w /app php:8.3-cli php phpunit.phar --testdox
```

## Pipeline en bref

| Événement | Ce qui se passe |
|---|---|
| Push sur une PR | lint + tests → image (build, test d'intégration, Trivy, publication `sha-…`) → **déploiement staging** (:8001) |
| Merge dans `main` | même chaîne → **déploiement prod** (:8000) |
| Tag `vX.Y.Z` | promotion de l'image testée en `vX.Y.Z` + release GitHub + déploiement prod |
| Rollback | Actions → **rollback** → version → prod en < 1 min |
| Échec à n'importe quelle étape | les étapes suivantes sont *skipped* : **rien n'est déployé** |

## Documentation

| Document | Contenu |
|---|---|
| [docs/pipeline.md](docs/pipeline.md) | schéma du pipeline et tableau des étapes |
| [docs/exploitation.md](docs/exploitation.md) | déploiement, runner, supervision, sauvegardes, restauration |
| [docs/demo.md](docs/demo.md) | script de la démonstration |
| [docs/questions.md](docs/questions.md) | choix techniques, sécurité, limites |
| [CONTRIBUTING.md](CONTRIBUTING.md) | règles de travail en équipe (branches, commits, PR) |

## Structure

```text
.
├── src/                      # application PHP (index.php, health.php, lib/)
├── tests/                    # tests PHPUnit
├── docker/apache.conf        # configuration Apache de l'image
├── Dockerfile                # image non-root avec HEALTHCHECK
├── docker-compose.yml        # stack de dev et du test d'intégration
├── deploy/                   # stacks de prod et de supervision
├── scripts/                  # deploy.ps1, backup.sh, restore.sh
├── init.sql                  # schéma initial de la base
├── .github/workflows/        # ci, deploy, release, rollback, main-guard
└── docs/                     # documentation du projet
```
