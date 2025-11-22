<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family manager only
requireFamilyManager();

// guard: POST request only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('family_dashboard.php'));
    exit;
}

$user = currentUser();
$familyId = (int) ($user['family_id'] ?? 0);
$pdo = chorebuddyDb();

$choreId = isset($_POST['family_chore_id']) ? (int) $_POST['family_chore_id'] : 0; // cast to int for safety
// guard: valid chore ID
if ($choreId <= 0) {
    header('Location: ' . appUrl('family_dashboard.php') . '?error=chore_missing');
    exit;
}

// attempt to deactivate the chore
$delete = $pdo->prepare('UPDATE family_chores SET is_active = 0 WHERE family_chore_id = :chore_id AND family_id = :family_id');
$delete->execute([
    ':chore_id' => $choreId,
    ':family_id' => $familyId,
]);

if ($delete->rowCount() > 0) { // successfully deactivated
    header('Location: ' . appUrl('family_dashboard.php') . '?deleted=1');
    exit;
}
// chore not found or could not be deleted
header('Location: ' . appUrl('family_dashboard.php') . '?error=chore_missing');
exit;
