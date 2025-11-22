<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';

$user = currentUser();
$nextStepLabel = 'Log In';
$nextStepHref = appUrl('login.php');

if ($user) { // logged in
    if (isAdmin()) { // admin user
        $nextStepLabel = 'Go to Admin Dashboard';
        $nextStepHref = appUrl('admin/dashboard.php');
    } else { // regular user
        $nextStepLabel = 'Go to Family Dashboard';
        $nextStepHref = appUrl('family_dashboard.php');
    }
}

$pageTitle = 'ChoreBuddy · Simplify Family Chores';
$bodyClass = 'bg-light';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<section class="container py-5">
    <div class="hero-section p-4 p-lg-5">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <p class="text-uppercase text-muted small mb-2">Side project · ChoreBuddy</p>
                <h1 class="display-5 fw-bold mb-3">Keep chores moving without nagging.</h1>
                <p class="lead text-muted mb-4">Spin up a family space, drop chores in one shared list, and see who actually <i><b>did the thing</b></i> in a few clicks.</p>
                <div class="d-flex flex-wrap gap-3">
                    <a class="btn btn-primary btn-lg" href="<?= e($nextStepHref) ?>"><?= e($nextStepLabel) ?></a>
                    <?php if (!$user): ?>
                        <a class="btn btn-outline-secondary btn-lg" href="<?= e(appUrl('register.php')) ?>">Create Account</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h2 class="h4">What works right now</h2>
                        <ul class="mb-0">
                            <li>Dashboards for owners, managers, members, and admins so everyone sees their stuff.</li>
                            <li>Family groups with shared chore assignments plus quick progress snapshots.</li>
                            <li>One-click publishing to a global chore board with reporting and moderation.</li>
                            <li>Lightweight analytics so you can brag about doing dishes.</li>
                        </ul>
                    </div>
                </div>
                <p class="text-muted mt-3 mb-0">This is a class project. Please don't run your real household on it (<i>yet</i>).</p>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
