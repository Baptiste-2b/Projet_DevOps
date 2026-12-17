<?php
declare(strict_types=1);

/**
 * Règles de validation de l'application, sans accès à la base :
 * elles sont testées par PHPUnit (tests/ValidationTest.php).
 */

const PASSWORD_MIN_LENGTH = 12;
const TASK_STATUSES = ['todo', 'in_progress', 'done'];

/** Renvoie le message d'erreur à afficher, ou null si l'inscription est valide. */
function validateRegistration(string $name, string $email, string $password, string $passwordConfirm): ?string
{
    if ($name === '' || strlen($name) > 80 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Indiquez un nom (80 caractères maximum) et une adresse e-mail valide.';
    }
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'Le mot de passe doit contenir au moins ' . PASSWORD_MIN_LENGTH . ' caractères.';
    }
    if ($password !== $passwordConfirm) {
        return 'Les mots de passe ne correspondent pas.';
    }
    return null;
}

/** Renvoie le message d'erreur à afficher, ou null si la tâche est valide. */
function validateTask(string $title, string $description): ?string
{
    if ($title === '' || strlen($title) > 255) {
        return 'Le titre est obligatoire et ne doit pas dépasser 255 caractères.';
    }
    if ($description !== '' && strlen($description) > 5000) {
        return 'La description ne doit pas dépasser 5 000 caractères.';
    }
    return null;
}

function isValidTaskStatus(mixed $status): bool
{
    return in_array($status, TASK_STATUSES, true);
}
