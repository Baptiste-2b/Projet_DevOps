# API Taskflow — guide pour l'équipe front

Ce document décrit les fonctionnalités livrées par l'équipe back : d'abord sur la branche `features`, puis la suppression de tâche sur `feature/delete_task`. Il contient tout ce qu'il faut pour construire les écrans correspondants. **Aucun fichier front n'a été modifié** (vues, CSS, JS) : l'écran actuel continue de fonctionner tel quel, et les nouvelles fonctionnalités sont disponibles via une API JSON.

## Ce qui est nouveau

| Fonctionnalité | Comment l'utiliser |
|---|---|
| Ajouter, renommer, réordonner ou supprimer des colonnes (en plus de « À faire », « En cours », « Terminé ») | `POST`, `PATCH` et `DELETE` sur `/api/columns` |
| Modifier une tâche existante (titre, description, colonne, importance, personnes assignées) | `PATCH /api/tasks/{id}` |
| Assigner une tâche à plusieurs personnes | champ `assignee_ids` (liste) en création et en modification |
| Afficher la date de création (et de dernière modification) | champs `created_at` et `updated_at` de chaque tâche |
| Niveau d'importance d'une tâche | champ `priority` : `low`, `medium` (par défaut), `high`, `urgent` |
| Supprimer une tâche | `DELETE /api/tasks/{id}`, ou formulaire `POST /tasks/{id}/delete` |

---

## 1. Principes généraux

### Authentification
L'API utilise la **session PHP** existante : l'utilisateur se connecte via les pages `/login` ou `/register` (inchangées). Le cookie de session est ensuite envoyé automatiquement par le navigateur, car les appels `fetch` se font sur le même domaine. Sans session, toute route `/api/...` répond **401**.

### Jeton CSRF (obligatoire pour POST, PATCH et DELETE)
Chaque requête qui modifie des données doit envoyer l'en-tête `X-CSRF-Token`. Deux façons de récupérer le jeton :
- dans la page HTML, la balise `<meta name="csrf-token" content="...">`, déjà présente dans le layout ;
- via `GET /api/me`, champ `data.csrf_token`.

Le jeton change à chaque connexion ou déconnexion. Sans jeton valide, la réponse est **403**.

### Format des requêtes et réponses
- Corps des requêtes : JSON (`Content-Type: application/json`), toujours un **objet** `{...}`, encodé en UTF-8.
- Réponse en cas de succès :
  ```json
  { "success": true, "data": ... }
  ```
- Réponse en cas d'erreur :
  ```json
  { "success": false, "error": "Message lisible, à afficher tel quel", "errors": { "champ": "message" } }
  ```
  `errors` n'est présent que pour les erreurs de validation (422). Il permet d'afficher le message sous le bon champ du formulaire.

### Codes HTTP
| Code | Signification |
|---|---|
| 200 | OK |
| 201 | Élément créé : `data` contient l'élément complet |
| 400 | Corps de requête absent ou JSON invalide |
| 401 | Non connecté : rediriger vers `/login` |
| 403 | Jeton CSRF manquant ou invalide : recharger la page |
| 404 | Tâche, colonne ou route inexistante (y compris une tâche déjà supprimée) |
| 405 | Méthode HTTP non prise en charge sur cette URL |
| 409 | Action impossible dans l'état actuel (voir la suppression de colonne) |
| 422 | Données invalides : voir `errors` |

### Dates
Toutes les dates sont en **ISO 8601, en UTC**, par exemple `"2026-12-16T14:05:37+00:00"`. `new Date(task.created_at)` les lit directement. Pour un affichage en français :
```js
new Date(task.created_at).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })
// → "16 déc. 2026, 15:05" (converti dans le fuseau horaire du navigateur)
```

---

## 2. Les objets renvoyés

### Tâche
```json
{
  "id": 4,
  "title": "Préparer la démo",
  "description": "Slides + environnement de test",
  "column_id": 2,
  "priority": "urgent",
  "priority_label": "Urgente",
  "created_at": "2026-12-16T15:18:05+00:00",
  "updated_at": "2026-12-16T15:20:41+00:00",
  "created_by": { "id": 1, "name": "Alice" },
  "assignees": [
    { "id": 1, "name": "Alice", "email": "alice@exemple.fr" },
    { "id": 2, "name": "Bob", "email": "bob@exemple.fr" }
  ]
}
```
- `description` peut être `null`.
- `created_by` vaut `null` si le compte du créateur a été supprimé.
- `assignees` est une liste, triée par nom, éventuellement vide (`[]`) quand la tâche n'est attribuée à personne.
- `updated_at` change à chaque modification : champs, colonne ou personnes assignées.

### Colonne
```json
{ "id": 2, "name": "En cours", "position": 1, "task_count": 3, "created_at": "2026-12-16T15:17:20+00:00" }
```
`position` commence à 0 pour la colonne la plus à gauche. Les colonnes sont toujours renvoyées triées par position.

### Utilisateur
```json
{ "id": 1, "name": "Alice", "email": "alice@exemple.fr" }
```

### Niveaux d'importance
Ils sont listés du plus faible au plus fort. Utilisez `value` dans les requêtes et `label` à l'affichage :

| value | label |
|---|---|
| `low` | Faible |
| `medium` | Moyenne (par défaut) |
| `high` | Haute |
| `urgent` | Urgente |

---

## 3. Les routes

### Session

#### `GET /api/me`
Renvoie l'utilisateur connecté et le jeton CSRF.
```json
{ "success": true, "data": { "user": { "id": 1, "name": "Alice" }, "csrf_token": "d64d…f86b" } }
```

### Tableau complet

#### `GET /api/board`
**Le point d'entrée recommandé pour afficher le tableau** : il renvoie tout en un seul appel.
```json
{
  "success": true,
  "data": {
    "columns": [
      { "id": 1, "name": "À faire · Backlog", "position": 0, "task_count": 1, "created_at": "…",
        "tasks": [ { …tâche… } ] },
      { "id": 2, "name": "En cours", "position": 1, "task_count": 0, "created_at": "…", "tasks": [] }
    ],
    "users": [ { "id": 1, "name": "Alice", "email": "…" } ],
    "priorities": [ { "value": "low", "label": "Faible" }, … ]
  }
}
```
Dans chaque colonne, les tâches sont triées de la plus récente à la plus ancienne.

#### `GET /api/users`
Liste des comptes auxquels une tâche peut être assignée, triés par nom.

#### `GET /api/priorities`
Liste des niveaux d'importance (voir ci-dessus).

### Colonnes

#### `GET /api/columns`
Liste des colonnes, sans les tâches.

#### `POST /api/columns`
Crée une colonne.
| Champ | Type | Obligatoire | Détail |
|---|---|---|---|
| `name` | texte | oui | 1 à 80 caractères |
| `position` | entier ≥ 0 | non | sans position, la colonne est ajoutée à droite ; les autres colonnes se décalent |

```js
POST /api/columns   { "name": "En revue", "position": 2 }
→ 201 { "success": true, "data": { "id": 5, "name": "En revue", "position": 2, "task_count": 0, … } }
```

#### `PATCH /api/columns/{id}`
Renomme et/ou déplace une colonne. Les deux champs sont facultatifs.
```js
PATCH /api/columns/5   { "position": 0 }            // la place tout à gauche
PATCH /api/columns/5   { "name": "Relecture" }      // la renomme
```
Après un déplacement, les positions de toutes les colonnes sont renumérotées (0, 1, 2…). Après un réordonnancement, rechargez la liste avec `GET /api/columns` ou `GET /api/board`.

#### `DELETE /api/columns/{id}`
Supprime une colonne.
- **Colonne vide** : aucun corps de requête n'est nécessaire.
- **Colonne qui contient des tâches** : il faut indiquer où les déplacer, sinon la réponse est **409**.
  ```js
  DELETE /api/columns/5   { "move_tasks_to": 2 }
  → 200 { "success": true, "data": { "id": 5, "deleted": true, "moved_tasks_to": 2 } }
  ```
- La dernière colonne du tableau ne peut pas être supprimée (**409**).

Suggestion d'interface : si `task_count > 0`, afficher une fenêtre « Déplacer les N tâches vers : [liste des autres colonnes] » avant de supprimer.

### Tâches

#### `GET /api/tasks`
Toutes les tâches, de la plus récente à la plus ancienne.

#### `GET /api/tasks/{id}`
Une tâche, par exemple pour pré-remplir un formulaire de modification.

#### `POST /api/tasks`
Crée une tâche.
| Champ | Type | Obligatoire | Par défaut | Détail |
|---|---|---|---|---|
| `title` | texte | oui | | 1 à 255 caractères |
| `description` | texte ou `null` | non | `null` | 5 000 caractères maximum ; `""` est enregistré comme `null` |
| `column_id` | entier | non | colonne la plus à gauche | doit exister |
| `priority` | texte | non | `"medium"` | `low`, `medium`, `high` ou `urgent` |
| `assignee_ids` | liste d'entiers | non | `[]` | ids d'utilisateurs existants ; les doublons sont ignorés |

```js
POST /api/tasks
{ "title": "Préparer la démo", "priority": "urgent", "column_id": 2, "assignee_ids": [1, 2] }
→ 201 { "success": true, "data": { …tâche complète… } }
```

#### `PATCH /api/tasks/{id}`
Modifie une tâche. **Envoyez seulement les champs qui changent** : les autres ne sont pas touchés. Les règles de validation sont les mêmes qu'en création.
```js
PATCH /api/tasks/4   { "title": "Nouveau titre", "description": null }
PATCH /api/tasks/4   { "priority": "high" }
PATCH /api/tasks/4   { "assignee_ids": [1, 3] }     // remplace TOUTE la liste des personnes assignées
PATCH /api/tasks/4   { "assignee_ids": [] }         // plus personne n'est assigné
PATCH /api/tasks/4   { "column_id": 3 }             // déplacement (glisser-déposer)
→ 200 { "success": true, "data": { …tâche à jour… } }
```
⚠️ `assignee_ids` **remplace** la liste : pour ajouter quelqu'un, renvoyez la liste existante complétée.

Exemple de réponse 422 :
```json
{
  "success": false,
  "error": "Le titre est obligatoire et ne doit pas dépasser 255 caractères.",
  "errors": {
    "title": "Le titre est obligatoire et ne doit pas dépasser 255 caractères.",
    "priority": "Importance invalide : valeurs possibles low, medium, high, urgent."
  }
}
```
Champs pouvant apparaître dans `errors` : `title`, `description`, `column_id`, `priority`, `assignee_ids`.

#### `DELETE /api/tasks/{id}`
Supprime définitivement une tâche, avec ses personnes assignées. Aucun corps de requête n'est nécessaire : seul l'en-tête `X-CSRF-Token` est obligatoire.
```js
DELETE /api/tasks/4
→ 200 { "success": true, "data": { "id": 4, "deleted": true } }
```
- Si la tâche n'existe pas ou a déjà été supprimée, par exemple par un autre utilisateur, la réponse est **404**. Le plus simple est alors de retirer la carte de l'écran.
- La suppression est **irréversible** : il est conseillé de demander une confirmation avant l'appel, par exemple « Supprimer la tâche "…" ? ».
- Tout utilisateur connecté peut supprimer n'importe quelle tâche, comme pour la modification.

---

## 4. Exemple d'appel

Voici une petite fonction utilitaire possible ; libre à vous de l'adapter.
```js
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

async function api(method, url, body) {
  const response = await fetch(url, {
    method,
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const result = await response.json();
  if (response.status === 401) window.location.href = '/login';
  if (!result.success) throw Object.assign(new Error(result.error), { status: response.status, errors: result.errors ?? {} });
  return result.data;
}

// Exemples
const board = await api('GET', '/api/board');
const task = await api('PATCH', '/api/tasks/4', { priority: 'high', assignee_ids: [1, 2] });
```

---

## 5. L'écran actuel : ce qui a changé côté données

L'écran actuel (vue `app/Views/tasks/index.php` et `assets/js/board.js`) **fonctionne sans modification**. Quelques détails sont toutefois utiles pour le faire évoluer :

- **Colonnes dynamiques** : la vue reçoit toujours `$columns` et `$tasks`, mais les clés sont maintenant les **ids des colonnes** et non plus `todo` / `in_progress` / `done`. L'attribut `data-status` contient donc un id (`"1"`, `"2"`…), et les colonnes ajoutées via l'API apparaissent automatiquement.
- **`POST /tasks/status`**, l'appel actuel du glisser-déposer, accepte `{ "id": …, "status": <id de colonne> }` ou `{ "id": …, "column_id": … }`. Pour du nouveau code, préférez `PATCH /api/tasks/{id}` avec `{ "column_id": … }`.
- **Supprimer sans JavaScript** : un simple formulaire suffit. Le serveur redirige ensuite vers `/`.
  ```html
  <form method="POST" action="/tasks/<?= (int) $task['id'] ?>/delete">
      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
      <button type="submit">Supprimer</button>
  </form>
  ```
  Si la tâche n'existe plus, la page s'affiche avec le message d'erreur dans `$error` (code 404).
- **Formulaire `POST /tasks`** : il accepte toujours `assignee_id` (une seule personne). Il accepte aussi désormais `assignee_ids[]` (plusieurs : `<select name="assignee_ids[]" multiple>`), `priority` et `column_id`. Sans `column_id`, la tâche va dans la colonne la plus à gauche.
- **Nouvelles données disponibles dans la vue**, utilisables sans aucun appel API :
  - chaque élément de `$tasks[...]` contient tous les champs d'une tâche décrits plus haut : `priority`, `priority_label`, `created_at`, `updated_at`, `assignees`, `created_by`… ;
  - `$priorities` est un tableau `['low' => 'Faible', 'medium' => 'Moyenne', …]`, pratique pour un `<select>`.
  - Les anciens champs `assignee_name` (désormais « Alice, Bob » pour plusieurs personnes) et `creator_name` sont conservés.

## 6. Notes de déploiement (pour information)

Le schéma de base de données a évolué : nouvelles tables `board_columns` et `task_assignees`, et nouvelles colonnes `priority` et `updated_at` sur `tasks`. **Les bases existantes sont mises à niveau automatiquement** au premier appel, sans perte de données :
- les anciens statuts deviennent les trois colonnes par défaut ;
- l'ancienne personne assignée devient la première entrée de la liste `assignees` ;
- les tâches existantes reçoivent l'importance « Moyenne ».
