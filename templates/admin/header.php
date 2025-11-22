<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';

$adminPageTitle = $adminPageTitle ?? 'Admin Panel';
$adminActiveNav = $adminActiveNav ?? '';
$user = currentUser();

$adminNavItems = [
    'dashboard' => ['label' => 'Dashboard', 'path' => appUrl('admin/dashboard.php')],
    'users' => ['label' => 'User Management', 'path' => appUrl('admin/users.php')],
    'global-chores' => ['label' => 'Global Chore Moderation', 'path' => appUrl('admin/global_chores.php')],
    'reports' => ['label' => 'Chore Reports', 'path' => appUrl('admin/reports.php')],
    'analytics' => ['label' => 'Analytics', 'path' => appUrl('admin/analytics.php')],
];

/**
 * Returns the appropriate nav link class based on active state.
 */
function adminNavClass(string $key, string $active): string
{
    return $key === $active ? 'nav-link active' : 'nav-link';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= e($adminPageTitle) ?> | ChoreBuddy Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="<?= e(appUrl('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?= e(appUrl('admin/dashboard.php')) ?>">ChoreBuddy Admin</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminTopNav" aria-controls="adminTopNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="adminTopNav">
            <div class="ms-auto d-flex flex-column flex-lg-row align-items-lg-center gap-2 text-white-50 small">
                <span>Signed in as <?= e($user['username'] ?? 'Admin') ?></span>
                <a class="btn btn-outline-light btn-sm" href="<?= e(appUrl('logout.php')) ?>">Logout</a>
            </div>
        </div>
    </div>
</nav>
<div class="bg-white border-bottom shadow-sm">
    <div class="container py-2">
        <div class="nav nav-pills flex-wrap gap-2">
            <?php foreach ($adminNavItems as $key => $item): ?>
                <a class="<?= adminNavClass($key, $adminActiveNav) ?>" href="<?= e($item['path']) ?>">
                    <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<main class="container py-4">
