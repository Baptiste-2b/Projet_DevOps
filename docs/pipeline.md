# Pipeline CI/CD

## Vue d'ensemble

```mermaid
flowchart LR
    pr([Push sur une PR]):::trigger
    main([Merge dans main]):::trigger
    tag([Tag vX.Y.Z]):::trigger
    rb([Rollback<br/>workflow_dispatch]):::trigger

    subgraph CI["CI : runners GitHub (ubuntu)"]
        lint[Lint<br/>php -l + compose config]
        unit[Tests unitaires<br/>PHPUnit]
        build[Build image<br/>cache buildx]
        integ["Test d'intégration<br/>compose up → curl /health → down"]
        scan[Scan Trivy<br/>bloquant si CRITICAL]
        push[(GHCR<br/>sha-abc1234)]
        lint --> build
        unit --> build
        build --> integ --> scan --> push
    end

    subgraph CD["CD : runner self-hosted (PC cible)"]
        stg[Deploy staging<br/>:8001]
        prod[Deploy prod<br/>:8000]
        hc{"/health OK<br/>+ bonne version ?"}
        ok([✅ En service]):::ok
        auto[↩ Retour auto à la<br/>version précédente]:::ko
    end

    pr --> lint & unit
    main --> lint & unit
    push -->|PR| stg
    push -->|main| prod
    stg --> hc
    prod --> hc
    hc -->|oui| ok
    hc -->|non| auto

    tag --> promo[Promotion sha → vX.Y.Z<br/>+ Release GitHub] --> prod
    rb -->|version choisie<br/>déjà sur GHCR| prod

    lint -. échec .-> stop
    unit -. échec .-> stop
    integ -. échec .-> stop
    scan -. échec .-> stop
    stop[⛔ Jobs suivants « skipped »<br/>AUCUN déploiement]:::ko

    classDef trigger fill:#e3f2fd,stroke:#1565c0
    classDef ok fill:#e8f5e9,stroke:#2e7d32
    classDef ko fill:#ffebee,stroke:#c62828
```

**Règle centrale.** Chaque job déclare `needs:` sur les précédents. Un échec n'importe où avant la publication passe tous les jobs suivants en *skipped*. Une version qui n'a pas passé lint, tests, test d'intégration et scan n'existe donc pas sur GHCR et ne peut pas être déployée.

## Les étapes

Les durées sont des estimations, à mettre à jour après la répétition.

| # | Étape (nom dans GitHub) | Workflow | Déclencheur | Durée | Bloquante ? |
|---|---|---|---|---|---|
| 1 | Lint (PHP + compose) | `ci.yml` | PR, push main | ~15 s | ✅ oui |
| 2 | Tests unitaires (PHPUnit) | `ci.yml` | PR, push main | ~20 s | ✅ oui |
| 3 | Image : build (cache buildx) | `ci.yml` | après 1 et 2 | ~20 s avec cache, ~1 min sans | ✅ oui |
| 4 | Image : test d'intégration | `ci.yml` | après 3 | ~25 s | ✅ oui |
| 5 | Image : scan Trivy | `ci.yml` | après 4 | ~20 s | ✅ si CRITICAL corrigeable, HIGH = rapport |
| 6 | Image : publication GHCR `sha-xxxxxxx` | `ci.yml` | après 5 | ~10 s | ✅ oui |
| 7 | Déploiement staging (:8001) | `ci.yml` → `deploy.yml` | PR, après 6 | ~20 s | ✅ (retour auto si /health KO) |
| 8 | Déploiement prod (:8000) | `ci.yml` → `deploy.yml` | push main, après 6 | ~20 s | ✅ (retour auto si /health KO) |
| 9 | Release : promotion `vX.Y.Z` + release GitHub | `release.yml` | tag `v*.*.*` | ~30 s | ✅ oui |
| 10 | Release : déploiement prod `vX.Y.Z` | `release.yml` → `deploy.yml` | après 9 | ~20 s | ✅ oui |
| 11 | Rollback | `rollback.yml` → `deploy.yml` | manuel (version en entrée) | < 1 min | — |
| — | main-guard | `main-guard.yml` | push main | ~20 s | ❌ alerte (issue) |

**Total d'une PR, du push au staging en service : environ 2 min 30 s** (objectif < 3 min). Trois choses le permettent :
- lint et tests tournent en parallèle ;
- les couches Docker sont en cache (`cache-from/to: type=gha`) ;
- un nouveau push sur une PR annule le run précédent.

## Versions et images

| Tag d'image | Créé par | Signification |
|---|---|---|
| `sha-abc1234` | CI (chaque PR et chaque merge) | image construite depuis ce commit, testée et scannée |
| `v1.2.3` et `1.2` | release (tag Git) | **la même image** que `sha-…` du commit tagué, promue sans rebuild |
| ~~`latest`~~ | jamais | un déploiement désigne toujours une version précise |

## Fichiers

| Fichier | Rôle |
|---|---|
| `.github/workflows/ci.yml` | lint, tests, image, déploiement staging/prod |
| `.github/workflows/deploy.yml` | déploiement réutilisable (runner self-hosted) |
| `.github/workflows/release.yml` | promotion d'une version + release GitHub + déploiement |
| `.github/workflows/rollback.yml` | retour à une version publiée |
| `.github/workflows/main-guard.yml` | détection des push directs sur main |
| `scripts/deploy.ps1` | pull, `compose up --wait`, vérification `/health`, retour automatique |
| `deploy/docker-compose.prod.yml` | stack déployée (image GHCR, durcie) |
| `docker-compose.yml` | stack de dev et du test d'intégration |
