<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiController;
use App\Models\Column;
use App\Models\Task;
use App\Models\User;

final class BoardController extends ApiController
{
    /** GET /api/board : tout ce qu'il faut pour afficher le tableau en un seul appel. */
    public function show(): void
    {
        $this->guard();

        $tasksByColumn = [];
        foreach ((new Task())->all() as $task) {
            $tasksByColumn[$task['column_id']][] = $task;
        }
        $columns = array_map(
            static fn (array $column) => $column + ['tasks' => $tasksByColumn[$column['id']] ?? []],
            (new Column())->all()
        );

        $this->ok([
            'columns' => $columns,
            'users' => (new User())->all(),
            'priorities' => self::prioritiesList(),
        ]);
    }

    /** GET /api/users : comptes auxquels une tâche peut être assignée. */
    public function users(): void
    {
        $this->guard();
        $this->ok((new User())->all());
    }

    /** GET /api/priorities : niveaux d'importance, du plus faible au plus fort. */
    public function priorities(): void
    {
        $this->guard();
        $this->ok(self::prioritiesList());
    }

    /** @return list<array{value: string, label: string}> */
    private static function prioritiesList(): array
    {
        return array_map(
            static fn (string $value, string $label) => ['value' => $value, 'label' => $label],
            array_keys(Task::PRIORITIES),
            Task::PRIORITIES
        );
    }
}
