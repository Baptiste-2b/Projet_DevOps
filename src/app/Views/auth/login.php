<?php /** @var string $csrfToken */ ?>
<div class="auth-layout">
    <section class="auth-card">
        <h1>Bienvenue sur Taskflow</h1>
        <p>Connectez-vous pour retrouver le backlog partagé et suivre les tâches de votre équipe.</p>
        <form method="POST" action="/login">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <input type="email" name="email" placeholder="Adresse e-mail" autocomplete="email" required>
            <input type="password" name="password" placeholder="Mot de passe" autocomplete="current-password" required>
            <button class="button" type="submit">Se connecter</button>
        </form>
        <p class="auth-link">Pas encore de compte ? <a href="/register">Créer un compte</a></p>
    </section>
</div>
