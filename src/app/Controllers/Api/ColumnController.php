<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiController;
use App\Models\Column;
use App\Services\TaskValidator;

/** Gestion des colonnes du tableau (« À faire », « En cours », ou toute colonne ajoutée). */
final class ColumnController extends ApiController
{
    /** GET /api/columns */
    public function index(): void
    {
        $this->guard();
        $this->ok((new Column())->all());
    }

    /** POST /api/columns  {name, position?} */
    public function store(): void
    {
        $this->guard(true);
        $body = $this->body();
        $name = $this->validName($body['name'] ?? null);
        $position = array_key_exists('position', $body) ? $this->validPosition($body['position']) : null;

        $columns = new Column();
        $this->ok($columns->find($columns->create($name, $position)), 201);
    }

    /** PATCH /api/columns/{id}  {name?, position?} */
    public function update(int $id): void
    {
        $this->guard(true);
        $columns = new Column();
        if (!$columns->exists($id)) {
            $this->fail('Cette colonne n’existe pas.', 404);
        }
        $body = $this->body();
        $name = array_key_exists('name', $body) ? $this->validName($body['name']) : null;
        $position = array_key_exists('position', $body) ? $this->validPosition($body['position']) : null;

        $columns->update($id, $name, $position);
        $this->ok($columns->find($id));
    }

    /** DELETE /api/columns/{id}  {move_tasks_to?} */
    public function destroy(int $id): void
    {
        $this->guard(true);
        $columns = new Column();
        $column = $columns->find($id);
        if ($column === null) {
            $this->fail('Cette colonne n’existe pas.', 404);
        }
        if ($columns->count() <= 1) {
            $this->fail('Le tableau doit garder au moins une colonne.', 409);
        }

        $body = $this->body();
        $moveTo = null;
        if (array_key_exists('move_tasks_to', $body) && $body['move_tasks_to'] !== null) {
            $moveTo = TaskValidator::toId($body['move_tasks_to']);
            if ($moveTo === null || $moveTo === $id || !$columns->exists($moveTo)) {
                $this->fail('La colonne de destination est invalide.', 422, ['move_tasks_to' => 'Colonne inexistante ou identique à celle supprimée.']);
            }
        }
        if ($column['task_count'] > 0 && $moveTo === null) {
            $this->fail(
                'Cette colonne contient encore des tâches : indiquez move_tasks_to pour les déplacer.',
                409,
                ['move_tasks_to' => 'Obligatoire quand la colonne n’est pas vide.']
            );
        }

        $columns->delete($id, $moveTo);
        $this->ok(['id' => $id, 'deleted' => true, 'moved_tasks_to' => $moveTo]);
    }

    private function validName(mixed $name): string
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '' || mb_strlen($name) > Column::NAME_MAX_LENGTH) {
            $this->fail('Le nom de la colonne est obligatoire (80 caractères maximum).', 422, ['name' => 'Obligatoire, 80 caractères maximum.']);
        }
        return $name;
    }

    private function validPosition(mixed $position): int
    {
        if (!is_int($position) || $position < 0) {
            $this->fail('La position doit être un entier positif ou nul.', 422, ['position' => 'Entier ≥ 0 (0 = première colonne).']);
        }
        return $position;
    }
}
