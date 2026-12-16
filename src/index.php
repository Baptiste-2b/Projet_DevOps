<?php
declare(strict_types=1);

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function postString(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function redirectHome(): void
{
    header('Location: /');
    exit;
}

function jsonResponse(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body);
    exit;
}

$dbHost = getenv('DB_HOST') ?: 'db';
$dbName = getenv('DB_NAME') ?: 'task_db';
$dbUser = getenv('DB_USER') ?: 'task_app';
$dbPassword = getenv('DB_PASSWORD') ?: 'task_app_password';
$pdo = new PDO(
    "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPassword,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT NULL,
        created_by INT NULL,
        assignee_id INT NULL,
        status ENUM('todo', 'in_progress', 'done') NOT NULL DEFAULT 'todo',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_tasks_created_by (created_by),
        INDEX idx_tasks_assignee_id (assignee_id),
        CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// Add the user relationships when upgrading a database created by the original app.
$taskColumns = $pdo->query('SHOW COLUMNS FROM tasks')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('created_by', $taskColumns, true)) {
    $pdo->exec(
        'ALTER TABLE tasks
         ADD created_by INT NULL,
         ADD INDEX idx_tasks_created_by (created_by),
         ADD CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL'
    );
}
if (!in_array('assignee_id', $taskColumns, true)) {
    $pdo->exec(
        'ALTER TABLE tasks
         ADD assignee_id INT NULL,
         ADD INDEX idx_tasks_assignee_id (assignee_id),
         ADD CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL'
    );
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
$error = '';
$authPage = isset($authPage) && in_array($authPage, ['login', 'register'], true) ? $authPage : 'index';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJsonRequest = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
    $submittedToken = $isJsonRequest
        ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
        : ($_POST['csrf_token'] ?? '');

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        if ($isJsonRequest) {
            jsonResponse(['success' => false, 'error' => 'Jeton de sécurité invalide.'], 403);
        }
        http_response_code(403);
        $error = 'Votre session a expiré. Rechargez la page puis réessayez.';
    } elseif ($isJsonRequest) {
        if (empty($_SESSION['user_id'])) {
            jsonResponse(['success' => false, 'error' => 'Vous devez être connecté.'], 401);
        }

        $data = json_decode(file_get_contents('php://input'), true);
        $allowedStatuses = ['todo', 'in_progress', 'done'];
        $taskId = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $data['status'] ?? null;
        if (!is_array($data) || !$taskId || !in_array($status, $allowedStatuses, true)) {
            jsonResponse(['success' => false, 'error' => 'Données de déplacement invalides.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ?');
        $stmt->execute([$status, $taskId]);
        if ($stmt->rowCount() === 0) {
            $stmt = $pdo->prepare('SELECT id FROM tasks WHERE id = ?');
            $stmt->execute([$taskId]);
            if (!$stmt->fetch()) {
                jsonResponse(['success' => false, 'error' => 'Cette tâche n’existe plus.'], 404);
            }
        }
        jsonResponse(['success' => true]);
    } elseif ($error === '') {
        $action = postString('action');

        if ($action === 'register') {
            $name = trim(postString('name'));
            $email = strtolower(trim(postString('email')));
            $password = postString('password');
            $passwordConfirm = postString('password_confirm');

            if ($name === '' || strlen($name) > 80 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Indiquez un nom (80 caractères maximum) et une adresse e-mail valide.';
            } elseif (strlen($password) < 8) {
                $error = 'Le mot de passe doit contenir au moins 8 caractères.';
            } elseif ($password !== $passwordConfirm) {
                $error = 'Les mots de passe ne correspondent pas.';
            } else {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $error = 'Un compte existe déjà avec cette adresse e-mail.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                    $_SESSION['user_name'] = $name;
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    redirectHome();
                }
            }
        } elseif ($action === 'login') {
            $email = strtolower(trim(postString('email')));
            $stmt = $pdo->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify(postString('password'), $user['password_hash'])) {
                $error = 'Adresse e-mail ou mot de passe incorrect.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                redirectHome();
            }
        } elseif ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            redirectHome();
        } elseif ($action === 'add_task' && !empty($_SESSION['user_id'])) {
            $title = trim(postString('title'));
            $description = trim(postString('description'));
            $assigneeId = postString('assignee_id');

            if ($title === '' || strlen($title) > 255) {
                $error = 'Le titre est obligatoire et ne doit pas dépasser 255 caractères.';
            } elseif ($description !== '' && strlen($description) > 5000) {
                $error = 'La description ne doit pas dépasser 5 000 caractères.';
            } else {
                if ($assigneeId !== '') {
                    $assigneeId = filter_var($assigneeId, FILTER_VALIDATE_INT);
                    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
                    $stmt->execute([$assigneeId]);
                    if (!$assigneeId || !$stmt->fetch()) {
                        $error = 'Le compte sélectionné pour l’attribution est invalide.';
                    }
                } else {
                    $assigneeId = null;
                }

                if ($error === '') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO tasks (title, description, created_by, assignee_id)
                         VALUES (?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $title,
                        $description !== '' ? $description : null,
                        $_SESSION['user_id'],
                        $assigneeId,
                    ]);
                    redirectHome();
                }
            }
        }
    }
}

$loggedIn = !empty($_SESSION['user_id']);
if ($loggedIn && $authPage !== 'index') {
    redirectHome();
}
if (!$loggedIn && $authPage === 'index') {
    header('Location: /login.php');
    exit;
}

$users = [];
$tasks = ['todo' => [], 'in_progress' => [], 'done' => []];
if ($loggedIn) {
    $users = $pdo->query('SELECT id, name, email FROM users ORDER BY name, email')->fetchAll();
    $stmt = $pdo->query(
        'SELECT tasks.id, tasks.title, tasks.description, tasks.status, tasks.created_at,
                creator.name AS creator_name, assignee.name AS assignee_name
         FROM tasks
         LEFT JOIN users AS creator ON creator.id = tasks.created_by
         LEFT JOIN users AS assignee ON assignee.id = tasks.assignee_id
         ORDER BY tasks.id DESC'
    );
    while ($row = $stmt->fetch()) {
        $tasks[$row['status']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h($csrfToken) ?>">
    <title><?= $authPage === 'register' ? 'Créer un compte — Taskflow' : ($authPage === 'login' ? 'Connexion — Taskflow' : 'Taskflow — Backlog') ?></title>
    <style>
        :root { color-scheme: light; --ink: #172b4d; --muted: #64748b; --blue: #3157d5; --line: #e2e8f0; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f5f7fb; color: var(--ink); font-family: Inter, "Segoe UI", sans-serif; }
        button, input, textarea, select { font: inherit; }
        .topbar { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 18px max(24px, calc((100% - 1380px) / 2)); background: #fff; border-bottom: 1px solid var(--line); }
        .brand { font-size: 19px; font-weight: 800; letter-spacing: -.4px; }
        .brand span { color: var(--blue); }
        .user-menu { display: flex; align-items: center; gap: 14px; color: var(--muted); font-size: 14px; }
        .page { width: min(1380px, calc(100% - 48px)); margin: 34px auto; }
        .page-heading { display: flex; justify-content: space-between; align-items: end; gap: 16px; margin-bottom: 22px; }
        h1 { margin: 0 0 6px; font-size: clamp(26px, 4vw, 34px); letter-spacing: -1px; }
        .subtitle { margin: 0; color: var(--muted); }
        .panel, .auth-card { background: white; border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 3px 12px #172b4d0a; }
        .create-panel { padding: 20px; margin-bottom: 24px; }
        h2 { margin: 0 0 16px; font-size: 17px; }
        .task-form { display: grid; grid-template-columns: minmax(180px, 1fr) minmax(180px, 1fr) minmax(180px, .8fr) auto; gap: 12px; align-items: start; }
        .task-form textarea { grid-column: 1 / 4; min-height: 72px; resize: vertical; }
        input, textarea, select { width: 100%; padding: 11px 12px; color: var(--ink); background: white; border: 1px solid #cbd5e1; border-radius: 7px; }
        input:focus, textarea:focus, select:focus { outline: 3px solid #3157d522; border-color: var(--blue); }
        .button { display: inline-flex; justify-content: center; align-items: center; padding: 11px 16px; border: 0; border-radius: 7px; background: var(--blue); color: white; font-weight: 700; text-decoration: none; cursor: pointer; white-space: nowrap; }
        .button:hover { background: #2445b5; }
        .button-secondary { padding: 8px 12px; background: white; color: var(--ink); border: 1px solid var(--line); }
        .button-secondary:hover { background: #f8fafc; }
        .inline-form { display: inline; }
        .kanban-board { display: grid; grid-template-columns: repeat(3, minmax(240px, 1fr)); gap: 16px; align-items: start; }
        .column { min-height: 370px; padding: 14px; border-radius: 10px; background: #edf1f7; border: 1px solid #e6ebf2; transition: background .15s ease; }
        .column h2 { display: flex; justify-content: space-between; align-items: center; margin: 0 0 14px; padding: 3px 2px 12px; border-bottom: 1px solid #dce3ed; font-size: 14px; }
        .count { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; background: #dce5f4; color: #475569; font-size: 12px; }
        .task-list { display: flex; flex-direction: column; gap: 10px; min-height: 300px; }
        .task-card { padding: 14px; background: white; border: 1px solid #e4e9f1; border-radius: 8px; box-shadow: 0 2px 5px #172b4d0b; cursor: grab; }
        .task-card:active { cursor: grabbing; }
        .task-title { margin-bottom: 7px; font-size: 14px; font-weight: 750; overflow-wrap: anywhere; }
        .task-description { margin: 0 0 12px; color: var(--muted); font-size: 13px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .task-meta { display: flex; flex-wrap: wrap; gap: 6px; color: var(--muted); font-size: 11px; }
        .badge { padding: 4px 8px; border-radius: 20px; background: #eef2ff; color: #3949ab; }
        .empty { margin: 12px 2px; color: #94a3b8; font-size: 13px; text-align: center; }
        .dragging { opacity: .45; }
        .drag-over { background: #dfe8ff; }
        .alert { margin-bottom: 16px; padding: 12px 14px; border: 1px solid #fecaca; border-radius: 8px; background: #fef2f2; color: #991b1b; }
        .auth-layout { max-width: 460px; margin: 64px auto; }
        .auth-card { padding: 24px; }
        .auth-card h1 { font-size: 24px; margin-bottom: 8px; }
        .auth-card p { color: var(--muted); line-height: 1.5; }
        .auth-card form { display: grid; gap: 12px; margin-top: 20px; }
        .auth-link { margin: 18px 0 0; text-align: center; font-size: 14px; }
        .auth-link a { color: var(--blue); font-weight: 700; }
        @media (max-width: 850px) { .task-form { grid-template-columns: 1fr 1fr; } .task-form textarea { grid-column: 1 / -1; } .kanban-board { grid-template-columns: 1fr; } .column { min-height: 220px; } .task-list { min-height: 130px; } }
        @media (max-width: 560px) { .topbar { padding: 14px 18px; } .page { width: calc(100% - 32px); margin: 24px auto; } .page-heading { align-items: start; flex-direction: column; } .task-form { grid-template-columns: 1fr; } .task-form textarea { grid-column: auto; } .auth-layout { margin: 24px auto; } .user-menu { gap: 8px; } }
    </style>
</head>
<body>
<header class="topbar">
    <div class="brand">Task<span>flow</span></div>
    <?php if ($loggedIn): ?>
        <div class="user-menu">
            <span>Connecté·e en tant que <strong><?= h($_SESSION['user_name']) ?></strong></span>
            <form class="inline-form" method="POST">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="button button-secondary" type="submit">Déconnexion</button>
            </form>
        </div>
    <?php endif; ?>
</header>

<main class="page">
    <?php if ($error !== ''): ?>
        <div class="alert" role="alert"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (!$loggedIn): ?>
        <div class="auth-layout">
            <section class="auth-card">
                <?php if ($authPage === 'register'): ?>
                    <h1>Créer un compte</h1>
                    <p>Inscrivez-vous pour créer des tâches et les attribuer à vous-même ou à un membre de l’équipe.</p>
                <?php else: ?>
                    <h1>Bienvenue sur Taskflow</h1>
                    <p>Connectez-vous pour retrouver le backlog partagé et suivre les tâches de votre équipe.</p>
                <?php endif; ?>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <?php if ($authPage === 'register'): ?>
                        <input type="hidden" name="action" value="register">
                        <input type="text" name="name" placeholder="Nom affiché" autocomplete="name" maxlength="80" required>
                        <input type="email" name="email" placeholder="Adresse e-mail" autocomplete="email" required>
                        <input type="password" name="password" placeholder="Mot de passe (8 caractères minimum)" autocomplete="new-password" minlength="8" required>
                        <input type="password" name="password_confirm" placeholder="Confirmer le mot de passe" autocomplete="new-password" minlength="8" required>
                        <button class="button" type="submit">Créer mon compte</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="login">
                        <input type="email" name="email" placeholder="Adresse e-mail" autocomplete="email" required>
                        <input type="password" name="password" placeholder="Mot de passe" autocomplete="current-password" required>
                        <button class="button" type="submit">Se connecter</button>
                    <?php endif; ?>
                </form>
                <p class="auth-link">
                    <?php if ($authPage === 'register'): ?>
                        Déjà un compte ? <a href="/login.php">Se connecter</a>
                    <?php else: ?>
                        Pas encore de compte ? <a href="/register.php">Créer un compte</a>
                    <?php endif; ?>
                </p>
            </section>
        </div>
    <?php else: ?>
        <div class="page-heading">
            <div>
                <h1>Backlog de l’équipe</h1>
                <p class="subtitle">Créez des tâches, attribuez-les et faites-les avancer dans le Kanban.</p>
            </div>
        </div>

        <section class="panel create-panel">
            <h2>Nouvelle tâche</h2>
            <form class="task-form" method="POST">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action" value="add_task">
                <input type="text" name="title" placeholder="Titre de la tâche" maxlength="255" required>
                <select name="assignee_id" aria-label="Attribuer à">
                    <option value="">Non attribuée</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= (int) $user['id'] === (int) $_SESSION['user_id'] ? 'selected' : '' ?>>
                            <?= h($user['name']) ?> (<?= h($user['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="button" type="submit">Créer la tâche</button>
                <textarea name="description" placeholder="Description (facultative)" maxlength="5000"></textarea>
            </form>
        </section>

        <section class="kanban-board" aria-label="Backlog Kanban">
            <?php
            $columns = [
                'todo' => 'À faire · Backlog',
                'in_progress' => 'En cours',
                'done' => 'Terminé',
            ];
            foreach ($columns as $status => $label):
            ?>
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
    <?php endif; ?>
</main>

<?php if ($loggedIn): ?>
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    document.querySelectorAll('.task-card').forEach(card => {
        card.addEventListener('dragstart', () => card.classList.add('dragging'));
        card.addEventListener('dragend', () => card.classList.remove('dragging'));
    });

    document.querySelectorAll('.column').forEach(column => {
        column.addEventListener('dragover', event => {
            event.preventDefault();
            column.classList.add('drag-over');
        });
        column.addEventListener('dragleave', () => column.classList.remove('drag-over'));
        column.addEventListener('drop', async event => {
            event.preventDefault();
            column.classList.remove('drag-over');
            const card = document.querySelector('.dragging');
            if (!card) return;

            const list = column.querySelector('.task-list');
            const emptyMessage = list.querySelector('.empty');
            if (emptyMessage) emptyMessage.remove();
            list.appendChild(card);

            try {
                const response = await fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify({ id: card.dataset.id, status: column.dataset.status })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.error || 'Impossible de déplacer cette tâche.');
                }
                window.location.reload();
            } catch (error) {
                window.alert(error.message);
                window.location.reload();
            }
        });
    });
</script>
<?php endif; ?>
</body>
</html>
