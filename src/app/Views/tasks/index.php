<?php
/**
 * @var string $csrfToken
 * @var array<string, string> $columns
 * @var array<string, list<array<string, mixed>>> $tasks
 * @var array<string, string> $priorities
 * @var list<array{id: int, name: string, email: string}> $users
 * @var int $currentUserId
 */
?>
<div class="page-heading">
    <div>
        <h1>Backlog de l’équipe</h1>
        <p class="subtitle">Créez des tâches, attribuez-les et faites-les avancer dans le Kanban.</p>
    </div>
    <button class="button" type="button" data-add-column>+ Ajouter une colonne</button>
</div>

<section class="panel create-panel">
    <h2>Nouvelle tâche</h2>
    <form class="task-form" method="POST" action="/tasks">
        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
        <input type="text" name="title" placeholder="Titre de la tâche" maxlength="255" required>
        <select name="priority" aria-label="Importance">
            <?php foreach ($priorities as $priority => $priorityLabel): ?>
                <option value="<?= h($priority) ?>" <?= $priority === 'medium' ? 'selected' : '' ?>><?= h($priorityLabel) ?></option>
            <?php endforeach; ?>
        </select>
        <fieldset class="assignee-picker">
            <legend>Personnes assignées</legend>
            <div class="assignee-options">
            <?php foreach ($users as $user): ?>
                <label class="assignee-option" for="create-assignee-<?= (int) $user['id'] ?>">
                    <input id="create-assignee-<?= (int) $user['id'] ?>" type="checkbox" name="assignee_ids[]" value="<?= (int) $user['id'] ?>" <?= (int) $user['id'] === $currentUserId ? 'checked' : '' ?>>
                    <span><?= h($user['name']) ?> (<?= h($user['email']) ?>)</span>
                </label>
            <?php endforeach; ?>
            </div>
        </fieldset>
        <button class="button" type="submit">Créer la tâche</button>
        <textarea name="description" placeholder="Description (facultative)" maxlength="5000"></textarea>
    </form>
</section>

<section class="kanban-board" aria-label="Backlog Kanban">
    <?php $columnPosition = 0; ?>
    <?php foreach ($columns as $status => $label): ?>
        <div class="column" data-status="<?= h($status) ?>" data-position="<?= $columnPosition ?>" data-name="<?= h($label) ?>" data-task-count="<?= count($tasks[$status]) ?>">
            <div class="column-header">
                <h2><?= h($label) ?><span class="count"><?= count($tasks[$status]) ?></span></h2>
                <div class="column-actions" aria-label="Actions pour <?= h($label) ?>">
                    <button class="column-action" type="button" data-column-action="move-left" aria-label="Déplacer <?= h($label) ?> vers la gauche" title="Déplacer à gauche" <?= $columnPosition === 0 ? 'disabled' : '' ?>>Avant</button>
                    <button class="column-action" type="button" data-column-action="move-right" aria-label="Déplacer <?= h($label) ?> vers la droite" title="Déplacer à droite" <?= $columnPosition === count($columns) - 1 ? 'disabled' : '' ?>>Après</button>
                    <button class="column-action" type="button" data-column-action="rename" aria-label="Renommer <?= h($label) ?>">Renommer</button>
                    <button class="column-action column-action-danger" type="button" data-column-action="delete" aria-label="Supprimer <?= h($label) ?>" <?= count($columns) <= 1 ? 'disabled' : '' ?>>Supprimer</button>
                </div>
            </div>
            <div class="task-list">
                <?php if (!$tasks[$status]): ?>
                    <p class="empty">Aucune tâche pour le moment</p>
                <?php endif; ?>
                <?php foreach ($tasks[$status] as $task): ?>
                    <article class="task-card" draggable="true" data-id="<?= (int) $task['id'] ?>">
                        <div class="task-title"><?= h($task['title']) ?></div>
                        <?php if ($task['description'] !== null && $task['description'] !== ''): ?>
                            <p class="task-description"><?= h($task['description']) ?></p>
                        <?php endif; ?>
                        <div class="task-meta">
                            <span class="badge priority-badge priority-<?= h($task['priority']) ?>"><?= h($task['priority_label']) ?></span>
                            <span class="badge">Assignée à <?= h($task['assignee_name'] ?: 'personne') ?></span>
                            <span>Créée par <?= h($task['creator_name'] ?: 'Ancien compte') ?></span>
                        </div>
                        <div class="task-dates">
                            <span>Créée <time datetime="<?= h($task['created_at']) ?>"><?= h($task['created_at']) ?></time></span>
                            <?php if ($task['updated_at'] !== $task['created_at']): ?>
                                <span>Modifiée <time datetime="<?= h($task['updated_at']) ?>"><?= h($task['updated_at']) ?></time></span>
                            <?php endif; ?>
                        </div>
                        <div class="task-card-actions">
                            <button class="task-edit-button" type="button" data-edit-task="<?= (int) $task['id'] ?>">Modifier</button>
                            <form class="inline-form" method="POST" action="/tasks/<?= (int) $task['id'] ?>/delete" data-delete-task data-task-title="<?= h($task['title']) ?>">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <button class="task-delete-button" type="submit">Supprimer</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php $columnPosition++; ?>
    <?php endforeach; ?>
</section>

<dialog class="column-dialog" id="column-dialog" aria-labelledby="column-dialog-title">
    <form class="column-dialog-form" id="column-form">
        <h2 id="column-dialog-title">Ajouter une colonne</h2>
        <p class="column-dialog-description" id="column-dialog-description"></p>
        <div class="column-name-field">
            <label for="column-name">Nom de la colonne</label>
            <input id="column-name" name="name" type="text" maxlength="80" required>
        </div>
        <div class="column-delete-options" hidden>
            <label for="column-move-target">Déplacer les tâches vers</label>
            <select id="column-move-target" name="move_tasks_to"></select>
        </div>
        <p class="column-dialog-error" role="alert" hidden></p>
        <div class="dialog-actions">
            <button class="button button-secondary" type="button" data-close-column-dialog>Annuler</button>
            <button class="button" type="submit" data-column-submit>Créer la colonne</button>
        </div>
    </form>
</dialog>

<dialog class="task-dialog" id="task-dialog" aria-labelledby="task-dialog-title">
    <form class="task-edit-form" id="task-edit-form">
        <h2 id="task-dialog-title">Modifier la tâche</h2>
        <div>
            <label for="task-title">Titre</label>
            <input id="task-title" name="title" type="text" maxlength="255" required>
        </div>
        <div>
            <label for="task-description">Description</label>
            <textarea id="task-description" name="description" maxlength="5000" rows="4"></textarea>
        </div>
        <div>
            <label for="task-column">Colonne</label>
            <select id="task-column" name="column_id" required>
                <?php foreach ($columns as $columnId => $columnName): ?>
                    <option value="<?= h($columnId) ?>"><?= h($columnName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="task-priority">Importance</label>
            <select id="task-priority" name="priority" required>
                <?php foreach ($priorities as $priority => $priorityLabel): ?>
                    <option value="<?= h($priority) ?>"><?= h($priorityLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <fieldset class="assignee-picker task-assignee-picker">
            <legend>Personnes assignées</legend>
            <div class="assignee-options">
                <?php foreach ($users as $user): ?>
                    <label class="assignee-option" for="task-assignee-<?= (int) $user['id'] ?>">
                        <input id="task-assignee-<?= (int) $user['id'] ?>" type="checkbox" data-task-assignee value="<?= (int) $user['id'] ?>">
                        <span><?= h($user['name']) ?> (<?= h($user['email']) ?>)</span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <p class="task-dialog-error" role="alert" hidden></p>
        <div class="dialog-actions">
            <button class="button button-secondary" type="button" data-close-task-dialog>Annuler</button>
            <button class="button" type="submit" data-save-task>Enregistrer</button>
        </div>
    </form>
</dialog>
