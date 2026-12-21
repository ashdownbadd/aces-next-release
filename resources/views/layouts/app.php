<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="google" content="notranslate">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars((string) ($title ?? 'ACES'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Syne:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- Font Awesome 6: required by the project's fas/fa-* icon references. -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <link
        rel="stylesheet"
        href="<?= htmlspecialchars($view->asset('css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($view->asset('css/member-create.css'), ENT_QUOTES, 'UTF-8') ?>">

</head>

<body data-base-path="<?= htmlspecialchars($view->basePath(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="app">

        <?= $view->partial('partials.header') ?>

        <main class="app__content">
            <?= $content ?>
        </main>

    </div>

    <script src="<?= htmlspecialchars($view->asset('js/wizard.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($view->asset('js/live-search.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($view->asset('js/app.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($view->asset('js/critical-action.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($view->asset('js/dashboard.js'), ENT_QUOTES, 'UTF-8') ?>"></script>

</body>

</html>
