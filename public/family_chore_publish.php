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
$userId = (int) ($user['user_id'] ?? 0);
$familyChoreId = isset($_POST['family_chore_id']) ? (int) $_POST['family_chore_id'] : 0;

// guard: valid family chore ID
if ($familyChoreId <= 0) {
    header('Location: ' . appUrl('family_dashboard.php') . '?publish=error');
    exit;
}

$pdo = chorebuddyDb();

try { // attempt to publish chore to global chores
    $pdo->beginTransaction(); // start transaction

    // fetch family chore details
    $choreStmt = $pdo->prepare(
        'SELECT family_chore_id, family_id, title, description, points, global_chore_id
         FROM family_chores
         WHERE family_chore_id = :chore_id AND family_id = :family_id
         LIMIT 1'
    );
    $choreStmt->execute([
        ':chore_id' => $familyChoreId,
        ':family_id' => $familyId,
    ]);
    $chore = $choreStmt->fetch();

    // guard: family chore exists
    if (!$chore) {
        $pdo->rollBack(); // rollback transaction
        header('Location: ' . appUrl('family_dashboard.php') . '?publish=error');
        exit;
    }

    $title = trim((string) $chore['title']); // sanitize title
    $description = $chore['description'] !== null ? trim((string) $chore['description']) : null; // sanitize description
    if ($description === '') { // empty description
        $description = null;
    }
    $points = (int) $chore['points']; // safety int cast
    if ($points < 1) { // enforce points bounds
        $points = 1;
    } elseif ($points > 5000) { // enforce points bounds
        $points = 5000;
    }

    $globalData = null;
    if ($chore['global_chore_id'] !== null) { // fetch linked global chore details
        $globalStmt = $pdo->prepare('SELECT global_chore_id, status, published_by_user_id FROM global_chores WHERE global_chore_id = :global_id LIMIT 1');
        $globalStmt->execute([':global_id' => $chore['global_chore_id']]);
        $globalData = $globalStmt->fetch();

        if (!$globalData) {
            // stale..
            $globalData = null;
        }
    }

    // guard: prevent publishing chores by other users
    if ($globalData && (int) $globalData['published_by_user_id'] !== $userId) {
        $pdo->rollBack();
        header('Location: ' . appUrl('family_dashboard.php') . '?publish=denied');
        exit;
    }

    if ($globalData) { // update existing global chore
        $update = $pdo->prepare(
            'UPDATE global_chores
             SET title = :title,
                 description = :description,
                 default_points = :points,
                 status = "pending",
                 approved_by_admin_id = NULL
             WHERE global_chore_id = :global_id'
        );
        $update->execute([
            ':title' => $title,
            ':description' => $description,
            ':points' => $points,
            ':global_id' => $globalData['global_chore_id'],
        ]);

        $pdo->commit(); // commit transaction
        header('Location: ' . appUrl('family_dashboard.php') . '?publish=resubmitted');
        exit;
    }
    // insert new global chore
    $insert = $pdo->prepare(
        'INSERT INTO global_chores (title, description, default_points, status, published_by_user_id)
         VALUES (:title, :description, :points, "pending", :publisher)'
    );
    $insert->execute([
        ':title' => $title,
        ':description' => $description,
        ':points' => $points,
        ':publisher' => $userId,
    ]);
    $newGlobalId = (int) $pdo->lastInsertId(); // get new global chore ID

    // link family chore to new global chore
    $linkStmt = $pdo->prepare('UPDATE family_chores SET global_chore_id = :global_id WHERE family_chore_id = :chore_id AND family_id = :family_id');
    $linkStmt->execute([
        ':global_id' => $newGlobalId,
        ':chore_id' => $familyChoreId,
        ':family_id' => $familyId,
    ]);

    $pdo->commit(); // commit transaction
    header('Location: ' . appUrl('family_dashboard.php') . '?publish=pending');
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    header('Location: ' . appUrl('family_dashboard.php') . '?publish=error');
    exit;
}
