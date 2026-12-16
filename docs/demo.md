# Script de démonstration

Durée visée : **12 minutes** sur les 30. Les attentes de CI (environ 2 min) servent à commenter le schéma (`docs/pipeline.png`).

Les commandes sont en **PowerShell**, sur le PC cible (celui qui héberge le runner).

> ⚠️ **Ne modifiez jamais de fichier PHP avec `Set-Content` ou `Out-File` dans Windows PowerShell** : ils changent l'encodage et cassent les accents. Faites les modifications dans VS Code, ce qui est en plus plus visible pour le jury.

## Valeurs à adapter à chaque passage

La démo modifie vraiment `main`. Après une répétition, les valeurs de départ ne sont donc plus les mêmes. Remplissez ce tableau juste avant la soutenance :

| | Répétition | Soutenance |
|---|---|---|
| Minimum actuel du mot de passe (`src/lib/validation.php`, ligne 9) | 8 | 10 |
| Valeur **erronée** (étape 1) | 4 | 4 |
| Valeur **corrigée** (étape 2) | 10 | 12 |
| Version en prod au départ = « version précédente » (étape 4) | v2.0.0 | v2.1.0 |
| Nouvelle version publiée en fin de démo | v2.1.0 | v2.2.0 |

Les étapes ci-dessous utilisent la colonne **Soutenance**. En répétition, remplacez 10 → 8, 12 → 10, v2.1.0 → v2.0.0 et v2.2.0 → v2.1.0. Ne revenez jamais avant `v2.0.0` : le schéma de la base a changé en v2 et le déploiement le refuse (voir `docs/questions.md`). Ne revenez jamais avant `v2.0.0` : le schéma de la base a changé en v2 (voir `docs/questions.md`), et le déploiement le refuse.

## Préparation (30 min avant)

1. Docker Desktop est lancé, et le terminal du runner tourne en premier plan :
   ```powershell
   cd C:\actions-runner; .\run.cmd        # doit afficher « Listening for Jobs »
   ```
2. La prod est en service sur la « version précédente » du tableau :
   ```powershell
   curl.exe -s http://localhost:8000/health   # {"status":"ok","version":"v2.1.0",...}
   docker ps --format "{{.Names}}: {{.Status}}"   # web, db et uptime-kuma « healthy »
   ```
3. Le dépôt local est à jour, sans modification en cours :
   ```powershell
   git switch main; git pull; git status
   ```
4. Ouvrez ces onglets dans le navigateur :
   - GitHub → **Actions**
   - GitHub → **Pull requests**
   - http://localhost:8000/register (prod)
   - http://localhost:8001/register (staging)
   - http://localhost:3001 (Uptime Kuma)
   - `docs/pipeline.md` sur GitHub (schéma)
5. Vérifiez https://www.githubstatus.com (Actions doit être *Operational*).
6. Gardez le plan B sous la main : la vidéo de la répétition et `phpunit.phar` téléchargé (voir plus bas).

## Étape 1 : introduire une erreur (≈ 2 min) — *membre A*

« Un développeur trouve la politique de mot de passe trop stricte et la baisse à 4 caractères. »

```powershell
git switch -c demo/politique-mot-de-passe
code src/lib/validation.php
```

Ligne 9, modifiez **une seule ligne** et enregistrez :

```diff
-const PASSWORD_MIN_LENGTH = 10;
+const PASSWORD_MIN_LENGTH = 4;
```

```powershell
git commit -am "feat(auth): assouplit la politique de mot de passe"
git push -u origin demo/politique-mot-de-passe
```

Ouvrez la PR avec le lien affiché par `git push` → **Create pull request**. Si `gh` est installé : `gh pr create --fill`.

**À montrer** (onglet Actions, run de la PR) :
- ✅ `Lint (PHP + compose)`
- ❌ `Tests unitaires (PHPUnit)`. Cliquez dessus : *« Un mot de passe de 7 caractères ne doit pas être accepté »*.
- ⊘ `Image (build, intégration, scan, GHCR)` : **skipped**
- ⊘ `Déploiement staging (PR)` : **skipped**

→ « L'erreur est détectée en 40 secondes. Aucune image n'est publiée et **rien n'est déployé**. Le staging (:8001) et la prod (:8000) n'ont pas bougé. »

## Étape 2 : corriger, puis staging automatique (≈ 3 min) — *membre B*

« Après revue, on fait l'inverse : on renforce la politique à 12 caractères. »

Dans `src/lib/validation.php`, ligne 9 :

```diff
-const PASSWORD_MIN_LENGTH = 4;
+const PASSWORD_MIN_LENGTH = 12;
```

```powershell
git commit -am "fix(auth): impose 12 caractères minimum au mot de passe"
git push
```

**À montrer** :
- Le run passe entièrement au vert, avec le détail des étapes du job *Image* : build, test d'intégration, Trivy, GHCR.
- Le job `Déploiement staging (PR)` s'exécute **sur notre PC** : le terminal du runner affiche `Running job`.
- http://localhost:8001/register : « Mot de passe (**12** caractères minimum) » et le badge `sha-…` dans l'en-tête.
- http://localhost:8000/register (prod) : toujours 10 caractères. La prod n'est pas touchée par une PR.

## Étape 3 : merge, puis prod automatique (≈ 3 min) — *membre C*

Dans la PR : **Squash and merge** → **Confirm**.

**À montrer** :
- Onglet Actions : un nouveau run **CI** sur `main`, puis le job `Déploiement prod (main)`.
- Le run **main-guard** est vert, car le commit vient bien d'une PR.
- http://localhost:8000/register : 12 caractères, nouveau badge `sha-…`.
- Uptime Kuma : la sonde prod est restée verte.

## Étape 4 : rollback, puis retour à la dernière version (≈ 3 min) — *membre D*

« La nouvelle politique gêne des utilisateurs : on revient immédiatement à la version précédente. »

**Rollback** : Actions → **rollback** → **Run workflow** → version `v2.1.0`, environnement `prod` → **Run workflow**.
Ou en ligne de commande : `gh workflow run rollback.yml -f version=v2.1.0 -f target=prod`

**À montrer** :
- Le run se termine en **moins d'une minute** : pas de build ni de tests, l'image existe déjà.
- La vérification `/health` dans le résumé du run.
- http://localhost:8000/register : 10 caractères, badge `v2.1.0`.
  ```powershell
  curl.exe -s http://localhost:8000/health
  ```

**Retour à la dernière version, en la publiant comme release** :

```powershell
git switch main; git pull
git tag v2.2.0
git push origin v2.2.0
```

**À montrer** :
- Le workflow **release** promeut l'image `sha-…` déjà testée en `v2.2.0` (aucun rebuild), crée la release, puis déploie.
- Onglet **Releases** : `v2.2.0` avec ses notes.
- Packages (GHCR) : tags `v2.2.0`, `2.2`, `sha-…`, sans `latest`.
- http://localhost:8000 : badge `v2.2.0`, 12 caractères.

## Après la démo

```powershell
git switch main; git pull; git branch -d demo/politique-mot-de-passe
```

Mettez à jour le tableau « Valeurs à adapter » pour le passage suivant.

## Plan B

| Problème | Réaction |
|---|---|
| Wi-Fi de la salle en panne | Partage de connexion du téléphone, configuré et testé **avant** |
| Job bloqué sur « Waiting for a runner » | Le terminal `run.cmd` est fermé : relancez `C:\actions-runner\run.cmd` |
| GitHub Actions lent ou en incident | Montrez les runs de la répétition (onglet Actions → filtres), puis la **vidéo de la répétition** |
| GitHub totalement inaccessible | Démo locale ci-dessous (mêmes scripts que la CI) |

### Démo locale sans GitHub

Préparation (avec du réseau, la veille) : `curl.exe -L -o phpunit.phar https://phar.phpunit.de/phpunit-11.phar` à la racine du dépôt (le fichier est ignoré par Git), puis `docker pull php:8.3-cli`.

```powershell
# 1. Tests : rouge avec la valeur 4, vert après correction (comme le job « Tests unitaires »)
docker run --rm -v "${PWD}:/app" -w /app php:8.3-cli php phpunit.phar --testdox

# 2. Rollback local avec les images déjà présentes sur le PC (comme le job de déploiement)
$env:DB_PASSWORD = Read-Host "DB_PASSWORD"     # valeur rangée dans le gestionnaire de mots de passe
.\scripts\deploy.ps1 -Tag v2.1.0 -Target prod -SkipPull
.\scripts\deploy.ps1 -Tag v2.2.0 -Target prod -SkipPull
Remove-Item Env:DB_PASSWORD

# 3. Sauvegarde (tâche automatisée)
& "C:\Program Files\Git\bin\bash.exe" -lc "./scripts/backup.sh"
```
