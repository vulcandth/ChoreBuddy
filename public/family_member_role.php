<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family owner only
requireFamilyOwner();

// guard: POST request only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('family_dashboard.php'));
    exit;
}

$user = currentUser();

$familyId = (int) ($user['family_id'] ?? 0);
$ownerId = (int) ($user['user_id'] ?? 0);
$action = $_POST['action'] ?? '';
$memberId = isset($_POST['member_id']) ? (int) $_POST['member_id'] : 0;

function redirectRoleUpdate(string $status): void
{
    header('Location: ' . appUrl('family_dashboard.php') . '?role_update=' . urlencode($status));
    exit;
}

// guard: valid member ID
if ($memberId <= 0) {
    redirectRoleUpdate('invalid');
}

// guard: cannot change own role
if ($memberId === $ownerId) {
    redirectRoleUpdate('denied');
}

$pdo = chorebuddyDb();

// fetch target member details
$memberStmt = $pdo->prepare('SELECT user_id, role FROM users WHERE user_id = :user_id AND family_id = :family_id LIMIT 1');
$memberStmt->execute([
    ':user_id' => $memberId,
    ':family_id' => $familyId,
]);
$target = $memberStmt->fetch();

// guard: member must exist
if (!$target) {
    redirectRoleUpdate('missing');
}

// guard: cannot change role of family owner
$currentRole = $target['role'] ?? '';
if ($currentRole === 'family_owner') {
    redirectRoleUpdate('denied');
}

$nextRole = null;
$successStatus = null;

if ($action === 'promote_manager') {
    // guard: only members can be promoted to manager
    if ($currentRole !== 'member') {
        redirectRoleUpdate('nochange');
    }
    $nextRole = 'family_manager';
    $successStatus = 'promoted';
} elseif ($action === 'demote_member') {
    // guard: only managers can be demoted to member
    if ($currentRole !== 'family_manager') {
        redirectRoleUpdate('nochange');
    }
    $nextRole = 'member';
    $successStatus = 'demoted';
} else {
    // guard: invalid action
    redirectRoleUpdate('invalid');
}

// perform the role update
$update = $pdo->prepare('UPDATE users SET role = :role WHERE user_id = :user_id AND family_id = :family_id');
$update->execute([
    ':role' => $nextRole,
    ':user_id' => $memberId,
    ':family_id' => $familyId,
]);

redirectRoleUpdate($successStatus);
