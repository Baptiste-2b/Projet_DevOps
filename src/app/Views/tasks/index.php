<?php
/**
 * @var string $csrfToken
 * @var array<string, string> $columns
 * @var array<string, list<array<string, mixed>>> $tasks
 * @var list<array{id: int, name: string, email: string}> $users
 * @var int $currentUserId
 */
?>
<div class="page-heading">
    <div>
        <h1>Backlog de l’équipe</h1>
        <p class="subtitle">Créez des tâches, attribuez-les et faites-les avancer dans le Kanban.</p>
    </div>
</div>

<section class="panel create-panel">
    <h2>Nouvelle tâche</h2>
    <form class="task-form" method="POST" action="/tasks">
        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
        <input type="text" name="title" placeholder="Titre de la tâche" maxlength="255" required>
        <select name="assignee_id" aria-label="Attribuer à">
            <option value="">Non attribuée</option>
            <?php foreach ($users as $user): ?>
                <option value="<?= (int) $user['id'] ?>" <?= (int) $user['id'] === $currentUserId ? 'selected' : '' ?>>
                    <?= h($user['name']) ?> (<?= h($user['email']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button" type="submit">Créer la tâche</button>
        <textarea name="description" placeholder="Description (facultative)" maxlength="5000"></textarea>
    </form>
</section>

<section class="kanban-board" aria-label="Backlog Kanban">
    <?php foreach ($columns as $status => $label): ?>
        <div class="column" data-status="<?= h($status) ?>">
            <h2><?= h($label) ?><span class="count"><?= count($tasks[$status]) ?></span></h2>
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
                            <span class="badge">Assignée à <?= h($task['assignee_name'] ?: 'personne') ?></span>
                            <span>Créée par <?= h($task['creator_name'] ?: 'Ancien compte') ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
