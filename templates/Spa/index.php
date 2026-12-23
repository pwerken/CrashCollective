<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta
        name="csrf-token"
        content="<?= h((string)$this->getRequest()->getAttribute('csrfToken')) ?>"
    >
    <meta name="app-version" content="<?= h($appVersion) ?>">
    <title>CrashCollective</title>
    <link rel="icon" type="image/svg+xml" href="/branding/crash-collective.svg">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
    <div id="app"></div>
    <script type="module" src="/assets/app.js"></script>
</body>
</html>
