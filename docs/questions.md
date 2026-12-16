# Questions probables du jury

Réponses courtes, à dire en 30 secondes maximum. Les détails sont dans les autres docs.

## Git et collaboration

**Pourquoi pas de protection de branche sur `main` ?**
Notre dépôt est privé sur un compte GitHub gratuit, et la protection de branche comme les rulesets y sont réservés à GitHub Pro. Nous avons donc compensé avec trois mécanismes :
1. **Prévenir** : un hook `pre-push` refuse localement tout push vers `main`.
2. **Limiter** : les membres ont le rôle *Write*, pas *Admin*. Seul le merge *squash* est autorisé.
3. **Détecter** : le workflow `main-guard` vérifie que chaque commit de `main` vient d'une PR mergée. Sinon, le run échoue et une issue est ouverte automatiquement.

C'est de la détection, pas de l'interdiction. Nous l'assumons comme une limite. Avec GitHub Pro, nous ajouterions une règle exigeant une PR, la CI verte et une approbation.

**Le hook peut être contourné (`--no-verify`) ?**
Oui. C'est un garde-fou contre l'erreur, pas une sécurité. La sécurité, c'est `main-guard` côté serveur, que personne ne peut contourner sans laisser de trace.

**Comment travaillez-vous en équipe ?**
Nous suivons le GitHub Flow : une branche par sujet (`feat/`, `fix/`, `ci/`, `docs/`), des commits *Conventional Commits*, une PR avec template, la CI verte et une relecture, puis un *squash merge*. Voir `CONTRIBUTING.md` et l'historique des PR.

## Pipeline

**Qu'est-ce qui empêche une version cassée d'arriver en prod ?**
Les jobs de déploiement dépendent (`needs:`) du job *Image*, qui dépend lui-même du lint et des tests. Un échec à n'importe quelle étape passe la suite en *skipped*. Même si un déploiement passe, `deploy.ps1` vérifie `/health` et revient automatiquement à la version précédente si la vérification échoue.

**Quels tests ?**
Trois niveaux :
- le **lint** : syntaxe PHP et validité du compose ;
- les **tests unitaires** PHPUnit : règles de validation ;
- un **test d'intégration** : l'image réelle démarre avec MariaDB, `/health` doit répondre 200 avec `database: ok` et la bonne version.

**Pourquoi le test d'intégration teste-t-il l'image et pas le code ?**
Parce que c'est l'image qui est livrée. Le compose de dev monte `src/` en volume, mais la CI lance `-f docker-compose.yml` sans ce montage. On teste donc exactement ce qui sera déployé.

**Pourquoi le pipeline est-il rapide ?**
Lint et tests tournent en parallèle, les couches Docker sont en cache (`type=gha`), un nouveau push annule le run précédent sur une PR, et une release ne reconstruit rien.

## Docker et déploiement

**Pourquoi jamais `latest` ?**
`latest` ne dit pas *quelle* version tourne : on ne peut ni la tracer, ni la reproduire, ni revenir en arrière de façon fiable. Chaque image a un tag immuable, `sha-<commit>` (le code exact) ou `vX.Y.Z` (une release). Le rollback consiste simplement à redéployer un tag connu.

**La release reconstruit-elle l'image ?**
Non : c'est le principe « *build once, deploy many* ». La release ajoute le tag `vX.Y.Z` à l'image `sha-…` déjà testée et scannée. Ce qu'on livre est bit pour bit ce qui a été testé.

**Pourquoi un runner self-hosted sur un PC ?**
Nous n'avons pas de serveur. Le runner est installé sur la machine cible et tire ses jobs depuis GitHub : aucun port entrant n'est ouvert et aucune clé SSH n'est stockée dans GitHub. Les limites : la machine doit être allumée, et un membre ayant le droit *Write* pourrait écrire un workflow qui s'exécute sur ce PC. C'est acceptable dans un dépôt privé entre membres de confiance, et les PR venant de forks n'exécutent rien.

**Pourquoi un staging ?**
Pour voir la version d'une PR tourner sur la vraie cible avant de merger. Elle a sa propre base et son propre port (:8001), et la prod n'est jamais touchée par une PR.

**Que fait le rollback exactement ? Pourquoi est-il rapide ?**
Il lance le même script de déploiement avec une version plus ancienne déjà publiée : `pull` (l'image est souvent déjà en cache), `compose up --wait`, puis la vérification de `/health`. Il n'y a ni build ni tests, car la version les a déjà passés. Il dure environ 30 secondes.

**Et la base de données lors d'un rollback ?**
Le rollback ramène le **code**, pas les **données**. Nous l'avons vécu : la v2 (refonte MVC) remplace la colonne `tasks.status` par des colonnes de tableau configurables, et **supprime** les anciennes colonnes. Nous l'avons testé : après la migration, revenir en `v1.0.0` donnait un `/health` vert… et un tableau en erreur 500. D'où trois protections :
1. **Sauvegarde automatique** de la base de prod par `deploy.ps1` avant chaque déploiement. Si la sauvegarde échoue, le déploiement est annulé.
2. **Version de schéma dans l'image** (label Docker `org.taskflow.schema-version`). `deploy.ps1` refuse, **avant de toucher à quoi que ce soit**, une image qui attend un schéma plus ancien. Un rollback vers la v1 est donc bloqué avec un message clair.
3. **`/health` vérifie le schéma**, pas seulement la connexion. Une version qui ne trouve pas ses colonnes répond 503, et le déploiement revient automatiquement à la version précédente.

C'est pour cela que la refonte est une **version majeure** (`v2.0.0`) : les rollbacks se font à l'intérieur de la v2. Revenir en v1 demande de restaurer la sauvegarde d'avant la migration (`scripts/restore.sh`), c'est-à-dire un retour arrière **des données**, avec la perte de ce qui a été saisi depuis.

En production réelle, nous ferions une migration en deux temps (*expand / contract*) : on ajoute les nouvelles colonnes, on écrit dans les deux pendant une version, et on ne supprime les anciennes qu'une ou deux versions plus tard. Nous utiliserions aussi un outil de migrations versionnées (Phinx, Doctrine Migrations).

## Sécurité

**Où sont les secrets ?**
Le seul secret, le mot de passe de la base, est dans les **GitHub Secrets** (`DB_PASSWORD`). Il est transmis au déploiement par variable d'environnement et masqué dans les logs. En local, il est dans `.env`, ignoré par Git, et seul `.env.example` (valeurs factices) est versionné. En CI, le mot de passe est généré aléatoirement à chaque run. Le mot de passe root de MariaDB est aléatoire et jamais utilisé. La connexion à GHCR utilise le `GITHUB_TOKEN` éphémère du run.

**Avez-vous vérifié qu'aucun secret n'est dans l'historique ?**
Oui : nous avons parcouru tout l'historique (`git log --all -p`), y compris une archive supprimée. Il n'y avait que des mots de passe de développement par défaut (`root`), que nous avons supprimés du code.

**Que faites-vous si un secret fuit ?**
1. Le **révoquer ou le changer immédiatement**. C'est la seule action qui compte, car supprimer le commit ne suffit pas : le dépôt a pu être cloné, et GitHub garde des copies.
2. Mettre à jour le GitHub Secret, puis redéployer.
3. Nettoyer l'historique (`git filter-repo`) et demander à chacun de re-cloner.
4. Prévenir l'équipe, chercher des accès suspects et noter l'incident.

Pour `DB_PASSWORD` : on change le mot de passe dans MariaDB (`ALTER USER`), puis le secret, puis on redéploie.

**Comment l'image est-elle sécurisée ?**
- Apache et PHP tournent en **non-root** (www-data, port 8080) ; le code appartient à root et est en lecture seule.
- En prod, le système de fichiers est en lecture seule, toutes les *capabilities* Linux sont retirées et `no-new-privileges` est activé.
- Le `php.ini` est celui de production, et les versions de PHP et d'Apache sont masquées.
- Les correctifs de sécurité Debian sont appliqués au build, et Trivy scanne l'image à chaque build (bloquant sur CRITICAL).
- La base n'expose aucun port, et `/lib` n'est pas servi par Apache.
- Côté application : requêtes préparées (pas d'injection SQL), CSRF, `password_hash`, sessions durcies.

**Pourquoi lancer Trivy via son image Docker épinglée par empreinte ?**
En mars 2026, l'action GitHub `trivy-action` a été compromise : des tags ont été réécrits pour voler les secrets des pipelines. Nous utilisons donc l'image `aquasec/trivy:0.69.3`, une version saine, **épinglée par son digest `sha256`**. Même si le tag était réécrit, nous exécuterions exactement le même binaire.

**Pourquoi Trivy bloque-t-il seulement sur CRITICAL ?**
Bloquer sur HIGH ferait passer le pipeline au rouge pour une CVE publiée la nuit, sans aucun changement de notre part. Les HIGH sont affichées dans le rapport, et la couche de mises à jour Debian est reconstruite chaque jour pour les corriger.

## Exploitation

**Comment savez-vous que l'application fonctionne ?**
Par trois mécanismes :
- les healthchecks Docker sur web et db ;
- la vérification de `/health` après chaque déploiement ;
- Uptime Kuma, qui sonde `/health` toutes les 30 secondes, garde un historique et peut envoyer des alertes.

`/health` vérifie aussi la connexion à la base : si MariaDB tombe, il répond 503.

**Quelle tâche est automatisée ?**
`scripts/backup.sh` fait chaque jour un dump horodaté et compressé, vérifie qu'il est complet et garde les 7 derniers. Il tourne par cron sous Linux, ou par le Planificateur de tâches sous Windows (notre cible). Nous avons aussi testé la restauration, car une sauvegarde jamais restaurée ne prouve rien.

## Limites et améliorations

| Limite actuelle | Amélioration |
|---|---|
| Cible = un PC : pas de haute disponibilité, arrêt si le PC est éteint | VPS ou cloud, plusieurs instances derrière un load balancer, ou Kubernetes |
| Pas de protection de branche (plan gratuit) | GitHub Pro ou dépôt public, avec les règles PR, CI et approbation obligatoires |
| Pas d'approbation manuelle avant la prod | *Environments* GitHub avec *required reviewers* (Pro) |
| Coupure de quelques secondes au redéploiement | déploiement *blue/green* ou *rolling* derrière un reverse proxy |
| Pas de migrations de schéma versionnées | Phinx ou Doctrine Migrations, migrations *expand/contract* |
| Sauvegardes sur la même machine | copie hors site (stockage objet), chiffrée |
| HTTP sans TLS | reverse proxy (Caddy, Traefik) avec certificats Let's Encrypt |
| Pas de métriques ni de logs centralisés | Prometheus + Grafana, Loki |
| Tests limités à la validation et à `/health` | tests fonctionnels (inscription, tâches) et tests end-to-end (Playwright) |
| Images non signées | signature avec cosign, SBOM, Dependabot pour les images de base |
