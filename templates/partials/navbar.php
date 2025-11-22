<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';

$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$user = currentUser();
$hasFamily = isLoggedIn() && !empty($_SESSION['family_id']);

if (!function_exists('navActiveClass')) {
    /**
     * Returns ' active' if the current script matches any of the target scripts.
     */
    function navActiveClass(string $currentScript, array $targets): string
    {
        $current = trim(str_replace('\\', '/', $currentScript), '/');

        foreach ($targets as $target) { // check each target
            $normalized = trim(str_replace('\\', '/', $target), '/'); // normalize target path

            if ($normalized === '') { // skip empty targets
                continue;
            }

            $targetLength = strlen($normalized);

            if ($targetLength <= strlen($current) && substr($current, -$targetLength) === $normalized) { // match found
                return ' active';
            }
        }

        return '';
    }
}

$brandTarget = appUrl('login.php');
if (isAdmin()) { // admin logged in
    $brandTarget = appUrl('admin/dashboard.php');
} elseif (isLoggedIn()) { // regular user logged in
    $brandTarget = appUrl('family_dashboard.php');
}
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
    <div class="container">
        <a class="navbar-brand" href="<?= e($brandTarget) ?>">ChoreBuddy</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if (isFamilyRole() && $hasFamily): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['family_dashboard.php']) ?>" href="<?= e(appUrl('family_dashboard.php')) ?>">Family Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['my_chores.php']) ?>" href="<?= e(appUrl('my_chores.php')) ?>">My Chores</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['progress.php']) ?>" href="<?= e(appUrl('progress.php')) ?>">Progress</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['global_chores.php']) ?>" href="<?= e(appUrl('global_chores.php')) ?>">Global Chores</a>
                    </li>
                <?php endif; ?>

                <?php if (isFamilyRole() && !$hasFamily): ?>
                    <?php if (isMember()): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= navActiveClass($currentScript, ['family_create.php']) ?>" href="<?= e(appUrl('family_create.php')) ?>">Create Family</a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['family_join.php']) ?>" href="<?= e(appUrl('family_join.php')) ?>">Join Family</a>
                    </li>
                <?php endif; ?>

                <?php if (isAdmin()): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['admin/dashboard.php']) ?>" href="<?= e(appUrl('admin/dashboard.php')) ?>">Admin Panel</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['admin/users.php']) ?>" href="<?= e(appUrl('admin/users.php')) ?>">User Management</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['admin/analytics.php']) ?>" href="<?= e(appUrl('admin/analytics.php')) ?>">Analytics</a>
                    </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                <?php if (!isLoggedIn()): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['login.php']) ?>" href="<?= e(appUrl('login.php')) ?>">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['register.php']) ?>" href="<?= e(appUrl('register.php')) ?>">Register</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= navActiveClass($currentScript, ['admin_login.php']) ?>" href="<?= e(appUrl('admin_login.php')) ?>">Admin Login</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <span class="nav-link navbar-text">Signed in as <?= e($user['username'] ?? 'User') ?></span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(appUrl('logout.php')) ?>">Logout</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
