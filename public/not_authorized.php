<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';

$ctaLabel = 'Go to Login';
$ctaHref = appUrl('login.php');

if (isAdmin()) { // admin role
    $ctaLabel = 'Return to Admin Dashboard';
    $ctaHref = appUrl('admin/dashboard.php');
} elseif (isFamilyRole()) { // family role
    $ctaLabel = 'Return to Family Dashboard';
    $ctaHref = appUrl('family_dashboard.php');
}

$pageTitle = 'Not Authorized';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body text-center">
                    <h1 class="h4 mb-3">Access Restricted</h1>
                    <p class="mb-4">You do not have the required role or family membership to view this page. Please sign in with an authorized account or contact your administrator.</p>
                    <a class="btn btn-primary" href="<?= e($ctaHref) ?>"><?= e($ctaLabel) ?></a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
