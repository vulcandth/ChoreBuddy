<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';
require_once __DIR__ . '/../../config/db.php';

// guard: admin only
requireAdmin();

$pdo = chorebuddyDb();
$currentAdmin = currentUser();
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$statusOptions = ['pending', 'approved', 'rejected'];
$statusFilter = $_GET['status'] ?? 'pending';
if ($statusFilter !== 'all' && !in_array($statusFilter, $statusOptions, true)) {
    $statusFilter = 'pending';
}

$search = trim($_GET['search'] ?? '');

$filterQueryParams = [];
if ($search !== '') {
    $filterQueryParams['search'] = $search;
}
if ($statusFilter !== 'pending') {
    $filterQueryParams['status'] = $statusFilter;
}
$filterQueryString = $filterQueryParams ? '?' . http_build_query($filterQueryParams) : '';

/**
 * Create a short excerpt from a longer text.
 * @param string|null $text
 * @param int $max
 * @return string
 */
function excerpt(?string $text, int $max = 140): string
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

$editChoreId = isset($_GET['edit']) ? max(0, (int) $_GET['edit']) : 0;
$editChore = null;
$editErrors = [];
$editFormData = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // handle form submissions
    $action = $_POST['action'] ?? '';
    $choreId = isset($_POST['chore_id']) ? (int) $_POST['chore_id'] : 0;
    $returnQuery = $_POST['return_query'] ?? '';
    if ($returnQuery === '' || $returnQuery[0] !== '?') { // sanitize return query
        $returnQuery = '';
    }

    if ($choreId <= 0) { // invalid chore ID
        redirectWithFlash('danger', 'Invalid chore selection.', $returnQuery);
    }

    // fetch the target chore
    $stmt = $pdo->prepare('SELECT * FROM global_chores WHERE global_chore_id = :id');
    $stmt->execute([':id' => $choreId]);
    $targetChore = $stmt->fetch();

    if (!$targetChore) { // chore not found
        redirectWithFlash('danger', 'Chore not found.', $returnQuery);
    }

    if ($action === 'approve') { // try to approve the chore
        if ($targetChore['status'] === 'approved') { // check if already approved
            redirectWithFlash('info', 'This chore is already approved.', $returnQuery);
        }

        // approve the chore
        $update = $pdo->prepare("UPDATE global_chores SET status = 'approved', approved_by_admin_id = :admin_id WHERE global_chore_id = :id");
        $update->execute([
            ':admin_id' => $currentAdmin['user_id'] ?? null,
            ':id' => $choreId,
        ]);

        redirectWithFlash('success', 'Chore approved and ready for families.', $returnQuery);
    } elseif ($action === 'reject') { // try to reject the chore
        if ($targetChore['status'] === 'rejected') { // check if already rejected
            redirectWithFlash('info', 'This chore is already rejected.', $returnQuery);
        }

        // reject the chore
        $update = $pdo->prepare("UPDATE global_chores SET status = 'rejected', approved_by_admin_id = :admin_id WHERE global_chore_id = :id");
        $update->execute([
            ':admin_id' => $currentAdmin['user_id'] ?? null,
            ':id' => $choreId,
        ]);

        redirectWithFlash('success', 'Chore rejected.', $returnQuery);
    } elseif ($action === 'edit_chore') { // try to edit the chore
        $editChoreId = $choreId;
        $editFormData = [
            'title' => trim($_POST['title'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'default_points' => trim($_POST['default_points'] ?? ''),
        ];

        if ($editFormData['title'] === '' || mb_strlen($editFormData['title']) > 120) { // validate title length
            $editErrors['title'] = 'Provide a title up to 120 characters.';
        }

        if ($editFormData['description'] === '') { // validate description is not empty
            $editErrors['description'] = 'Description is required.';
        }

        $points = filter_var($editFormData['default_points'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($points === false) { // validate points range
            $editErrors['default_points'] = 'Points must be between 1 and 1000.';
        }

        if ($editErrors) { // check for validation errors
            $editChore = array_merge($targetChore, $editFormData);
        } else {
            // perform the update
            $update = $pdo->prepare('UPDATE global_chores SET title = :title, description = :description, default_points = :points WHERE global_chore_id = :id');
            $update->execute([
                ':title' => $editFormData['title'],
                ':description' => $editFormData['description'],
                ':points' => $points,
                ':id' => $choreId,
            ]);

            redirectWithFlash('success', 'Chore details updated.', $returnQuery);
        }
    } else {
        redirectWithFlash('danger', 'Unknown action requested.', $returnQuery);
    }
}

if ($editChoreId && $editChore === null) { // load chore for editing if not already loaded
    $stmt = $pdo->prepare('SELECT * FROM global_chores WHERE global_chore_id = :id');
    $stmt->execute([':id' => $editChoreId]);
    $editChore = $stmt->fetch() ?: null;
    if (!$editChore && !$editErrors) {
        $editErrors['general'] = 'Unable to load the selected chore.';
    }
}

$statusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
$countsStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM global_chores GROUP BY status');
foreach ($countsStmt as $row) { // populate status counts
    $statusCounts[$row['status']] = (int) $row['total'];
}
$totalChores = array_sum($statusCounts);

// fetch recently moderated chores
$recentModerated = $pdo->query("SELECT gc.title, gc.status, gc.updated_at, approver.username AS admin_username
    FROM global_chores gc
    LEFT JOIN users approver ON approver.user_id = gc.approved_by_admin_id
    WHERE gc.status IN ('approved','rejected')
    ORDER BY gc.updated_at DESC
    LIMIT 5")->fetchAll();

// list of global chores in moderation view.
// uses WHERE 1=1 so that dynamic filters can be appended easily.
$listQuery = 'SELECT gc.global_chore_id, gc.title, gc.description, gc.default_points, gc.status, gc.created_at, gc.updated_at,
        publisher.username AS publisher_username, publisher.role AS publisher_role,
        approver.username AS approver_username
    FROM global_chores gc
    INNER JOIN users publisher ON publisher.user_id = gc.published_by_user_id
    LEFT JOIN users approver ON approver.user_id = gc.approved_by_admin_id
    WHERE 1=1';
$listParams = [];

if ($search !== '') { // apply search filter
    $listQuery .= ' AND (gc.title LIKE :search_title OR publisher.username LIKE :search_publisher)';
    $keyword = '%' . $search . '%';
    $listParams[':search_title'] = $keyword;
    $listParams[':search_publisher'] = $keyword;
}

if ($statusFilter !== 'all') { // apply status filter
    $listQuery .= ' AND gc.status = :status';
    $listParams[':status'] = $statusFilter;
}

$listQuery .= ' ORDER BY gc.created_at DESC LIMIT 100';

$listStmt = $pdo->prepare($listQuery);
$listStmt->execute($listParams);
$chores = $listStmt->fetchAll();

$adminPageTitle = 'Global Chore Moderation';
$adminActiveNav = 'global-chores';
include __DIR__ . '/../../templates/admin/header.php';
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Pending submissions</p>
                <h2 class="mb-0"><?= number_format($statusCounts['pending']) ?></h2>
                <p class="small text-muted mb-0">Awaiting decision</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Approved</p>
                <h2 class="mb-0"><?= number_format($statusCounts['approved']) ?></h2>
                <p class="small text-muted mb-0">Available to families</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Rejected</p>
                <h2 class="mb-0"><?= number_format($statusCounts['rejected']) ?></h2>
                <p class="small text-muted mb-0">Out of <?= number_format($totalChores) ?> total submissions</p>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <form class="row g-3 align-items-end" method="get" action="<?= e(appUrl('admin/global_chores.php')) ?>">
                    <div class="col-md-6">
                        <label for="search" class="form-label">Search</label>
                        <input type="text" name="search" id="search" class="form-control" value="<?= e($search) ?>" placeholder="Title or publisher">
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Pending</option>
                            <option value="approved"<?= $statusFilter === 'approved' ? ' selected' : '' ?>>Approved</option>
                            <option value="rejected"<?= $statusFilter === 'rejected' ? ' selected' : '' ?>>Rejected</option>
                            <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All statuses</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary">Apply</button>
                    </div>
                    <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                        <span class="text-muted small">Showing <?= number_format(count($chores)) ?> record(s).</span>
                        <?php if ($filterQueryString !== ''): ?>
                            <a class="btn btn-link btn-sm" href="<?= e(appUrl('admin/global_chores.php')) ?>">Reset filters</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Publisher</th>
                                <th>Points</th>
                                <th>Status</th>
                                <th>Submitted</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$chores): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No chores found for the selected filters.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($chores as $chore): ?>
                                <?php
                                    $statusBadge = [
                                        'pending' => 'bg-warning text-dark',
                                        'approved' => 'bg-success',
                                        'rejected' => 'bg-danger',
                                    ][$chore['status']] ?? 'bg-secondary';
                                $isPending = $chore['status'] === 'pending';
                                $editParams = $filterQueryParams;
                                $editParams['edit'] = $chore['global_chore_id'];
                                $editLink = appUrl('admin/global_chores.php') . '?' . http_build_query($editParams);
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($chore['title']) ?></div>
                                        <div class="text-muted small"><?= e(excerpt($chore['description'])) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($chore['publisher_username']) ?></div>
                                        <div class="text-muted small">Role: <?= e(roleLabel($chore['publisher_role'])) ?></div>
                                    </td>
                                    <td><?= (int) $chore['default_points'] ?></td>
                                    <td><span class="badge <?= $statusBadge ?>"><?= ucfirst($chore['status']) ?></span></td>
                                    <td>
                                        <div class="small text-muted">Created <?= e(formatDateTime($chore['created_at'])) ?></div>
                                        <?php if ($chore['approver_username']): ?>
                                            <div class="small text-muted">Reviewed by <?= e($chore['approver_username']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= e($editLink) ?>">Edit</a>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="chore_id" value="<?= (int) $chore['global_chore_id'] ?>">
                                            <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                            <button type="submit" class="btn btn-sm btn-success"<?= !$isPending && $chore['status'] === 'approved' ? ' disabled' : '' ?>>Approve</button>
                                        </form>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="chore_id" value="<?= (int) $chore['global_chore_id'] ?>">
                                            <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"<?= !$isPending && $chore['status'] === 'rejected' ? ' disabled' : '' ?>>Reject</button>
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
                <h2 class="h6 mb-3">Recently Moderated</h2>
                <?php if (!$recentModerated): ?>
                    <p class="text-muted small mb-0">No moderation activity yet.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($recentModerated as $item): ?>
                            <li class="mb-3">
                                <div class="fw-semibold"><?= e($item['title']) ?></div>
                                <div class="text-muted small"><?= ucfirst($item['status']) ?> <?= e(formatDateTime($item['updated_at'])) ?></div>
                                <?php if ($item['admin_username']): ?>
                                    <div class="text-muted small">By <?= e($item['admin_username']) ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Edit Chore</h2>
                <?php if (isset($editErrors['general'])): ?>
                    <div class="alert alert-danger"><?= e($editErrors['general']) ?></div>
                <?php endif; ?>
                <?php if ($editChore): ?>
                    <p class="text-muted small">Editing <strong><?= e($editChore['title']) ?></strong></p>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="edit_chore">
                        <input type="hidden" name="chore_id" value="<?= (int) $editChore['global_chore_id'] ?>">
                        <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                        <div class="col-12">
                            <label for="editTitle" class="form-label">Title</label>
                            <input type="text" id="editTitle" name="title" class="form-control<?= isset($editErrors['title']) ? ' is-invalid' : '' ?>" maxlength="120" value="<?= e($editChore['title'] ?? '') ?>" required>
                            <?php if (isset($editErrors['title'])): ?>
                                <div class="invalid-feedback"><?= e($editErrors['title']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12">
                            <label for="editDescription" class="form-label">Description</label>
                            <textarea id="editDescription" name="description" rows="4" class="form-control<?= isset($editErrors['description']) ? ' is-invalid' : '' ?>" required><?= e($editChore['description'] ?? '') ?></textarea>
                            <?php if (isset($editErrors['description'])): ?>
                                <div class="invalid-feedback"><?= e($editErrors['description']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-6">
                            <label for="editPoints" class="form-label">Default Points</label>
                            <input type="number" id="editPoints" name="default_points" min="1" max="1000" class="form-control<?= isset($editErrors['default_points']) ? ' is-invalid' : '' ?>" value="<?= e((string) ($editChore['default_points'] ?? '')) ?>" required>
                            <?php if (isset($editErrors['default_points'])): ?>
                                <div class="invalid-feedback"><?= e($editErrors['default_points']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-6 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">Save</button>
                        </div>
                        <div class="col-12">
                            <a class="btn btn-link p-0" href="<?= e(appUrl('admin/global_chores.php') . $filterQueryString) ?>">Cancel edit</a>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="text-muted small mb-0">Select a chore from the table and click <strong>Edit</strong> to load it here.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../templates/admin/footer.php'; ?>
