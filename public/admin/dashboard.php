<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';
require_once __DIR__ . '/../../config/db.php';

// guard: admin only
requireAdmin();

$pdo = chorebuddyDb();

/**
 * Format a date for admin dashboard display.
 * @param string|null $value
 * @return string
 */
function formatAdminDate(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '—';
    }

    return date('M j, g:i a', $timestamp);
}

// fetch pending global chores
$pendingChoreCount = (int) $pdo->query("SELECT COUNT(*) FROM global_chores WHERE status = 'pending'")->fetchColumn();
$pendingChoresStmt = $pdo->query(
    "SELECT gc.global_chore_id, gc.title, gc.created_at, u.username AS publisher_username
     FROM global_chores gc
     INNER JOIN users u ON u.user_id = gc.published_by_user_id
     WHERE gc.status = 'pending'
     ORDER BY gc.created_at ASC
     LIMIT 5"
);
$pendingChores = $pendingChoresStmt->fetchAll();

// fetch open chore reports
$openReportCount = (int) $pdo->query("SELECT COUNT(*) FROM chore_reports WHERE status = 'open'")->fetchColumn();
$openReportsStmt = $pdo->query(
    "SELECT cr.report_id, cr.created_at, u.username AS reporter_username, gc.title AS chore_title
     FROM chore_reports cr
     INNER JOIN users u ON u.user_id = cr.reporter_user_id
     INNER JOIN global_chores gc ON gc.global_chore_id = cr.global_chore_id
     WHERE cr.status = 'open'
     ORDER BY cr.created_at ASC
     LIMIT 5"
);
$openReports = $openReportsStmt->fetchAll();

// fetch user counts
$totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$activeUsers = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
$globalChoresApproved = (int) $pdo->query("SELECT COUNT(*) FROM global_chores WHERE status = 'approved'")->fetchColumn();

$today = new DateTimeImmutable('today');
$weekStart = $today->sub(new DateInterval('P6D')); // past 7 days including today
$weekStartDate = $weekStart->format('Y-m-d');
$weekEndDate = $today->format('Y-m-d');

// fetch completions in the past week
$completionStmt = $pdo->prepare('SELECT COUNT(*) FROM chore_completions WHERE completed_date BETWEEN :start AND :end');
$completionStmt->execute([
    ':start' => $weekStartDate,
    ':end' => $weekEndDate,
]);
$completionsPastWeek = (int) $completionStmt->fetchColumn();

$adminPageTitle = 'Admin Dashboard';
$adminActiveNav = 'dashboard';
include __DIR__ . '/../../templates/admin/header.php';
?>
<div class="row g-4">
    <div class="col-xxl-6 col-xl-7">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <p class="text-muted small mb-0">Moderation queue</p>
                        <h2 class="h5 mb-0">Pending reviews</h2>
                    </div>
                    <span class="badge bg-warning text-dark"><?= number_format($pendingChoreCount + $openReportCount) ?> open</span>
                </div>
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h6 mb-0">Global chore submissions</h3>
                        <a class="small" href="<?= e(appUrl('admin/global_chores.php')) ?>">Review all (<?= number_format($pendingChoreCount) ?>)</a>
                    </div>
                    <?php if (!$pendingChores): ?>
                        <p class="text-muted small mb-0">No pending submissions—great job keeping the queue clear!</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($pendingChores as $chore): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-start">
                                    <div>
                                        <span class="fw-semibold d-block"><?= e($chore['title']) ?></span>
                                        <span class="text-muted">Submitted by <?= e($chore['publisher_username']) ?> · <?= e(formatAdminDate($chore['created_at'])) ?></span>
                                    </div>
                                    <a class="btn btn-sm btn-outline-primary" href="<?= e(appUrl('admin/global_chores.php?status=pending')) ?>">Review</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h6 mb-0">Chore reports</h3>
                        <a class="small" href="<?= e(appUrl('admin/reports.php')) ?>">Review all (<?= number_format($openReportCount) ?>)</a>
                    </div>
                    <?php if (!$openReports): ?>
                        <p class="text-muted small mb-0">No open reports at the moment.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($openReports as $report): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-start">
                                    <div>
                                        <span class="fw-semibold d-block"><?= e($report['chore_title']) ?></span>
                                        <span class="text-muted">Flagged by <?= e($report['reporter_username']) ?> · <?= e(formatAdminDate($report['created_at'])) ?></span>
                                    </div>
                                    <a class="btn btn-sm btn-outline-primary" href="<?= e(appUrl('admin/reports.php')) ?>">Open</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xxl-3 col-xl-5 col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted small mb-1">Analytics</p>
                <h2 class="h5 mb-3">Snapshot</h2>
                <dl class="row mb-0 small">
                    <dt class="col-6 text-muted">Total users</dt>
                    <dd class="col-6 text-end fw-semibold"><?= number_format($totalUsers) ?> <span class="text-muted fw-normal">(<?= number_format($activeUsers) ?> active)</span></dd>
                    <dt class="col-6 text-muted">Approved global chores</dt>
                    <dd class="col-6 text-end fw-semibold"><?= number_format($globalChoresApproved) ?></dd>
                    <dt class="col-6 text-muted">Completions (7 days)</dt>
                    <dd class="col-6 text-end fw-semibold"><?= number_format($completionsPastWeek) ?></dd>
                    <dt class="col-6 text-muted">Open reports</dt>
                    <dd class="col-6 text-end fw-semibold"><?= number_format($openReportCount) ?></dd>
                </dl>
                <div class="text-end mt-3">
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(appUrl('admin/analytics.php')) ?>">View full analytics</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xxl-3 col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted small mb-1">Shortcuts</p>
                <ul class="list-unstyled mb-0">
                    <li><a href="<?= e(appUrl('admin/users.php')) ?>">Manage users</a></li>
                    <li><a href="<?= e(appUrl('admin/global_chores.php')) ?>">Moderate global chores</a></li>
                    <li><a href="<?= e(appUrl('admin/reports.php')) ?>">Review reports</a></li>
                    <li><a href="<?= e(appUrl('admin/analytics.php')) ?>">Analytics dashboard</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../templates/admin/footer.php'; ?>
