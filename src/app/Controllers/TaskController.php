<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Task;
use App\Models\User;

/** Tableau Kanban : affichage, création et déplacement des tâches. */
final class TaskController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $this->showBoard();
    }

    public function store(): void
    {
        $this->requireLogin();
        if (!$this->hasValidFormCsrf()) {
            $this->showBoard('Votre session a expiré. Rechargez la page puis réessayez.', 403);
            return;
        }

        $title = trim($this->input('title'));
        $description = trim($this->input('description'));
        $assigneeInput = $this->input('assignee_id');
        $assigneeId = null;

        if ($title === '' || strlen($title) > 255) {
            $this->showBoard('Le titre est obligatoire et ne doit pas dépasser 255 caractères.');
            return;
        }
        if (strlen($description) > 5000) {
            $this->showBoard('La description ne doit pas dépasser 5 000 caractères.');
            return;
        }
        if ($assigneeInput !== '') {
            $assigneeId = filter_var($assigneeInput, FILTER_VALIDATE_INT);
            if (!$assigneeId || !(new User())->exists($assigneeId)) {
                $this->showBoard('Le compte sélectionné pour l’attribution est invalide.');
                return;
            }
        }

        (new Task())->create($title, $description !== '' ? $description : null, Session::userId(), $assigneeId);
        $this->redirect('/');
    }

    /** Point d'API JSON appelé par le glisser-déposer. */
    public function updateStatus(): void
    {
        if (!$this->hasValidHeaderCsrf()) {
            $this->json(['success' => false, 'error' => 'Jeton de sécurité invalide.'], 403);
        }
        if (!Session::isLoggedIn()) {
            $this->json(['success' => false, 'error' => 'Vous devez être connecté.'], 401);
        }

        $data = json_decode((string) file_get_contents('php://input'), true);
        $taskId = is_array($data) ? filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) : false;
        $status = is_array($data) ? ($data['status'] ?? null) : null;
        if (!$taskId || !Task::isValidStatus($status)) {
            $this->json(['success' => false, 'error' => 'Données de déplacement invalides.'], 400);
        }

        if (!(new Task())->updateStatus($taskId, $status)) {
            $this->json(['success' => false, 'error' => 'Cette tâche n’existe plus.'], 404);
        }
        $this->json(['success' => true]);
    }

    private function showBoard(string $error = '', int $status = 200): void
    {
        $this->render('tasks/index', [
            'title' => 'Taskflow — Backlog',
            'error' => $error,
            'columns' => Task::STATUSES,
            'tasks' => (new Task())->allGroupedByStatus(),
            'users' => (new User())->all(),
            'currentUserId' => Session::userId(),
            'scripts' => ['/assets/js/board.js'],
        ], $status);
    }
}
