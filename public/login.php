<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

$errors = [];
$formData = [
    'identifier' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // form submission
    $pdo = chorebuddyDb();

    $formData['identifier'] = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($formData['identifier'] === '') { // identifier is required
        $errors['identifier'] = 'Enter your username or email.';
    }

    if ($password === '') { // password is required
        $errors['password'] = 'Password is required.';
    }

    if (!$errors) { // no validation errors.. so far...
        // prepare generic invalid login message
        $invalidLoginMessage = 'Incorrect username or password.';

        // fetch user by username or email
        $stmt = $pdo->prepare('SELECT user_id, username, email, password_hash, role, family_id, is_active FROM users WHERE username = :username_identifier OR email = :email_identifier LIMIT 1');
        $stmt->execute([
            ':username_identifier' => $formData['identifier'],
            ':email_identifier' => $formData['identifier'],
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) { // password incorrect or user not found
            $errors['identifier'] = $invalidLoginMessage;
        } elseif (!(bool) $user['is_active']) { // account deactivated
            $errors['identifier'] = 'This account is deactivated. Contact an admin.';
        } elseif ($user['role'] === 'admin') { // admin account trying family login
            error_log(sprintf('Admin user %s attempted to use family login.', $user['username'] ?? 'unknown'));
            $errors['identifier'] = $invalidLoginMessage;
        } else {
            $redirect = loginUser($user);

            header('Location: ' . $redirect);
            exit;
        }
    }
}

$pageTitle = 'Login';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h3 mb-3 text-center">Hey, welcome back</h1>
                    <form method="post">
                        <div class="mb-3">
                            <label for="identifier" class="form-label">Username or Email</label>
                            <input type="text" class="form-control<?= isset($errors['identifier']) ? ' is-invalid' : '' ?>" id="identifier" name="identifier" value="<?= e($formData['identifier']) ?>" required>
                            <?php if (isset($errors['identifier'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['identifier']) ?>
                                </div>
                            <?php else: ?>
                                <div class="form-text">Username or email—whatever you remember faster.</div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="password" name="password" required>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback">
                                    <?= e($errors['password']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Log In</button>
                        </div>
                    </form>
                    <p class="mt-3 text-center">
                        Need an account? <a href="<?= appUrl('register.php') ?>">Create one</a>.
                    </p>
                    <p class="text-center small text-muted">
                        Admin user? <a href="<?= e(appUrl('admin_login.php')) ?>">Use the admin portal</a>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
