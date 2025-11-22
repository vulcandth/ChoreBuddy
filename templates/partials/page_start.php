<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';

$pageTitle = $pageTitle ?? 'ChoreBuddy';
$titleHasBrand = stripos($pageTitle, 'ChoreBuddy') !== false;
$fullTitle = $titleHasBrand ? $pageTitle : trim($pageTitle . ' | ChoreBuddy');
$bodyClass = trim(($bodyClass ?? 'bg-light') . ' d-flex flex-column min-vh-100');
$includeNavbar = $includeNavbar ?? true;
$extraHead = $extraHead ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= e($fullTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="<?= e(appUrl('assets/css/app.css')) ?>" rel="stylesheet">
    <?= $extraHead ?>
</head>
<body class="<?= e($bodyClass) ?>">
<?php if ($includeNavbar): ?>
    <?php include __DIR__ . '/navbar.php'; ?>
<?php endif; ?>
<main class="flex-grow-1">
