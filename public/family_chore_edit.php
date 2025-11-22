<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family manager only
requireFamilyManager();

$user = currentUser();
$familyId = (int) ($user['family_id'] ?? 0);
$pdo = chorebuddyDb();

$choreId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['family_chore_id'] ?? 0);
// guard: valid chore ID
if ($choreId <= 0) {
    header('Location: ' . appUrl('family_dashboard.php') . '?error=chore_missing');
    exit;
}

// fetch chore details
$choreStmt = $pdo->prepare('SELECT family_chore_id, title, description, frequency, points, assigned_to_user_id, is_active, global_chore_id FROM family_chores WHERE family_chore_id = :chore_id AND family_id = :family_id LIMIT 1');
$choreStmt->execute([
    ':chore_id' => $choreId,
    ':family_id' => $familyId,
]);
$chore = $choreStmt->fetch();

// guard: chore exists
if (!$chore) {
    header('Location: ' . appUrl('family_dashboard.php') . '?error=chore_missing');
    exit;
}

// fetch family members for assignment options
$membersStmt = $pdo->prepare('SELECT user_id, username, role FROM users WHERE family_id = :family_id ORDER BY FIELD(role, "family_owner", "family_manager", "member"), username');
$membersStmt->execute([':family_id' => $familyId]);
$familyMembers = $membersStmt->fetchAll();
$familyMembersMap = [];
foreach ($familyMembers as $member) {
    $familyMembersMap[(int) $member['user_id']] = $member;
}

$frequencyOptions = [
    'once' => 'One time',
    'daily' => 'Daily',
    'weekly' => 'Weekly',
    'monthly' => 'Monthly',
];

$globalRow = null;
if ($chore['global_chore_id'] !== null) { // fetch global chore details if linked
    $globalStmt = $pdo->prepare('SELECT global_chore_id, status, published_by_user_id FROM global_chores WHERE global_chore_id = :global_id LIMIT 1');
    $globalStmt->execute([':global_id' => $chore['global_chore_id']]);
    $globalRow = $globalStmt->fetch() ?: null;
}

$isGlobalPublisher = $globalRow && (int) ($globalRow['published_by_user_id'] ?? 0) === (int) ($user['user_id'] ?? 0);
$globalStatusLabel = null;
$globalStatusClass = 'bg-light text-dark';
if ($globalRow) { // if linked to global chore, determine status label
    $statusValue = $globalRow['status'] ?? 'pending';
    switch ($statusValue) {
        case 'approved':
            $globalStatusLabel = 'Published globally (approved)';
            $globalStatusClass = 'bg-info text-dark';
            break;
        case 'pending':
            $globalStatusLabel = $isGlobalPublisher ? 'Awaiting admin approval' : 'Pending in global library';
            $globalStatusClass = 'bg-warning text-dark';
            break;
        case 'rejected':
            $globalStatusLabel = $isGlobalPublisher ? 'Rejected · update details and resubmit' : 'Not available globally';
            $globalStatusClass = 'bg-danger';
            break;
    }
}

// determine if user can publish or resubmit chore globally
$canPublish = $chore['global_chore_id'] === null || ($globalRow && $isGlobalPublisher && ($globalRow['status'] ?? '') === 'rejected');
$publishButtonLabel = $chore['global_chore_id'] === null ? 'Publish Globally' : 'Resubmit for Approval';

$errors = [];
$values = [
    'title' => $_POST['title'] ?? $chore['title'],
    'description' => $_POST['description'] ?? ($chore['description'] ?? ''),
    'frequency' => $_POST['frequency'] ?? $chore['frequency'],
    'points' => $_POST['points'] ?? (string) $chore['points'],
    'assigned_to_user_id' => $_POST['assigned_to_user_id'] ?? ($chore['assigned_to_user_id'] ?? ''),
    'is_active' => $_POST['is_active'] ?? ($chore['is_active'] ? '1' : '0'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // handle form submission
    if (trim($values['title']) === '') { // title is required
        $errors['title'] = 'Title is required.';
    } elseif (mb_strlen($values['title']) > 120) { // title length check
        $errors['title'] = 'Title must be 120 characters or fewer.';
    }

    if ($values['frequency'] === '' || !array_key_exists($values['frequency'], $frequencyOptions)) { // valid frequency
        $errors['frequency'] = 'Choose a valid frequency.';
    }

    $points = filter_var($values['points'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
    if ($points === false) { // valid points
        $errors['points'] = 'Points must be a positive number.';
    }

    $assignedUserId = $values['assigned_to_user_id'] !== '' ? (int) $values['assigned_to_user_id'] : null;
    if ($assignedUserId !== null && !isset($familyMembersMap[$assignedUserId])) { // valid assignee
        $errors['assigned_to_user_id'] = 'Select a valid family member or leave unassigned.';
    }

    $isActive = $values['is_active'] === '1' ? 1 : 0;

    if (!$errors) { // no validation errors, proceed to update chore
        try { // attempt to update chore
            $update = $pdo->prepare(
                'UPDATE family_chores
                 SET title = :title,
                     description = :description,
                     frequency = :frequency,
                     points = :points,
                     assigned_to_user_id = :assigned_id,
                     is_active = :is_active
                 WHERE family_chore_id = :chore_id AND family_id = :family_id'
            );
            $update->execute([
                ':title' => trim($values['title']),
                ':description' => trim($values['description']) !== '' ? trim($values['description']) : null,
                ':frequency' => $values['frequency'],
                ':points' => (int) $points,
                ':assigned_id' => $assignedUserId,
                ':is_active' => $isActive,
                ':chore_id' => $choreId,
                ':family_id' => $familyId,
            ]);

            header('Location: ' . appUrl('family_dashboard.php') . '?updated=1');
            exit;
        } catch (\Throwable $e) {
            error_log('Edit chore failed: ' . $e->getMessage());
            $errors['general'] = 'We could not save your updates. Please try again.';
        }
    }
}

$pageTitle = 'Edit Chore';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h4 mb-3">Edit Chore</h1>
                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
                    <?php endif; ?>
                    <?php if ($globalRow || $canPublish): ?>
                        <div class="alert alert-secondary">
                            <?php if ($globalRow && $globalStatusLabel): ?>
                                <span class="badge <?= e($globalStatusClass) ?> mb-2"><?= e($globalStatusLabel) ?></span>
                            <?php elseif ($chore['global_chore_id'] !== null): ?>
                                <span class="badge bg-light text-dark mb-2">Linked to global library</span>
                            <?php endif; ?>
                            <p class="mb-2 small text-muted">Share this chore with other families by publishing it to the global library. Admins will review submissions.</p>
                            <?php if ($canPublish): ?>
                                <form method="post" action="<?= e(appUrl('family_chore_publish.php')) ?>" onsubmit="return confirm('Submit this chore to the global library?');">
                                    <input type="hidden" name="family_chore_id" value="<?= (int) $choreId ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm"><?= e($publishButtonLabel) ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="family_chore_id" value="<?= (int) $choreId ?>">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control<?= isset($errors['title']) ? ' is-invalid' : '' ?>" id="title" name="title" maxlength="120" required value="<?= e($values['title']) ?>">
                            <?php if (isset($errors['title'])): ?>
                                <div class="invalid-feedback"><?= e($errors['title']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="Optional details."><?= e($values['description']) ?></textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="frequency" class="form-label">Frequency</label>
                                <select class="form-select<?= isset($errors['frequency']) ? ' is-invalid' : '' ?>" id="frequency" name="frequency" required>
                                    <?php foreach ($frequencyOptions as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $values['frequency'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['frequency'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['frequency']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <label for="points" class="form-label">Points</label>
                                <input type="number" class="form-control<?= isset($errors['points']) ? ' is-invalid' : '' ?>" id="points" name="points" min="1" max="5000" value="<?= e((string) $values['points']) ?>" required>
                                <?php if (isset($errors['points'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['points']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <label for="assigned_to_user_id" class="form-label">Assigned To</label>
                                <select class="form-select<?= isset($errors['assigned_to_user_id']) ? ' is-invalid' : '' ?>" id="assigned_to_user_id" name="assigned_to_user_id">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($familyMembers as $member): ?>
                                        <option value="<?= (int) $member['user_id'] ?>"<?= (string) $values['assigned_to_user_id'] === (string) $member['user_id'] ? ' selected' : '' ?>><?= e($member['username']) ?> (<?= e(roleLabel($member['role'] ?? null)) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['assigned_to_user_id'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['assigned_to_user_id']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label for="is_active" class="form-label">Status</label>
                            <select class="form-select" id="is_active" name="is_active">
                                <option value="1"<?= $values['is_active'] === '1' ? ' selected' : '' ?>>Active</option>
                                <option value="0"<?= $values['is_active'] === '0' ? ' selected' : '' ?>>Hidden</option>
                            </select>
                        </div>
                        <div class="d-flex justify-content-between mt-4">
                            <a class="btn btn-outline-secondary" href="<?= e(appUrl('family_dashboard.php')) ?>">Cancel</a>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
