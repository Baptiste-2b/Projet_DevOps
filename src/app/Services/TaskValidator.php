<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Column;
use App\Models\Task;
use App\Models\User;

/**
 * Valide et normalise les données d'une tâche, qu'elles viennent de l'API JSON ou d'un formulaire.
 *
 * En création ($partial = false) : title obligatoire, les autres champs prennent leur valeur par défaut.
 * En modification ($partial = true) : seuls les champs présents sont validés et renvoyés.
 */
final class TaskValidator
{
    /** @var array<string, string> champ => message d'erreur */
    private array $errors = [];

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> données propres, à passer à Task::create() ou Task::update()
     */
    public function validate(array $input, bool $partial = false): array
    {
        $this->errors = [];
        $data = [];

        if (!$partial || array_key_exists('title', $input)) {
            $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
            if ($title === '' || mb_strlen($title) > Task::TITLE_MAX_LENGTH) {
                $this->errors['title'] = 'Le titre est obligatoire et ne doit pas dépasser 255 caractères.';
            }
            $data['title'] = $title;
        }

        if (!$partial || array_key_exists('description', $input)) {
            $description = $input['description'] ?? null;
            if ($description !== null && !is_string($description)) {
                $this->errors['description'] = 'La description doit être un texte.';
                $description = null;
            }
            $description = $description === null ? null : trim($description);
            if ($description !== null && mb_strlen($description) > Task::DESCRIPTION_MAX_LENGTH) {
                $this->errors['description'] = 'La description ne doit pas dépasser 5 000 caractères.';
            }
            $data['description'] = $description === '' ? null : $description;
        }

        if (!$partial || array_key_exists('priority', $input)) {
            $priority = $input['priority'] ?? null;
            if ($priority === null || $priority === '') {
                $priority = Task::DEFAULT_PRIORITY;
            }
            if (!is_string($priority) || !array_key_exists($priority, Task::PRIORITIES)) {
                $this->errors['priority'] = 'Importance invalide : valeurs possibles ' . implode(', ', array_keys(Task::PRIORITIES)) . '.';
            }
            $data['priority'] = $priority;
        }

        if (!$partial || array_key_exists('column_id', $input)) {
            $columns = new Column();
            $raw = $input['column_id'] ?? null;
            $columnId = ($raw === null || $raw === '') && !$partial ? $columns->firstId() : self::toId($raw);
            if ($columnId === null || !$columns->exists($columnId)) {
                $this->errors['column_id'] = 'La colonne indiquée n’existe pas.';
            }
            $data['column_id'] = $columnId;
        }

        if (!$partial || array_key_exists('assignee_ids', $input)) {
            $raw = $input['assignee_ids'] ?? [];
            $ids = is_array($raw) ? array_map([self::class, 'toId'], array_values($raw)) : [null];
            if (in_array(null, $ids, true)) {
                $this->errors['assignee_ids'] = 'assignee_ids doit être une liste d’identifiants de comptes.';
            } else {
                $ids = array_values(array_unique($ids));
                if ((new User())->missingIds($ids)) {
                    $this->errors['assignee_ids'] = 'Un des comptes sélectionnés pour l’attribution est invalide.';
                }
            }
            $data['assignee_ids'] = $ids;
        }

        return $data;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return (string) reset($this->errors);
    }

    /** Accepte un entier positif ou sa forme texte ("12"), sinon null. */
    public static function toId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value)) {
            return (int) $value;
        }
        return null;
    }
}
