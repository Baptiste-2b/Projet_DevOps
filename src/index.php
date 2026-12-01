<?php
$pdo = new PDO('mysql:host=db;dbname=task_db', 'root', 'root');

// 1. Gérer les requêtes AJAX pour le Drag & Drop
$input = file_get_contents('php://input');
$data = json_decode($input, true);
if ($data && isset($data['action']) && $data['action'] === 'move') {
    $stmt = $pdo->prepare("UPDATE tasks SET status = ? WHERE id = ?");
    $stmt->execute([$data['status'], $data['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// 2. Gérer la création d'une nouvelle tâche via le formulaire classique
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $stmt = $pdo->prepare("INSERT INTO tasks (title, assignee, status) VALUES (?, ?, 'todo')");
    $stmt->execute([$_POST['title'], $_POST['assignee']]);
    header("Location: /");
    exit;
}

// 3. Récupérer et trier les tâches par statut
$stmt = $pdo->query("SELECT * FROM tasks ORDER BY id DESC");
$tasks = ['todo' => [], 'in_progress' => [], 'done' => []];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $tasks[$row['status']][] = $row;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Backlog Kanban</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f4f5f7; margin: 0; padding: 20px; }
        
        .header-panel { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .header-panel input, .header-panel button { padding: 10px; margin-right: 10px; border: 1px solid #ccc; border-radius: 4px; }
        .header-panel button { background-color: #0052cc; color: white; border: none; cursor: pointer; font-weight: bold; }
        .header-panel button:hover { background-color: #0043a6; }

        /* Structure du Kanban */
        .kanban-board { display: flex; gap: 20px; align-items: flex-start; }
        .column { flex: 1; background: #ebecf0; border-radius: 8px; padding: 15px; min-height: 500px; display: flex; flex-direction: column; gap: 10px; }
        .column h3 { margin-top: 0; font-size: 16px; color: #172b4d; padding-bottom: 10px; border-bottom: 2px solid #dfe1e6; }
        
        /* Design des tâches (cartes) */
        .task-card { background: white; padding: 15px; border-radius: 6px; box-shadow: 0 1px 2px rgba(9,30,66,0.25); cursor: grab; }
        .task-card:active { cursor: grabbing; }
        .task-title { font-weight: bold; color: #172b4d; margin-bottom: 8px; }
        .task-assignee { font-size: 12px; color: #5e6c84; background: #dfe1e6; padding: 3px 8px; border-radius: 12px; display: inline-block; }
        
        /* Effet visuel pendant le glisser-déposer */
        .dragging { opacity: 0.5; }
        .drag-over { background: #dfe1e6; }
    </style>
</head>
<body>

    <div class="header-panel">
        <h2>Nouveau Ticket</h2>
        <form method="POST">
            <input type="text" name="title" placeholder="Nom de la tâche" required autocomplete="off">
            <input type="text" name="assignee" placeholder="Assigné à" autocomplete="off">
            <button type="submit" name="add">Créer la tâche</button>
        </form>
    </div>

    <div class="kanban-board">
        <!-- Colonne: À faire (Backlog) -->
        <div class="column" data-status="todo">
            <h3>À faire (Backlog)</h3>
            <?php foreach ($tasks['todo'] as $task): ?>
                <div class="task-card" draggable="true" data-id="<?= $task['id'] ?>">
                    <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                    <div class="task-assignee">👤 <?= htmlspecialchars($task['assignee'] ?: 'Non assigné') ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Colonne: En cours -->
        <div class="column" data-status="in_progress">
            <h3>En cours</h3>
            <?php foreach ($tasks['in_progress'] as $task): ?>
                <div class="task-card" draggable="true" data-id="<?= $task['id'] ?>">
                    <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                    <div class="task-assignee">👤 <?= htmlspecialchars($task['assignee'] ?: 'Non assigné') ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Colonne: Terminé -->
        <div class="column" data-status="done">
            <h3>Terminé</h3>
            <?php foreach ($tasks['done'] as $task): ?>
                <div class="task-card" draggable="true" data-id="<?= $task['id'] ?>">
                    <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
                    <div class="task-assignee">👤 <?= htmlspecialchars($task['assignee'] ?: 'Non assigné') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
        // Logique Drag & Drop
        const draggables = document.querySelectorAll('.task-card');
        const columns = document.querySelectorAll('.column');

        draggables.forEach(draggable => {
            draggable.addEventListener('dragstart', () => {
                draggable.classList.add('dragging');
            });

            draggable.addEventListener('dragend', () => {
                draggable.classList.remove('dragging');
            });
        });

        columns.forEach(column => {
            column.addEventListener('dragover', e => {
                e.preventDefault(); // Nécessaire pour autoriser le "drop"
                column.classList.add('drag-over');
            });

            column.addEventListener('dragleave', () => {
                column.classList.remove('drag-over');
            });

            column.addEventListener('drop', e => {
                e.preventDefault();
                column.classList.remove('drag-over');
                
                const draggedElement = document.querySelector('.dragging');
                if (draggedElement) {
                    column.appendChild(draggedElement); // Déplace la carte visuellement
                    
                    const taskId = draggedElement.getAttribute('data-id');
                    const newStatus = column.getAttribute('data-status');

                    // Envoi silencieux à PHP pour mettre à jour la base de données
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            action: 'move',
                            id: taskId,
                            status: newStatus
                        })
                    });
                }
            });
        });
    </script>
</body>
</html>