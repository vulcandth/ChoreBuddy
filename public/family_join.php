<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: member only
requireMemberOnly();

$hasFamily = array_key_exists('family_id', $_SESSION) && $_SESSION['family_id'] !== null;
// redirect if already in a family
if ($hasFamily && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('family_dashboard.php'));
    exit;
}

$errors = [];
$formData = ['join_code' => ''];
$successMessage = null;
$joinedFamily = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    $formData['join_code'] = strtoupper(trim($_POST['join_code'] ?? ''));

    if ($formData['join_code'] === '') { // validate join code
        $errors['join_code'] = 'Enter the join code you received.';
    } elseif (!preg_match('/^[A-Z0-9]{6}$/', $formData['join_code'])) { // format check, six alphanumeric chars
        $errors['join_code'] = 'Use the 6-character code your Family Owner or Manager sent over.';
    }

    if (!$errors) { // no validation errors
        // attempt to join family
        $pdo = chorebuddyDb();
        $stmt = $pdo->prepare('SELECT family_id, family_name, join_code FROM families WHERE join_code = :code LIMIT 1');
        $stmt->execute([':code' => $formData['join_code']]);
        $family = $stmt->fetch();

        if (!$family) { // no family found with that code
            $errors['join_code'] = 'Couldn\'t find a family with that code.';
        } else {
            try { // attempt to assign user to family
                $update = $pdo->prepare('UPDATE users SET family_id = :family_id WHERE user_id = :user_id');
                $update->execute([
                    ':family_id' => $family['family_id'],
                    ':user_id' => $_SESSION['user_id'],
                ]);

                $_SESSION['family_id'] = (int) $family['family_id'];
                $successMessage = 'You\'re now part of ' . $family['family_name'] . '!';
                $joinedFamily = $family;
            } catch (\Throwable $e) {
                error_log('Join family failed: ' . $e->getMessage());
                $errors['general'] = 'Something glitched while joining. Try again.';
            }
        }
    }
}

$pageTitle = 'Join Family';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h4 mb-3">Join your family group</h1>
                    <p class="text-muted">Punch in the 6-character code your Family Owner or Manager dropped in chat.</p>

                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= e($errors['general']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($successMessage): ?>
                        <div class="alert alert-success" role="alert">
                            <?= e($successMessage) ?>
                        </div>
                        <div class="d-grid gap-2">
                            <a class="btn btn-primary" href="<?= e(appUrl('family_dashboard.php')) ?>">Go to Family Dashboard</a>
                        </div>
                    <?php else: ?>
                        <form method="post">
                            <div class="mb-3">
                                <label for="join_code" class="form-label">Join Code</label>
                                <input type="text" class="form-control<?= isset($errors['join_code']) ? ' is-invalid' : '' ?>" id="join_code" name="join_code" value="<?= e($formData['join_code']) ?>" maxlength="6" pattern="[A-Za-z0-9]{6}" title="Enter the 6-character code you received" autocomplete="off" inputmode="latin" required>
                                <?php if (isset($errors['join_code'])): ?>
                                    <div class="invalid-feedback">
                                        <?= e($errors['join_code']) ?>
                                    </div>
                                <?php else: ?>
                                    <div class="form-text">Example code: <code>3F7A9C</code></div>
                                <?php endif; ?>
                            </div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">Join Family</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$successMessage): ?>
                <p class="text-muted mt-3 mb-0">Need to start a brand-new family instead? <a href="<?= e(appUrl('family_create.php')) ?>">Create one here</a>.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
