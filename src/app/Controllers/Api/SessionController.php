<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiController;
use App\Core\Session;

final class SessionController extends ApiController
{
    /** GET /api/me : utilisateur connecté + jeton CSRF à renvoyer dans X-CSRF-Token. */
    public function me(): void
    {
        $this->guard();
        $this->ok([
            'user' => ['id' => Session::userId(), 'name' => Session::userName()],
            'csrf_token' => Session::csrfToken(),
        ]);
    }
}
