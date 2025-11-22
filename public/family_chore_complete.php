<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family member only
requireFamilyMember();

// guard: POST request only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('family_dashboard.php'));
    exit;
}

// guard: must be logged in
requireLogin();

$user = currentUser();

// make sure its safe to redirect to the requested location
// need to come back to this, might want to have more scripts protected simiarly.
$allowedRedirects = ['family_dashboard.php', 'family_dashboard.php#my-chores', 'my_chores.php'];
$requestedRedirect = trim((string) ($_POST['redirect_to'] ?? 'family_dashboard.php'));
if ($requestedRedirect === '') {
    $requestedRedirect = 'family_dashboard.php';
}
if (!in_array($requestedRedirect, $allowedRedirects, true)) {
    $requestedRedirect = 'family_dashboard.php';
}
[$redirectPath, $redirectFragment] = array_pad(explode('#', $requestedRedirect, 2), 2, '');


$familyId = (int) ($user['family_id'] ?? 0); // cast to int for safety
$userId = (int) ($user['user_id'] ?? 0); // cast to int for safety
$isManagerUser = isFamilyManager();
$choreId = isset($_POST['family_chore_id']) ? (int) $_POST['family_chore_id'] : 0;
$notes = trim((string) ($_POST['notes'] ?? ''));
if ($choreId <= 0) {
    redirectWithStatus('complete', 'error');
}

// connect to database
$pdo = chorebuddyDb();

// get the chore that matches the given ID and belongs to this family
$choreStmt = $pdo->prepare(
    'SELECT family_chore_id, assigned_to_user_id, is_active
     FROM family_chores
     WHERE family_chore_id = :chore_id AND family_id = :family_id
     LIMIT 1'
);
$choreStmt->execute([
    ':chore_id' => $choreId,
    ':family_id' => $familyId,
]);
$chore = $choreStmt->fetch();

// guard: chore must exist and be active
if (!$chore || !(int) $chore['is_active']) {
    redirectWithStatus('complete', 'error');
}

// guard: user must be allowed to complete this chore
$assignedToUserId = $chore['assigned_to_user_id'] !== null ? (int) $chore['assigned_to_user_id'] : null;
$canComplete = $isManagerUser || ($assignedToUserId !== null && $assignedToUserId === $userId);
if (!$canComplete) {
    redirectWithStatus('complete', 'denied');
}

// truncate notes to 255 characters if needed
if ($notes !== '' && mb_strlen($notes) > 255) {
    $notes = mb_substr($notes, 0, 255);
}

// attempt to insert the completion record
try {
    $insert = $pdo->prepare(
        'INSERT INTO chore_completions (family_chore_id, user_id, completed_date, completed_at, notes)
         VALUES (:family_chore_id, :user_id, :completed_date, NOW(), :notes)'
    );
    $insert->execute([
        ':family_chore_id' => $choreId,
        ':user_id' => $userId,
        ':completed_date' => (new DateTimeImmutable('today'))->format('Y-m-d'),
        ':notes' => $notes !== '' ? $notes : null,
    ]);
} catch (PDOException $exception) {
    $errorInfo = $exception->errorInfo[1] ?? null;
    if ($errorInfo === 1062) { // duplicate entry
        redirectWithStatus('complete', 'duplicate');
    }
    // log unexpected error
    redirectWithStatus('complete', 'error');
}
// success
redirectWithStatus('complete', 'success');

// helper to redirect with status
function redirectWithStatus(string $param, string $status): void
{
    global $redirectPath, $redirectFragment;

    $base = appUrl($redirectPath);
    $separator = str_contains($base, '?') ? '&' : '?';
    $url = $base . $separator . $param . '=' . urlencode($status);

    if ($redirectFragment !== '') {
        $url .= '#' . $redirectFragment;
    }

    header('Location: ' . $url);
    exit;
}
