# Contribuer

## Règle n°1 : on ne pousse jamais directement sur `main`

`main` doit toujours compiler et tourner. Tout passe par une pull request.

> Notre dépôt est privé sans GitHub Pro : GitHub ne peut pas bloquer techniquement un push sur `main`.
> Cette règle repose donc sur la discipline de l'équipe, avec deux garde-fous :
> - un hook local qui refuse `git push` vers `main` ;
> - le workflow `main-guard` qui ouvre une issue si un commit arrive sur `main` sans PR.

### Installation (une fois, après le clone)

```bash
git config core.hooksPath .githooks
chmod +x .githooks/pre-push
```

## Workflow (GitHub Flow)

1. Prends ou crée une issue et assigne-la-toi.
2. Pars de `main` à jour :
   ```bash
   git switch main && git pull
   git switch -c feat/12-saut-mural
   ```
3. Fais des commits petits et fréquents, puis pousse ta branche.
4. Ouvre une PR vers `main` et remplis le template, en mettant `Closes #12`.
5. Attends que la CI soit verte et qu'au moins 1 membre ait approuvé.
6. Merge en « Squash and merge ». La branche est supprimée automatiquement.

### Pas de relecteur disponible ?

Si personne n'a relu après 24 h et que la CI est verte, l'auteur peut merger lui-même.
Il doit l'écrire dans la section « Dérogation » de la PR (qui, quand, pourquoi).
Un membre relit quand même la PR après coup.

## Nommage des branches

`<type>/<n°issue>-<description-courte>`

| Type | Usage |
|------|-------|
| `feat/` | nouvelle fonctionnalité |
| `fix/` | correction de bug |
| `chore/` | outillage, config, dépendances |
| `docs/` | documentation |
| `refactor/` | refacto sans changement de comportement |

Exemple : `fix/27-collision-plateforme`

## Messages de commit ([Conventional Commits](https://www.conventionalcommits.org/fr/))

```
feat(front): ajoute le saut mural
fix(back): corrige le calcul du score
chore: met à jour Spring Boot
```

## Definition of Done

Une tâche est terminée quand :
- la CI est verte ;
- au moins 1 membre a approuvé la PR (ou une dérogation est documentée) ;
- la PR est mergée dans `main` ;
- l'issue est fermée.

## Secrets

- Jamais de mots de passe, tokens ou clés dans le code ni dans l'historique Git.
- Le fichier `.env` est dans le `.gitignore`. On commite seulement `.env.example`, avec des valeurs factices.
- Les secrets de CI vivent dans **Settings → Secrets and variables → Actions**.
- Si un secret fuit : on le **révoque ou change immédiatement**, puis on prévient l'équipe.
  Supprimer le commit ne suffit pas.

## Versions

Chaque livraison reçoit un tag `vX.Y.Z` et une release GitHub :
- X : changement majeur ;
- Y : nouvelle fonctionnalité ;
- Z : correctif.
