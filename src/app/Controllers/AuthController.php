<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\User;

/** Inscription, connexion et déconnexion. */
final class AuthController extends Controller
{
    private const SESSION_EXPIRED = 'Votre session a expiré. Rechargez la page puis réessayez.';

    public function showLogin(): void
    {
        $this->requireGuest();
        $this->render('auth/login', ['title' => 'Connexion — Taskflow']);
    }

    public function login(): void
    {
        $this->requireGuest();
        if (!$this->hasValidFormCsrf()) {
            $this->render('auth/login', ['title' => 'Connexion — Taskflow', 'error' => self::SESSION_EXPIRED], 403);
            return;
        }

        $email = strtolower(trim($this->input('email')));
        $user = (new User())->findByEmail($email);
        if (!$user || !password_verify($this->input('password'), $user['password_hash'])) {
            $this->render('auth/login', [
                'title' => 'Connexion — Taskflow',
                'error' => 'Adresse e-mail ou mot de passe incorrect.',
            ]);
            return;
        }

        Session::login((int) $user['id'], $user['name']);
        $this->redirect('/');
    }

    public function showRegister(): void
    {
        $this->requireGuest();
        $this->render('auth/register', ['title' => 'Créer un compte — Taskflow']);
    }

    public function register(): void
    {
        $this->requireGuest();
        $view = ['title' => 'Créer un compte — Taskflow'];
        if (!$this->hasValidFormCsrf()) {
            $this->render('auth/register', $view + ['error' => self::SESSION_EXPIRED], 403);
            return;
        }

        $name = trim($this->input('name'));
        $email = strtolower(trim($this->input('email')));
        $password = $this->input('password');
        $users = new User();

        // Règles (nom, e-mail, longueur du mot de passe, confirmation) : lib/validation.php,
        // testées par PHPUnit. Seule l'unicité de l'e-mail demande la base.
        $error = \validateRegistration($name, $email, $password, $this->input('password_confirm'))
            ?? ($users->emailExists($email) ? 'Un compte existe déjà avec cette adresse e-mail.' : '');
        if ($error !== '') {
            $this->render('auth/register', $view + ['error' => $error]);
            return;
        }

        Session::login($users->create($name, $email, $password), $name);
        $this->redirect('/');
    }

    public function logout(): void
    {
        if ($this->hasValidFormCsrf()) {
            Session::logout();
        }
        $this->redirect('/');
    }
}
