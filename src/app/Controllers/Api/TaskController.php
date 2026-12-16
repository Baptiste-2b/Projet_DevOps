<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiController;
use App\Core\Session;
use App\Models\Task;
use App\Services\TaskValidator;

final class TaskController extends ApiController
{
    /** GET /api/tasks */
    public function index(): void
    {
        $this->guard();
        $this->ok((new Task())->all());
    }

    /** GET /api/tasks/{id} */
    public function show(int $id): void
    {
        $this->guard();
        $task = (new Task())->find($id);
        if ($task === null) {
            $this->fail('Cette tâche n’existe pas.', 404);
        }
        $this->ok($task);
    }

    /** POST /api/tasks  {title, description?, column_id?, priority?, assignee_ids?} */
    public function store(): void
    {
        $this->guard(true);
        $validator = new TaskValidator();
        $data = $validator->validate($this->body());
        if ($validator->fails()) {
            $this->fail($validator->firstError(), 422, $validator->errors());
        }

        $tasks = new Task();
        $this->ok($tasks->find($tasks->create($data, (int) Session::userId())), 201);
    }

    /** PATCH /api/tasks/{id}  n'importe quel sous-ensemble des champs de création */
    public function update(int $id): void
    {
        $this->guard(true);
        $tasks = new Task();
        if (!$tasks->exists($id)) {
            $this->fail('Cette tâche n’existe pas.', 404);
        }

        $validator = new TaskValidator();
        $data = $validator->validate($this->body(), true);
        if ($validator->fails()) {
            $this->fail($validator->firstError(), 422, $validator->errors());
        }

        $tasks->update($id, $data);
        $this->ok($tasks->find($id));
    }

    /** DELETE /api/tasks/{id} */
    public function destroy(int $id): void
    {
        $this->guard(true);
        if (!(new Task())->delete($id)) {
            $this->fail('Cette tâche n’existe pas.', 404);
        }
        $this->ok(['id' => $id, 'deleted' => true]);
    }
}
