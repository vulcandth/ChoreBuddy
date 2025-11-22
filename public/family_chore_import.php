<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family manager only
requireFamilyManager();

// guard: POST request only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . appUrl('global_chores.php'));
    exit;
}

$user = currentUser();
$familyId = (int) ($user['family_id'] ?? 0);
$pdo = chorebuddyDb();

// guard: valid global chore ID
$globalChoreId = isset($_POST['global_chore_id']) ? (int) $_POST['global_chore_id'] : 0;
if ($globalChoreId <= 0) {
    header('Location: ' . appUrl('global_chores.php') . '?import=missing');
    exit;
}

// fetch global chore details
$globalStmt = $pdo->prepare('SELECT global_chore_id, title, description, default_points FROM global_chores WHERE global_chore_id = :id AND status = "approved"');
$globalStmt->execute([':id' => $globalChoreId]);
$globalChore = $globalStmt->fetch();

// guard: global chore exists and is approved
if (!$globalChore) {
    header('Location: ' . appUrl('global_chores.php') . '?import=missing');
    exit;
}

try { // attempt to import global chore into family chores
    $insert = $pdo->prepare(
        'INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id, is_active)
         VALUES (:family_id, :global_chore_id, :title, :description, :frequency, :points, :creator_id, NULL, 1)'
    );
    $insert->execute([
        ':family_id' => $familyId,
        ':global_chore_id' => $globalChoreId,
        ':title' => $globalChore['title'],
        ':description' => $globalChore['description'],
        ':frequency' => 'once',
        ':points' => (int) ($globalChore['default_points'] ?? 10),
        ':creator_id' => (int) ($user['user_id'] ?? 0),
    ]);

    header('Location: ' . appUrl('global_chores.php') . '?import=success');
    exit;
} catch (\Throwable $e) {
    error_log('Quick import failed: ' . $e->getMessage());
    header('Location: ' . appUrl('global_chores.php') . '?import=error');
    exit;
}
