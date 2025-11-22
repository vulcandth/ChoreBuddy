<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

$errors = [];
$successMessage = null;
$postRegisterRedirect = null;

// Preserve field values after validation errors
$formData = [
    'username' => '',
    'email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    $pdo = chorebuddyDb();

    $formData['username'] = trim($_POST['username'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($formData['username'] === '') { // check empty username
        $errors['username'] = 'Username is required.';
    } elseif (strlen($formData['username']) > 50) { // max length check
        $errors['username'] = 'Username must be 50 characters or fewer.';
    }

    if ($formData['email'] === '') { // check empty email
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) { // valid email format
        $errors['email'] = 'Enter a valid email address.';
    }

    if ($password === '') { // password is required
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) { // minimum length check
        $errors['password'] = 'Password must be at least 8 characters.';
    }

    if ($confirmPassword === '') { // confirm password is required
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirmPassword) { // passwords match check
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (!$errors) { // no validation errors
        // Ensure username and email are unique
        $checkStmt = $pdo->prepare('SELECT username, email FROM users WHERE username = :username OR email = :email');
        $checkStmt->execute([
            ':username' => $formData['username'],
            ':email' => $formData['email'],
        ]);

        while ($existing = $checkStmt->fetch()) { // check existing records
            if ($existing['username'] === $formData['username']) { // username taken
                $errors['username'] = 'Username is already taken.';
            }
            if ($existing['email'] === $formData['email']) { // email taken
                $errors['email'] = 'Email is already registered.';
            }
        }
    }

    if (!$errors) { // still no errors, proceed to create account
        try { // attempt to insert new user
            $insertStmt = $pdo->prepare('INSERT INTO users (username, email, password_hash, role, is_active) VALUES (:username, :email, :password_hash, :role, 1)');
            $insertStmt->execute([
                ':username' => $formData['username'],
                ':email' => $formData['email'],
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'member',
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            // Load the freshly created user to capture the latest state.
            $userStmt = $pdo->prepare('SELECT user_id, username, role, family_id FROM users WHERE user_id = :user_id LIMIT 1');
            $userStmt->execute([':user_id' => $newUserId]);
            $newUser = $userStmt->fetch();

            if ($newUser) {
                $postRegisterRedirect = loginUser($newUser);
                $successMessage = 'Nice, your account is ready. Redirecting you now…';
                $formData = [
                    'username' => '',
                    'email' => '',
                ];
            } else {
                throw new \RuntimeException('Unable to hydrate the new user record.');
            }
        } catch (\Throwable $e) {
            error_log('Registration failed: ' . $e->getMessage());
            $errors['general'] = 'We could not create your account right now. Please try again.';
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h3 mb-3 text-center">Make your ChoreBuddy login</h1>

                    <?php if ($successMessage): ?>
                        <div class="alert alert-success" role="alert">
                            <?= e($successMessage) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= e($errors['general']) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input type="text" class="form-control<?= isset($errors['username']) ? ' is-invalid' : '' ?>" id="username" name="username" value="<?= e($formData['username']) ?>" maxlength="50" required>
                            <?php if (isset($errors['username'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['username']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" id="email" name="email" value="<?= e($formData['email']) ?>" maxlength="100" required>
                            <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['email']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="password" name="password" minlength="8" required>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['password']) ?>
                                </div>
                            <?php else: ?>
                                <div class="form-text">Minimum 8 characters—make it memorable.</div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control<?= isset($errors['confirm_password']) ? ' is-invalid' : '' ?>" id="confirm_password" name="confirm_password" minlength="8" required>
                            <?php if (isset($errors['confirm_password'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['confirm_password']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Register</button>
                        </div>
                        <p class="text-muted small mt-3 mb-0">After you register you may create or join a family.</p>
                    </form>

                    <p class="mt-3 text-center">
                        Already have an account? <a href="<?= appUrl('login.php') ?>">Log in</a>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php if ($postRegisterRedirect): ?>
    <script>
        setTimeout(function () {
            window.location.href = <?= json_encode($postRegisterRedirect, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        }, 2000);
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
