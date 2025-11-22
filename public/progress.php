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
$isManagerUser = isFamilyManager();

$days = 7;
$endDate = new DateTimeImmutable('today');
$startDate = $endDate->sub(new DateInterval('P' . ($days - 1) . 'D'));

// get per-day summary of the current user's completions and points
// - completed_date: the date of completion
// - total: number of chores completed that day
// - points_total: total points earned that day. (if null, return 0)
$myDailyStmt = $pdo->prepare(
    'SELECT cc.completed_date, COUNT(*) AS total, COALESCE(SUM(fc.points), 0) AS points_total
         FROM chore_completions cc
         JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
         WHERE cc.user_id = :user_id
             AND fc.family_id = :family_id
             AND cc.completed_date BETWEEN :start AND :end
         GROUP BY cc.completed_date'
);
$myDailyStmt->execute([
    ':user_id' => $userId,
    ':family_id' => $familyId,
    ':start' => $startDate->format('Y-m-d'),
    ':end' => $endDate->format('Y-m-d'),
]);
$myDailyRaw = $myDailyStmt->fetchAll();


$familyDailyStmt = $pdo->prepare(
    'SELECT cc.completed_date, COUNT(*) AS total, COALESCE(SUM(fc.points), 0) AS points_total
         FROM chore_completions cc
         JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
         WHERE fc.family_id = :family_id
             AND cc.completed_date BETWEEN :start AND :end
         GROUP BY cc.completed_date'
);
$familyDailyStmt->execute([
    ':family_id' => $familyId,
    ':start' => $startDate->format('Y-m-d'),
    ':end' => $endDate->format('Y-m-d'),
]);
$familyDailyRaw = $familyDailyStmt->fetchAll();

// get per-day summary of all completions for the entire family
// - completed_date: the date of completion
// - total: number of chores completed by any family member that day
// - points_total: total points earned across the family that day. (if null, return 0)
$familyMembersStmt = $pdo->prepare(
    'SELECT u.user_id, u.username,
                        COUNT(cc.completion_id) AS total,
                        COALESCE(SUM(fc.points), 0) AS points_total
         FROM users u
         LEFT JOIN chore_completions cc
                ON cc.user_id = u.user_id
             AND cc.completed_date BETWEEN :start AND :end
         LEFT JOIN family_chores fc
                ON fc.family_chore_id = cc.family_chore_id
             AND fc.family_id = u.family_id
         WHERE u.family_id = :family_id
         GROUP BY u.user_id, u.username
         ORDER BY total DESC, u.username ASC'
);
$familyMembersStmt->execute([
    ':family_id' => $familyId,
    ':start' => $startDate->format('Y-m-d'),
    ':end' => $endDate->format('Y-m-d'),
]);
$familyMemberTotals = $familyMembersStmt->fetchAll();

// get the 10 most recent completions for the current user
// - completed_at: timestamp of completion
// - notes: any notes the user added when marking the chore complete
// - title: the chore's title
// - points: points awarded for that chore.
$recentMyStmt = $pdo->prepare(
    'SELECT cc.completed_at, cc.notes, fc.title, fc.points
     FROM chore_completions cc
     JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
     WHERE cc.user_id = :user_id
       AND fc.family_id = :family_id
     ORDER BY cc.completed_at DESC
     LIMIT 10'
);
$recentMyStmt->execute([
    ':user_id' => $userId,
    ':family_id' => $familyId,
]);
$recentMyCompletions = $recentMyStmt->fetchAll();

// get the 10 most rcent completions for the entire family
// - completed_at: timestamp of completion
// - notes: any notes the user added when marking the chore complete
// - title: the chore's title
// - points: points awarded for that chore.
// - username: the family member who completed the chore
$recentFamilyStmt = $pdo->prepare(
    'SELECT cc.completed_at, cc.notes, fc.title, fc.points, u.username
     FROM chore_completions cc
     JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
     JOIN users u ON u.user_id = cc.user_id
     WHERE fc.family_id = :family_id
     ORDER BY cc.completed_at DESC
     LIMIT 10'
);
$recentFamilyStmt->execute([':family_id' => $familyId]);
$recentFamilyCompletions = $recentFamilyStmt->fetchAll();

function buildDailySeries(DateTimeImmutable $start, DateTimeImmutable $end, array $raw): array
{
    // convert the raw query into a date => data map
    $map = [];
    foreach ($raw as $row) {
        $map[$row['completed_date']] = [
            'total' => (int) $row['total'],
            'points' => (int) ($row['points_total'] ?? 0),
        ];
    }

    $series = [];
    // starting from start date, while date is less than end date, increament by a period of 1 day
    for ($date = $start; $date <= $end; $date = $date->add(new DateInterval('P1D'))) {
        $key = $date->format('Y-m-d');
        $row = $map[$key] ?? ['total' => 0, 'points' => 0];
        $series[] = [
            'date' => $key,
            'label' => $date->format('D n/j'),
            'total' => $row['total'],
            'points' => $row['points'],
        ];
    }

    return $series;
}

$myDailySeries = buildDailySeries($startDate, $endDate, $myDailyRaw);
$familyDailySeries = buildDailySeries($startDate, $endDate, $familyDailyRaw);

$myTotalWeek = array_sum(array_column($myDailySeries, 'total'));
$myTotalWeekPoints = array_sum(array_column($myDailySeries, 'points'));
$familyTotalWeek = array_sum(array_column($familyDailySeries, 'total'));
$familyTotalWeekPoints = array_sum(array_column($familyDailySeries, 'points'));

$pageTitle = 'Progress';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="summary-grid mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted small mb-1">My progress (7 days)</p>
                <h2 class="h4 mb-0"><?= number_format($myTotalWeek) ?> tasks</h2>
                <p class="text-muted small mb-0"><?= number_format($myTotalWeekPoints) ?> pts earned</p>
            </div>
        </div>
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted small mb-1">Family progress (7 days)</p>
                <h2 class="h4 mb-0"><?= number_format($familyTotalWeek) ?> tasks</h2>
                <p class="text-muted small mb-0"><?= number_format($familyTotalWeekPoints) ?> pts earned</p>
            </div>
        </div>
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted small mb-1">Most active member</p>
                <?php $topMember = $familyMemberTotals[0] ?? null; ?>
                <?php if ($topMember && (int) $topMember['total'] > 0): ?>
                    <h2 class="h5 mb-0"><?= e($topMember['username']) ?> · <?= (int) $topMember['total'] ?> tasks</h2>
                    <p class="text-muted small mb-0"><?= number_format((int) $topMember['points_total']) ?> pts</p>
                <?php else: ?>
                    <h2 class="h5 mb-0 text-muted">No activity yet</h2>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">My Daily Progress</h2>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col" class="text-end">Completed</th>
                                    <th scope="col" class="text-end">Points</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myDailySeries as $entry): ?>
                                    <tr>
                                        <td><?= e($entry['label']) ?></td>
                                        <td class="text-end fw-semibold">
                                            <?= $entry['total'] ?>
                                        </td>
                                        <td class="text-end text-muted">
                                            <?= number_format($entry['points']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h5 mb-3">Recent Wins</h2>
                    <?php if (!$recentMyCompletions): ?>
                        <p class="text-muted mb-0">No completions yet. Mark a chore complete to start tracking progress.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($recentMyCompletions as $completion): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong><?= e($completion['title']) ?></strong>
                                            <p class="small text-muted mb-0">Worth <?= number_format((int) $completion['points']) ?> pts</p>
                                            <?php if ($completion['notes']): ?>
                                                <p class="small text-muted mb-0">“<?= e($completion['notes']) ?>”</p>
                                            <?php endif; ?>
                                        </div>
                                        <span class="small text-muted"><?= e(date('n/j g:ia', strtotime($completion['completed_at']))) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <?php if ($isManagerUser): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Family Leaderboard (7 days)</h2>
                        <?php if (!$familyMemberTotals): ?>
                            <p class="text-muted mb-0">No family members found.</p>
                        <?php else: ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($familyMemberTotals as $member): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><?= e($member['username']) ?></span>
                                        <span class="text-end">
                                            <span class="fw-semibold text-primary d-block"><?= (int) $member['total'] ?> tasks</span>
                                            <span class="small text-muted"><?= number_format((int) $member['points_total']) ?> pts</span>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h5 mb-3">Family Daily Activity</h2>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col" class="text-end">Total</th>
                                    <th scope="col" class="text-end">Points</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($familyDailySeries as $entry): ?>
                                    <tr>
                                        <td><?= e($entry['label']) ?></td>
                                        <td class="text-end fw-semibold"><?= $entry['total'] ?></td>
                                        <td class="text-end text-muted"><?= number_format($entry['points']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Recent Family Activity</h2>
                    <?php if (!$recentFamilyCompletions): ?>
                        <p class="text-muted mb-0">No family completions recorded yet.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($recentFamilyCompletions as $completion): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong><?= e($completion['username']) ?></strong>
                                            <p class="small mb-0 text-muted">completed "<?= e($completion['title']) ?>"</p>
                                            <p class="small mb-0 text-muted">Worth <?= number_format((int) $completion['points']) ?> pts</p>
                                            <?php if ($completion['notes']): ?>
                                                <p class="small mb-0 fst-italic">“<?= e($completion['notes']) ?>”</p>
                                            <?php endif; ?>
                                        </div>
                                        <span class="small text-muted"><?= e(date('n/j g:ia', strtotime($completion['completed_at']))) ?></span>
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
