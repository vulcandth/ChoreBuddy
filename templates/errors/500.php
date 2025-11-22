<?php

declare(strict_types=1);

$pageTitle = 'Unexpected Error';
$includeNavbar = $includeNavbar ?? false;
require __DIR__ . '/../partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">
                    <p class="text-muted text-uppercase small mb-2">Something went wrong</p>
                    <h1 class="h4 mb-3">We hit a snag</h1>
                    <p class="text-muted">An unexpected error occurred while processing your request. Please try again in a moment. If the problem persists, share the reference code below with a ChoreBuddy admin.</p>
                    <div class="alert alert-light border text-center" role="alert">
                        Reference code: <strong><?= e($errorSupportCode ?? 'N/A') ?></strong>
                    </div>
                    <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                        <a class="btn btn-primary" href="<?= e(appUrl('index.php')) ?>">Return to Home</a>
                        <a class="btn btn-outline-secondary" href="<?= e(appUrl('login.php')) ?>">Go to Login</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../partials/page_end.php'; ?>
