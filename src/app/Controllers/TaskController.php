<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Column;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskValidator;

/**
 * Pages HTML du tableau Kanban (vues serveur).
 * Les nouvelles fonctionnalités (colonnes, édition, importance, multi-assignation) passent par l'API /api/... ;
 * ce contrôleur garde les variables attendues par la vue tasks/index pour qu'elle continue de fonctionner.
 */
final class TaskController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $this->showBoard();
    }

    /** POST /tasks : formulaire de création (champs title, description, assignee_id ou assignee_ids[], priority, column_id). */
    public function store(): void
    {
        $this->requireLogin();
        if (!$this->hasValidFormCsrf()) {
            $this->showBoard('Votre session a expiré. Rechargez la page puis réessayez.', 403);
            return;
        }

        $input = $_POST;
        if (!isset($input['assignee_ids'])) {
            // Ancien formulaire : une seule personne via le champ assignee_id.
            $single = $this->input('assignee_id');
            $input['assignee_ids'] = $single === '' ? [] : [$single];
        }

        $validator = new TaskValidator();
        $data = $validator->validate($input);
        if ($validator->fails()) {
            $this->showBoard($validator->firstError());
            return;
        }

        (new Task())->create($data, (int) Session::userId());
        $this->redirect('/');
    }

    /** POST /tasks/status : déplacement par glisser-déposer, JSON {id, status} où status est l'id de la colonne. */
    public function updateStatus(): void
    {
        if (!$this->hasValidHeaderCsrf()) {
            $this->json(['success' => false, 'error' => 'Jeton de sécurité invalide.'], 403);
        }
        if (!Session::isLoggedIn()) {
            $this->json(['success' => false, 'error' => 'Vous devez être connecté.'], 401);
        }

        $data = json_decode((string) file_get_contents('php://input'), true);
        $taskId = is_array($data) ? TaskValidator::toId($data['id'] ?? null) : null;
        $columnId = is_array($data) ? TaskValidator::toId($data['column_id'] ?? $data['status'] ?? null) : null;
        if ($taskId === null || $columnId === null || !(new Column())->exists($columnId)) {
            $this->json(['success' => false, 'error' => 'Données de déplacement invalides.'], 400);
        }

        $tasks = new Task();
        if (!$tasks->exists($taskId)) {
            $this->json(['success' => false, 'error' => 'Cette tâche n’existe plus.'], 404);
        }
        $tasks->update($taskId, ['column_id' => $columnId]);
        $this->json(['success' => true]);
    }

    /** POST /tasks/{id}/delete : suppression depuis un formulaire HTML (champ caché csrf_token). */
    public function destroy(int $id): void
    {
        $this->requireLogin();
        if (!$this->hasValidFormCsrf()) {
            $this->showBoard('Votre session a expiré. Rechargez la page puis réessayez.', 403);
            return;
        }
        if (!(new Task())->delete($id)) {
            $this->showBoard('Cette tâche n’existe plus.', 404);
            return;
        }
        $this->redirect('/');
    }

    private function showBoard(string $error = '', int $status = 200): void
    {
        $columns = [];
        $tasksByColumn = [];
        foreach ((new Column())->all() as $column) {
            $columns[$column['id']] = $column['name'];
            $tasksByColumn[$column['id']] = [];
        }
        foreach ((new Task())->all() as $task) {
            // Champs « à plat » utilisés par la vue actuelle, en plus des données complètes de la tâche.
            $task['creator_name'] = $task['created_by']['name'] ?? null;
            $task['assignee_name'] = implode(', ', array_column($task['assignees'], 'name')) ?: null;
            $tasksByColumn[$task['column_id']][] = $task;
        }

        $this->render('tasks/index', [
            'title' => 'Taskflow — Backlog',
            'error' => $error,
            'columns' => $columns,
            'tasks' => $tasksByColumn,
            'users' => (new User())->all(),
            'priorities' => Task::PRIORITIES,
            'currentUserId' => Session::userId(),
            'scripts' => ['/assets/js/board.js'],
        ], $status);
    }
}
