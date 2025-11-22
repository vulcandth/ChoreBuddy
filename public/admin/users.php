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

$validRoles = ['member', 'family_manager', 'family_owner', 'admin'];
$validStatuses = ['active', 'inactive'];

$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? 'all';
if (!in_array($roleFilter, $validRoles, true)) {
    $roleFilter = 'all';
}

$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'all';
}

$filterQueryParams = [];
if ($search !== '') {
    $filterQueryParams['search'] = $search;
}
if ($roleFilter !== 'all') {
    $filterQueryParams['role'] = $roleFilter;
}
if ($statusFilter !== 'all') {
    $filterQueryParams['status'] = $statusFilter;
}
$filterQueryString = $filterQueryParams ? '?' . http_build_query($filterQueryParams) : '';

$editUserId = isset($_GET['edit']) ? max(0, (int) $_GET['edit']) : 0;
$editUser = null;
$editErrors = [];
$editFormData = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    $action = $_POST['action'] ?? '';
    $targetId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
    $returnQuery = $_POST['return_query'] ?? '';
    if ($returnQuery === '' || $returnQuery[0] !== '?') { // ensure valid query string
        $returnQuery = '';
    }

    if ($targetId <= 0) { // invalid user ID
        redirectWithFlash('danger', 'Invalid user selection.', $returnQuery);
    }

    // fetch target user details
    $stmt = $pdo->prepare('SELECT user_id, username, email, role, is_active FROM users WHERE user_id = :id');
    $stmt->execute([':id' => $targetId]);
    $targetUser = $stmt->fetch();

    if (!$targetUser) { // user not found
        redirectWithFlash('danger', 'User not found.', $returnQuery);
    }

    if ($action === 'update_user') { // try to update user details
        $editUserId = $targetId;
        $editFormData = [
            'email' => trim($_POST['email'] ?? ''),
            'role' => $_POST['role'] ?? '',
        ];

        if ($editFormData['email'] === '' || !filter_var($editFormData['email'], FILTER_VALIDATE_EMAIL)) { // validate email
            $editErrors['email'] = 'Enter a valid email address.';
        }

        if (!in_array($editFormData['role'], $validRoles, true)) { // validate role
            $editErrors['role'] = 'Choose a valid role.';
        }

        if ($targetId === (int) ($currentAdmin['user_id'] ?? 0) && $editFormData['role'] !== 'admin') { // prevent self-demotion
            $editErrors['role'] = 'You cannot remove your own admin role.';
        }

        if ($targetUser['role'] === 'admin' && $editFormData['role'] !== 'admin') { // prevent removing last admin
            $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($adminCount <= 1) {
                $editErrors['role'] = 'At least one admin must remain active. Promote another admin first.';
            }
        }

        if (!$editErrors) { // check for email uniqueness
            $dupStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND user_id <> :id');
            $dupStmt->execute([
                ':email' => $editFormData['email'],
                ':id' => $targetId,
            ]);
            if ((int) $dupStmt->fetchColumn() > 0) { // check for duplicate email
                $editErrors['email'] = 'That email is already in use.';
            }
        }

        if ($editErrors) { // there were errors, reload edit form with data
            $editUser = array_merge($targetUser, $editFormData);
        } else { // perform update
            $updateStmt = $pdo->prepare('UPDATE users SET email = :email, role = :role WHERE user_id = :id');
            $updateStmt->execute([
                ':email' => $editFormData['email'],
                ':role' => $editFormData['role'],
                ':id' => $targetId,
            ]);

            redirectWithFlash('success', 'User details updated successfully.', $returnQuery);
        }
    } elseif ($action === 'toggle_status') { // try to toggle user active status
        if ($targetId === (int) ($currentAdmin['user_id'] ?? 0)) { // prevent self-status change
            redirectWithFlash('danger', 'You cannot change your own status.', $returnQuery);
        }

        $currentStatus = (int) $targetUser['is_active']; // get current active status
        $newStatus = $currentStatus === 1 ? 0 : 1;

        if ($currentStatus === 1 && $targetUser['role'] === 'admin') { // deactivating an admin
            $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
            if ($activeAdmins <= 1) { // prevent deactivating last active admin
                redirectWithFlash('danger', 'Cannot deactivate the last active admin.', $returnQuery);
            }
        }

        $update = $pdo->prepare('UPDATE users SET is_active = :status WHERE user_id = :id');
        $update->execute([
            ':status' => $newStatus,
            ':id' => $targetId,
        ]);

        $label = $newStatus === 1 ? 'activated' : 'deactivated';
        redirectWithFlash('success', $targetUser['username'] . ' has been ' . $label . '.', $returnQuery);
    } elseif ($action === 'delete_user') { // try to delete a user
        if ($targetId === (int) ($currentAdmin['user_id'] ?? 0)) { // prevent self-deletion
            redirectWithFlash('danger', 'You cannot delete your own account.', $returnQuery);
        }

        if ($targetUser['role'] === 'admin') { // prevent deleting the only admin account
            $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($adminCount <= 1) { // prevent deleting last admin
                redirectWithFlash('danger', 'Cannot delete the only admin account.', $returnQuery);
            }
        }

        $deleteStmt = $pdo->prepare('DELETE FROM users WHERE user_id = :id');
        $deleteStmt->execute([':id' => $targetId]);

        redirectWithFlash('success', $targetUser['username'] . ' was deleted.', $returnQuery);
    } else {
        redirectWithFlash('danger', 'Unknown action requested.', $returnQuery);
    }
}

if ($editUserId && $editUser === null) { // try to load user for editing
    $stmt = $pdo->prepare('SELECT user_id, username, email, role, is_active FROM users WHERE user_id = :id');
    $stmt->execute([':id' => $editUserId]);
    $editUser = $stmt->fetch() ?: null;

    if (!$editUser && !$editErrors) { // unable to load
        $editErrors['general'] = 'Unable to load the requested user record.';
    }
}

$statsTotalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$activeBreakdown = $pdo->query('SELECT SUM(is_active = 1) AS active_count, SUM(is_active = 0) AS inactive_count FROM users')->fetch();
$activeCount = (int) ($activeBreakdown['active_count'] ?? 0);
$inactiveCount = (int) ($activeBreakdown['inactive_count'] ?? 0);

$roleCounts = ['member' => 0, 'family_manager' => 0, 'family_owner' => 0, 'admin' => 0];
// fetch role counts
$roleStmt = $pdo->query('SELECT role, COUNT(*) AS total FROM users GROUP BY role');
foreach ($roleStmt as $row) {
    $roleCounts[$row['role']] = (int) $row['total'];
}

// fetch user list with filters
// user WHERE 1=1 to simplify appending conditions
$userQuery = 'SELECT u.user_id, u.username, u.email, u.role, u.family_id, u.is_active, u.created_at, f.family_name
    FROM users u
    LEFT JOIN families f ON f.family_id = u.family_id
    WHERE 1=1';
$queryParams = [];

if ($search !== '') {
    $userQuery .= ' AND (u.username LIKE :keyword_username OR u.email LIKE :keyword_email)';
    $keyword = '%' . $search . '%';
    $queryParams[':keyword_username'] = $keyword;
    $queryParams[':keyword_email'] = $keyword;
}

if ($roleFilter !== 'all') {
    $userQuery .= ' AND u.role = :role';
    $queryParams[':role'] = $roleFilter;
}

if ($statusFilter === 'active') {
    $userQuery .= ' AND u.is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $userQuery .= ' AND u.is_active = 0';
}

$userQuery .= ' ORDER BY u.created_at DESC';

$userStmt = $pdo->prepare($userQuery);
$userStmt->execute($queryParams);
$users = $userStmt->fetchAll();

$adminPageTitle = 'User Management';
$adminActiveNav = 'users';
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
                <p class="text-uppercase text-muted small mb-1">Total Users</p>
                <h2 class="mb-0"><?= number_format($statsTotalUsers) ?></h2>
                <p class="text-muted small mb-0">Admins: <?= number_format($roleCounts['admin']) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Status</p>
                <h2 class="mb-1"><?= number_format($activeCount) ?> active</h2>
                <p class="text-muted small mb-0">Inactive: <?= number_format($inactiveCount) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Role Breakdown</p>
                <div class="d-flex flex-column gap-1 small">
                    <span>Family Owners: <strong><?= number_format($roleCounts['family_owner']) ?></strong></span>
                    <span>Family Managers: <strong><?= number_format($roleCounts['family_manager']) ?></strong></span>
                    <span>Members: <strong><?= number_format($roleCounts['member']) ?></strong></span>
                    <span>Admins: <strong><?= number_format($roleCounts['admin']) ?></strong></span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form class="row g-3 align-items-end" method="get" action="<?= e(appUrl('admin/users.php')) ?>">
            <div class="col-md-5">
                <label for="search" class="form-label">Search</label>
                <input type="text" name="search" id="search" class="form-control" value="<?= e($search) ?>" placeholder="Username or email">
            </div>
            <div class="col-md-3">
                <label for="role" class="form-label">Role</label>
                <select name="role" id="role" class="form-select">
                    <option value="all"<?= $roleFilter === 'all' ? ' selected' : '' ?>>All roles</option>
                    <?php foreach ($validRoles as $role): ?>
                        <option value="<?= e($role) ?>"<?= $roleFilter === $role ? ' selected' : '' ?>><?= e(roleLabel($role)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All statuses</option>
                    <?php foreach ($validStatuses as $status): ?>
                        <option value="<?= e($status) ?>"<?= $statusFilter === $status ? ' selected' : '' ?>><?= ucfirst($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Apply</button>
            </div>
            <div class="col-md-12 d-flex justify-content-between align-items-center mt-2">
                <span class="text-muted small">Showing <?= number_format(count($users)) ?> user(s).</span>
                <?php if ($filterQueryString !== ''): ?>
                    <a class="btn btn-link btn-sm" href="<?= e(appUrl('admin/users.php')) ?>">Reset filters</a>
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
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Family</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$users): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">No users match the selected filters.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php
                            $isActive = (int) $user['is_active'] === 1;
                        $roleBadgeClass = [
                            'admin' => 'bg-danger',
                            'family_owner' => 'bg-primary',
                            'family_manager' => 'bg-info text-dark',
                            'member' => 'bg-secondary',
                        ][$user['role']] ?? 'bg-secondary';
                        $canModifySelf = (int) $user['user_id'] === (int) ($currentAdmin['user_id'] ?? 0);
                        $editParams = $filterQueryParams;
                        $editParams['edit'] = $user['user_id'];
                        $editLink = appUrl('admin/users.php') . '?' . http_build_query($editParams);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($user['username']) ?></div>
                                <div class="text-muted small">#<?= (int) $user['user_id'] ?></div>
                            </td>
                            <td><?= e($user['email']) ?></td>
                            <td><span class="badge <?= $roleBadgeClass ?>"><?= e(roleLabel($user['role'])) ?></span></td>
                            <td>
                                <?php if ($user['family_name']): ?>
                                    <?= e($user['family_name']) ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $isActive ? 'bg-success' : 'bg-secondary' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                            </td>
                            <td><?= e(formatDate($user['created_at'])) ?></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="<?= e($editLink) ?>">Edit</a>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['user_id'] ?>">
                                    <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                    <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-warning' : 'btn-outline-success' ?>"<?= $canModifySelf ? ' disabled' : '' ?> onclick="return confirm('Are you sure you want to <?= $isActive ? 'deactivate' : 'activate' ?> this account?');">
                                        <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['user_id'] ?>">
                                    <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"<?= $canModifySelf ? ' disabled' : '' ?> onclick="return confirm('This will permanently delete the user and related data. Continue?');">
                                        Delete
                                    </button>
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

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3">Edit User Details</h2>
        <?php if (isset($editErrors['general'])): ?>
            <div class="alert alert-danger"><?= e($editErrors['general']) ?></div>
        <?php endif; ?>
        <?php if ($editUser): ?>
            <p class="text-muted small mb-2">Updating: <strong><?= e($editUser['username']) ?></strong></p>
            <form method="post" class="row g-3">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" value="<?= (int) $editUser['user_id'] ?>">
                <input type="hidden" name="return_query" value="<?= e($filterQueryString) ?>">
                <div class="col-md-6">
                    <label for="editEmail" class="form-label">Email</label>
                    <input type="email" id="editEmail" name="email" class="form-control<?= isset($editErrors['email']) ? ' is-invalid' : '' ?>" value="<?= e($editUser['email'] ?? '') ?>" required>
                    <?php if (isset($editErrors['email'])): ?>
                        <div class="invalid-feedback"><?= e($editErrors['email']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label for="editRole" class="form-label">Role</label>
                    <select id="editRole" name="role" class="form-select<?= isset($editErrors['role']) ? ' is-invalid' : '' ?>" required>
                        <?php foreach ($validRoles as $role): ?>
                                    <option value="<?= e($role) ?>"<?= ($editUser['role'] ?? '') === $role ? ' selected' : '' ?>><?= e(roleLabel($role)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($editErrors['role'])): ?>
                        <div class="invalid-feedback"><?= e($editErrors['role']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Save</button>
                </div>
                <div class="col-12">
                    <a class="btn btn-link p-0" href="<?= e(appUrl('admin/users.php') . $filterQueryString) ?>">Cancel edit</a>
                </div>
            </form>
        <?php else: ?>
            <p class="text-muted mb-0">Select a user from the table and click <strong>Edit</strong> to populate this form.</p>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../templates/admin/footer.php'; ?>
