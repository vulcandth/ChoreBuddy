<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family member only
requireFamilyMember();

$user = currentUser();
$pdo = chorebuddyDb();
$globalChoreId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['global_chore_id'] ?? 0);

// guard: valid global chore ID
if ($globalChoreId <= 0) {
    header('Location: ' . appUrl('global_chores.php') . '?report=missing');
    exit;
}

// fetch global chore details
$choreStmt = $pdo->prepare(
    'SELECT global_chore_id, title, description, default_points
     FROM global_chores
     WHERE global_chore_id = :id AND status = "approved"
     LIMIT 1'
);
$choreStmt->execute([':id' => $globalChoreId]);
$globalChore = $choreStmt->fetch();

// guard: global chore must exist
if (!$globalChore) {
    header('Location: ' . appUrl('global_chores.php') . '?report=missing');
    exit;
}

$errors = [];
$reason = trim((string) ($_POST['reason'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    // validate reason
    if ($reason === '') { // required
        $errors['reason'] = 'Please tell us why you are reporting this chore.';
    } elseif (mb_strlen($reason) < 10) { // min length
        $errors['reason'] = 'Reason must be at least 10 characters long.';
    } elseif (mb_strlen($reason) > 1000) { // max length
        $errors['reason'] = 'Reason must be under 1,000 characters.';
    }

    if (!$errors) { // no validation errors
        try { // attempt to insert report
            $insert = $pdo->prepare(
                'INSERT INTO chore_reports (global_chore_id, reporter_user_id, reason, status)
                 VALUES (:global_id, :user_id, :reason, "open")'
            );
            $insert->execute([
                ':global_id' => $globalChoreId,
                ':user_id' => (int) ($user['user_id'] ?? 0),
                ':reason' => $reason,
            ]);

            header('Location: ' . appUrl('global_chores.php') . '?report=success');
            exit;
        } catch (\Throwable $e) {
            error_log('Report chore failed: ' . $e->getMessage());
            $errors['general'] = 'We could not submit your report right now. Please try again.';
        }
    }
}

$pageTitle = 'Report Global Chore';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <p class="text-muted small mb-1">Report Global Chore</p>
                    <h1 class="h4 mb-3"><?= e($globalChore['title']) ?></h1>
                    <p class="text-muted">Use this form to let our admins know if this template breaks community guidelines or needs attention.</p>
                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-danger" role="alert"><?= e($errors['general']) ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="global_chore_id" value="<?= (int) $globalChore['global_chore_id'] ?>">
                        <div class="mb-3">
                            <label for="reason" class="form-label">Reason</label>
                            <textarea class="form-control<?= isset($errors['reason']) ? ' is-invalid' : '' ?>" id="reason" name="reason" rows="5" maxlength="1000" required placeholder="Share what seems off about this chore."><?= e($reason) ?></textarea>
                            <?php if (isset($errors['reason'])): ?>
                                <div class="invalid-feedback"><?= e($errors['reason']) ?></div>
                            <?php else: ?>
                                <div class="form-text">Give a short explanation (10-1000 characters).</div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <a class="btn btn-outline-secondary" href="<?= e(appUrl('global_chores.php')) ?>">Cancel</a>
                            <button type="submit" class="btn btn-danger">Submit Report</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
