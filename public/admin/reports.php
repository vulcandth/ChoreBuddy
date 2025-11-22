<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';
require_once __DIR__ . '/../../config/db.php';
requireAdmin();

$pdo = chorebuddyDb();
$currentAdmin = currentUser();
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$statusOptions = ['open', 'reviewed', 'dismissed', 'action_taken'];
$statusFilter = $_GET['status'] ?? 'open';
if ($statusFilter !== 'all' && !in_array($statusFilter, $statusOptions, true)) {
    $statusFilter = 'open';
}

$search = trim($_GET['search'] ?? '');
$viewReportId = isset($_GET['view']) ? max(0, (int) $_GET['view']) : 0;

$filterParams = [];
if ($search !== '') {
    $filterParams['search'] = $search;
}
if ($statusFilter !== 'open') {
    $filterParams['status'] = $statusFilter;
}
if ($viewReportId) {
    $filterParams['view'] = $viewReportId;
}
$filterQueryString = $filterParams ? '?' . http_build_query($filterParams) : '';

function excerpt(?string $text, int $max = 120): string
{
    $text = trim($text ?? '');
    if ($text === '') {
        return '—';
    }

    if (mb_strlen($text) <= $max) {
        return $text;
    }

    return rtrim(mb_substr($text, 0, $max - 1)) . '…';
}

function resolvedTimestampForStatus(string $status): ?string
{
    return $status === 'open' ? null : date('Y-m-d H:i:s');
}

$viewReport = null;
$viewErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // handle form actions
    $action = $_POST['action'] ?? '';
    $reportId = isset($_POST['report_id']) ? (int) $_POST['report_id'] : 0;
    $returnQuery = $_POST['return_query'] ?? '';
    if ($returnQuery === '' || $returnQuery[0] !== '?') { // sanitize return query
        $returnQuery = '';
    }

    if ($reportId <= 0) { // invalid report ID
        redirectWithFlash('danger', 'Invalid report selection.', $returnQuery);
    }

    // fetch the report
    $reportStmt = $pdo->prepare('SELECT cr.*, gc.title, gc.status AS chore_status, gc.global_chore_id
        FROM chore_reports cr
        INNER JOIN global_chores gc ON gc.global_chore_id = cr.global_chore_id
        WHERE cr.report_id = :id');
    $reportStmt->execute([':id' => $reportId]);
    $report = $reportStmt->fetch();

    if (!$report) { // report not found
        redirectWithFlash('danger', 'Report not found.', $returnQuery);
    }

    if ($action === 'update_status') { // try to update report status
        $targetStatus = $_POST['target_status'] ?? '';
        if (!in_array($targetStatus, $statusOptions, true)) { // invalid status
            redirectWithFlash('danger', 'Unknown status request.', $returnQuery);
        }

        $resolvedAt = resolvedTimestampForStatus($targetStatus);
        // update the report status
        $update = $pdo->prepare('UPDATE chore_reports SET status = :status, resolved_at = :resolved WHERE report_id = :id');
        $update->execute([
            ':status' => $targetStatus,
            ':resolved' => $resolvedAt,
            ':id' => $reportId,
        ]);

        $label = $targetStatus === 'action_taken' ? 'marked as action taken' : 'updated';
        redirectWithFlash('success', 'Report ' . $label . '.', $returnQuery);
    } elseif ($action === 'reject_chore') { // try to reject the reported chore
        if ($report['chore_status'] === 'rejected') { // chore already rejected
            redirectWithFlash('info', 'Global chore already rejected.', $returnQuery);
        }

        $pdo->beginTransaction();
        try { // begin transaction for rejecting chore and updating report
            $reject = $pdo->prepare("UPDATE global_chores SET status = 'rejected', approved_by_admin_id = :admin WHERE global_chore_id = :id");
            $reject->execute([
                ':admin' => $currentAdmin['user_id'] ?? null,
                ':id' => $report['global_chore_id'],
            ]);

            $updateReport = $pdo->prepare("UPDATE chore_reports SET status = 'action_taken', resolved_at = :resolved WHERE report_id = :id");
            $updateReport->execute([
                ':resolved' => date('Y-m-d H:i:s'),
                ':id' => $reportId,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            redirectWithFlash('danger', 'Failed to reject the chore: ' . $e->getMessage(), $returnQuery);
        }

        redirectWithFlash('success', 'Global chore rejected and report marked as action taken.', $returnQuery);
    } else {
        redirectWithFlash('danger', 'Unknown action requested.', $returnQuery);
    }
}

if ($viewReportId) { // load detailed view of a specific report
    $viewStmt = $pdo->prepare('SELECT cr.*, gc.title AS chore_title, gc.status AS chore_status, gc.global_chore_id,
            reporter.username AS reporter_username, reporter.role AS reporter_role,
            publisher.username AS publisher_username
        FROM chore_reports cr
        INNER JOIN global_chores gc ON gc.global_chore_id = cr.global_chore_id
        INNER JOIN users reporter ON reporter.user_id = cr.reporter_user_id
        INNER JOIN users publisher ON publisher.user_id = gc.published_by_user_id
        WHERE cr.report_id = :id');
    $viewStmt->execute([':id' => $viewReportId]);
    $viewReport = $viewStmt->fetch() ?: null;
    if (!$viewReport) {
        $viewErrors['general'] = 'Unable to load the selected report.';
    }
}

$statusCounts = ['open' => 0, 'reviewed' => 0, 'dismissed' => 0, 'action_taken' => 0];
$countStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM chore_reports GROUP BY status');
foreach ($countStmt as $row) {
    $statusCounts[$row['status']] = (int) $row['total'];
}
$totalReports = array_sum($statusCounts);

// fetch recently resolved reports
$recentResolved = $pdo->query("SELECT cr.report_id, cr.status, cr.resolved_at, gc.title FROM chore_reports cr
    INNER JOIN global_chores gc ON gc.global_chore_id = cr.global_chore_id
    WHERE cr.status <> 'open'
    ORDER BY cr.resolved_at DESC
    LIMIT 5")->fetchAll();

// fetch report list with filters
// use WHERE 1=1 to simplify dynamic query building
$listQuery = 'SELECT cr.report_id, cr.reason, cr.status, cr.created_at, cr.resolved_at,
        gc.title AS chore_title, gc.global_chore_id, gc.status AS chore_status,
        reporter.username AS reporter_username, reporter.role AS reporter_role
    FROM chore_reports cr
    INNER JOIN global_chores gc ON gc.global_chore_id = cr.global_chore_id
    INNER JOIN users reporter ON reporter.user_id = cr.reporter_user_id
    WHERE 1=1';
$listParams = [];

if ($search !== '') {
    $listQuery .= ' AND (gc.title LIKE :search_title OR reporter.username LIKE :search_reporter OR cr.reason LIKE :search_reason)';
    $keyword = '%' . $search . '%';
    $listParams[':search_title'] = $keyword;
    $listParams[':search_reporter'] = $keyword;
    $listParams[':search_reason'] = $keyword;
}

if ($statusFilter !== 'all') {
    $listQuery .= ' AND cr.status = :status';
    $listParams[':status'] = $statusFilter;
}

$listQuery .= ' ORDER BY cr.created_at DESC LIMIT 100';

$reportsStmt = $pdo->prepare($listQuery);
$reportsStmt->execute($listParams);
$reports = $reportsStmt->fetchAll();

$adminPageTitle = 'Chore Reports';
$adminActiveNav = 'reports';
include __DIR__ . '/../../templates/admin/header.php';
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Open reports</p>
                <h2 class="mb-0"><?= number_format($statusCounts['open']) ?></h2>
                <p class="small text-muted mb-0">Need attention</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Reviewed</p>
                <h2 class="mb-0"><?= number_format($statusCounts['reviewed']) ?></h2>
                <p class="small text-muted mb-0">Pending final action</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Action taken</p>
                <h2 class="mb-0"><?= number_format($statusCounts['action_taken']) ?></h2>
                <p class="small text-muted mb-0">Resolved with changes</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Dismissed</p>
                <h2 class="mb-0"><?= number_format($statusCounts['dismissed']) ?></h2>
                <p class="small text-muted mb-0">Out of <?= number_format($totalReports) ?> reports</p>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <form class="row g-3 align-items-end" method="get" action="<?= e(appUrl('admin/reports.php')) ?>">
                    <div class="col-md-6">
                        <label for="search" class="form-label">Search</label>
                        <input type="text" name="search" id="search" class="form-control" value="<?= e($search) ?>" placeholder="Chore title, reporter, or reason">
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="open"<?= $statusFilter === 'open' ? ' selected' : '' ?>>Open</option>
                            <option value="reviewed"<?= $statusFilter === 'reviewed' ? ' selected' : '' ?>>Reviewed</option>
                            <option value="dismissed"<?= $statusFilter === 'dismissed' ? ' selected' : '' ?>>Dismissed</option>
                            <option value="action_taken"<?= $statusFilter === 'action_taken' ? ' selected' : '' ?>>Action Taken</option>
                            <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All statuses</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary">Apply</button>
                    </div>
                    <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                        <span class="text-muted small">Showing <?= number_format(count($reports)) ?> record(s).</span>
                        <?php if ($filterQueryString !== ''): ?>
                            <a class="btn btn-link btn-sm" href="<?= e(appUrl('admin/reports.php')) ?>">Reset filters</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Global Chore</th>
                                <th>Reporter</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Submitted</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$reports): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No reports match the selected filters.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($reports as $report): ?>
                                <?php
                                    $statusBadge = [
                                        'open' => 'bg-warning text-dark',
                                        'reviewed' => 'bg-info text-dark',
                                        'dismissed' => 'bg-secondary',
                                        'action_taken' => 'bg-success',
                                    ][$report['status']] ?? 'bg-secondary';
                                $viewParams = $filterParams;
                                $viewParams['view'] = $report['report_id'];
                                $viewLink = appUrl('admin/reports.php') . '?' . http_build_query($viewParams);
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($report['chore_title']) ?></div>
                                        <div class="text-muted small">Chore status: <?= ucfirst($report['chore_status']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($report['reporter_username']) ?></div>
                                        <div class="text-muted small">Role: <?= e(roleLabel($report['reporter_role'])) ?></div>
                                    </td>
                                    <td><?= e(excerpt($report['reason'])) ?></td>
                                    <td><span class="badge <?= $statusBadge ?>"><?= ucfirst(str_replace('_', ' ', $report['status'])) ?></span></td>
                                    <td>
                                        <div class="small text-muted">Created <?= e(formatDateTime($report['created_at'])) ?></div>
                                        <?php if ($report['resolved_at']): ?>
                                            <div class="small text-muted">Updated <?= e(formatDateTime($report['resolved_at'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= e($viewLink) ?>">View</a>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="target_status" value="reviewed">
                                            <input type="hidden" name="report_id" value="<?= (int) $report['report_id'] ?>">
                                            <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-info" <?= $report['status'] === 'reviewed' ? 'disabled' : '' ?>>Review</button>
                                        </form>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="target_status" value="dismissed">
                                            <input type="hidden" name="report_id" value="<?= (int) $report['report_id'] ?>">
                                            <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" <?= $report['status'] === 'dismissed' ? 'disabled' : '' ?>>Dismiss</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 mb-3">Recently Resolved</h2>
                <?php if (!$recentResolved): ?>
                    <p class="text-muted small mb-0">No resolved reports yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($recentResolved as $item): ?>
                            <li class="mb-3">
                                <div class="fw-semibold"><?= e($item['title']) ?></div>
                                <div class="text-muted small"><?= ucfirst(str_replace('_', ' ', $item['status'])) ?> <?= e(formatDateTime($item['resolved_at'])) ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Report Details</h2>
                <?php if (isset($viewErrors['general'])): ?>
                    <div class="alert alert-danger"><?= e($viewErrors['general']) ?></div>
                <?php endif; ?>
                <?php if ($viewReport): ?>
                    <p class="text-muted small">Chore: <strong><?= e($viewReport['chore_title']) ?></strong></p>
                    <p class="text-muted small">Reporter: <strong><?= e($viewReport['reporter_username']) ?></strong> (<?= e(roleLabel($viewReport['reporter_role'])) ?>)</p>
                    <div class="mb-3">
                        <label class="form-label small text-uppercase text-muted">Reason</label>
                        <div class="border rounded p-2 bg-light small" style="min-height: 120px; white-space: pre-wrap;"><?= e($viewReport['reason']) ?></div>
                    </div>
                    <div class="mb-3">
                        <span class="badge bg-secondary">Chore status: <?= ucfirst($viewReport['chore_status']) ?></span>
                        <div class="small text-muted">Submitted <?= e(formatDateTime($viewReport['created_at'])) ?></div>
                        <?php if ($viewReport['resolved_at']): ?>
                            <div class="small text-muted">Updated <?= e(formatDateTime($viewReport['resolved_at'])) ?></div>
                        <?php endif; ?>
                    </div>
                    <form method="post" class="d-grid gap-2 mb-2">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="report_id" value="<?= (int) $viewReport['report_id'] ?>">
                        <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                        <div class="d-grid gap-2">
                            <button type="submit" name="target_status" value="reviewed" class="btn btn-outline-info" <?= $viewReport['status'] === 'reviewed' ? 'disabled' : '' ?>>Mark Reviewed</button>
                            <button type="submit" name="target_status" value="action_taken" class="btn btn-outline-success" <?= $viewReport['status'] === 'action_taken' ? 'disabled' : '' ?>>Mark Action Taken</button>
                            <button type="submit" name="target_status" value="dismissed" class="btn btn-outline-secondary" <?= $viewReport['status'] === 'dismissed' ? 'disabled' : '' ?>>Dismiss</button>
                            <button type="submit" name="target_status" value="open" class="btn btn-outline-warning" <?= $viewReport['status'] === 'open' ? 'disabled' : '' ?>>Reopen</button>
                        </div>
                    </form>
                    <form method="post" class="d-grid gap-2">
                        <input type="hidden" name="action" value="reject_chore">
                        <input type="hidden" name="report_id" value="<?= (int) $viewReport['report_id'] ?>">
                        <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Reject the global chore and mark this report as action taken?');" <?= $viewReport['chore_status'] === 'rejected' ? 'disabled' : '' ?>>Reject global chore</button>
                    </form>
                    <div class="mt-3 text-end">
                        <a class="btn btn-link btn-sm" href="<?= e(appUrl('admin/global_chores.php') . '?edit=' . (int) $viewReport['global_chore_id']) ?>">View chore submission</a>
                    </div>
                <?php else: ?>
                    <p class="text-muted small mb-0">Select a report from the table and click <strong>View</strong> to load details here.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../templates/admin/footer.php'; ?>
