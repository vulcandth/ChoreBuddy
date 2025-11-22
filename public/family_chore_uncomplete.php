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

$user = currentUser();
// guard: logged-in user
if ($user === null) {
    header('Location: ' . appUrl('login.php'));
    exit;
}

// again this should probably be enforced elsewhere and refactored.
$allowedRedirects = [
    'family_dashboard.php',
    'family_dashboard.php#my-chores',
    'family_dashboard.php#family-chores',
    'my_chores.php',
];
$requestedRedirect = trim((string) ($_POST['redirect_to'] ?? 'family_dashboard.php'));
if ($requestedRedirect === '') {
    $requestedRedirect = 'family_dashboard.php';
}
if (!in_array($requestedRedirect, $allowedRedirects, true)) {
    $requestedRedirect = 'family_dashboard.php';
}
[$redirectPath, $redirectFragment] = array_pad(explode('#', $requestedRedirect, 2), 2, '');

$familyId = (int) ($user['family_id'] ?? 0);
$userId = (int) ($user['user_id'] ?? 0);
$isManagerUser = isFamilyManager();

$choreId = isset($_POST['family_chore_id']) ? (int) $_POST['family_chore_id'] : 0;
$targetUserId = isset($_POST['completed_by']) ? (int) $_POST['completed_by'] : null;

// guard: valid chore ID
if ($choreId <= 0) {
    redirectWithStatus('undo', 'error');
}

$pdo = chorebuddyDb();

// fetch chore details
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
    redirectWithStatus('undo', 'error');
}

if (!$isManagerUser) {
    $targetUserId = $userId;
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
// check if a completion record exists for this chore today (and user, if specified)
$selectSql = 'SELECT completion_id FROM chore_completions WHERE family_chore_id = :chore_id AND completed_date = :completed_date';
$params = [
    ':chore_id' => $choreId,
    ':completed_date' => $today,
];

if ($targetUserId !== null) { // filter by user ID if specified
    $selectSql .= ' AND user_id = :user_id';
    $params[':user_id'] = $targetUserId;
}

// execute the select query
$completionStmt = $pdo->prepare($selectSql);
$completionStmt->execute($params);
$existing = $completionStmt->fetchAll();

// guard: completion record must exist to uncomplete
if (!$existing) {
    redirectWithStatus('undo', 'missing');
}

// attempt to delete the completion record(s)
$deleteStmt = $pdo->prepare('DELETE FROM chore_completions WHERE family_chore_id = :chore_id AND completed_date = :completed_date' . ($targetUserId !== null ? ' AND user_id = :user_id' : ''));
$deleteStmt->execute($params);

// redirect with success if at least one record was deleted, else missing
redirectWithStatus('undo', $deleteStmt->rowCount() > 0 ? 'success' : 'missing');

function redirectWithStatus(string $key, string $value): void
{
    global $redirectPath, $redirectFragment;

    $base = appUrl($redirectPath);
    $separator = str_contains($base, '?') ? '&' : '?';
    $url = $base . $separator . $key . '=' . urlencode($value);

    if ($redirectFragment !== '') {
        $url .= '#' . $redirectFragment;
    }

    header('Location: ' . $url);
    exit;
}
