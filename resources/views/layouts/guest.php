<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="google" content="notranslate">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars((string) ($title ?? 'ACES'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>


    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Syne:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="<?= htmlspecialchars($view->asset('css/app.css'), ENT_QUOTES, 'UTF-8') ?>">

</head>

<body data-base-path="<?= htmlspecialchars($view->basePath(), ENT_QUOTES, 'UTF-8') ?>">

    <?= $content ?>

    <script src="<?= htmlspecialchars($view->asset('js/app.js'), ENT_QUOTES, 'UTF-8') ?>"></script>

</body>

</html>