<?php
/**
 * @var string $title
 * @var string $content
 * @var string $csrfToken
 * @var string|null $userName
 * @var string $error
 * @var list<string> $scripts
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h($csrfToken) ?>">
    <title><?= h($title) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="brand">Task<span>flow</span><small class="version" title="Version déployée"><?= h(appVersion()) ?></small></div>
    <?php if ($userName !== null): ?>
        <div class="user-menu">
            <span>Connecté·e en tant que <strong><?= h($userName) ?></strong></span>
            <form class="inline-form" method="POST" action="/logout">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <button class="button button-secondary" type="submit">Déconnexion</button>
            </form>
        </div>
    <?php endif; ?>
</header>

<main class="page">
    <?php if ($error !== ''): ?>
        <div class="alert" role="alert"><?= h($error) ?></div>
    <?php endif; ?>

    <?= $content ?>
</main>

<?php foreach ($scripts as $script): ?>
    <script src="<?= h($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
