<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family manager only
requireFamilyManager();

$user = currentUser();
$familyId = (int) ($user['family_id'] ?? 0);
$pdo = chorebuddyDb();

$frequencyOptions = [
    'once' => 'One time',
    'daily' => 'Daily',
    'weekly' => 'Weekly',
    'monthly' => 'Monthly',
];

// fetch family members for assignment options
$membersStmt = $pdo->prepare('SELECT user_id, username, role FROM users WHERE family_id = :family_id ORDER BY FIELD(role, "family_owner", "family_manager", "member"), username');
$membersStmt->execute([':family_id' => $familyId]);
$familyMembers = $membersStmt->fetchAll();
$familyMembersMap = [];
foreach ($familyMembers as $member) {
    $familyMembersMap[(int) $member['user_id']] = $member;
}

// fetch approved global chores for import options
$globalStmt = $pdo->query('SELECT global_chore_id, title, description, default_points FROM global_chores WHERE status = "approved" ORDER BY title LIMIT 100');
$globalChores = $globalStmt->fetchAll();
$globalMap = [];
foreach ($globalChores as $chore) {
    $globalMap[(int) $chore['global_chore_id']] = $chore;
}

$customErrors = [];
$importErrors = [];
$formValues = [
    'title' => trim($_POST['title'] ?? ''),
    'description' => trim($_POST['description'] ?? ''),
    'frequency' => $_POST['frequency'] ?? 'once',
    'points' => $_POST['points'] ?? '10',
    'assigned_to_user_id' => $_POST['assigned_to_user_id'] ?? '',
];
$importValues = [
    'global_chore_id' => $_POST['global_chore_id'] ?? '',
    'assigned_to_user_id' => $_POST['import_assigned_to_user_id'] ?? '',
];

// handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_custom') { // create a custom chore
        // validate inputs
        if ($formValues['title'] === '') { // title required
            $customErrors['title'] = 'Title is required.';
        } elseif (mb_strlen($formValues['title']) > 120) { // title length limit
            $customErrors['title'] = 'Title must be 120 characters or fewer.';
        }

        if ($formValues['frequency'] === '' || !array_key_exists($formValues['frequency'], $frequencyOptions)) { // valid frequency
            $customErrors['frequency'] = 'Choose a valid frequency.';
        }

        $points = filter_var($formValues['points'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($points === false) { // valid points
            $customErrors['points'] = 'Points must be a positive number.';
        }

        $assignedUserId = $formValues['assigned_to_user_id'] !== '' ? (int) $formValues['assigned_to_user_id'] : null;
        if ($assignedUserId !== null && !isset($familyMembersMap[$assignedUserId])) { // valid assignee
            $customErrors['assigned_to_user_id'] = 'Select a valid family member or leave blank.';
        }

        if (!$customErrors) { // no validation errors
            try { // attempt to insert chore
                $insert = $pdo->prepare(
                    'INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id, is_active)
                     VALUES (:family_id, NULL, :title, :description, :frequency, :points, :creator_id, :assigned_id, 1)'
                );
                $insert->execute([
                    ':family_id' => $familyId,
                    ':title' => $formValues['title'],
                    ':description' => $formValues['description'] !== '' ? $formValues['description'] : null,
                    ':frequency' => $formValues['frequency'],
                    ':points' => (int) $points,
                    ':creator_id' => (int) ($user['user_id'] ?? 0),
                    ':assigned_id' => $assignedUserId,
                ]);

                header('Location: ' . appUrl('family_dashboard.php') . '?created=custom');
                exit;
            } catch (\Throwable $e) { // insertion failed
                error_log('Create chore failed: ' . $e->getMessage());
                $customErrors['general'] = 'We could not save this chore. Please try again.';
            }
        }
    } elseif ($action === 'import_global') { // import an approved global chore
        $globalChoreId = $importValues['global_chore_id'] !== '' ? (int) $importValues['global_chore_id'] : null;
        if ($globalChoreId === null || !isset($globalMap[$globalChoreId])) { // valid global chore
            $importErrors['global_chore_id'] = 'Select a valid approved global chore.';
        }

        $assignedUserId = $importValues['assigned_to_user_id'] !== '' ? (int) $importValues['assigned_to_user_id'] : null;
        if ($assignedUserId !== null && !isset($familyMembersMap[$assignedUserId])) { // valid assignee
            $importErrors['assigned_to_user_id'] = 'Select a valid family member or leave blank.';
        }

        if (!$importErrors && $globalChoreId !== null) { // no validation errors
            try { // attempt to insert imported chore
                $globalChore = $globalMap[$globalChoreId];
                $insert = $pdo->prepare(
                    'INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id, is_active)
                     VALUES (:family_id, :global_chore_id, :title, :description, :frequency, :points, :creator_id, :assigned_id, 1)'
                );
                $insert->execute([
                    ':family_id' => $familyId,
                    ':global_chore_id' => $globalChoreId,
                    ':title' => $globalChore['title'],
                    ':description' => $globalChore['description'],
                    ':frequency' => 'once',
                    ':points' => (int) ($globalChore['default_points'] ?? 10),
                    ':creator_id' => (int) ($user['user_id'] ?? 0),
                    ':assigned_id' => $assignedUserId,
                ]);

                header('Location: ' . appUrl('family_dashboard.php') . '?created=global');
                exit;
            } catch (\Throwable $e) {
                error_log('Import chore failed: ' . $e->getMessage());
                $importErrors['general'] = 'We could not import that chore. Please try again.';
            }
        }
    }
}

$pageTitle = 'Add Family Chore';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h1 class="h4 mb-3">Create a custom chore</h1>
                    <?php if (isset($customErrors['general'])): ?>
                        <div class="alert alert-danger" role="alert"><?= e($customErrors['general']) ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="action" value="create_custom">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control<?= isset($customErrors['title']) ? ' is-invalid' : '' ?>" id="title" name="title" maxlength="120" required value="<?= e($formValues['title']) ?>">
                            <?php if (isset($customErrors['title'])): ?>
                                <div class="invalid-feedback"><?= e($customErrors['title']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="Optional details so future you remembers the plan."><?= e($formValues['description']) ?></textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="frequency" class="form-label">Frequency</label>
                                <select class="form-select<?= isset($customErrors['frequency']) ? ' is-invalid' : '' ?>" id="frequency" name="frequency" required>
                                    <?php foreach ($frequencyOptions as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $formValues['frequency'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($customErrors['frequency'])): ?>
                                    <div class="invalid-feedback"><?= e($customErrors['frequency']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <label for="points" class="form-label">Points</label>
                                <input type="number" class="form-control<?= isset($customErrors['points']) ? ' is-invalid' : '' ?>" id="points" name="points" min="1" max="5000" value="<?= e((string) $formValues['points']) ?>" required>
                                <?php if (isset($customErrors['points'])): ?>
                                    <div class="invalid-feedback"><?= e($customErrors['points']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <label for="assigned_to_user_id" class="form-label">Assign To (optional)</label>
                                <select class="form-select<?= isset($customErrors['assigned_to_user_id']) ? ' is-invalid' : '' ?>" id="assigned_to_user_id" name="assigned_to_user_id">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($familyMembers as $member): ?>
                                        <option value="<?= (int) $member['user_id'] ?>"<?= (string) $formValues['assigned_to_user_id'] === (string) $member['user_id'] ? ' selected' : '' ?>><?= e($member['username']) ?> (<?= e(roleLabel($member['role'] ?? null)) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($customErrors['assigned_to_user_id'])): ?>
                                    <div class="invalid-feedback"><?= e($customErrors['assigned_to_user_id']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-4">
                            <a class="btn btn-outline-secondary me-2" href="<?= e(appUrl('family_dashboard.php')) ?>">Cancel</a>
                            <button type="submit" class="btn btn-primary">Create Chore</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4" id="import">
                <div class="card-body">
                    <h2 class="h5 mb-3">Import from the global library</h2>
                            <?php if (isset($importErrors['general'])): ?>
                                <div class="alert alert-danger" role="alert"><?= e($importErrors['general']) ?></div>
                            <?php endif; ?>
                    <?php if (!$globalChores): ?>
                        <p class="text-muted mb-0">No approved global chores are available yet.</p>
                    <?php else: ?>
                        <form method="post">
                            <input type="hidden" name="action" value="import_global">
                            <div class="mb-3">
                                <label for="global_chore_id" class="form-label">Choose a Chore</label>
                                <select class="form-select<?= isset($importErrors['global_chore_id']) ? ' is-invalid' : '' ?>" id="global_chore_id" name="global_chore_id" required>
                                    <option value="">Select chore...</option>
                                    <?php foreach ($globalChores as $chore): ?>
                                        <option value="<?= (int) $chore['global_chore_id'] ?>"<?= (string) $importValues['global_chore_id'] === (string) $chore['global_chore_id'] ? ' selected' : '' ?>><?= e($chore['title']) ?> (<?= (int) $chore['default_points'] ?> pts)</option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($importErrors['global_chore_id'])): ?>
                                    <div class="invalid-feedback"><?= e($importErrors['global_chore_id']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-3">
                                <label for="import_assigned_to_user_id" class="form-label">Assign To (optional)</label>
                                <select class="form-select<?= isset($importErrors['assigned_to_user_id']) ? ' is-invalid' : '' ?>" id="import_assigned_to_user_id" name="import_assigned_to_user_id">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($familyMembers as $member): ?>
                                        <option value="<?= (int) $member['user_id'] ?>"<?= (string) $importValues['assigned_to_user_id'] === (string) $member['user_id'] ? ' selected' : '' ?>><?= e($member['username']) ?> (<?= e(roleLabel($member['role'] ?? null)) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($importErrors['assigned_to_user_id'])): ?>
                                    <div class="invalid-feedback"><?= e($importErrors['assigned_to_user_id']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn btn-outline-primary">Add to Family</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="alert alert-info shadow-sm">
                <h3 class="h6">How imports work</h3>
                <p class="small mb-0">Imports grab the title, description, and default points from the template. Tweak frequency or assignments once it\'s in your list.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
