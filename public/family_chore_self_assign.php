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

$familyId = (int) ($user['family_id'] ?? 0);
$userId = (int) ($user['user_id'] ?? 0);
$pdo = chorebuddyDb();

// guard: valid chore ID
$choreId = isset($_POST['family_chore_id']) ? (int) $_POST['family_chore_id'] : 0;
if ($choreId <= 0) {
    header('Location: ' . appUrl('family_dashboard.php') . '?assign=error');
    exit;
}

// fetch chore details
$choreStmt = $pdo->prepare(
    'SELECT family_chore_id, assigned_to_user_id
     FROM family_chores
     WHERE family_chore_id = :chore_id AND family_id = :family_id AND is_active = 1
     LIMIT 1'
);
$choreStmt->execute([
    ':chore_id' => $choreId,
    ':family_id' => $familyId,
]);
$chore = $choreStmt->fetch();

// guard: chore exists and is unassigned
if (!$chore || $chore['assigned_to_user_id'] !== null) {
    header('Location: ' . appUrl('family_dashboard.php') . '?assign=unavailable');
    exit;
}

// attempt to assign the chore to the current user
$assignStmt = $pdo->prepare(
    'UPDATE family_chores
     SET assigned_to_user_id = :user_id
     WHERE family_chore_id = :chore_id AND family_id = :family_id AND assigned_to_user_id IS NULL'
);
$assignStmt->execute([
    ':user_id' => $userId,
    ':chore_id' => $choreId,
    ':family_id' => $familyId,
]);

// guard: unsuccessful assignment
if ($assignStmt->rowCount() === 0) {
    header('Location: ' . appUrl('family_dashboard.php') . '?assign=unavailable');
    exit;
}

// success
header('Location: ' . appUrl('family_dashboard.php') . '?assign=success');
exit;
