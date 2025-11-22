<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: logged-in users only
requireLogin();

$canCreateFamily = isMember();

$hasFamily = array_key_exists('family_id', $_SESSION) && $_SESSION['family_id'] !== null;

// guard: redirect if already in a family
if ($hasFamily && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('family_dashboard.php'));
    exit;
}

$errors = [];
$formData = ['family_name' => ''];
$successMessage = null;
$generatedJoinCode = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    if (!$canCreateFamily) { // only Members without an existing family
        $errors['general'] = 'Only Members without an existing family can create a new family group.';
    }

    $formData['family_name'] = trim($_POST['family_name'] ?? '');

    if ($formData['family_name'] === '') { // validate family name
        $errors['family_name'] = 'Family name is required.';
    } elseif (mb_strlen($formData['family_name']) > 80) { // max length check
        $errors['family_name'] = 'Family name must be 80 characters or fewer.';
    }

    if (!$errors) { // no validation errors, proceed to create family
        $pdo = chorebuddyDb();

        try { // attempt to create family and assign user
            $pdo->beginTransaction(); // start transaction

            $joinCode = generateJoinCode($pdo); // generate unique join code

            // insert new family record
            $insert = $pdo->prepare('INSERT INTO families (family_name, join_code, owner_user_id) VALUES (:family_name, :join_code, :owner_user_id)');
            $insert->execute([
                ':family_name' => $formData['family_name'],
                ':join_code' => $joinCode,
                ':owner_user_id' => $_SESSION['user_id'],
            ]);

            $familyId = (int) $pdo->lastInsertId();

            // update user to assign them to the new family and set role to family_owner
            $updateUser = $pdo->prepare('UPDATE users SET family_id = :family_id, role = :role WHERE user_id = :user_id');
            $updateUser->execute([
                ':family_id' => $familyId,
                ':role' => 'family_owner',
                ':user_id' => $_SESSION['user_id'],
            ]);

            $pdo->commit(); // commit transaction

            $_SESSION['family_id'] = $familyId;
            $_SESSION['role'] = 'family_owner';
            $generatedJoinCode = $joinCode;
            $successMessage = 'Family created! Drop the join code below to everyone who needs in.';
            $hasFamily = true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { // rollback on error
                $pdo->rollBack();
            }
            $errors['general'] = 'Something went wrong while creating the family. Please try again.';
        }
    }
}

function generateJoinCode(\PDO $pdo): string
{
    do {
        // Generate a random 6-character alphanumeric code
        $code = strtoupper(bin2hex(random_bytes(3))); // 3 bytes = 6 hex characters
        $stmt = $pdo->prepare('SELECT 1 FROM families WHERE join_code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
    } while ($stmt->fetchColumn()); // repeat if code already exists

    return $code;
}

$pageTitle = 'Create Family';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h4 mb-3">Start your family group</h1>
                    <p class="text-muted">Name your crew, grab a join code, and send it to whoever is stuck doing chores with you.</p>

                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= e($errors['general']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($successMessage): ?>
                        <div class="alert alert-success" role="alert">
                            <?= e($successMessage) ?>
                        </div>
                        <div class="border rounded p-3 mb-4 bg-light">
                            <p class="mb-1 fw-semibold">Join Code</p>
                            <code class="fs-4"><?= e($generatedJoinCode) ?></code>
                        </div>
                        <div class="d-flex gap-3">
                            <a class="btn btn-primary" href="<?= e(appUrl('family_dashboard.php')) ?>">Go to Family Dashboard</a>
                            <a class="btn btn-outline-secondary" href="<?= e(appUrl('global_chores.php')) ?>">Browse Global Chores</a>
                        </div>
                    <?php elseif ($canCreateFamily): ?>
                        <form method="post">
                            <div class="mb-3">
                                <label for="family_name" class="form-label">Family Name</label>
                                <input type="text" class="form-control<?= isset($errors['family_name']) ? ' is-invalid' : '' ?>" id="family_name" name="family_name" value="<?= e($formData['family_name']) ?>" maxlength="80" required>
                                <?php if (isset($errors['family_name'])): ?>
                                    <div class="invalid-feedback">
                                        <?= e($errors['family_name']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">Create Family</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-info" role="alert">
                            Only Members without a family can start a new one. Ping your Family Owner for the code or use Join Family once you have it.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$successMessage): ?>
                <p class="text-muted mt-3 mb-0">Already have a code? <a href="<?= e(appUrl('family_join.php')) ?>">Join your existing family here</a>.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
