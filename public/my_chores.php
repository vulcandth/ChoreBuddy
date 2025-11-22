<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family member only
requireFamilyMember();

$user = currentUser();
$pdo = chorebuddyDb();
$familyId = (int) ($user['family_id'] ?? 0);
$userId = (int) ($user['user_id'] ?? 0);

// fetch active chores assigned to the current user
$choresStmt = $pdo->prepare(
    'SELECT fc.family_chore_id, fc.title, fc.description, fc.frequency, fc.points, fc.created_at
     FROM family_chores fc
     WHERE fc.family_id = :family_id
       AND fc.assigned_to_user_id = :user_id
       AND fc.is_active = 1
     ORDER BY fc.created_at DESC'
);
$choresStmt->execute([
    ':family_id' => $familyId,
    ':user_id' => $userId,
]);
$myChores = $choresStmt->fetchAll();

// fetch completion status for today
$choreIds = array_map(static fn ($chore) => (int) $chore['family_chore_id'], $myChores);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$completedTodayMap = [];
if ($choreIds) {
    $placeholders = implode(',', array_fill(0, count($choreIds), '?'));
    $completedStmt = $pdo->prepare(
        'SELECT family_chore_id
         FROM chore_completions
         WHERE completed_date = ?
           AND user_id = ?
           AND family_chore_id IN (' . $placeholders . ')'
    );
    $completedStmt->execute(array_merge([$today, $userId], $choreIds));
    while ($row = $completedStmt->fetch()) {
        $completedTodayMap[(int) $row['family_chore_id']] = true;
    }
}

// fetch recent completion history
$historyStmt = $pdo->prepare(
    'SELECT cc.completed_at, cc.notes, fc.title
     FROM chore_completions cc
     JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
     WHERE cc.user_id = :user_id AND fc.family_id = :family_id
     ORDER BY cc.completed_at DESC
     LIMIT 10'
);
$historyStmt->execute([
    ':user_id' => $userId,
    ':family_id' => $familyId,
]);
$recentHistory = $historyStmt->fetchAll();

$alerts = [];
if (isset($_GET['complete'])) { // completion status present
    $alerts[] = match ($_GET['complete']) {
        'success' => ['type' => 'success', 'message' => 'Nice! Logged that completion.'],
        'duplicate' => ['type' => 'info', 'message' => 'Already logged that chore today.'],
        'denied' => ['type' => 'warning', 'message' => 'You cannot complete that chore.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t log that completion. Try again.'],
    };
}
if (isset($_GET['undo'])) { // undo status present
    $alerts[] = match ($_GET['undo']) {
        'success' => ['type' => 'success', 'message' => 'Reopened that chore.'],
        'missing' => ['type' => 'warning', 'message' => 'Nothing to undo for today.'],
        'denied' => ['type' => 'warning', 'message' => 'You cannot undo that completion.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t undo that completion. Try again.'],
    };
}

function formatFrequency(string $frequency): string
{
    return match ($frequency) {
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        default => 'One-time',
    };
}

$completeAction = appUrl('family_chore_complete.php');
$undoAction = appUrl('family_chore_uncomplete.php');
$pageTitle = 'My Chores';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <?php foreach ($alerts as $alert): ?>
        <div class="alert alert-<?= e($alert['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($alert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>

    <div class="row g-4 align-items-start">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h1 class="h5 mb-0">My active chores</h1>
                        <span class="badge bg-secondary"><?= count($myChores) ?> total</span>
                    </div>
                    <?php if (!$myChores): ?>
                        <p class="text-muted mb-0">No chores are assigned to you right now.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($myChores as $chore): ?>
                                <?php $completedToday = $completedTodayMap[(int) $chore['family_chore_id']] ?? false; ?>
                                <div class="list-group-item">
                                    <div class="d-flex flex-column gap-2">
                                        <div class="d-flex justify-content-between flex-wrap gap-3">
                                            <div>
                                                <h2 class="h6 mb-1"><?= e($chore['title']) ?></h2>
                                                <p class="text-muted small mb-1"><?= e($chore['description'] ?? 'No notes yet.') ?></p>
                                                <div class="d-flex flex-wrap gap-2 small">
                                                    <span class="badge bg-light text-dark"><?= e(formatFrequency($chore['frequency'])) ?></span>
                                                    <span class="badge bg-light text-dark"><?= e($chore['points']) ?> pts</span>
                                                    <?php if ($completedToday): ?>
                                                        <span class="badge bg-success">Done today</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark">Still needs doing</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="text-muted small">
                                                Added <?= e(date('n/j/y', strtotime($chore['created_at']))) ?>
                                            </div>
                                        </div>
                                        <?php if ($completedToday): ?>
                                            <form method="post" action="<?= e($undoAction) ?>" class="d-flex flex-column flex-md-row gap-2 align-items-md-center">
                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                <input type="hidden" name="redirect_to" value="my_chores.php">
                                                <input type="hidden" name="completed_by" value="<?= (int) $userId ?>">
                                                <span class="text-success small">Already checked off today.</span>
                                                <button type="submit" class="btn btn-outline-secondary btn-sm">Undo</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="<?= e($completeAction) ?>" class="d-flex flex-column flex-md-row gap-2 align-items-md-center">
                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                <input type="hidden" name="redirect_to" value="my_chores.php">
                                                <input type="text" class="form-control form-control-sm" name="notes" maxlength="255" placeholder="Drop a quick note (optional)">
                                                <button type="submit" class="btn btn-success btn-sm">Mark Complete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h6 mb-3">Recent Completions</h2>
                    <?php if (!$recentHistory): ?>
                        <p class="text-muted mb-0">No completion history yet. Mark something done to see it here.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($recentHistory as $entry): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong><?= e($entry['title']) ?></strong>
                                            <?php if ($entry['notes']): ?>
                                                <p class="small mb-0 text-muted">“<?= e($entry['notes']) ?>”</p>
                                            <?php endif; ?>
                                        </div>
                                        <span class="small text-muted"><?= e(date('n/j g:ia', strtotime($entry['completed_at']))) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
