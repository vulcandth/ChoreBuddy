<?php

// set strict types for better type safety
declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// session says we are admin, redirect to admin dashboard
if (isAdmin()) {
    header('Location: ' . appUrl('admin/dashboard.php'));
    exit;
}

// create empty errors array and form data defaults
$errors = [];
$formData = [
    'identifier' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // form submitted, process login

    // get database connection
    $pdo = chorebuddyDb();

    // trim username/email input and get password
    $formData['identifier'] = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    // verify identifier is not empty
    if ($formData['identifier'] === '') {
        $errors['identifier'] = 'Enter your admin username or email.';
    }

    // verify password is not empty
    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    if (!$errors) {
        // so far, no errors, check credentials

        // prepare generic invalid login message
        $invalidLoginMessage = 'Incorrect username or password.';

        // see if user exists with given username/email and fetch.
        $stmt = $pdo->prepare('SELECT user_id, username, email, password_hash, role, is_active FROM users WHERE username = :username_identifier OR email = :email_identifier LIMIT 1');
        $stmt->execute([
            ':username_identifier' => $formData['identifier'],
            ':email_identifier' => $formData['identifier'],
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) { // password incorrect or user not found
            $errors['identifier'] = $invalidLoginMessage;
        } elseif ($user['role'] !== 'admin') { // not an admin account
            error_log(sprintf('Non-admin account %s attempted admin login.', $user['username'] ?? 'unknown'));
            $errors['identifier'] = $invalidLoginMessage;
        } elseif (!(bool) $user['is_active']) { // account deactivated
            // TODO: actually make super administrators... lol
            $errors['identifier'] = 'This account is deactivated. Contact a super administrator.';
        } else {
            // Successful admin login
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['user_id']; // cast to int for safety
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['family_id'] = null; // admins have no family (or life.. lol j/k)

            // redirect to admin dashboard
            header('Location: ' . appUrl('admin/dashboard.php'));
            exit;
        }
    }
}

$pageTitle = 'Admin Login';
$bodyClass = 'bg-dark bg-opacity-25';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <p class="text-muted small mb-1">ChoreBuddy Admin Portal</p>
                    <h1 class="h4 mb-3">Administrator Login</h1>
                    <p class="small text-muted">Only authorized admins should sign in here. Family Owners, Family Managers, and Members should use the regular login.</p>
                    <form method="post">
                        <div class="mb-3">
                            <label for="identifier" class="form-label">Username or Email</label>
                            <input type="text" class="form-control<?= isset($errors['identifier']) ? ' is-invalid' : '' ?>" id="identifier" name="identifier" value="<?= e($formData['identifier']) ?>" required>
                            <?php if (isset($errors['identifier'])): ?>
                                <div class="invalid-feedback"><?= e($errors['identifier']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="password" name="password" required>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">Log In</button>
                        </div>
                    </form>
                    <p class="mt-3 small text-center">
                        Not an admin? <a href="<?= e(appUrl('login.php')) ?>">Use the family login</a>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
