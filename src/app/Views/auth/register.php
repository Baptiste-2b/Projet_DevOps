<?php /** @var string $csrfToken */ ?>
<div class="auth-layout">
    <section class="auth-card">
        <h1>Créer un compte</h1>
        <p>Inscrivez-vous pour créer des tâches et les attribuer à vous-même ou à un membre de l’équipe.</p>
        <form method="POST" action="/register">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <input type="text" name="name" placeholder="Nom affiché" autocomplete="name" maxlength="80" required>
            <input type="email" name="email" placeholder="Adresse e-mail" autocomplete="email" required>
            <input type="password" name="password" placeholder="Mot de passe (<?= PASSWORD_MIN_LENGTH ?> caractères minimum)" autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
            <input type="password" name="password_confirm" placeholder="Confirmer le mot de passe" autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
            <button class="button" type="submit">Créer mon compte</button>
        </form>
        <p class="auth-link">Déjà un compte ? <a href="/login">Se connecter</a></p>
    </section>
</div>
